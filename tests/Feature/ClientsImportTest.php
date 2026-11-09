<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\LocalDatabaseTestCase;

/**
 * Importing client sheets exported from Bijoy, Carnival and ICC.
 * Runs on the local scratch database only (see LocalDatabaseTestCase).
 */
class ClientsImportTest extends LocalDatabaseTestCase
{
    private const BIJOY_HEADINGS = ['SL', 'Client ID', 'Login ID', 'Client Name', 'Area', 'Mobile Number', 'Package',
        'Package Price', 'Balance', 'Connection Status', 'Subscription Status', 'Expired Date', 'Address'];

    /** @var string[] */
    private $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Import Staff',
            'email'    => 'import' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Build a real .xlsx (strings stay strings, like in the files the ISPs export). */
    private function workbook(array $rows, string $name = 'clients_20261108_2323.xlsx'): UploadedFile
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();

        foreach (array_values($rows) as $r => $row) {
            foreach (array_values($row) as $c => $value) {
                $cell = $sheet->getCellByColumnAndRow($c + 1, $r + 1);

                if ($value === null) {
                    continue;
                }
                is_string($value)
                    ? $cell->setValueExplicit($value, DataType::TYPE_STRING)
                    : $cell->setValue($value);
            }
        }

        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'import_' . uniqid() . '.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function bijoyRow(string $login, array $o = []): array
    {
        return [
            1, $login, $login,
            $o['name'] ?? 'Client ' . $login,
            'Bokshiganj',
            $o['mobile'] ?? '01712' . str_pad(substr(preg_replace('/\D/', '', $login) . '0000000', 0, 6), 6, '0'),
            $o['package'] ?? '20 Mbps',
            525, 0, 'Online',
            $o['status'] ?? 'Registered',
            $o['expires'] ?? '7 Dec 2026',
            $o['address'] ?? 'Paschim Para, Bakshiganj',
        ];
    }

    private function bijoyFile(array $rows): UploadedFile
    {
        return $this->workbook(array_merge([self::BIJOY_HEADINGS], $rows));
    }

    /** What the import page does: an XHR upload (a browser's XHR sends "Accept: any"). */
    private function import(UploadedFile $file, string $isp = 'bijoy')
    {
        return $this->post(
            route('clients.import'),
            ['clients_file' => $file, 'isp_code' => $isp],
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*', 'Referer' => route('clients.import.create')]
        );
    }

    private function flash(): string
    {
        return collect(session('flash_notification', []))->map(function ($m) {
            return $m->message;
        })->implode(' | ');
    }

    private function client(string $username, string $isp = 'bijoy', array $o = []): Client
    {
        return Client::create($o + [
            'isp_code' => $isp, 'username' => $username, 'name' => 'Old Name ' . $username, 'contact' => '01700000000',
            'package' => '10 Mbps', 'status' => 'Active', 'expiration' => '2026-01-01', 'billing_type' => 'prepaid',
        ]);
    }

    // ── a Bijoy export ───────────────────────────────────────────────────────

    public function test_a_bijoy_export_is_imported_with_every_field(): void
    {
        $res = $this->import($this->bijoyFile([
            $this->bijoyRow('597464', ['name' => 'Liton', 'mobile' => '01750500415', 'expires' => '7 Dec 2026', 'address' => 'Paschim Para, Bakshiganj']),
            $this->bijoyRow('2208891', ['name' => 'Roton Mia', 'status' => 'Renewal Failed', 'expires' => '25 Nov 2026', 'package' => '30 Mbps']),
            $this->bijoyRow('@5267573', ['name' => 'Joy One']),
        ]));

        $res->assertStatus(302);
        $this->assertStringContainsString('3 new', $this->flash());
        $this->assertSame(3, Client::where('isp_code', 'bijoy')->count());

        $liton = Client::where('username', '597464')->firstOrFail();
        $this->assertSame('Liton', $liton->name);
        $this->assertSame('01750500415', $liton->contact, 'the leading 0 of a mobile number is kept');
        $this->assertSame('Paschim Para, Bakshiganj', $liton->address);
        $this->assertSame('20 Mbps', $liton->package);
        $this->assertSame('2026-12-07', $liton->expiration->format('Y-m-d'));
        $this->assertSame('Active', $liton->status, 'Registered means an active subscription');

        $roton = Client::where('username', '2208891')->firstOrFail();
        $this->assertSame('2026-11-25', $roton->expiration->format('Y-m-d'), 'a two-digit day parses too');
        $this->assertSame('Expired', $roton->status, 'Renewal Failed is an expired subscription');
        $this->assertSame('30 Mbps', $roton->package);

        $this->assertNotNull(Client::where('username', '@5267573')->first(), 'login ids are not always digits');
    }

    public function test_the_results_page_shows_what_happened(): void
    {
        $this->client('111', 'bijoy', ['name' => 'Liton', 'contact' => '01712000111', 'expiration' => '2026-12-07', 'package' => '20 Mbps',
            'address' => 'Paschim Para, Bakshiganj']);

        $page = $this->followingRedirects()->post(
            route('clients.import'),
            ['clients_file' => $this->bijoyFile([
                $this->bijoyRow('111', ['name' => 'Liton', 'mobile' => '01712000111', 'expires' => '7 Dec 2026']),
                $this->bijoyRow('222'),
            ]), 'isp_code' => 'bijoy'],
            ['X-Requested-With' => 'XMLHttpRequest', 'Referer' => route('clients.import.create')]
        );

        $page->assertOk()
            ->assertSee('Import Complete')
            ->assertSee('1 new client(s) added')
            ->assertSee('Already Up To Date')
            ->assertSee('Rows With Errors');
    }

    public function test_importing_the_same_file_again_changes_nothing(): void
    {
        $rows = [$this->bijoyRow('1001'), $this->bijoyRow('1002')];

        $this->import($this->bijoyFile($rows));
        $this->assertSame(2, Client::count());

        $this->import($this->bijoyFile($rows));

        $this->assertSame(2, Client::count());
        $this->assertCount(0, session('import_new', []));
        $this->assertCount(0, session('import_changes', []));
        $this->assertCount(2, session('import_skipped', []));
        $this->assertCount(0, session('import_errors', []));
        $this->assertStringContainsString('0 new', $this->flash());
        $this->assertStringContainsString('2 unchanged', $this->flash());
    }

    public function test_a_renewed_client_gets_the_new_expiry_and_status(): void
    {
        $this->import($this->bijoyFile([$this->bijoyRow('3001', ['status' => 'Renewal Failed', 'expires' => '1 Nov 2026'])]));
        $this->assertSame('Expired', Client::where('username', '3001')->firstOrFail()->status);

        $this->import($this->bijoyFile([$this->bijoyRow('3001', ['status' => 'Registered', 'expires' => '30 Nov 2026'])]));

        $client = Client::where('username', '3001')->firstOrFail();
        $this->assertSame('Active', $client->status);
        $this->assertSame('2026-11-30', $client->expiration->format('Y-m-d'));
        $this->assertEqualsCanonicalizing(['expiration', 'status'], collect(session('import_changes'))->pluck('field')->all());
        $this->assertStringContainsString('1 existing client(s) updated', $this->flash());
    }

    // ── clients that already exist in the database ───────────────────────────

    public function test_clients_that_were_imported_under_another_isp_are_moved_to_bijoy(): void
    {
        $this->client('4001', 'carnival', ['name' => 'Same Person']);

        $this->import($this->bijoyFile([$this->bijoyRow('4001', ['name' => 'Same Person'])]));

        $this->assertSame(1, Client::count(), 'no second client is created');
        $this->assertSame('bijoy', Client::where('username', '4001')->firstOrFail()->isp_code);
        $this->assertContains('isp_code', collect(session('import_changes'))->pluck('field')->all());
        $this->assertStringContainsString('1 moved here from another ISP', $this->flash());
    }

    public function test_a_username_that_exists_under_two_isps_updates_the_bijoy_one(): void
    {
        // The unique key is per ISP, so this can exist. The importer used to pick the Carnival one,
        // try to turn it into a second Bijoy client and fail on the unique key.
        $carnival = $this->client('5001', 'carnival', ['name' => 'Carnival Person']);
        $bijoy = $this->client('5001', 'bijoy', ['name' => 'Bijoy Person']);

        $this->import($this->bijoyFile([$this->bijoyRow('5001', ['name' => 'Bijoy Person', 'expires' => '9 Dec 2026'])]));

        $this->assertCount(0, session('import_errors', []), implode('; ', (array) session('import_errors', [])));
        $this->assertSame('2026-12-09', $bijoy->fresh()->expiration->format('Y-m-d'));
        $this->assertSame('carnival', $carnival->fresh()->isp_code, 'the other ISP\'s client is left alone');
        $this->assertSame('Carnival Person', $carnival->fresh()->name);
        $this->assertSame(2, Client::count());
    }

    public function test_deleted_clients_that_are_in_the_sheet_are_restored(): void
    {
        $gone = $this->client('6001', 'bijoy');
        $gone->delete();

        $this->import($this->bijoyFile([$this->bijoyRow('6001', ['name' => 'Back Again'])]));

        $gone->refresh();
        $this->assertFalse($gone->trashed());
        $this->assertSame('Back Again', $gone->name);
        $this->assertContains('deleted_at', collect(session('import_changes'))->pluck('field')->all());
    }

    public function test_the_same_login_id_twice_in_one_file_updates_instead_of_failing(): void
    {
        $this->import($this->bijoyFile([
            $this->bijoyRow('7001', ['name' => 'First Entry']),
            $this->bijoyRow('7001', ['name' => 'Second Entry', 'expires' => '20 Dec 2026']),
        ]));

        $this->assertCount(0, session('import_errors', []), implode('; ', (array) session('import_errors', [])));
        $this->assertSame(1, Client::where('username', '7001')->count());
        $this->assertSame('Second Entry', Client::where('username', '7001')->firstOrFail()->name);
    }

    public function test_login_ids_match_whatever_the_case(): void
    {
        $this->client('Joy1', 'bijoy');

        $this->import($this->bijoyFile([$this->bijoyRow('JOY1', ['name' => 'Joy Updated'])]));

        $this->assertSame(1, Client::count());
        $this->assertSame('Joy Updated', Client::firstOrFail()->name);
    }

    // ── files the importer cannot read ───────────────────────────────────────

    public function test_a_file_with_the_wrong_layout_is_refused_with_a_clear_message(): void
    {
        $carnivalSheet = $this->workbook([
            ['Carnival_ID', 'Name', 'Address', 'Mobile', 'Email', 'Package', 'Expiration', 'Status'],
            ['C-1', 'Some One', 'Dhaka', '01711111111', '', '10 Mbps', '11/27/2025 6:00', 'Active'],
        ]);

        $res = $this->import($carnivalSheet, 'bijoy');

        $res->assertStatus(422);
        $message = $res->json('message');
        $this->assertStringContainsString('nothing was imported', $message);
        $this->assertStringContainsString('Login ID', $message);
        $this->assertStringContainsString('Carnival', $message, 'it tells you which ISP the file looks like');
        $this->assertSame(0, Client::count());
    }

    public function test_the_wrong_layout_message_also_reaches_a_normal_form_post(): void
    {
        $file = $this->workbook([['Foo', 'Bar'], ['1', '2']]);

        $this->post(route('clients.import'), ['clients_file' => $file, 'isp_code' => 'bijoy'])->assertStatus(302);

        $this->assertStringContainsString('nothing was imported', (string) session('import_error_fatal'));
        $this->assertSame(0, Client::count());
    }

    public function test_an_empty_sheet_is_reported_not_ignored(): void
    {
        $res = $this->import($this->workbook([self::BIJOY_HEADINGS]));

        $res->assertStatus(422);
        $this->assertStringContainsString('no client rows', $res->json('message'));
    }

    public function test_blank_rows_are_ignored_but_rows_with_data_and_no_id_are_reported(): void
    {
        $noId = $this->bijoyRow('', ['name' => 'Nameless']);
        $noId[1] = $noId[2] = null;

        $this->import($this->bijoyFile([
            $this->bijoyRow('8001'),
            array_fill(0, 13, null),   // blank line
            $noId,
        ]));

        $this->assertSame(1, Client::count());
        $errors = (array) session('import_errors', []);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('no client ID', $errors[0]);
        $this->assertStringContainsString('4', $errors[0], 'it says which sheet row');
    }

    public function test_a_failing_row_does_not_stop_the_others(): void
    {
        $long = str_repeat('9', 40); // contact column is 15 characters wide

        $this->import($this->bijoyFile([
            $this->bijoyRow('9001'),
            $this->bijoyRow('9002', ['mobile' => $long]),
            $this->bijoyRow('9003'),
        ]));

        $this->assertNotNull(Client::where('username', '9001')->first());
        $this->assertNotNull(Client::where('username', '9003')->first());
        $this->assertNull(Client::where('username', '9002')->first());
        $this->assertCount(1, session('import_errors'));
        $this->assertStringContainsString('9002', session('import_errors')[0]);
        $this->assertStringContainsString('1 row(s) with errors', $this->flash());
    }

    // ── speed ────────────────────────────────────────────────────────────────

    public function test_looking_up_existing_clients_takes_one_query_not_one_per_row(): void
    {
        foreach (range(1, 60) as $n) {
            $this->client('55' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'bijoy');
        }
        $rows = [];
        foreach (range(1, 120) as $n) {
            $rows[] = $this->bijoyRow('55' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), ['expires' => '12 Dec 2026']);
        }
        $file = $this->bijoyFile($rows);

        DB::enableQueryLog();
        $this->import($file);
        $selects = collect(DB::getQueryLog())->filter(function ($q) {
            return stripos($q['query'], 'select') === 0 && stripos($q['query'], 'from `clients`') !== false;
        })->count();
        DB::disableQueryLog();

        $this->assertSame(120, Client::count(), '60 existing + 60 new');
        $this->assertLessThanOrEqual(2, $selects, "client lookups: {$selects} (was 120, one per row)");
    }

    // ── the other two ISPs still work ────────────────────────────────────────

    public function test_the_carnival_layout_still_imports(): void
    {
        $this->import($this->workbook([
            ['Carnival_ID', 'Name', 'Address', 'Mobile', 'Email', 'Package', 'Package_Price', 'Expiration', 'Status'],
            ['C-100', 'Md. Asif ', 'Uttara', '1711223344', '', '10 Mbps', 500, '11/27/2025 6:00', 'Active'],
            ['C-101', 'Rina', 'Mirpur', '+8801811223344', '', 'Default service', 999999, '12/01/2025 0:00', 'Expired'],
        ]), 'carnival');

        $asif = Client::where('username', 'C-100')->firstOrFail();
        $this->assertSame('carnival', $asif->isp_code);
        $this->assertSame('Md. Asif', $asif->name, 'trailing spaces are trimmed');
        $this->assertSame('01711223344', $asif->contact, 'a mobile that lost its leading 0 is fixed');
        $this->assertSame('2025-11-27', $asif->expiration->format('Y-m-d'), 'Carnival dates are month/day/year');

        $rina = Client::where('username', 'C-101')->firstOrFail();
        $this->assertSame('01811223344', $rina->contact, '+880 becomes 0');
        $this->assertNull($rina->package, '"Default service" is not a real package');
        $this->assertSame('Expired', $rina->status);
    }

    public function test_the_icc_layout_with_its_title_row_still_imports(): void
    {
        $this->import($this->workbook([
            ['ICC client report', null, null, null, null, null],
            ['Username', 'Name', 'Mobile', 'Package', 'Exp Date', 'Status'],
            ['icc-77', 'Tania', '01955667788', '15 Mbps', '2026-12-01', 'Active'],
        ]), 'icc');

        $client = Client::where('username', 'icc-77')->firstOrFail();
        $this->assertSame('icc', $client->isp_code);
        $this->assertSame('Tania', $client->name);
        $this->assertSame('2026-12-01', $client->expiration->format('Y-m-d'));
    }
}

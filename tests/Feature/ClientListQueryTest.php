<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DueBill;
use App\Models\User;
use App\Services\ClientWalletService;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * The Clients list (/clients): search, filters, sorting by money, and what a row may carry.
 * Runs on the local scratch database only.
 */
class ClientListQueryTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Test Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function client(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'List Client ' . self::$seq,
            'contact'      => '0172400' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'lc' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
        ]);
    }

    private function bill(Client $client, float $amount, float $paid = 0, string $status = 'unpaid'): DueBill
    {
        self::$seq++;

        return DueBill::create([
            'client_id'   => $client->id,
            'month'       => 1 + (self::$seq % 12),
            'year'        => 2020 + (self::$seq % 5),
            'bill_date'   => '2026-01-01',
            'due_date'    => '2026-01-15',
            'amount'      => $amount,
            'paid_amount' => $paid,
            'status'      => $status,
        ]);
    }

    private function list(array $extra = []): \Illuminate\Testing\TestResponse
    {
        // yajra keeps its Request as a singleton: a second request inside one test would keep reading the first one's
        // sort / column parameters (a test-harness effect only: in production every request has its own app instance)
        $this->app->forgetInstance('datatables.request');

        $query = http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 100]);

        return $this->getJson(route('clients.index') . '?' . $query, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();
    }

    private function ids(\Illuminate\Testing\TestResponse $response): array
    {
        $ids = array_map('intval', array_column($response->json('data'), 'id'));
        sort($ids);

        return $ids;
    }

    // ── search ───────────────────────────────────────────────────────────────

    public function test_search_matches_phone_numbers_however_they_are_typed(): void
    {
        $target = $this->client(['contact' => '01711223344', 'secondary_contact' => '01899887766', 'name' => 'Karim Uddin', 'username' => 'cn5001']);
        $this->client(['contact' => '01555000111']);

        foreach (['01711223344', '+8801711223344', '+880 1711-223344', '01711 223344', '8801711223344', '1711-22', '01899887766', 'cn5001', 'karim'] as $term) {
            $this->assertSame([$target->id], $this->ids($this->list(['search' => ['value' => $term]])), "'{$term}' should find exactly the target");
        }
    }

    public function test_search_understands_the_date_as_it_is_shown_on_the_list(): void
    {
        $target = $this->client(['expiration' => '2026-11-20']);
        $this->client(['expiration' => '2026-12-05']);

        $this->assertSame([$target->id], $this->ids($this->list(['search' => ['value' => '20-11-2026']])));
        $this->assertSame([$target->id], $this->ids($this->list(['search' => ['value' => '20/11/2026']])));
    }

    public function test_every_word_of_a_search_has_to_match(): void
    {
        $a = $this->client(['name' => 'Salma Begum', 'address' => 'Mirpur 10']);
        $this->client(['name' => 'Salma Khatun', 'address' => 'Uttara']);

        $this->assertSame([$a->id], $this->ids($this->list(['search' => ['value' => 'salma mirpur']])));
    }

    // ── money: filters and sorting agree with what the Due column shows ─────

    public function test_due_filters_follow_the_due_column(): void
    {
        $owes     = $this->client();
        $paid     = $this->client();
        $nothing  = $this->client();
        $partial  = $this->client();
        $this->bill($owes, 500);
        $this->bill($paid, 500, 500, 'paid');
        $this->bill($partial, 800, 300, 'partially_paid');

        $this->assertSame([$owes->id, $partial->id], $this->ids($this->list(['due_filter' => 'has_due'])));
        $this->assertSame([$paid->id, $nothing->id], $this->ids($this->list(['due_filter' => 'no_due'])));

        $dues = collect($this->list()->json('data'))->pluck('due_total', 'id');
        $this->assertSame(500.0, (float) $dues[$owes->id]);
        $this->assertSame(500.0, (float) $dues[$partial->id], 'a partly paid bill owes what is left');
        $this->assertSame(0.0, (float) $dues[$paid->id]);
    }

    public function test_the_list_sorts_by_what_is_owed(): void
    {
        $small = $this->client();
        $big   = $this->client();
        $zero  = $this->client();
        $this->bill($small, 200);
        $this->bill($big, 1500);

        $res = $this->list([
            'columns' => [['data' => 'total_due', 'name' => 'total_due', 'searchable' => 'false', 'orderable' => 'true']],
            'order'   => [['column' => 0, 'dir' => 'desc']],
        ]);

        $this->assertSame([$big->id, $small->id, $zero->id], array_map('intval', array_column($res->json('data'), 'id')));
        $this->assertStringContainsString('৳ 1,500', $res->json('data.0.total_due'));
    }

    public function test_has_advance_filter_and_the_advance_badge(): void
    {
        $prepaid = $this->client();
        $this->client();
        app(ClientWalletService::class)->receive($prepaid, 'advance', 700);

        $res = $this->list(['due_filter' => 'has_advance']);

        $this->assertSame([$prepaid->id], $this->ids($res));
        $this->assertStringContainsString('Adv ৳700', $res->json('data.0.total_due'));
    }

    // ── status / isp / equipment filters ─────────────────────────────────────

    public function test_status_isp_and_equipment_filters_combine(): void
    {
        $match   = $this->client(['status' => 'Active', 'isp_code' => 'bijoy', 'onu_free' => true]);
        $this->client(['status' => 'Active', 'isp_code' => 'carnival', 'onu_free' => true]);
        $this->client(['status' => 'Expired', 'isp_code' => 'bijoy', 'onu_free' => true]);
        $this->client(['status' => 'Active', 'isp_code' => 'bijoy', 'onu_free' => false]);
        $closed  = $this->client(['status' => 'Active', 'closed_at' => now()]);

        $this->assertSame([$match->id], $this->ids($this->list(['status_filter' => 'Active', 'isp_filter' => 'Bijoy', 'onu_filter' => 'free'])));
        $this->assertSame([$closed->id], $this->ids($this->list(['status_filter' => 'Closed'])));
    }

    public function test_expired_filter_includes_clients_whose_date_has_passed(): void
    {
        $byStatus = $this->client(['status' => 'Expired', 'expiration' => now()->addDays(10)->toDateString()]);
        $byDate   = $this->client(['status' => 'Active', 'expiration' => now()->subDays(3)->toDateString()]);
        $this->client(['status' => 'Active', 'expiration' => now()->addDays(10)->toDateString()]);

        $this->assertSame([$byStatus->id, $byDate->id], $this->ids($this->list(['status_filter' => 'Expired'])));
    }

    // ── what a row may carry, and what it costs ─────────────────────────────

    public function test_a_row_carries_no_private_columns(): void
    {
        $this->client(['password' => 'wifi-secret', 'gps_location' => '23.7,90.4', 'email' => 'a@b.test', 'Onu_mac' => 'AA:BB:CC:DD:EE:FF']);

        $row = $this->list()->json('data.0');

        foreach (['password', 'gps_location', 'email', 'Onu_mac', 'comment'] as $private) {
            $this->assertArrayNotHasKey($private, $row, "'{$private}' must not be sent to the browser");
        }
    }

    public function test_markup_in_a_name_stays_text_in_every_cell(): void
    {
        $this->client(['name' => '<img src=x onerror=alert(1)> "Q" O\'Neil', 'username' => '"><svg onload=alert(2)>']);

        $row = $this->list()->json('data.0');

        foreach (['select_cell', 'client_cell', 'contact_cell', 'status_cell', 'total_due', 'action'] as $cell) {
            $this->assertStringNotContainsString('<img', $row[$cell], "'{$cell}' contains a raw <img>");
            $this->assertStringNotContainsString('<svg', $row[$cell], "'{$cell}' contains a raw <svg>");
            $this->assertStringNotContainsString('onclick', $row[$cell], "'{$cell}' still builds inline onclick handlers");
        }
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $row['client_cell']);
    }

    public function test_the_copy_buttons_of_the_list_have_a_click_handler(): void
    {
        $client = $this->client();

        $row = $this->list()->json('data.0');
        $this->assertStringContainsString('class="cl-copy" data-copy="' . $client->username . '"', $row['client_cell']);

        $html = $this->get(route('clients.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, "\$(document).on('click', '.cl-copy'"));
        $this->assertStringContainsString('window.copyToClipboard = function', $html);
    }

    public function test_the_list_costs_the_same_number_of_queries_for_3_clients_and_for_30(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->list(['length' => 50]);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        for ($i = 0; $i < 3; $i++) {
            $this->client();
        }
        $count();                // warm up
        $few = $count();

        for ($i = 0; $i < 27; $i++) {
            $c = $this->client();
            $this->bill($c, 400);
            if ($i % 4 === 0) {
                app(ClientWalletService::class)->receive($c, 'advance', 100);
            }
        }
        $many = $count();

        $this->assertSame($few, $many, 'queries per page must not grow with the number of rows (it used to be 2 per row)');
        $this->assertLessThanOrEqual(8, $many);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientWalletService;
use App\Services\ClosedClientsQuery;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * The Closed Clients page (/clients/closed): the list, its filters / counters / search / sorting,
 * the bulk action, and the rules for what counts as "pending". Runs on the local scratch database only.
 */
class ClosedClientsTest extends LocalDatabaseTestCase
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
            'name'         => 'Closed Client ' . self::$seq,
            'contact'      => '0171300' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'cc' . self::$seq . uniqid(),
            'status'       => 'Expired',
            'billing_type' => 'prepaid',
        ]);
    }

    /** A closed client whose cable and ONU both belong to the company and are still out. */
    private function closed(array $overrides = []): Client
    {
        return $this->client($overrides + [
            'closed_at'   => now()->subDays(2),
            'cable_owner' => 'company',
            'onu_owner'   => 'company',
        ]);
    }

    private function list(array $extra = []): \Illuminate\Testing\TestResponse
    {
        // yajra keeps its Request as a singleton: a second request inside one test would keep reading the first one's
        // sort / column parameters (a test-harness effect only: in production every request has its own app instance)
        $this->app->forgetInstance('datatables.request');

        $query = http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 100]);

        return $this->getJson(route('clients.closed') . '?' . $query, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();
    }

    private function ids(\Illuminate\Testing\TestResponse $response): array
    {
        $ids = array_map('intval', array_column($response->json('data'), 'id'));
        sort($ids);

        return $ids;
    }

    private function row(\Illuminate\Testing\TestResponse $response, Client $client): array
    {
        $row = collect($response->json('data'))->first(function ($r) use ($client) {
            return (int) $r['id'] === (int) $client->id;
        });
        $this->assertNotNull($row, 'client ' . $client->id . ' is not in the list');

        return $row;
    }

    // ── what is listed, and what "pending" means ─────────────────────────────

    public function test_only_closed_clients_are_listed(): void
    {
        $a = $this->closed();
        $b = $this->closed();
        $this->client(['closed_at' => null]);   // an ordinary active client

        $res = $this->list();

        $this->assertSame([$a->id, $b->id], $this->ids($res));
        $this->assertSame(2, $res->json('recordsTotal'));
        $this->assertSame(2, $res->json('stats.total'));
    }

    public function test_every_counter_equals_what_its_filter_returns(): void
    {
        $bothOut   = $this->closed();
        $cableOut  = $this->closed(['onu_owner' => 'client']);
        $onuOut    = $this->closed(['cable_owner' => 'client']);
        $done      = $this->closed(['cable_returned' => true, 'onu_returned' => true]);
        $ownedOnly = $this->closed(['cable_owner' => 'client', 'onu_owner' => 'client']);
        $overdue   = $this->closed(['closed_at' => now()->subDays(30)]);
        $money     = $this->closed(['cable_returned' => true, 'onu_returned' => true]);
        app(ClientWalletService::class)->receive($money, 'deposit', 2000);

        $stats = $this->list()->json('stats');

        $focusToStat = [
            'cable_pending'   => 'cable_pending',
            'onu_pending'     => 'onu_pending',
            'both_pending'    => 'both_pending',
            'overdue'         => 'overdue',
            'nothing_pending' => 'nothing_pending',
            'money'           => 'money_clients',
        ];
        foreach ($focusToStat as $focus => $statKey) {
            $this->assertSame(
                $stats[$statKey],
                $this->list(['focus' => $focus])->json('recordsFiltered'),
                "the '{$focus}' filter and the '{$statKey}' counter disagree"
            );
        }

        // spot-check the actual membership, not just the numbers
        $this->assertSame([$bothOut->id, $cableOut->id, $overdue->id], $this->ids($this->list(['focus' => 'cable_pending'])));
        $this->assertSame([$bothOut->id, $onuOut->id, $overdue->id], $this->ids($this->list(['focus' => 'onu_pending'])));
        $this->assertSame([$bothOut->id, $overdue->id], $this->ids($this->list(['focus' => 'both_pending'])));
        $this->assertSame([$done->id, $ownedOnly->id, $money->id], $this->ids($this->list(['focus' => 'nothing_pending'])));
        $this->assertSame([$money->id], $this->ids($this->list(['focus' => 'money'])));
        $this->assertSame(2000.0, (float) $stats['deposit_sum']);
        $this->assertSame(0.0, (float) $stats['advance_sum']);
    }

    public function test_equipment_the_client_owns_is_never_pending(): void
    {
        $client = $this->closed(['cable_owner' => 'client', 'onu_owner' => 'client']);

        $row = $this->row($this->list(), $client);

        $this->assertStringContainsString('Client&#039;s own', $row['cable_cell']);   // Blade escapes the apostrophe
        $this->assertStringContainsString('Client&#039;s own', $row['onu_cell']);
        $this->assertStringNotContainsString('quick-return', $row['cable_cell'], 'nothing to collect, so no "Mark returned" button');
        $this->assertSame('is-done', $row['DT_RowClass']);
        $this->assertSame(0, $this->list()->json('stats.cable_pending'));
    }

    public function test_overdue_counts_calendar_days_the_same_in_sql_and_in_the_row(): void
    {
        $days = ClosedClientsQuery::OVERDUE_AFTER_DAYS;

        // closed on the last overdue day, late in the evening / on the first day that is not overdue, just after midnight
        $overdue = $this->closed(['closed_at' => now()->startOfDay()->subDays($days)->addHours(23)]);
        $notYet  = $this->closed(['closed_at' => now()->startOfDay()->subDays($days - 1)->addMinutes(30)]);

        $res = $this->list(['focus' => 'overdue']);

        $this->assertSame([$overdue->id], $this->ids($res));
        $this->assertStringContainsString('cx-pill-overdue', $res->json('data.0.cable_cell'));

        $all = $this->list();
        $this->assertStringContainsString('cx-pill-pending', $this->row($all, $notYet)['cable_cell']);
        $this->assertSame('is-overdue', $this->row($all, $overdue)['DT_RowClass']);
        $this->assertSame(1, $all->json('stats.overdue'));
    }

    // ── search and sorting ───────────────────────────────────────────────────

    public function test_search_finds_a_client_by_id_name_and_phone_however_the_phone_is_typed(): void
    {
        $target = $this->closed(['name' => 'Rafiqul Islam', 'username' => 'bj7001', 'contact' => '01711223344', 'secondary_contact' => '01899887766']);
        $this->closed(['name' => 'Someone Else', 'username' => 'bj7002', 'contact' => '01555000111']);

        foreach (['bj7001', 'rafiqul', '01711223344', '+8801711223344', '+880 1711-223344', '01711 223344', '1711-22', '01899887766'] as $term) {
            $this->assertSame(
                [$target->id],
                $this->ids($this->list(['search' => ['value' => $term]])),
                "searching for '{$term}' should find exactly the target"
            );
        }

        $this->assertSame([], $this->ids($this->list(['search' => ['value' => 'nobody-called-this']])));
    }

    public function test_money_held_filters_and_sorts(): void
    {
        $svc    = app(ClientWalletService::class);
        $small  = $this->closed();
        $big    = $this->closed();
        $none   = $this->closed();
        $svc->receive($small, 'advance', 300);
        $svc->receive($big, 'deposit', 5000);

        $this->assertSame([$small->id, $big->id], $this->ids($this->list(['focus' => 'money'])));

        $sorted = $this->list([
            'columns' => [['data' => 'wallet', 'name' => 'wallet', 'searchable' => 'false', 'orderable' => 'true']],
            'order'   => [['column' => 0, 'dir' => 'desc']],
        ]);
        $order = array_map('intval', array_column($sorted->json('data'), 'id'));
        $this->assertSame([$big->id, $small->id, $none->id], $order);

        $row = $this->row($sorted, $big);
        $this->assertStringContainsString('Deposit ৳5,000', $row['wallet']);
        $this->assertStringContainsString('data-closed-action="settle-deposit"', $row['wallet']);
        $this->assertStringContainsString('data-closed-action="refund-advance"', $this->row($sorted, $small)['wallet']);
    }

    // ── safety ───────────────────────────────────────────────────────────────

    public function test_a_row_carries_no_private_columns(): void
    {
        $client = $this->closed(['password' => 'wifi-secret', 'gps_location' => '23.7,90.4', 'email' => 'a@b.test', 'Onu_mac' => 'AA:BB:CC:DD:EE:FF']);

        $row = $this->row($this->list(), $client);

        foreach (['password', 'gps_location', 'email', 'Onu_mac'] as $private) {
            $this->assertArrayNotHasKey($private, $row, "'{$private}' must not be sent to the browser");
        }
        $this->assertStringNotContainsString('wifi-secret', json_encode($row));
    }

    public function test_markup_in_a_name_stays_text_in_every_cell(): void
    {
        $client = $this->closed(['name' => '<script>alert(1)</script> "Q" O\'Neil']);

        $row = $this->row($this->list(), $client);

        foreach (['select_cell', 'client_cell', 'contact_cell', 'cable_cell', 'onu_cell', 'wallet', 'closed_cell', 'action'] as $cell) {
            $this->assertStringNotContainsString('<script>', $row[$cell], "'{$cell}' contains a raw <script>");
            $this->assertStringNotContainsString('onclick', $row[$cell], "'{$cell}' still builds inline onclick handlers");
        }
        $this->assertStringContainsString('&lt;script&gt;', $row['client_cell']);
        $this->assertStringContainsString('data-name="&lt;script&gt;alert(1)&lt;/script&gt; &quot;Q&quot; O&#039;Neil"', $row['cable_cell']);
    }

    public function test_the_list_costs_the_same_number_of_queries_for_3_clients_and_for_30(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->list();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        for ($i = 0; $i < 3; $i++) {
            $this->closed();
        }
        $count();                // warm up (schema checks happen once per process)
        $few = $count();

        for ($i = 0; $i < 27; $i++) {
            $c = $this->closed();
            if ($i % 3 === 0) {
                app(ClientWalletService::class)->receive($c, 'deposit', 500);
            }
        }
        $many = $count();

        $this->assertSame($few, $many, 'queries per page must not grow with the number of rows');
        $this->assertLessThanOrEqual(8, $many);
    }

    // ── bulk action ──────────────────────────────────────────────────────────

    public function test_bulk_mark_returned_touches_only_closed_clients_and_keeps_existing_dates(): void
    {
        $out         = $this->closed();
        $alreadyBack = $this->closed(['cable_returned' => true, 'cable_returned_at' => '2026-10-01 00:00:00']);
        $active      = $this->client(['closed_at' => null, 'cable_owner' => 'company']);

        $this->postJson(route('clients.closed.bulk'), [
            'action' => 'cable_returned',
            'ids'    => [$out->id, $alreadyBack->id, $active->id],
            'date'   => '2026-11-05',
            'note'   => 'Collected by Rafiq',
        ])->assertOk()->assertJson(['success' => true, 'updated' => 1, 'skipped' => 2]);

        $out = $out->fresh();
        $this->assertTrue((bool) $out->cable_returned);
        $this->assertSame('2026-11-05', $out->cable_returned_at->format('Y-m-d'));
        $this->assertSame('Collected by Rafiq', $out->cable_return_reason);
        $this->assertFalse((bool) $out->onu_returned, 'only the cable was asked for');

        $this->assertSame('2026-10-01', $alreadyBack->fresh()->cable_returned_at->format('Y-m-d'), 'an existing return date is kept');
        $this->assertFalse((bool) $active->fresh()->cable_returned, 'a client that is not on the closed list is never touched');
    }

    public function test_bulk_onu_returned_and_bulk_restore(): void
    {
        $a = $this->closed();
        $b = $this->closed();

        $this->postJson(route('clients.closed.bulk'), ['action' => 'onu_returned', 'ids' => [$a->id, $b->id]])
            ->assertOk()->assertJson(['updated' => 2, 'skipped' => 0]);
        $this->assertTrue((bool) $a->fresh()->onu_returned);
        $this->assertNotNull($a->fresh()->onu_returned_at, 'without a date the return is stamped now');

        $this->postJson(route('clients.closed.bulk'), ['action' => 'restore', 'ids' => [$a->id]])
            ->assertOk()->assertJson(['updated' => 1]);
        $this->assertNull($a->fresh()->closed_at);
        $this->assertNotNull($b->fresh()->closed_at);
        $this->assertSame(1, $this->list()->json('stats.total'));
    }

    public function test_bulk_action_validates_its_input(): void
    {
        $a = $this->closed();

        $this->postJson(route('clients.closed.bulk'), ['action' => 'delete_everything', 'ids' => [$a->id]])->assertStatus(422);
        $this->postJson(route('clients.closed.bulk'), ['action' => 'restore', 'ids' => []])->assertStatus(422);
        $this->postJson(route('clients.closed.bulk'), ['action' => 'restore'])->assertStatus(422);
        $this->postJson(route('clients.closed.bulk'), ['action' => 'restore', 'ids' => range(1, 201)])->assertStatus(422);
        $this->postJson(route('clients.closed.bulk'), ['action' => 'onu_returned', 'ids' => [$a->id], 'date' => 'not-a-date'])->assertStatus(422);

        $this->assertNotNull($a->fresh()->closed_at, 'nothing was changed by the refused requests');
    }

    // ── the page itself ──────────────────────────────────────────────────────

    public function test_the_copy_buttons_next_to_an_id_and_a_phone_number_have_a_click_handler(): void
    {
        $client = $this->closed();

        // the rows carry the buttons...
        $row = $this->row($this->list(), $client);
        $this->assertStringContainsString('class="cl-copy" data-copy="' . $client->username . '"', $row['client_cell']);
        $this->assertStringContainsString('class="cl-copy" data-copy="' . $client->contact . '"', $row['contact_cell']);

        // ...and the page ships the code that makes them work (once: a second handler would copy twice)
        $html = $this->get(route('clients.closed'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, "\$(document).on('click', '.cl-copy'"));
        $this->assertStringContainsString('window.copyToClipboard = function', $html);
    }

    public function test_the_page_shows_live_counters_and_filter_chips(): void
    {
        $this->closed();
        $this->closed(['cable_returned' => true]);

        $this->get(route('clients.closed'))
            ->assertOk()
            ->assertSee('Cable collected')
            ->assertSee('Overdue')
            ->assertSee('Money held')
            ->assertSee('data-filter-value="both_pending"', false)
            ->assertSee('data-stat="total"', false)
            ->assertSee('id="cl-bulk-cable"', false);
    }
}

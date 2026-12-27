<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Package;
use App\Models\User;
use App\Services\ClientWalletService;
use App\Services\DueBillException;
use App\Services\DueBillListQuery;
use App\Services\DueBillService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Bills list (/due-bills), the "Collect payment" dialog, monthly bill generation, and the
 * New / Edit bill forms. Local scratch database only (see LocalDatabaseTestCase).
 */
class DueBillManagementTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-09 12:00:00');
        DB::table('packages')->delete();

        $this->actingAs(User::forceCreate([
            'name' => 'Bill Staff', 'email' => 'bills' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function client(array $o = []): Client
    {
        self::$seq++;

        return Client::create($o + [
            'name' => 'Bill Client ' . self::$seq, 'contact' => '0171300' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code' => 'carnival', 'package' => 'Home 10', 'username' => 'bc' . self::$seq . uniqid(),
            'status' => 'Active', 'billing_type' => 'prepaid',
        ]);
    }

    private function bill(Client $c, int $month, float $amount, array $o = []): DueBill
    {
        return DueBill::create($o + [
            'client_id' => $c->id, 'month' => $month, 'year' => 2026,
            'bill_date' => sprintf('2026-%02d-01', $month), 'due_date' => sprintf('2026-%02d-15', $month), 'amount' => $amount,
        ]);
    }

    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
    }

    private function list(array $params = []): array
    {
        // yajra keeps its Request as a singleton: forget it so every call reads its own parameters
        $this->app->forgetInstance('datatables.request');

        return $this->getJson('/due-bills?' . http_build_query($params + ['draw' => 1, 'start' => 0, 'length' => 100]), $this->ajax())
            ->assertOk()->json();
    }

    // ── list, chips and cards ────────────────────────────────────────────────

    public function test_the_client_address_is_sent_to_the_list_the_report_and_the_bill_page(): void
    {
        $address = 'House 12, Road <7> & Lane 3, Mirpur';
        $bill = $this->bill($this->client(['address' => $address]), 10, 800);
        $bare = $this->bill($this->client(), 10, 800);

        $rows = collect($this->list(['status' => 'all'])['data'])->keyBy('id');
        $this->assertSame($address, $rows[$bill->id]['client_address']); // plain text, the page escapes it
        $this->assertNull($rows[$bare->id]['client_address']);

        $this->app->forgetInstance('datatables.request');
        $report = $this->getJson('/due-bills/report?' . http_build_query([
            'status' => 'all', 'from' => '2026-10', 'to' => '2026-10', 'draw' => 1, 'start' => 0, 'length' => 100,
        ]), $this->ajax())->assertOk()->json('data');
        $this->assertSame($address, collect($report)->firstWhere('id', $bill->id)['client_address']);

        $this->get('/due-bills/' . $bill->id)->assertOk()->assertSee('Address:')->assertSee($address);
        $this->get('/due-bills/' . $bare->id)->assertOk()->assertDontSee('Address:');

        // printed report: under the name, and placeholders are left out
        $this->bill($this->client(['address' => 'n/a']), 10, 800);
        $print = $this->get('/due-bills/report/print?from=2026-10&to=2026-10')->assertOk()->assertSee($address);
        $this->assertSame(1, substr_count($print->getContent(), '<div class="addr">'));
    }

    public function test_overdue_is_judged_by_the_due_date_and_cards_match_the_list(): void
    {
        $c = $this->client();
        $late = $this->bill($c, 10, 800);                                  // due 15 Oct: overdue
        $current = $this->bill($c, 11, 800);                               // due 15 Nov: not yet
        $part = $this->bill($this->client(), 9, 1000, ['paid_amount' => 400, 'status' => 'partially_paid']);
        $paid = $this->bill($this->client(), 10, 500, ['paid_amount' => 500, 'status' => 'paid']);
        // legacy "overdue" status, but its due date is still ahead: open, not overdue
        $legacy = $this->bill($this->client(), 11, 300, ['status' => 'overdue', 'due_date' => '2026-11-20']);

        $json = $this->list(['status' => 'overdue']);
        $ids = collect($json['data'])->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$late->id, $part->id])->sort()->values()->all(), $ids);

        $stats = $json['stats'];
        $this->assertSame(2, $stats['counts']['overdue']);
        $this->assertSame(4, $stats['counts']['open']);
        $this->assertSame(1, $stats['counts']['paid']);
        $this->assertSame(1, $stats['counts']['partial']);
        $this->assertSame(3, $stats['counts']['unpaid']);
        $this->assertEquals(800 + 600, $stats['overdue_due']);
        $this->assertEquals(800 + 800 + 600 + 300, $stats['open_due']);

        // default list = open bills only
        $this->assertCount(4, $this->list()['data']);
        $this->assertCount(5, $this->list(['status' => 'all'])['data']);
        $row = collect($this->list(['status' => 'all'])['data'])->firstWhere('id', $late->id);
        $this->assertSame(-25, $row['due_in_days']);
        $this->assertFalse(collect($this->list(['status' => 'all'])['data'])->firstWhere('id', $paid->id)['is_open']);
        $this->assertSame(11, collect($this->list(['status' => 'all'])['data'])->firstWhere('id', $legacy->id)['due_in_days']);
    }

    public function test_period_search_and_client_filters(): void
    {
        $rahim = $this->client(['name' => 'Rahim Uddin', 'contact' => '01711-562645']);
        $karim = $this->client(['name' => 'Karim <b>Bold</b> & Sons']);
        $this->bill($rahim, 10, 800);
        $this->bill($rahim, 11, 800);
        $this->bill($karim, 11, 500);

        $this->assertCount(2, $this->list(['status' => 'all', 'period' => '2026-11'])['data']);
        $this->assertCount(2, $this->list(['status' => 'all', 'search' => ['value' => 'rahim']])['data']);
        $this->assertCount(2, $this->list(['status' => 'all', 'search' => ['value' => '+880 1711 562645']])['data']);
        $this->assertCount(1, $this->list(['status' => 'all', 'search' => ['value' => 'rahim oct']])['data']);
        $this->assertCount(1, $this->list(['status' => 'all', 'client_id' => $karim->id])['data']);

        // names arrive as plain text: the page escapes them itself (no double escaping)
        $row = $this->list(['status' => 'all', 'client_id' => $karim->id])['data'][0];
        $this->assertSame('Karim <b>Bold</b> & Sons', $row['client_name']);
        // and no secrets travel with the row
        $this->assertArrayNotHasKey('password', $row);
    }

    public function test_collections_count_cash_only_and_today_separately(): void
    {
        $c = $this->client();
        $b = $this->bill($c, 11, 2000);
        DueBillPayment::create(['due_bill_id' => $b->id, 'client_id' => $c->id, 'payment_date' => '2026-11-09', 'amount' => 300, 'payment_method' => 'cash']);
        DueBillPayment::create(['due_bill_id' => $b->id, 'client_id' => $c->id, 'payment_date' => '2026-11-02', 'amount' => 200, 'payment_method' => 'bkash']);
        DueBillPayment::create(['due_bill_id' => $b->id, 'client_id' => $c->id, 'payment_date' => '2026-10-30', 'amount' => 100, 'payment_method' => 'cash']);

        $c = DueBillListQuery::collections();
        $this->assertEquals(300, $c['today']);
        $this->assertSame(1, $c['today_count']);
        $this->assertEquals(500, $c['month']);
    }

    // ── collect dialog ───────────────────────────────────────────────────────

    public function test_collect_part_then_full_payment(): void
    {
        $c = $this->client();
        $b = $this->bill($c, 11, 1000);

        $this->getJson("/due-bills/{$b->id}/collect", $this->ajax())->assertOk()
            ->assertJsonPath('bill.remaining', 1000)->assertJsonPath('client.name', $c->name);

        $this->postJson("/due-bills/{$b->id}/collect", [
            'amount' => 400, 'payment_method' => 'bkash', 'payment_date' => '2026-11-09', 'transaction_id' => 'TX1',
        ], $this->ajax())->assertOk()->assertJsonPath('bill.status', 'partially_paid')->assertJsonPath('bill.remaining', 600);

        $this->postJson("/due-bills/{$b->id}/collect", [
            'amount' => 600, 'payment_method' => 'cash', 'payment_date' => '2026-11-09',
        ], $this->ajax())->assertOk()->assertJsonPath('bill.status', 'paid');

        $this->assertEquals(1000, $b->fresh()->paid_amount);
        $this->assertSame(2, DueBillPayment::where('due_bill_id', $b->id)->count());
        $this->assertSame('TX1', DueBillPayment::where('due_bill_id', $b->id)->where('payment_method', 'bkash')->value('transaction_id'));

        // nothing left: a further payment is refused
        $this->postJson("/due-bills/{$b->id}/collect", ['amount' => 10, 'payment_method' => 'cash', 'payment_date' => '2026-11-09'], $this->ajax())
            ->assertStatus(422);
    }

    public function test_overpayment_is_refused_unless_kept_as_advance_which_pays_older_bills(): void
    {
        $c = $this->client();
        $older = $this->bill($c, 10, 500);
        $b = $this->bill($c, 11, 1000);

        $refused = $this->postJson("/due-bills/{$b->id}/collect", ['amount' => 1300, 'payment_method' => 'cash', 'payment_date' => '2026-11-09'], $this->ajax())
            ->assertStatus(422);
        $this->assertStringContainsString('Keep the extra as advance', $refused->json('errors.amount.0'));
        $this->assertEquals(0, $b->fresh()->paid_amount);

        $res = $this->postJson("/due-bills/{$b->id}/collect", [
            'amount' => 1300, 'payment_method' => 'cash', 'payment_date' => '2026-11-09', 'keep_excess_as_advance' => 1,
        ], $this->ajax())->assertOk();

        $this->assertStringContainsString('paid other unpaid bills', $res->json('message'));
        $this->assertSame('paid', $b->fresh()->status);
        $this->assertEquals(1000, DueBillPayment::where('due_bill_id', $b->id)->where('payment_method', 'cash')->sum('amount'));
        // the extra 300 went into advance and straight on to October
        $this->assertEquals(300, $older->fresh()->paid_amount);
        $this->assertEquals(0, app(ClientWalletService::class)->balance($c->id, 'advance'));
    }

    public function test_collect_rejects_unknown_method_and_future_dates(): void
    {
        $b = $this->bill($this->client(), 11, 500);

        $this->postJson("/due-bills/{$b->id}/collect", ['amount' => 100, 'payment_method' => 'advance', 'payment_date' => '2026-11-09'], $this->ajax())
            ->assertStatus(422)->assertJsonValidationErrors('payment_method');
        $this->postJson("/due-bills/{$b->id}/collect", ['amount' => 100, 'payment_method' => 'cash', 'payment_date' => '2026-12-20'], $this->ajax())
            ->assertStatus(422)->assertJsonValidationErrors('payment_date');
        $this->assertSame(0, DueBillPayment::count());
    }

    // ── new bill ─────────────────────────────────────────────────────────────

    public function test_store_refuses_a_second_bill_for_the_same_month(): void
    {
        $c = $this->client();
        $data = ['client_id' => $c->id, 'month' => 11, 'year' => 2026, 'bill_date' => '2026-11-01', 'due_date' => '2026-11-08', 'amount' => 800, 'send_sms' => 0];

        $this->postJson('/due-bills', $data, $this->ajax())->assertOk()->assertJsonPath('success', true);
        $this->postJson('/due-bills', $data, $this->ajax())->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(1, DueBill::where('client_id', $c->id)->count());

        $this->expectException(DueBillException::class);
        app(DueBillService::class)->createBill($c, $data, ['send_sms' => false]);
    }

    public function test_store_form_redirects_to_another_bill_for_the_same_month(): void
    {
        $c = $this->client();
        $this->post('/due-bills', [
            'client_id' => $c->id, 'month' => 12, 'year' => 2026, 'bill_date' => '2026-11-09', 'due_date' => '2026-11-16',
            'amount' => 800, 'send_sms' => 0, 'after' => 'another',
        ])->assertRedirect('/due-bills/create?period=2026-12')->assertSessionHas('success');
    }

    // ── monthly generation ───────────────────────────────────────────────────

    public function test_generate_preview_and_run(): void
    {
        Package::create(['title' => 'Home 10', 'price' => 800, 'isp_code' => 'carnival']);
        $ready = $this->client();
        $billed = $this->client();
        $this->bill($billed, 11, 800);
        $noPrice = $this->client(['package' => 'Unknown pack']);
        $expired = $this->client(['status' => 'Expired']);
        $closed = $this->client(['closed_at' => now()->subDay()]);

        $preview = $this->getJson('/due-bills/generate/preview?period=2026-11', $this->ajax())->assertOk()->json();
        $states = collect($preview['rows'])->pluck('state', 'id');
        $this->assertSame('ready', $states[$ready->id]);
        $this->assertSame('billed', $states[$billed->id]);
        $this->assertSame('no_price', $states[$noPrice->id]);
        $this->assertFalse($states->has($expired->id));
        $this->assertFalse($states->has($closed->id));
        $this->assertSame(1, $preview['summary']['ready']);
        $this->assertEquals(800, $preview['summary']['ready_total']);

        $withExpired = $this->getJson('/due-bills/generate/preview?period=2026-11&include_expired=1', $this->ajax())->json();
        $this->assertTrue(collect($withExpired['rows'])->contains('id', $expired->id));

        $run = $this->postJson('/due-bills/generate', [
            'period' => '2026-11', 'bill_date' => '2026-11-09', 'due_date' => '2026-11-16', 'send_sms' => 0,
            'client_ids' => [$ready->id, $billed->id, $noPrice->id, $closed->id],
        ], $this->ajax())->assertOk()->json('results');
        $byClient = collect($run)->keyBy('client_id');

        $this->assertTrue($byClient[$ready->id]['ok']);
        $this->assertTrue($byClient[$billed->id]['skipped']);
        $this->assertFalse($byClient[$noPrice->id]['ok']);
        $this->assertFalse($byClient[$closed->id]['ok']);
        $this->assertEquals(800, DueBill::where('client_id', $ready->id)->where('month', 11)->value('amount'));
        $this->assertSame(0, DueBill::where('client_id', $closed->id)->count());
        $this->assertSame(1, DueBill::where('client_id', $billed->id)->count());
    }

    public function test_generated_bill_is_paid_from_advance(): void
    {
        Package::create(['title' => 'Home 10', 'price' => 800, 'isp_code' => 'carnival']);
        $c = $this->client();
        app(ClientWalletService::class)->receive($c, 'advance', 1000, ['payment_method' => 'cash']);

        $run = $this->postJson('/due-bills/generate', [
            'period' => '2026-11', 'bill_date' => '2026-11-09', 'due_date' => '2026-11-16', 'client_ids' => [$c->id],
        ], $this->ajax())->assertOk()->json('results.0');

        $this->assertEquals(800, $run['advance_applied']);
        $this->assertSame('paid', DueBill::where('client_id', $c->id)->value('status'));
        $this->assertEquals(200, app(ClientWalletService::class)->balance($c->id, 'advance'));
    }

    // ── edit ─────────────────────────────────────────────────────────────────

    public function test_edit_keeps_status_in_line_with_money(): void
    {
        $c = $this->client();
        $b = $this->bill($c, 11, 1000);
        app(DueBillService::class)->collect($b, ['amount' => 600, 'payment_method' => 'cash', 'payment_date' => '2026-11-09'], ['send_sms' => false]);

        $this->put("/due-bills/{$b->id}", ['bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 500])
            ->assertSessionHasErrors('amount');
        $this->assertEquals(1000, $b->fresh()->amount);

        $this->put("/due-bills/{$b->id}", ['bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 600])
            ->assertRedirect("/due-bills/{$b->id}");
        $this->assertSame('paid', $b->fresh()->status);

        // an old bill marked paid by hand keeps its status when only the note changes
        $legacy = $this->bill($this->client(), 10, 700, ['status' => 'paid']);
        $this->put("/due-bills/{$legacy->id}", ['bill_date' => '2026-10-01', 'due_date' => '2026-10-15', 'amount' => 700, 'notes' => 'checked'])
            ->assertRedirect();
        $this->assertSame('paid', $legacy->fresh()->status);
    }

    // ── report ───────────────────────────────────────────────────────────────

    private function reportData(array $params = []): array
    {
        $this->app->forgetInstance('datatables.request');

        return $this->getJson('/due-bills/report?' . http_build_query($params + ['draw' => 1, 'start' => 0, 'length' => 100, 'with_summary' => 1]), $this->ajax())
            ->assertOk()->json();
    }

    public function test_report_summary_months_aging_and_debtors(): void
    {
        $a = $this->client(['name' => 'Aging Client']);
        $b = $this->client(['name' => 'Small Debtor']);
        $this->bill($a, 7, 1000);                                                   // due 15 Jul: 117 days late
        $this->bill($a, 9, 1000, ['paid_amount' => 400, 'status' => 'partially_paid']); // due 15 Sep: 55 days late
        $this->bill($a, 11, 1000);                                                  // due 15 Nov: not yet
        $this->bill($b, 10, 500);                                                   // due 15 Oct: 25 days late
        $this->bill($b, 11, 500, ['paid_amount' => 500, 'status' => 'paid']);

        $j = $this->reportData();
        $this->assertSame(5, $j['totals']['bills']);
        $this->assertSame(2, $j['totals']['clients']);
        $this->assertEquals(4000, $j['totals']['billed']);
        $this->assertEquals(900, $j['totals']['collected']);
        $this->assertEquals(3100, $j['totals']['due']);

        $months = collect($j['monthly'])->keyBy('period');
        $this->assertSame(['2026-11', '2026-10', '2026-09', '2026-07'], collect($j['monthly'])->pluck('period')->all());
        $this->assertEquals(1500, $months['2026-11']['billed']);
        $this->assertEquals(1000, $months['2026-11']['due']);
        $this->assertSame(33, $months['2026-11']['rate']);

        $aging = collect($j['aging'])->keyBy('key');
        $this->assertEquals(1000, $aging['current']['amount']);
        $this->assertEquals(500, $aging['1_30']['amount']);
        $this->assertEquals(600, $aging['31_60']['amount']);
        $this->assertEquals(0, $aging['61_90']['amount']);
        $this->assertEquals(1000, $aging['90_plus']['amount']);

        $this->assertSame($a->id, $j['debtors'][0]['client_id']);
        $this->assertEquals(2600, $j['debtors'][0]['due']);
        $this->assertSame(117, $j['debtors'][0]['days_late']);

        // range + aging filters narrow the rows and the totals together
        $sep = $this->reportData(['from' => '2026-08', 'to' => '2026-10']);
        $this->assertSame(2, $sep['totals']['bills']);
        $this->assertCount(2, $sep['data']);
        $late = $this->reportData(['age' => '31_60']);
        $this->assertCount(1, $late['data']);
        $this->assertSame('2026-09', sprintf('%04d-%02d', $late['data'][0]['year'], $late['data'][0]['month']));

        // paging asks without the summary: no breakdowns are recomputed
        $this->app->forgetInstance('datatables.request');
        $page = $this->getJson('/due-bills/report?draw=2&start=0&length=2', $this->ajax())->assertOk()->json();
        $this->assertArrayNotHasKey('monthly', $page);
        $this->assertCount(2, $page['data']);
    }

    public function test_report_export_has_every_bill_not_just_one_page(): void
    {
        $c = $this->client(['name' => 'রহিম উদ্দিন']);
        foreach ([5, 6, 7, 8, 9, 10, 11] as $m) {
            $this->bill($c, $m, 700);
        }

        $res = $this->get('/due-bills/report/export?status=open');
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(8, $lines);                       // header + 7 bills
        $this->assertStringContainsString('রহিম উদ্দিন', $csv);
        $this->assertStringContainsString('Overdue', $csv);

        $this->get('/due-bills/report/print?from=2026-10&to=2026-11')->assertOk()
            ->assertSee('Oct 2026 – Nov 2026')->assertSee('রহিম উদ্দিন');
    }

    // ── who received the money ───────────────────────────────────────────────

    public function test_reports_show_who_received_each_payment(): void
    {
        $rahim = User::forceCreate(['name' => 'Rahim Collector', 'email' => 'r' . uniqid() . '@example.test', 'password' => 'x']);
        $karim = User::forceCreate(['name' => 'Karim Desk', 'email' => 'k' . uniqid() . '@example.test', 'password' => 'x']);
        $c = $this->client(['name' => 'Paying Client']);
        $shared = $this->bill($c, 10, 1000);
        $old = $this->bill($this->client(), 9, 500);
        $unpaid = $this->bill($this->client(), 11, 700);
        $pay = ['payment_method' => 'cash', 'payment_date' => '2026-11-09'];

        // the signed-in user is the receiver; a receiver sent by the browser is ignored
        $this->actingAs($rahim)->postJson("/due-bills/{$shared->id}/collect", $pay + ['amount' => 600, 'received_by' => $karim->id])->assertOk();
        $this->assertSame($rahim->id, (int) DueBillPayment::where('due_bill_id', $shared->id)->value('received_by'));
        $this->actingAs($karim)->postJson("/due-bills/{$shared->id}/collect", $pay + ['amount' => 400])->assertOk();
        // a payment from before names were saved
        DueBillPayment::create(['due_bill_id' => $old->id, 'client_id' => $old->client_id, 'payment_date' => '2026-09-20', 'amount' => 500, 'payment_method' => 'cash']);
        $old->fresh()->syncPaymentStatus();

        $rows = collect($this->reportData()['data'])->keyBy('id');
        $this->assertEqualsCanonicalizing(['Rahim Collector', 'Karim Desk'], explode(', ', $rows[$shared->id]['received_by_names']));
        $this->assertNull($rows[$old->id]['received_by_names']);
        $this->assertNull($rows[$unpaid->id]['received_by_names']);

        $csv = $this->get('/due-bills/report/export')->streamedContent();
        $this->assertStringContainsString('Received by', $csv);
        $this->assertStringContainsString('Rahim Collector', $csv);
        $this->get('/due-bills/report/print')->assertOk()->assertSee('Rahim Collector');

        // payments report: totals per person, and filtering to one person or to the unrecorded ones
        $page = $this->get('/due-bill-payments/report')->assertOk()->assertSee('Rahim Collector')->assertSee('Not recorded');
        $this->assertEquals([600, 400, 500], $page->viewData('byReceiver')->pluck('total')->map(fn ($t) => (float) $t)->all());
        $this->assertEquals(1500, $page->viewData('totalAmount'));
        $mine = $this->get('/due-bill-payments/report?received_by=' . $rahim->id)->assertOk();
        $this->assertEquals(600, $mine->viewData('totalAmount'));
        $this->assertSame(1, $mine->viewData('payments')->total());
        $this->assertEquals(500, $this->get('/due-bill-payments/report?received_by=none')->viewData('totalAmount'));
        // the date range applies to the per-person totals too
        $this->assertCount(2, $this->get('/due-bill-payments/report?from_date=2026-11-01&to_date=2026-11-30')->viewData('byReceiver'));

        // payments list and one payment's page
        $this->app->forgetInstance('datatables.request');
        $list = $this->getJson('/due-bill-payments?draw=1&start=0&length=10', $this->ajax())->assertOk()->json('data');
        $this->assertContains('Rahim Collector', array_column($list, 'received_by_name'));
        $this->get('/due-bill-payments/' . DueBillPayment::where('received_by', $rahim->id)->value('id'))->assertOk()->assertSee('Rahim Collector');
    }

    public function test_a_managers_payment_date_is_kept_but_the_money_counts_on_the_entry_day(): void
    {
        // today is 2026-11-09
        $admin = auth()->user();
        $manager = User::forceCreate(['name' => 'Mina Manager', 'email' => 'm' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'manager', 'is_active' => true]);
        $pay = ['payment_method' => 'cash', 'amount' => 500, 'send_sms' => 0];
        $mine = $this->bill($this->client(), 10, 500);
        $adminBill = $this->bill($this->client(), 10, 500);
        $report = function (string $from, string $to) {
            return (float) $this->get("/due-bill-payments/report?from_date={$from}&to_date={$to}")->assertOk()->viewData('totalAmount');
        };

        // manager writes 20 October (another counted_on sent by the browser is ignored)
        $this->actingAs($manager)->postJson("/due-bills/{$mine->id}/collect", $pay + ['payment_date' => '2026-10-20', 'counted_on' => '2026-10-20'])->assertOk();
        $p = DueBillPayment::where('due_bill_id', $mine->id)->firstOrFail();
        $this->assertSame(['2026-10-20', '2026-11-09'], [$p->payment_date->toDateString(), $p->counted_on->toDateString()]);
        $this->assertEquals(500, $report('2026-11-09', '2026-11-09'));
        $this->assertEquals(0, $report('2026-10-01', '2026-10-31'));
        $this->get('/due-bill-payments/report')->assertSee('20 Oct 2026')->assertSee('Counted on 09 Nov 2026');
        $this->get('/due-bills')->assertOk()->assertSee("counted in today's collection", false);

        // an admin's date is also the day it counts
        $this->actingAs($admin)->postJson("/due-bills/{$adminBill->id}/collect", $pay + ['payment_date' => '2026-10-20'])->assertOk();
        $this->assertEquals(500, $report('2026-10-01', '2026-10-31'));
        $this->get('/due-bills')->assertOk()->assertDontSee("counted in today's collection", false);

        // the other figures agree: bills page tiles, cash book, monthly numbers
        $this->assertSame(['today' => 500.0, 'today_count' => 1, 'month' => 500.0], \App\Services\DueBillListQuery::collections());
        $cash = $this->get('/due-bill-payments')->assertOk();
        $this->assertEquals([500, 500], [$cash->viewData('todayCollections'), $cash->viewData('monthCollections')]);

        // list filter
        $this->app->forgetInstance('datatables.request');
        $rows = $this->getJson('/due-bill-payments?draw=1&start=0&length=10&from_date=2026-11-09&to_date=2026-11-09'
            . '&columns[0][data]=payment_date_formatted&columns[0][name]=payment_date&columns[0][orderable]=true&order[0][column]=0&order[0][dir]=desc', $this->ajax())->assertOk()->json('data');
        $this->assertSame([$p->id], array_column($rows, 'id'));
        $this->assertSame('Nov 09, 2026', $rows[0]['counted_elsewhere']);

        // the manager edits dates: neither payment moves to another day
        $edit = ['amount' => 500, 'payment_method' => 'cash'];
        $q = DueBillPayment::where('due_bill_id', $adminBill->id)->firstOrFail();
        $this->actingAs($manager);
        $this->put("/due-bill-payments/{$p->id}", $edit + ['payment_date' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->put("/due-bill-payments/{$q->id}", $edit + ['payment_date' => '2026-11-09'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-09-01', '2026-11-09'], [$p->fresh()->payment_date->toDateString(), $p->fresh()->counted_on->toDateString()]);
        $this->assertSame(['2026-11-09', '2026-10-20'], [$q->fresh()->payment_date->toDateString(), $q->fresh()->counted_on->toDateString()]);
        $this->get("/due-bill-payments/{$p->id}/edit")->assertOk()->assertSee('value="2026-09-01"', false);

        // an admin changing the date does move it
        $this->actingAs($admin)->put("/due-bill-payments/{$p->id}", $edit + ['payment_date' => '2026-09-02'])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-02', $p->fresh()->counted_on->toDateString());
        $this->assertNull($p->fresh()->counted_elsewhere);
    }

    public function test_extra_money_a_manager_backdates_is_advance_received_today(): void
    {
        $bill = $this->bill($this->client(), 10, 500);
        $this->actingAs(User::forceCreate(['name' => 'Mina', 'email' => 'm' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'manager', 'is_active' => true]))
            ->postJson("/due-bills/{$bill->id}/collect", [
                'amount' => 700, 'payment_method' => 'cash', 'payment_date' => '2026-10-20', 'keep_excess_as_advance' => 1, 'send_sms' => 0,
            ])->assertOk();

        $tx = DB::table('client_wallet_transactions')->where('client_id', $bill->client_id)->first();
        $this->assertStringStartsWith('2026-11-09', $tx->txn_date);
        $this->assertStringContainsString('dated 20 Oct 2026', $tx->note);
    }

    public function test_a_bill_paid_from_advance_says_so_and_counts_for_nobody(): void
    {
        $c = $this->client();
        $first = $this->bill($c, 9, 500);
        $second = $this->bill($c, 10, 300);

        // 200 extra is kept as advance and pays part of the other bill
        $this->postJson("/due-bills/{$first->id}/collect", [
            'amount' => 700, 'payment_method' => 'cash', 'payment_date' => '2026-11-09', 'keep_excess_as_advance' => 1,
        ])->assertOk();

        $rows = collect($this->reportData()['data'])->keyBy('id');
        $this->assertSame('Bill Staff', $rows[$first->id]['received_by_names']);
        $this->assertSame('From advance', $rows[$second->id]['received_by_names']);

        $page = $this->get('/due-bill-payments/report')->assertOk()->assertSee('From advance');
        $this->assertCount(1, $page->viewData('byReceiver'));
        $this->assertEquals(500, $page->viewData('byReceiver')[0]->total);
    }

    public function test_pages_render(): void
    {
        $c = $this->client();
        $b = $this->bill($c, 11, 1000);

        $this->get('/due-bills')->assertOk()->assertSee('db-chips', false);
        $this->get('/due-bills?client_id=' . $c->id)->assertOk()->assertSee($c->name);
        $this->get('/due-bills/create?client_id=' . $c->id . '&period=2026-12')->assertOk()->assertSee('value="2026-12"', false);
        $this->get('/due-bills/generate')->assertOk()->assertSee('Monthly bills');
        $this->get("/due-bills/{$b->id}")->assertOk()->assertSee('Collect payment');
        $this->get("/due-bills/{$b->id}/edit")->assertOk()->assertDontSee('name="status"', false);
    }

    // ── clients list "Pay" button ───────────────────────────────────────────

    public function test_client_pay_button_targets_the_oldest_open_bill(): void
    {
        $c = $this->client();
        $this->bill($c, 7, 500, ['paid_amount' => 500, 'status' => 'paid']);
        $old = $this->bill($c, 8, 500, ['paid_amount' => 200, 'status' => 'partially_paid']);
        $this->bill($c, 10, 500);

        $this->getJson("/clients/{$c->id}/collect-bill", $this->ajax())->assertOk()
            ->assertJson(['bill_id' => $old->id, 'open_count' => 2, 'total_due' => 800]);

        $none = $this->client();
        $this->getJson("/clients/{$none->id}/collect-bill", $this->ajax())->assertOk()
            ->assertJson(['bill_id' => null, 'open_count' => 0, 'total_due' => 0]);

        $this->getJson('/clients/999999999/collect-bill', $this->ajax())->assertNotFound();
    }

    // ── clients list Quick bill dialog ──────────────────────────────────────

    public function test_quick_bill_summary_lists_billed_months_and_open_bills(): void
    {
        // today is 2026-11-09
        $c = $this->client();
        $this->bill($c, 10, 500, ['paid_amount' => 500, 'status' => 'paid']);
        $this->bill($c, 11, 500);
        $this->bill($c, 5, 500); // outside the window, still an open bill

        $json = $this->getJson("/clients/{$c->id}/due-summary", $this->ajax())->assertOk()->json();

        $this->assertSame(['2026-10', '2026-11'], collect($json['billed_periods'])->sort()->values()->all());
        $this->assertCount(2, $json['previous_bills']);

        // the dialog's month/year post creates the bill; a billed month is refused
        $this->postJson('/due-bills', [
            'client_id' => $c->id, 'month' => 12, 'year' => 2026, 'bill_date' => '2026-11-09', 'due_date' => '2026-12-09', 'amount' => 500, 'send_sms' => 0,
        ], $this->ajax())->assertOk()->assertJson(['success' => true]);
        $this->postJson('/due-bills', [
            'client_id' => $c->id, 'month' => 11, 'year' => 2026, 'bill_date' => '2026-11-09', 'due_date' => '2026-12-09', 'amount' => 500, 'send_sms' => 0,
        ], $this->ajax())->assertStatus(422);
    }
}

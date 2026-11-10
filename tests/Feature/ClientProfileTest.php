<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\User;
use App\Services\ClientProfileService;
use App\Services\DueBillService;
use Carbon\Carbon;
use Tests\LocalDatabaseTestCase;

/**
 * The client profile (/clients/{id}) as the one place for a client's bills, payments and actions,
 * and its refresh endpoint (GET clients/{id}/billing). Runs on the local scratch database only.
 */
class ClientProfileTest extends LocalDatabaseTestCase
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

    private function client(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Profile Client ' . self::$seq,
            'contact'      => '0171800' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'pc' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
            'expiration'   => now()->addDays(10),
        ]);
    }

    private function bill(Client $client, int $month, int $year, float $amount = 500, ?string $dueDate = null): DueBill
    {
        $billDate = Carbon::create($year, $month, 1);

        return app(DueBillService::class)->createBill($client, [
            'month' => $month, 'year' => $year, 'amount' => $amount,
            'bill_date' => $billDate->toDateString(),
            'due_date'  => $dueDate ?: $billDate->copy()->addDays(7)->toDateString(),
        ], ['send_sms' => false])['bill'];
    }

    private function pay(DueBill $bill, float $amount, string $method = 'cash', string $date = null): void
    {
        app(DueBillService::class)->collect($bill, [
            'amount' => $amount, 'payment_method' => $method,
            'payment_date' => $date ?: now()->toDateString(),
        ], ['send_sms' => false]);
    }

    public function test_billing_summary_adds_up_and_points_collect_at_the_oldest_open_bill()
    {
        $client = $this->client();
        $old    = $this->bill($client, 8, 2026, 500);
        $mid    = $this->bill($client, 9, 2026, 500);
        $new    = $this->bill($client, 10, 2026, 500);
        $this->pay($old, 500, 'bkash', '2026-08-03');
        $this->pay($mid, 200, 'cash', '2026-09-10');

        $billing = app(ClientProfileService::class)->billing($client);

        $this->assertEquals(800, $billing['total_due']);          // 300 left on September + 500 on October
        $this->assertSame(2, $billing['open_count']);
        $this->assertSame($mid->id, $billing['collect_bill_id']); // oldest unpaid first
        $this->assertEquals(700, $billing['total_paid']);
        $this->assertSame(2, $billing['payments_total_count']);
        $this->assertSame('cash', $billing['last_payment']->payment_method);
        $this->assertSame([$new->id, $mid->id, $old->id], $billing['bills']->pluck('id')->all());   // newest month first
    }

    public function test_a_bill_past_its_due_date_shows_as_overdue_whatever_its_status_column_says()
    {
        $client = $this->client();
        $late   = $this->bill($client, 9, 2026, 500, now()->subDays(3)->toDateString());
        $soon   = $this->bill($client, 10, 2026, 500, now()->addDays(3)->toDateString());
        $this->pay($soon, 100);

        $this->assertSame('unpaid', $late->fresh()->status);   // the column still says unpaid

        $billing = app(ClientProfileService::class)->billing($client);
        $byId = $billing['bills']->keyBy('id');

        $this->assertSame('overdue', $byId[$late->id]->display_status);
        $this->assertSame('partial', $byId[$soon->id]->display_status);
        $this->assertSame(1, $billing['overdue_count']);
    }

    public function test_activity_lists_bills_and_payments_newest_first()
    {
        $client = $this->client();
        $client->forceFill(['created_at' => '2026-01-01 10:00:00'])->save();
        $bill   = $this->bill($client, 10, 2026, 500);
        $this->pay($bill, 500, 'bkash', now()->toDateString());

        $profile  = app(ClientProfileService::class);
        $activity = $profile->activity($client, $profile->billing($client));
        $titles   = array_column($activity, 'title');

        $this->assertContains('Payment received: October 2026', $titles);
        $this->assertContains('Bill created: October 2026', $titles);
        $this->assertSame('Client added', end($titles));

        $dates = array_map(function ($e) { return $e['date']->getTimestamp(); }, $activity);
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
    }

    public function test_profile_page_shows_bills_payments_and_the_actions()
    {
        $client = $this->client(['name' => 'Rina <b>Akter</b>']);
        $bill   = $this->bill($client, 10, 2026, 650);
        $this->pay($bill, 150, 'cash', '2026-10-04');

        $response = $this->get(route('clients.show', $client->id))->assertOk();

        $response->assertSee('October 2026');
        $response->assertSee('Collect');
        $response->assertSee('New bill');
        $response->assertSee('data-collect="' . $bill->id . '"', false);
        $response->assertSee('id="cpNewBillModal"', false);
        $response->assertSee('id="dbCollectModal"', false);
        $response->assertSee('Rina &lt;b&gt;Akter&lt;/b&gt;', false);     // the name is escaped
        $response->assertDontSee('Rina <b>Akter</b>', false);
    }

    public function test_billing_endpoint_returns_fresh_panels_and_counts()
    {
        $client = $this->client();
        $sep    = $this->bill($client, 9, 2026, 400);
        $oct    = $this->bill($client, 10, 2026, 400);
        $this->pay($sep, 400);

        $json = $this->getJson(route('clients.billing', $client->id))->assertOk()->json();

        $this->assertEquals(400, $json['total_due']);
        $this->assertSame($oct->id, $json['collect_bill_id']);
        $this->assertSame(['bills' => 2, 'open' => 1, 'payments' => 1], $json['counts']);
        $this->assertSame(['2026-10', '2026-09'], $json['billed_periods']);
        foreach (['summary', 'bills', 'payments', 'activity'] as $panel) {
            $this->assertNotEmpty($json['html'][$panel], $panel);
        }
        $this->assertStringContainsString('October 2026', $json['html']['bills']);
        $this->assertStringContainsString('data-collect="' . $oct->id . '"', $json['html']['bills']);
    }

    public function test_billing_endpoint_with_no_bills_offers_nothing_to_collect()
    {
        $client = $this->client();

        $json = $this->getJson(route('clients.billing', $client->id))->assertOk()->json();

        $this->assertEquals(0, $json['total_due']);
        $this->assertNull($json['collect_bill_id']);
        $this->assertStringContainsString('No bills for this client yet', $json['html']['bills']);
    }

    public function test_guests_cannot_read_a_clients_billing()
    {
        $client = $this->client();
        auth()->logout();

        $this->getJson(route('clients.billing', $client->id))->assertStatus(401);
    }
}

<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\HotspotPayment;
use App\Models\User;
use App\Services\HotspotRenewalService;
use Carbon\Carbon;
use Tests\LocalDatabaseTestCase;

/**
 * Renewing a hotspot client saves the money taken: renew dialog endpoint, early renewal,
 * undo, client page and the collections report. Local scratch database only.
 */
class HotspotPaymentTest extends LocalDatabaseTestCase
{
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-23 15:30:00'));
        $this->user = User::forceCreate([
            'name' => 'Cashier Karim', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(array $attrs = []): HotspotClient
    {
        return HotspotClient::create(array_merge([
            'name' => 'TV ' . uniqid(), 'contact' => '01710000000', 'cable_owner' => 'Company',
            'status' => 'active', 'monthly_fee' => 600,
        ], $attrs));
    }

    public function test_renewing_an_expired_client_starts_today_and_saves_the_payment(): void
    {
        $client = $this->client(['expires_at' => Carbon::parse('2026-11-20 23:59:59')]);

        $this->post(route('hotspotClients.activate', $client->id), [
            'days' => 30, 'amount' => 600, 'payment_method' => 'bkash', 'transaction_id' => ' 9AB12CD ', 'note' => 'paid by son',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('2026-12-23 23:59:59', $client->expires_at->toDateTimeString());
        $this->assertSame('active', $client->status);
        $this->assertSame(30, $client->package_days);

        $p = HotspotPayment::firstOrFail();
        $this->assertSame('600.00', $p->amount);
        $this->assertSame('bkash', $p->payment_method);
        $this->assertSame('9AB12CD', $p->transaction_id);
        $this->assertSame('2026-11-20 23:59:59', $p->expires_before->toDateTimeString());
        $this->assertSame('2026-12-23 23:59:59', $p->expires_after->toDateTimeString());
        $this->assertSame($this->user->id, (int) $p->received_by);
        $this->assertSame('2026-11-23 15:30:00', $p->paid_at->toDateTimeString());

        $msg = session('flash_notification')->last()->message;
        $this->assertStringContainsString('until 23 Dec 2026', $msg);
        $this->assertStringContainsString('৳600 (bKash)', $msg);
    }

    public function test_renewing_early_adds_to_the_current_expiry(): void
    {
        $client = $this->client(['expires_at' => Carbon::parse('2026-11-28 23:59:59'), 'activated_at' => Carbon::parse('2026-10-29')]);

        $this->post(route('hotspotClients.activate', $client->id), ['days' => 15, 'amount' => 300, 'payment_method' => 'cash'])
            ->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('2026-12-13 23:59:59', $client->expires_at->toDateTimeString(), 'nothing already paid for is lost');
        $this->assertSame('2026-10-29', $client->activated_at->toDateString(), 'still the same running package');
    }

    public function test_amount_is_required_and_suggested_from_the_monthly_fee(): void
    {
        $client = $this->client(['expires_at' => null]);

        $this->post(route('hotspotClients.activate', $client->id), ['days' => 30, 'payment_method' => 'cash', 'renew_client_id' => $client->id])
            ->assertSessionHasErrors(['amount' => 'Write the amount received (0 for a free renewal).']);
        $this->assertSame(0, HotspotPayment::count());
        $this->assertNull($client->fresh()->expires_at);

        $this->post(route('hotspotClients.activate', $client->id), ['days' => 30, 'amount' => 100, 'payment_method' => 'card'])
            ->assertSessionHasErrors('payment_method');

        $service = app(HotspotRenewalService::class);
        $this->assertSame(600, $service->suggestedAmount($client, 30));
        $this->assertSame(140, $service->suggestedAmount($client, 7));
        $this->assertNull($service->suggestedAmount($this->client(['monthly_fee' => null]), 30));

        // a free renewal is allowed and recorded as 0
        $this->post(route('hotspotClients.activate', $client->id), ['days' => 1, 'amount' => 0, 'payment_method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', HotspotPayment::firstOrFail()->amount);
    }

    public function test_undo_puts_the_expiry_back_and_only_for_the_latest_renewal(): void
    {
        $client = $this->client(['expires_at' => Carbon::parse('2026-11-28 23:59:59')]);
        $service = app(HotspotRenewalService::class);
        $first = $service->renew($client, 30, 600, 'cash');
        $second = $service->renew($client, 7, 140, 'nagad');
        $this->assertSame('2027-01-04 23:59:59', $client->fresh()->expires_at->toDateTimeString());

        $this->delete(route('hotspotPayments.destroy', $first->id))->assertRedirect();
        $this->assertStringContainsString('Only the latest renewal', session('flash_notification')->last()->message);
        $this->assertNotNull($first->fresh());

        $this->delete(route('hotspotPayments.destroy', $second->id))->assertRedirect();
        $this->assertSame('2026-12-28 23:59:59', $client->fresh()->expires_at->toDateTimeString());
        $this->assertNull(HotspotPayment::find($second->id));
        $this->assertSame($this->user->id, (int) HotspotPayment::withTrashed()->find($second->id)->deleted_by);

        // expiry changed by hand after the renewal: no automatic undo
        $client->fresh()->update(['expires_at' => Carbon::parse('2027-02-01 23:59:59')]);
        $this->delete(route('hotspotPayments.destroy', $first->id));
        $this->assertStringContainsString('cannot be undone automatically', session('flash_notification')->last()->message);
        $this->assertNotNull($first->fresh());
    }

    public function test_client_page_and_collections_report(): void
    {
        $rahim = $this->client(['name' => 'Rahim TV', 'contact' => '01711111111', 'expires_at' => null]);
        $salma = $this->client(['name' => 'Salma CCTV', 'expires_at' => null]);
        $service = app(HotspotRenewalService::class);
        $service->renew($rahim, 30, 600, 'cash', null, null, $this->user->id);
        $service->renew($salma, 30, 800, 'bkash', 'TRX1', null, $this->user->id, Carbon::parse('2026-11-02 10:00'));
        $service->renew($salma, 30, 800, 'bkash', null, null, $this->user->id, Carbon::parse('2026-10-15 10:00'));   // last month

        $this->get(route('hotspotClients.show', $rahim->id))
            ->assertOk()
            ->assertSee('<b class="text-dark">৳600</b> paid', false)
            ->assertSee('Paid in total: ৳600')
            ->assertSee('Cashier Karim')
            ->assertSee('js-hs-renew', false)
            ->assertSee('data-fee="600"', false);

        $this->get(route('hotspotPayments.index'))
            ->assertOk()
            ->assertSee('৳1,400')                          // this month: 600 + 800
            ->assertSee('Rahim TV')
            ->assertSee('Salma CCTV')
            ->assertSee('TRX1');

        $this->get(route('hotspotPayments.index', ['method' => 'cash']))
            ->assertOk()->assertSee('Rahim TV')->assertDontSee('TRX1');

        $this->get(route('hotspotPayments.index', ['from' => '2026-10-01', 'to' => '2026-10-31']))
            ->assertOk()->assertSee('৳800')->assertDontSee('Rahim TV');

        $this->get(route('hotspotPayments.index', ['search' => '01711111111']))
            ->assertOk()->assertSee('Rahim TV')->assertDontSee('TRX1');

        $this->get(route('hotspotClients.index'))->assertOk()->assertSee('hsRenewModal', false)->assertSee('Collections');
    }

    public function test_monthly_fee_is_saved_from_the_client_form(): void
    {
        $this->post(route('hotspotClients.store'), [
            'name' => 'Fee Client', 'cable_owner' => 'Company', 'monthly_fee' => '450', 'internet_access' => 'auto',
        ])->assertSessionHasNoErrors();

        $this->assertSame('450.00', HotspotClient::where('name', 'Fee Client')->value('monthly_fee'));
    }
}

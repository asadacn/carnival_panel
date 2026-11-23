<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\HotspotExtension;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\HotspotExtensionService;
use App\Services\HotspotRenewalService;
use App\Services\MikrotikSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * "Pay later" extensions (internet on for a few days without payment, counted in at the next renewal)
 * and fair usage (monthly data limit -> slower speed through the router queue). Local scratch DB only.
 */
class HotspotFairUsageAndExtensionTest extends LocalDatabaseTestCase
{
    private $sync;
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->orWhere('key', 'like', 'hotspot_%')->delete();   // rolled back
        IspSetting::clearCache();
        Carbon::setTestNow(Carbon::parse('2026-11-23 10:00:00'));
        $this->sync = app(MikrotikSyncService::class);
        $this->user = User::forceCreate(['name' => 'Desk Rina', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(array $attrs = [], array $macs = []): HotspotClient
    {
        $client = HotspotClient::create(array_merge([
            'name' => 'TV ' . uniqid(), 'contact' => '01710000000', 'cable_owner' => 'Company',
            'status' => 'active', 'internet_access' => 'auto', 'monthly_fee' => 600,
            'expires_at' => Carbon::parse('2026-11-20 23:59:59'),
        ], $attrs));
        if ($macs) {
            $client->syncDeviceMacs($macs);
        }

        return $client;
    }

    private function usage(HotspotClient $client, string $mac, string $date, float $gb): void
    {
        DB::table('hotspot_device_usage')->insert([
            'mac' => $mac, 'hotspot_client_id' => $client->id, 'date' => $date,
            'bytes_up' => 0, 'bytes_down' => (int) ($gb * 1073741824), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---------------- Pay later ----------------

    public function test_pay_later_keeps_an_expired_client_online(): void
    {
        $client = $this->client([], ['AA:00:00:00:00:01']);
        $this->assertSame(['AA:00:00:00:00:01'], $this->sync->blockedEntries());

        $this->post(route('hotspotClients.extend', $client->id), ['days' => 1, 'note' => 'bKash tomorrow'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringContainsString('stays online until 24 Nov 2026', session('flash_notification')->last()->message);

        $client->refresh();
        $this->assertSame('2026-11-23 10:00:00', $client->grace_from->toDateTimeString());
        $this->assertSame('2026-11-24 23:59:59', $client->grace_until->toDateTimeString());
        $this->assertTrue($client->internetAllowed());
        $this->assertSame([], $this->sync->blockedEntries(), 'router lets it through');

        $ext = HotspotExtension::firstOrFail();
        $this->assertSame([1, 'bKash tomorrow', $this->user->id], [$ext->days, $ext->note, (int) $ext->given_by]);

        // extension over: blocked again
        Carbon::setTestNow('2026-11-25 00:00:01');
        $this->assertFalse($client->fresh()->internetAllowed());
        $this->assertSame(['AA:00:00:00:00:01'], $this->sync->blockedEntries());
    }

    public function test_pay_later_rules(): void
    {
        $service = app(HotspotExtensionService::class);

        $running = $this->client(['expires_at' => Carbon::parse('2026-12-05 23:59:59')]);
        $this->post(route('hotspotClients.extend', $running->id), ['days' => 3]);
        $this->assertStringContainsString('still running until 05 Dec 2026', session('flash_notification')->last()->message);

        $off = $this->client(['internet_access' => 'block']);
        $this->post(route('hotspotClients.extend', $off->id), ['days' => 3]);
        $this->assertStringContainsString('Always off', session('flash_notification')->last()->message);

        $this->post(route('hotspotClients.extend', $off->id), ['days' => 9])->assertSessionHasErrors('days');
        $this->assertSame(0, HotspotExtension::count());

        // expiring tonight: the extension starts when the package ends
        $tonight = $this->client(['expires_at' => Carbon::parse('2026-11-23 23:59:59')]);
        $ext = $service->extend($tonight, 3);
        $this->assertSame('2026-11-26 23:59:59', $ext->ends_at->toDateTimeString());

        // a second one while the first runs pushes the end further
        $client = $this->client();
        $service->extend($client, 1);
        Carbon::setTestNow('2026-11-24 09:00:00');
        $service->extend($client, 3);
        $client->refresh();
        $this->assertSame('2026-11-23 10:00:00', $client->grace_from->toDateTimeString(), 'start of the first one kept');
        $this->assertSame('2026-11-27 23:59:59', $client->grace_until->toDateTimeString());
        $this->assertSame(2, $service->recentCount($client));
    }

    public function test_renewal_counts_the_extension_days_used(): void
    {
        $renewals = app(HotspotRenewalService::class);

        // pays while the extension runs: the package starts when the extension started
        $a = $this->client();
        app(HotspotExtensionService::class)->extend($a, 3);   // from 23 Nov 10:00
        Carbon::setTestNow('2026-11-25 15:00:00');
        $this->post(route('hotspotClients.activate', $a->id), ['days' => 30, 'amount' => 600, 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('2026-12-23 23:59:59', $a->expires_at->toDateTimeString());
        $this->assertNull($a->grace_from);
        $this->assertNull($a->grace_until);
        $this->assertStringContainsString('The 2 extension day(s) already used are counted in.', session('flash_notification')->last()->message);

        // pays days after the extension ended: only the extension time is counted, not the blocked days
        Carbon::setTestNow('2026-11-23 10:00:00');
        $b = $this->client();
        app(HotspotExtensionService::class)->extend($b, 1);    // 23 Nov 10:00 -> 24 Nov 23:59:59
        Carbon::setTestNow('2026-11-28 12:00:00');
        $renewals->renew($b, 30, 600, 'cash');
        $this->assertSame('2026-12-26 23:59:59', $b->fresh()->expires_at->toDateTimeString());

        // no extension: from today as before
        $c = $this->client();
        $renewals->renew($c, 30, 600, 'cash');
        $this->assertSame('2026-12-28 23:59:59', $c->fresh()->expires_at->toDateTimeString());
    }

    // ---------------- Fair usage ----------------

    public function test_data_limit_slows_the_client_through_the_router_queue(): void
    {
        $capped = $this->client(['speed_mbps' => 10, 'data_cap_gb' => 50, 'expires_at' => now()->addDays(10)], ['AA:00:00:00:00:01']);
        $under = $this->client(['speed_mbps' => 10, 'data_cap_gb' => 50, 'expires_at' => now()->addDays(10)], ['AA:00:00:00:00:02']);
        $unlimitedCapped = $this->client(['data_cap_gb' => 100, 'expires_at' => now()->addDays(10)], ['AA:00:00:00:00:03']);
        $unlimitedUnder = $this->client(['data_cap_gb' => 100, 'expires_at' => now()->addDays(10)], ['AA:00:00:00:00:04']);

        $this->usage($capped, 'AA:00:00:00:00:01', '2026-11-02', 30);
        $this->usage($capped, 'AA:00:00:00:00:01', '2026-11-20', 21);           // 51 GB this month
        $this->usage($under, 'AA:00:00:00:00:02', '2026-10-30', 400);           // last month does not count
        $this->usage($under, 'AA:00:00:00:00:02', '2026-11-10', 49);
        $this->usage($unlimitedCapped, 'AA:00:00:00:00:03', '2026-11-15', 100);
        $this->usage($unlimitedUnder, 'AA:00:00:00:00:04', '2026-11-15', 5);

        $this->assertSame([
            "panel-s {$capped->id}|2|AA:00:00:00:00:01",            // slowed to the 2 Mbps default
            "panel-s {$under->id}|10|AA:00:00:00:00:02",
            "panel-s {$unlimitedCapped->id}|2|AA:00:00:00:00:03",   // unlimited until the limit, then 2 Mbps
        ], $this->sync->speedLines());

        // the speed after the limit is a setting; never faster than the package
        $this->post(route('mikrotik.settings'), ['enabled' => '1', 'grace_hours' => 0, 'interval' => 5, 'fup_mbps' => 15])->assertSessionHasNoErrors();
        $this->assertSame(15, $this->sync->fupMbps());
        $lines = $this->sync->speedLines();
        $this->assertContains("panel-s {$capped->id}|10|AA:00:00:00:00:01", $lines);
        $this->assertContains("panel-s {$unlimitedCapped->id}|15|AA:00:00:00:00:03", $lines);

        // a new month: full speed again
        $this->assertNotContains("panel-s {$unlimitedCapped->id}|15|AA:00:00:00:00:03", $this->sync->speedLines(Carbon::parse('2026-12-01 00:05')));
    }

    public function test_pages_show_limit_and_pay_later(): void
    {
        $client = $this->client(['name' => 'Capped Karim', 'speed_mbps' => 10, 'data_cap_gb' => 50], ['AA:00:00:00:00:01']);
        $this->usage($client, 'AA:00:00:00:00:01', '2026-11-20', 60);

        $this->get(route('hotspotClients.index'))->assertOk()
            ->assertSee('js-hs-extend', false)
            ->assertSee('hsExtendModal', false)
            ->assertSee('slowed to 2 Mbps');

        $this->get(route('hotspotClients.show', $client->id))->assertOk()
            ->assertSee('Monthly data limit')
            ->assertSee('limit used, slowed to 2 Mbps');

        app(HotspotExtensionService::class)->extend($client, 1, 'tomorrow');
        $this->get(route('hotspotClients.index'))->assertOk()->assertSee('Pay later till 24 Nov');
        $this->get(route('hotspotClients.show', $client->id))->assertOk()->assertSee('Pay later extensions')->assertSee('tomorrow');

        $this->get(route('mikrotik.index'))->assertOk()->assertSee('Speed after the data limit');

        $this->post(route('hotspotClients.store'), ['name' => 'Cap Form', 'cable_owner' => 'Company', 'data_cap_gb' => '100'])->assertSessionHasNoErrors();
        $this->assertSame(100, HotspotClient::where('name', 'Cap Form')->value('data_cap_gb'));
        $this->post(route('hotspotClients.store'), ['name' => 'No Cap', 'cable_owner' => 'Company', 'data_cap_gb' => ''])->assertSessionHasNoErrors();
        $this->assertNull(HotspotClient::where('name', 'No Cap')->value('data_cap_gb'));
    }
}

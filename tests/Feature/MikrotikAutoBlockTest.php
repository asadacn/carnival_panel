<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\MikrotikSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * MikroTik auto block for hotspot (smart TV / CCTV) clients: who is blocked, the router endpoints,
 * the setup page and the client form fields. Local scratch database only.
 */
class MikrotikAutoBlockTest extends LocalDatabaseTestCase
{
    private $sync;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back after the test
        IspSetting::clearCache();
        Carbon::setTestNow(Carbon::parse('2026-11-22 12:00:00'));

        $this->sync = app(MikrotikSyncService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function login(): void
    {
        $this->actingAs(User::forceCreate([
            'name' => 'Test Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]));
    }

    /** $attrs['macs'] = the client's devices. */
    private function client(array $attrs = []): HotspotClient
    {
        $macs = $attrs['macs'] ?? [];
        unset($attrs['macs']);

        $client = HotspotClient::create(array_merge([
            'name' => 'TV ' . uniqid(), 'contact' => '01710000000', 'cable_owner' => 'Company',
            'status' => 'active', 'internet_access' => 'auto',
            'expires_at' => Carbon::now()->addDays(10),
        ], $attrs));

        if ($macs) {
            $client->syncDeviceMacs($macs);
        }

        return $client;
    }

    public function test_internet_allowed_follows_expiry_status_and_mode(): void
    {
        $this->assertTrue($this->client()->internetAllowed());
        $this->assertFalse($this->client(['expires_at' => Carbon::now()->subMinute()])->internetAllowed());
        $this->assertTrue($this->client(['expires_at' => Carbon::now()->subHours(5)])->internetAllowed(6), 'inside grace time');
        $this->assertFalse($this->client(['expires_at' => Carbon::now()->subHours(7)])->internetAllowed(6), 'grace time over');
        $this->assertFalse($this->client(['expires_at' => null])->internetAllowed(), 'no package yet');
        $this->assertFalse($this->client(['status' => 'inactive'])->internetAllowed());
        $this->assertTrue($this->client(['internet_access' => 'allow', 'expires_at' => null, 'status' => 'inactive'])->internetAllowed());
        $this->assertFalse($this->client(['internet_access' => 'block'])->internetAllowed());

        $deleted = $this->client();
        $deleted->delete();
        $this->assertFalse(HotspotClient::withTrashed()->find($deleted->id)->internetAllowed());
    }

    public function test_mac_is_normalised_to_routeros_form(): void
    {
        $this->assertSame('AA:BB:CC:0D:0E:0F', HotspotClient::normalizeMac('aa-bb-cc-0d-0e-0f'));
        $this->assertSame('AA:BB:CC:0D:0E:0F', HotspotClient::normalizeMac(' aabb.cc0d.0e0f '));
        $this->assertSame('AA:BB:CC:0D:0E:0F', HotspotClient::normalizeMac('AABBCC0D0E0F'));
        $this->assertNull(HotspotClient::normalizeMac('  '));
        $this->assertSame('not a mac', HotspotClient::normalizeMac('not a mac'));
    }

    public function test_block_list_contains_every_device_of_expired_clients_only(): void
    {
        $this->client(['macs' => ['AA:00:00:00:00:01', 'AA:00:00:00:00:11']]);                                 // paid, 2 devices
        $this->client(['macs' => ['AA:00:00:00:00:02', 'aa-00-00-00-00-12'], 'expires_at' => Carbon::now()->subDay()]); // expired, 2 devices
        $this->client(['ip_address' => '10.10.0.50', 'expires_at' => Carbon::now()->subDay()]);               // expired, IP only
        $this->client(['expires_at' => Carbon::now()->subDay()]);                                             // expired, no device: cannot block
        $gone = $this->client(['macs' => ['AA:00:00:00:00:03']]);
        $gone->delete();                                                                                      // deleted: stays blocked
        // a deleted client's IP is now used by a paying client: allowed wins
        $old = $this->client(['ip_address' => '10.10.0.60']);
        $old->delete();
        $this->client(['ip_address' => '10.10.0.60']);

        $this->assertSame(
            ['10.10.0.50', 'AA:00:00:00:00:02', 'AA:00:00:00:00:03', 'AA:00:00:00:00:12'],
            $this->sync->blockedEntries()
        );

        $this->sync->saveSettings(false, 0, 5);
        $this->assertSame([], $this->sync->blockedEntries(), 'blocking switched off = nobody blocked');
    }

    public function test_router_sync_endpoint_needs_the_token_and_returns_the_list(): void
    {
        $token = $this->sync->token();
        $this->client(['macs' => ['AA:00:00:00:00:02'], 'expires_at' => Carbon::now()->subDay()]);

        $this->get('/api/mikrotik/' . str_repeat('x', 40) . '/sync')->assertNotFound();

        $res = $this->get('/api/mikrotik/' . $token . '/sync');
        $res->assertOk();
        $this->assertSame("#panel-block-list\nAA:00:00:00:00:02\n#end\n", $res->getContent());
        $this->assertNull(IspSetting::get(MikrotikSyncService::KEY_LAST_SYNC_AT), 'GET does not count as a router check-in');
    }

    public function test_router_post_records_its_dhcp_leases(): void
    {
        $token = $this->sync->token();
        $body = "#leases\naa:bb:cc:dd:ee:01|10.10.0.11|bound|Living-Room-TV\nAA:BB:CC:DD:EE:02|10.10.0.12|waiting|\ngarbage line\n";

        $this->call('POST', '/api/mikrotik/' . $token . '/sync', [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $body)
            ->assertOk()
            ->assertSee('#panel-block-list', false);

        $leases = $this->sync->leases();
        $this->assertCount(2, $leases);
        $this->assertSame(['mac' => 'AA:BB:CC:DD:EE:01', 'ip' => '10.10.0.11', 'status' => 'bound', 'host' => 'Living-Room-TV'], $leases[0]);
        $this->assertNotNull($this->sync->lastSyncAt());
        $this->assertTrue($this->sync->routerOnline());
    }

    public function test_install_script_escapes_the_router_script(): void
    {
        $token = $this->sync->token();
        $rsc = $this->get('/api/mikrotik/' . $token . '/install.rsc')->assertOk()->getContent();

        $this->assertStringContainsString('/system scheduler add name="panel-sync" interval=5m', $rsc);
        $this->assertTrue((bool) preg_match('/source="(.*)"\n/', $rsc, $m), 'source line present');
        $source = $m[1];

        // nothing in the source may end the string or expand a variable during /import
        $this->assertStringNotContainsString("\n", $source);
        $stripped = str_replace(['\\\\', '\\"', '\\$'], '', $source);
        $this->assertStringNotContainsString('$', $stripped);
        $this->assertStringNotContainsString('"', $stripped);
        $this->assertStringContainsString('/api/mikrotik/' . $token . '/sync', $source);

        // the escaped text turns back into the plain script
        $plain = strtr($source, ['\\\\' => '\\', '\\"' => '"', '\\$' => '$', '\\?' => '?', '\\n' => "\n", '\\t' => "\t"]);
        $this->assertSame($this->sync->routerScript(url('api/mikrotik/' . $token . '/sync')), $plain);
    }

    public function test_renew_takes_a_client_off_the_block_list(): void
    {
        $this->login();
        $client = $this->client(['macs' => ['AA:00:00:00:00:09'], 'expires_at' => Carbon::now()->subDay()]);
        $this->assertSame(['AA:00:00:00:00:09'], $this->sync->blockedEntries());

        $this->post(route('hotspotClients.activate', $client->id), ['days' => 30, 'amount' => 500, 'payment_method' => 'cash'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([], $this->sync->blockedEntries());
    }

    public function test_client_form_saves_several_devices_and_validates_them(): void
    {
        $this->login();

        $this->post(route('hotspotClients.store'), [
            'name' => 'Rahim TV', 'contact' => '01711111111', 'cable_owner' => 'Company', 'onu_mac' => 'x',
            'device_macs' => ['aa-bb-cc-dd-ee-ff', '', 'aabb.ccdd.ee01'], 'ip_address' => '', 'internet_access' => 'auto',
            'expires_at' => '2026-12-22',
        ])->assertRedirect(route('hotspotClients.index'))->assertSessionHasNoErrors();

        $client = HotspotClient::where('name', 'Rahim TV')->firstOrFail();
        $this->assertSame(['AA:BB:CC:DD:EE:FF', 'AA:BB:CC:DD:EE:01'], $client->deviceMacs());
        $this->assertNull($client->ip_address);
        $this->assertSame('auto', $client->internet_access);

        $this->post(route('hotspotClients.store'), [
            'name' => 'Bad MAC', 'cable_owner' => 'Company',
            'device_macs' => ['AA:BB', 'AA:BB:CC:DD:EE:02', 'aa:bb:cc:dd:ee:02'], 'ip_address' => '10.0.0.300',
        ])->assertSessionHasErrors(['device_macs.0', 'device_macs.1', 'ip_address']);

        // a device of another client is refused, with the owner's name
        $this->post(route('hotspotClients.store'), [
            'name' => 'Thief', 'cable_owner' => 'Company', 'device_macs' => ['AA:BB:CC:DD:EE:FF'],
        ])->assertSessionHasErrors([
            'device_macs.0' => 'AA:BB:CC:DD:EE:FF already belongs to Rahim TV. Remove it there first (or use Link on the MikroTik page to move it).',
        ]);
        $this->assertSame(0, HotspotClient::where('name', 'Thief')->count());

        // editing: keep one device, drop the other (its own devices are not "taken")
        $this->put(route('hotspotClients.update', $client->id), [
            'name' => 'Rahim TV', 'cable_owner' => 'Company', 'device_macs' => ['AA:BB:CC:DD:EE:01', ''],
            'expires_at' => '2026-12-22', 'internet_access' => 'auto',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['AA:BB:CC:DD:EE:01'], $client->fresh()->deviceMacs());
    }

    public function test_quick_expiry_dialog_keeps_devices_and_internet_mode(): void
    {
        $this->login();
        $client = $this->client(['macs' => ['AA:00:00:00:00:07'], 'internet_access' => 'allow']);

        // the dialog posts expiry + status only (no name / cable owner / devices)
        $this->put(route('hotspotClients.update', $client->id), ['expires_at' => '2027-01-15', 'status' => 'active'])
            ->assertRedirect(route('hotspotClients.index'))
            ->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('2027-01-15', $client->expires_at->format('Y-m-d'));
        $this->assertSame('allow', $client->internet_access);
        $this->assertSame(['AA:00:00:00:00:07'], $client->deviceMacs(), 'devices untouched');
    }

    public function test_setup_page_links_and_unlinks_devices(): void
    {
        $this->login();
        $this->sync->recordCheckIn("AA:BB:CC:DD:EE:01|10.10.0.11|bound|Living-TV\n", '103.1.1.1', 0);
        $client = $this->client(['name' => 'Karim CCTV', 'expires_at' => Carbon::now()->subDay()]);
        $other = $this->client(['name' => 'Old owner', 'macs' => ['AA:BB:CC:DD:EE:01', 'AA:BB:CC:DD:EE:09']]);

        $this->get(route('mikrotik.index'))
            ->assertOk()
            ->assertSee('/tool fetch url=', false)
            ->assertSee('/api/mikrotik/' . $this->sync->token() . '/install.rsc', false)
            ->assertSee('Living-TV')
            ->assertSee('Karim CCTV');

        $this->post(route('mikrotik.link'), ['mac' => 'aa:bb:cc:dd:ee:01', 'client_id' => $client->id])
            ->assertRedirect(route('mikrotik.index'));

        $this->assertSame(['AA:BB:CC:DD:EE:01'], $client->fresh()->deviceMacs());
        $this->assertSame(['AA:BB:CC:DD:EE:09'], $other->fresh()->deviceMacs(), 'linking moved the device, the old owner keeps the rest');
        $this->assertSame(['AA:BB:CC:DD:EE:01'], $this->sync->blockedEntries(), 'Karim is expired, so his new device is blocked');

        // a second device for the same client is added, not swapped
        $this->post(route('mikrotik.link'), ['mac' => 'AA:BB:CC:DD:EE:02', 'client_id' => $client->id])->assertRedirect();
        $this->assertSame(['AA:BB:CC:DD:EE:01', 'AA:BB:CC:DD:EE:02'], $client->fresh()->deviceMacs());

        $this->post(route('mikrotik.unlink'), ['mac' => 'AA:BB:CC:DD:EE:01'])->assertRedirect();
        $this->assertSame(['AA:BB:CC:DD:EE:02'], $client->fresh()->deviceMacs());
        $this->assertSame(['AA:BB:CC:DD:EE:02'], $this->sync->blockedEntries());
    }

    public function test_force_deleting_a_client_frees_its_devices(): void
    {
        $client = $this->client(['macs' => ['AA:00:00:00:00:21']]);
        $client->forceDelete();

        $this->assertSame(0, DB::table('hotspot_client_devices')->where('mac', 'AA:00:00:00:00:21')->count());
    }

    public function test_panel_on_an_office_pc_uses_the_saved_router_address(): void
    {
        $this->login();
        $token = $this->sync->token();

        $this->assertTrue($this->sync->isLocalOnlyUrl('http://carnival_panel.test'));
        $this->assertTrue($this->sync->isLocalOnlyUrl('http://localhost:8000'));
        $this->assertFalse($this->sync->isLocalOnlyUrl('http://192.168.10.25:8099'));
        $this->assertFalse($this->sync->isLocalOnlyUrl('https://panel.example.com'));

        $this->post(route('mikrotik.settings'), ['enabled' => '1', 'grace_hours' => 0, 'interval' => 5, 'panel_url' => 'http://192.168.10.25:8099/path'])
            ->assertSessionHasErrors('panel_url');

        $this->post(route('mikrotik.settings'), ['enabled' => '1', 'grace_hours' => 0, 'interval' => 5, 'panel_url' => 'http://192.168.10.25:8099/'])
            ->assertSessionHasNoErrors();
        $this->assertSame('http://192.168.10.25:8099', $this->sync->panelUrl());

        $page = $this->get(route('mikrotik.index'))->assertOk();
        $page->assertSee(':do { /ip dhcp-server lease make-static [find where address=192.168.10.25 dynamic=yes] } on-error={}; /tool fetch url="http://192.168.10.25:8099/api/mikrotik/' . $token . '/install.rsc"');
        $page->assertDontSee('cannot open', false);

        $rsc = $this->get('/api/mikrotik/' . $token . '/install.rsc')->getContent();
        $this->assertStringContainsString(':local url \"http://192.168.10.25:8099/api/mikrotik/' . $token . '/sync\"', $rsc);

        // a public address needs no DHCP pin
        $this->assertStringStartsWith('/tool fetch', $this->sync->installCommand('https://panel.example.com/api/mikrotik/x/install.rsc'));
    }

    public function test_settings_and_new_token(): void
    {
        $this->login();
        $oldToken = $this->sync->token();

        $this->post(route('mikrotik.settings'), ['enabled' => '0', 'grace_hours' => 24, 'interval' => 3])->assertRedirect();
        $this->assertFalse($this->sync->enabled());
        $this->assertSame(24, $this->sync->graceHours());
        $this->assertSame(3, $this->sync->intervalMinutes());

        $this->post(route('mikrotik.token'))->assertRedirect();
        $this->assertNotSame($oldToken, $this->sync->token());
        $this->get('/api/mikrotik/' . $oldToken . '/sync')->assertNotFound();
    }
}

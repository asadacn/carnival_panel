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
 * "Block new devices": a router device that belongs to no client gets no internet until it is linked
 * or allowed. The panel PC is never blocked. Local scratch database only.
 */
class MikrotikUnknownDeviceTest extends LocalDatabaseTestCase
{
    private $sync;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back after the test
        IspSetting::clearCache();
        Carbon::setTestNow(Carbon::parse('2026-11-23 12:00:00'));

        $this->sync = app(MikrotikSyncService::class);
        $this->sync->savePanelUrl('http://10.10.0.50:8099');
        $this->actingAs(User::forceCreate(['name' => 'Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name, array $macs, $expires = '+10 days'): HotspotClient
    {
        $client = HotspotClient::create(['name' => $name, 'cable_owner' => 'Company', 'status' => 'active',
            'internet_access' => 'auto', 'expires_at' => Carbon::parse($expires)]);
        $client->syncDeviceMacs($macs);

        return $client;
    }

    /** One router check-in through the real endpoint; returns the block lines of the answer. */
    private function checkIn(string $leases): array
    {
        $answer = $this->call('POST', '/api/mikrotik/' . $this->sync->token() . '/sync', [], [], [], ['CONTENT_TYPE' => 'text/plain'],
            "#v3\n#leases\n" . $leases . "#usage\n")->assertOk()->getContent();
        $lines = explode("\n", trim($answer));
        $block = [];
        foreach (array_slice($lines, 1) as $line) {
            if ($line === '' || $line[0] === '#') {
                break;
            }
            $block[] = $line;
        }

        return $block;
    }

    public function test_off_by_default_new_devices_go_free(): void
    {
        $this->client('Rahim TV', ['AA:00:00:00:00:01']);

        $this->assertSame([], $this->checkIn("AA:00:00:00:00:01|10.10.0.11|bound|Rahim-TV\nBB:00:00:00:00:99|10.10.0.99|bound|Stranger\n"));
        $this->assertFalse($this->sync->blockUnknown());
        $this->assertSame(['BB:00:00:00:00:99'], array_keys($this->sync->unknownDevices()));
    }

    public function test_new_device_is_blocked_in_the_same_sync_until_linked_or_allowed(): void
    {
        $rahim = $this->client('Rahim TV', ['AA:00:00:00:00:01']);
        $this->checkIn("AA:00:00:00:00:01|10.10.0.11|bound|Rahim-TV\n");

        $this->post(route('mikrotik.blockUnknown'), ['on' => 1, 'allow_current' => 1])->assertRedirect(route('mikrotik.index'));
        $this->assertTrue($this->sync->blockUnknown());
        $this->assertSame([], $this->sync->allowedDevices(), 'nothing unknown was on the router');

        // a stranger plugs in: blocked in the answer to the very check-in that reported it
        $this->assertSame(['BB:00:00:00:00:99'], $this->checkIn("AA:00:00:00:00:01|10.10.0.11|bound|Rahim-TV\nBB:00:00:00:00:99|10.10.0.99|bound|Stranger\n"));
        $this->assertSame('1', IspSetting::get(MikrotikSyncService::KEY_LAST_BLOCKED));

        // its lease runs out (it is blocked): it stays blocked, and is still listed to link
        Carbon::setTestNow('2026-11-23 13:00:00');
        $this->assertSame(['BB:00:00:00:00:99'], $this->checkIn("AA:00:00:00:00:01|10.10.0.11|bound|Rahim-TV\n"));
        $this->get(route('mikrotik.index'))->assertOk()->assertSee('BB:00:00:00:00:99')->assertSee('New · blocked')
            ->assertSee('1 new device waiting');

        // linked to a client with a running package: internet on
        $this->post(route('mikrotik.link'), ['mac' => 'BB:00:00:00:00:99', 'client_id' => $rahim->id])->assertRedirect();
        $this->assertSame([], $this->sync->blockedEntries());

        // unlinked again: belongs to nobody, blocked again
        $this->post(route('mikrotik.unlink'), ['mac' => 'BB:00:00:00:00:99'])->assertRedirect();
        $this->assertStringContainsString('gets NO internet', session('flash_notification')->last()->message);
        $this->assertSame(['BB:00:00:00:00:99'], $this->sync->blockedEntries());

        // allowed without a client
        $this->post(route('mikrotik.allow'), ['mac' => 'bb-00-00-00-00-99', 'name' => 'Manager phone'])->assertRedirect();
        $this->assertSame([], $this->sync->blockedEntries());
        $this->assertSame('Manager phone', $this->sync->allowedDevices()['BB:00:00:00:00:99']['name']);
        $this->get(route('mikrotik.index'))->assertSee('Manager phone')->assertSee('Always allowed without a client');

        $this->post(route('mikrotik.disallow'), ['mac' => 'BB:00:00:00:00:99'])->assertRedirect();
        $this->assertSame(['BB:00:00:00:00:99'], $this->sync->blockedEntries());

        // switched off: free again
        $this->post(route('mikrotik.blockUnknown'), ['on' => 0])->assertRedirect();
        $this->assertSame([], $this->sync->blockedEntries());
    }

    public function test_turning_on_can_keep_the_devices_there_now(): void
    {
        $this->checkIn("CC:00:00:00:00:01|10.10.0.21|bound|Office-PC\nCC:00:00:00:00:02|10.10.0.22|bound|\nCC:00:00:00:00:03|10.10.0.23|waiting|\n");

        $this->post(route('mikrotik.blockUnknown'), ['on' => 1, 'allow_current' => 1])->assertRedirect();
        $this->assertSame(['CC:00:00:00:00:01', 'CC:00:00:00:00:02'], array_keys($this->sync->allowedDevices()), 'a waiting static lease is not a device');
        $this->assertSame('Office-PC', $this->sync->allowedDevices()['CC:00:00:00:00:01']['name']);
        $this->assertSame([], $this->sync->blockedEntries());

        // without keeping them: all blocked
        $this->post(route('mikrotik.blockUnknown'), ['on' => 0]);
        $this->post(route('mikrotik.disallow'), ['mac' => 'CC:00:00:00:00:01']);
        $this->post(route('mikrotik.disallow'), ['mac' => 'CC:00:00:00:00:02']);
        $this->post(route('mikrotik.blockUnknown'), ['on' => 1, 'allow_current' => 0]);
        $this->assertSame(['CC:00:00:00:00:01', 'CC:00:00:00:00:02'], $this->sync->blockedEntries());
    }

    public function test_panel_pc_and_ip_clients_are_never_unknown(): void
    {
        $this->sync->setBlockUnknown(true);
        HotspotClient::create(['name' => 'IP client', 'cable_owner' => 'Company', 'status' => 'active', 'internet_access' => 'auto',
            'expires_at' => now()->addDays(3), 'ip_address' => '10.10.0.40']);

        $blocked = $this->checkIn("DD:00:00:00:00:50|10.10.0.50|bound|PANEL-PC\nDD:00:00:00:00:40|10.10.0.40|bound|cam\nDD:00:00:00:00:41|10.10.0.41|bound|x\n");

        $this->assertSame(['DD:00:00:00:00:41'], $blocked, 'not the panel PC (10.10.0.50), not the IP-linked client');
        $this->get(route('mikrotik.index'))->assertSee('This PC (runs the panel)');
    }

    public function test_forgotten_after_30_days_away_and_master_switch_wins(): void
    {
        $this->sync->setBlockUnknown(true);
        $this->checkIn("EE:00:00:00:00:01|10.10.0.61|bound|\n");
        $this->assertSame(['EE:00:00:00:00:01'], $this->sync->blockedEntries());

        $this->sync->saveSettings(false, 0, 5);
        $this->assertSame([], $this->sync->blockedEntries(), 'blocking off = nobody blocked');
        $this->sync->saveSettings(true, 0, 5);

        Carbon::setTestNow('2026-12-24 12:00:00');
        $this->checkIn('');
        $this->assertSame([], $this->sync->blockedEntries(), 'gone for over 30 days: forgotten');
    }

    public function test_cannot_allow_a_client_device(): void
    {
        $this->client('Rahim TV', ['AA:00:00:00:00:01']);
        $this->post(route('mikrotik.allow'), ['mac' => 'AA:00:00:00:00:01'])->assertRedirect();
        $this->assertSame([], $this->sync->allowedDevices());
    }
}

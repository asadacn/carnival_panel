<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\MikrotikSyncService;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Speed packages (5 / 10 / 20 Mbps / unlimited) for hotspot clients: the form, what the panel
 * sends to the v3 router script, and the script's simple-queue part. Local scratch database only.
 */
class HotspotSpeedPackageTest extends LocalDatabaseTestCase
{
    private $sync;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back after the test
        IspSetting::clearCache();
        $this->sync = app(MikrotikSyncService::class);
        $this->actingAs(User::forceCreate([
            'name' => 'Test Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]));
    }

    private function client(array $macs, array $attrs = []): HotspotClient
    {
        $client = HotspotClient::create(array_merge([
            'name' => 'TV ' . uniqid(), 'contact' => '01710000000', 'cable_owner' => 'Company',
            'status' => 'active', 'expires_at' => now()->addDays(10),
        ], $attrs));
        $client->syncDeviceMacs($macs);

        return $client;
    }

    public function test_form_saves_the_speed_package(): void
    {
        $this->post(route('hotspotClients.store'), [
            'name' => 'Speedy', 'cable_owner' => 'Company', 'speed_mbps' => '10', 'internet_access' => 'auto',
        ])->assertSessionHasNoErrors();
        $client = HotspotClient::where('name', 'Speedy')->firstOrFail();
        $this->assertSame(10, $client->speed_mbps);
        $this->assertSame('10 Mbps', $client->speedLabel());

        // "Unlimited" is the empty choice
        $this->put(route('hotspotClients.update', $client->id), [
            'name' => 'Speedy', 'cable_owner' => 'Company', 'speed_mbps' => '', 'internet_access' => 'auto',
        ])->assertSessionHasNoErrors();
        $this->assertNull($client->fresh()->speed_mbps);
        $this->assertSame('Unlimited', $client->fresh()->speedLabel());

        $this->post(route('hotspotClients.store'), ['name' => 'Bad', 'cable_owner' => 'Company', 'speed_mbps' => 'fast'])
            ->assertSessionHasErrors('speed_mbps');

        $this->get(route('hotspotClients.edit', $client->id))->assertOk()
            ->assertSee('id="hsSpeed10"', false)
            ->assertSee('id="hsSpeedunl"', false);
    }

    public function test_v3_router_gets_one_line_per_device_of_limited_clients(): void
    {
        $token = $this->sync->token();
        $a = $this->client(['AA:00:00:00:00:01', 'AA:00:00:00:00:02'], ['speed_mbps' => 10]);
        $b = $this->client(['AA:00:00:00:00:03'], ['speed_mbps' => 5]);
        $this->client(['AA:00:00:00:00:04']);                                   // unlimited: no queue
        $gone = $this->client(['AA:00:00:00:00:05'], ['speed_mbps' => 20]);
        $gone->delete();                                                        // deleted: no queue
        $this->client([], ['speed_mbps' => 20]);                                // no device: nothing to limit

        $this->assertSame([
            "panel-s {$a->id}|10|AA:00:00:00:00:01",
            "panel-s {$a->id}|10|AA:00:00:00:00:02",
            "panel-s {$b->id}|5|AA:00:00:00:00:03",
        ], $this->sync->speedLines());

        $v3 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v3\n#leases\n#usage\n")->getContent();
        $this->assertStringContainsString("#speed\npanel-s {$a->id}|10|AA:00:00:00:00:01\npanel-s {$a->id}|10|AA:00:00:00:00:02\npanel-s {$b->id}|5|AA:00:00:00:00:03\n#end\n", $v3);

        // a v2 script would treat the speed lines as meters: it must not get them
        $v2 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v2\n#leases\n")->getContent();
        $this->assertStringNotContainsString('#speed', $v2);
        $this->assertStringNotContainsString('panel-s', $v2);
    }

    public function test_router_script_v3_keeps_one_queue_per_client(): void
    {
        $script = $this->sync->routerScript('http://192.168.10.25:8099/api/mikrotik/x/sync');

        $this->assertStringContainsString(':if ($line = "#speed") do={ :set mode "speed"; :set speedSent true }', $script);
        $this->assertStringContainsString('/queue simple find where name~"^panel-s "', $script);
        $this->assertStringContainsString('/queue simple add name=$n target=$t max-limit=$lim comment="panel speed package" place-before=[:pick $first 0]', $script);
        $this->assertStringContainsString('/queue simple set $q target=$t max-limit=$lim', $script);
        $this->assertStringContainsString(':local lim ($mbps . "M/" . $mbps . "M")', $script);
        $this->assertStringNotContainsString('?', $script);

        // still escapes cleanly for /import
        $source = $this->sync->routerOsString($script);
        $stripped = str_replace(['\\\\', '\\"', '\\$'], '', $source);
        $this->assertStringNotContainsString('"', $stripped);
        $this->assertStringNotContainsString('$', $stripped);
    }

    public function test_pages_show_the_speed(): void
    {
        $client = $this->client(['AA:00:00:00:00:01'], ['name' => 'Fast Rahim', 'speed_mbps' => 20, 'monthly_fee' => 900]);
        $this->sync->recordCheckIn("AA:00:00:00:00:01|10.20.0.11|bound|TV\n", '192.168.10.1', 0);

        $this->get(route('hotspotClients.index'))->assertOk()->assertSee('20 Mbps');
        $this->get(route('hotspotClients.show', $client->id))->assertOk()->assertSee('20 Mbps')->assertSee("৳900 / month");
        $this->get(route('mikrotik.index'))->assertOk()->assertSee('20 Mbps');
    }
}

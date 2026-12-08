<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\MikrotikSyncService;
use App\Services\MikrotikUsageService;
use App\Services\RouterOsApi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Data usage per hotspot device: router v2 check-in (#usage / #meter), daily history,
 * live speed over the RouterOS API, and the pages. Local scratch database only.
 */
class MikrotikUsageTest extends LocalDatabaseTestCase
{
    private $sync;
    private $usage;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back after the test
        IspSetting::clearCache();
        Cache::forget(MikrotikUsageService::LIVE_CACHE_KEY);
        Carbon::setTestNow(Carbon::parse('2026-11-22 12:00:00'));

        $this->sync = app(MikrotikSyncService::class);
        $this->usage = app(MikrotikUsageService::class);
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

    private function client(array $macs, array $attrs = []): HotspotClient
    {
        $client = HotspotClient::create(array_merge([
            'name' => 'TV ' . uniqid(), 'contact' => '01710000000', 'cable_owner' => 'Company',
            'status' => 'active', 'internet_access' => 'auto', 'expires_at' => Carbon::now()->addDays(10),
        ], $attrs));
        $client->syncDeviceMacs($macs);

        return $client;
    }

    private function usageRow(string $mac, string $date)
    {
        return DB::table('hotspot_device_usage')->where('mac', $mac)->where('date', $date)->first();
    }

    public function test_only_the_v2_script_gets_the_meter_list(): void
    {
        $token = $this->sync->token();
        $this->client(['AA:00:00:00:00:01']);
        $gone = $this->client(['AA:00:00:00:00:02']);
        $gone->delete();   // deleted clients are not metered

        // v1 script (no "#v2" line): blocks every line it reads, so no #meter part
        $v1 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#leases\n")->getContent();
        $this->assertSame("#panel-block-list\nAA:00:00:00:00:02\n#end\n", $v1);

        $this->assertSame('1', IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION));
        $this->login();
        $this->get(route('mikrotik.index'))->assertSee('The router still runs an old script');

        // v2 script: gets #meter, but not the v3 #speed part
        $v2 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v2\n#leases\n#usage\n")->getContent();
        $this->assertSame("#panel-block-list\nAA:00:00:00:00:02\n#meter\nAA:00:00:00:00:01\n#end\n", $v2);
        $this->assertSame('2', IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION));
        $this->get(route('mikrotik.index'))->assertSee('The router still runs an old script');

        $v3 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v3\n#leases\n#usage\n")->getContent();
        $this->assertSame("#panel-block-list\nAA:00:00:00:00:02\n#meter\nAA:00:00:00:00:01\n#speed\n#end\n", $v3);
        $this->assertSame('3', IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION));
        $this->get(route('mikrotik.index'))->assertSee('The router still runs an old script');   // no #status yet

        $v4 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v4\n#leases\n#usage\n#status\n")->getContent();
        $this->assertSame($v3, $v4);
        $this->assertSame('4', IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION));
        $this->get(route('mikrotik.index'))->assertSee('The router still runs an old script');   // no #reset yet

        $v5 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v5\n#leases\n#usage\n#status\n")->getContent();
        $this->assertSame($v3, $v5);
        $this->get(route('mikrotik.index'))->assertDontSee('The router still runs an old script');
    }

    public function test_reset_connection_reaches_the_router_once(): void
    {
        $token = $this->sync->token();
        $tv = $this->client(['AA:00:00:00:00:01', 'AA:00:00:00:00:02']);
        $other = $this->client(['AA:00:00:00:00:03']);
        $this->login();

        // old script: refused with a clear message, nothing queued
        IspSetting::set(MikrotikSyncService::KEY_SCRIPT_VERSION, '4');
        $this->post(route('hotspotClients.resetConnection', $tv->id))->assertRedirect();
        $this->assertNull($this->sync->resetState($tv));
        $this->get(route('hotspotClients.show', $tv->id))->assertOk()->assertSee('The router runs an old script');

        IspSetting::set(MikrotikSyncService::KEY_SCRIPT_VERSION, '5');
        $this->post(route('hotspotClients.resetConnection', $tv->id))->assertRedirect();
        $this->assertNull($this->sync->resetState($tv)['sent_at']);
        $this->get(route('hotspotClients.show', $tv->id))->assertOk()->assertSee('Waiting for the router');

        // a v4 router never gets #reset (it would read the lines as speed packages)
        $v4 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v4\n#leases\n#usage\n")->getContent();
        $this->assertStringNotContainsString('#reset', $v4);
        $this->assertNull($this->sync->resetState($tv)['sent_at']);

        // v5: both devices of this client, not the other client; then marked done
        $v5 = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v5\n#leases\n#usage\n")->getContent();
        $this->assertStringContainsString("#reset\nAA:00:00:00:00:01\nAA:00:00:00:00:02\n#end\n", $v5);
        $this->assertStringNotContainsString('AA:00:00:00:00:03', substr($v5, strpos($v5, '#reset')));
        $this->assertNotNull($this->sync->resetState($tv)['sent_at']);
        $this->assertNull($this->sync->resetState($other));

        $again = $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], "#v5\n#leases\n#usage\n")->getContent();
        $this->assertStringNotContainsString('#reset', $again);
        $this->get(route('hotspotClients.show', $tv->id))->assertOk()->assertSee('Last reset done');

        // the router script handles the #reset part
        $script = $this->sync->routerScript('http://panel/sync');
        $this->assertStringContainsString(':if ($line = "#reset") do={ :set mode "reset" }', $script);
        $this->assertStringContainsString('/ip firewall connection remove [find where dst-address~("^" . $ip . ":")]', $script);

        // a client with no device cannot be reset
        $none = HotspotClient::create(['name' => 'No device', 'contact' => '01710000009', 'cable_owner' => 'Company', 'status' => 'active']);
        $this->post(route('hotspotClients.resetConnection', $none->id));
        $this->assertNull($this->sync->resetState($none));
    }

    public function test_router_sends_its_status_and_the_hosted_dashboard_shows_it(): void
    {
        $token = $this->sync->token();
        $tv = $this->client(['AA:00:00:00:00:01']);
        $status = "#status\nversion|6.49.17 (stable)\nuptime|2w3d04:23:18\ncpu-load|7\ncpu-count|4\n"
            . "free-memory|268435456\ntotal-memory|1073741824\nfree-hdd-space|50\ntotal-hdd-space|100\nboard|RB4011iGS+\n"
            . "firmware|6.45.8\nfirmware-upgrade|6.49.17\ntemperature|39\nvoltage|123\ndhcp-bound|15\n"
            . "uplink|pppoe-out1|true|false|1d02:03:04|10.20.30.40|3942864|807632\n";
        $post = fn ($usage) => $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [],
            "#v4\n#leases\nAA:00:00:00:00:01|192.168.10.50|bound|tv\n#usage\n{$usage}{$status}")->assertOk();

        $post("panel-q AA:00:00:00:00:01 down|1000\npanel-q AA:00:00:00:00:01 up|100\n");
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $post("panel-q AA:00:00:00:00:01 down|1201000\npanel-q AA:00:00:00:00:01 up|120100\n");

        // status lines are not leases, and usage still counts
        $this->assertCount(1, $this->sync->leases());
        $this->assertSame(1200000, (int) $this->usageRow('AA:00:00:00:00:01', '2026-11-22')->bytes_down);

        $pushed = $this->sync->pushedStatus();
        $r = $pushed['router'];
        $this->assertSame('RB4011iGS+', $r['board']);
        $this->assertSame('2w3d4h23m18s', $r['uptime']);
        $this->assertSame(7, $r['cpu_load']);
        $this->assertEquals(75, $r['memory_used']);
        $this->assertSame('12.3', $r['voltage']);
        $this->assertSame('6.49.17', $r['firmware_newer']);
        $this->assertSame(15, $r['dhcp_bound']);
        $this->assertSame(['name' => 'pppoe-out1', 'running' => true, 'disabled' => false, 'status' => 'connected',
            'uptime' => '1d2h3m4s', 'address' => '10.20.30.40', 'rx_bps' => 3942864, 'tx_bps' => 807632], $r['uplinks'][0]);
        $this->assertCount(2, $pushed['history']);
        // 1.2 MB down in 120 s = 80 kbps
        $this->assertSame(['down_bps' => 80000, 'up_bps' => 8000], $pushed['rates']['AA:00:00:00:00:01']);

        // hosted panel, no public router address: the dashboard uses what the router sent, without trying the API
        IspSetting::set(MikrotikUsageService::KEY_API_HOST, '192.168.10.1');
        IspSetting::set(MikrotikUsageService::KEY_API_USER, 'panel-read');
        $this->usage->hosted = true;
        $this->usage->connector = function () { $this->fail('The API must not be tried'); };
        $this->app->instance(MikrotikUsageService::class, $this->usage);

        $this->login();
        $res = $this->getJson(route('mikrotik.dashboard.data'))->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertSame('router', $res['source']);
        $this->assertSame('RB4011iGS+', $res['router']['board']);
        $this->assertSame('17 days 4 h 23 min', $res['router']['uptime_human']);
        $this->assertSame($tv->id, $res['top'][0]['client_id']);

        // nothing sent for a long time: a clear error instead of old numbers
        Carbon::setTestNow(Carbon::now()->addHours(2));
        $res = $this->getJson(route('mikrotik.dashboard.data'))->json();
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('has not sent anything', $res['error']);
    }

    public function test_check_in_turns_router_counters_into_daily_usage(): void
    {
        $token = $this->sync->token();
        $client = $this->client(['AA:00:00:00:00:01']);
        $post = function (int $up, int $down) use ($token) {
            $body = "#v2\n#leases\nAA:00:00:00:00:01|10.20.0.11|bound|TV\n#usage\n"
                . "panel-q AA:00:00:00:00:01 up|{$up}\npanel-q AA:00:00:00:00:01 down|{$down}\n"
                . "panel-q jump up|999\nnonsense\n";
            $this->call('POST', "/api/mikrotik/{$token}/sync", [], [], [], [], $body)->assertOk();
        };

        $post(1000, 50000);   // first reading: only remembered
        $this->assertNull($this->usageRow('AA:00:00:00:00:01', '2026-11-22'));
        $this->assertCount(1, $this->sync->leases(), 'leases still read before #usage');

        Carbon::setTestNow('2026-11-22 12:05:00');
        $post(3000, 150000);
        $row = $this->usageRow('AA:00:00:00:00:01', '2026-11-22');
        $this->assertSame([2000, 100000], [(int) $row->bytes_up, (int) $row->bytes_down]);
        $this->assertSame($client->id, (int) $row->hotspot_client_id);

        Carbon::setTestNow('2026-11-22 12:10:00');
        $post(4000, 160000);
        $row = $this->usageRow('AA:00:00:00:00:01', '2026-11-22');
        $this->assertSame([3000, 110000], [(int) $row->bytes_up, (int) $row->bytes_down]);

        // router rebooted: counters start again from zero -> everything counted is new use
        Carbon::setTestNow('2026-11-23 00:02:00');
        $post(500, 7000);
        $row = $this->usageRow('AA:00:00:00:00:01', '2026-11-23');
        $this->assertSame([500, 7000], [(int) $row->bytes_up, (int) $row->bytes_down]);

        $totals = $this->usage->totals(['AA:00:00:00:00:01'], Carbon::parse('2026-11-23 10:00'));
        $this->assertSame([500, 7000], $totals['AA:00:00:00:00:01']['today']);
        $this->assertSame([3500, 117000], $totals['AA:00:00:00:00:01']['month']);

        $daily = $this->usage->dailyForClient($client->id, 30, Carbon::parse('2026-11-23 10:00'));
        $this->assertCount(30, $daily);
        $this->assertSame(['date' => '2026-11-22', 'up' => 3000, 'down' => 110000], $daily[28]);
        $this->assertSame(['date' => '2026-11-23', 'up' => 500, 'down' => 7000], $daily[29]);
    }

    public function test_router_script_v2_sends_usage_and_keeps_meters(): void
    {
        $script = $this->sync->routerScript('http://192.168.10.25:8099/api/mikrotik/x/sync');

        $this->assertStringContainsString(':local body "#v5\n#leases\n"', $script);
        $this->assertStringContainsString('/ip firewall mangle find where chain="panel-q"', $script);
        $this->assertStringContainsString('action=jump jump-target=panel-q src-address-list=panel-q', $script);
        $this->assertStringContainsString('action=fasttrack-connection', $script);
        $this->assertStringContainsString(':if ($line = "#meter")', $script);
        $this->assertStringNotContainsString('?', $script, 'a "?" would need escaping on the terminal');
    }

    public function test_routeros_api_encoding_and_reply_parsing(): void
    {
        $this->assertSame("\x05", RouterOsApi::encodeLength(5));
        $this->assertSame("\x80\x80", RouterOsApi::encodeLength(0x80));
        $this->assertSame("\xBF\xFF", RouterOsApi::encodeLength(0x3FFF));
        $this->assertSame("\xC0\x40\x00", RouterOsApi::encodeLength(0x4000));
        $this->assertSame("\xE0\x20\x00\x00", RouterOsApi::encodeLength(0x200000));

        [$client, $router] = stream_socket_pair(STREAM_PF_INET, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $long = str_repeat('x', 200);   // a 2-byte length word
        fwrite($router,
            RouterOsApi::encodeSentence(['!done']) .                                                   // login
            RouterOsApi::encodeSentence(['!re', '=comment=panel-q AA:00:00:00:00:01 up', '=bytes=1500']) .
            RouterOsApi::encodeSentence(['!re', '=comment=panel-q AA:00:00:00:00:01 down', '=bytes=90000']) .
            RouterOsApi::encodeSentence(['!re', '=comment=' . $long, '=bytes=1']) .
            RouterOsApi::encodeSentence(['!done']) .
            RouterOsApi::encodeSentence(['!trap', '=message=no such command']) .
            RouterOsApi::encodeSentence(['!done'])
        );

        $api = new RouterOsApi($client);
        $api->login('panel-read', 'pw');
        $this->assertSame(
            ['AA:00:00:00:00:01' => ['up' => 1500, 'down' => 90000]],
            $this->usage->readCounters($api)
        );

        try {
            $api->command('/nope');
            $this->fail('a !trap must throw');
        } catch (\RuntimeException $e) {
            $this->assertSame('no such command', $e->getMessage());
        }

        // what the panel sent: login words, then the print with query + proplist
        stream_set_blocking($router, false);
        $sent = stream_get_contents($router);
        $this->assertStringStartsWith("\x06/login\x10=name=panel-read\x0C=password=pw\x00", $sent);
        $this->assertStringContainsString("\x19/ip/firewall/mangle/print\x0E?chain=panel-q\x18=.proplist=comment,bytes\x00", $sent);
        fclose($router);
    }

    public function test_live_rates_come_from_two_counter_readings(): void
    {
        $readings = [
            ['AA:00:00:00:00:01' => ['up' => 1000, 'down' => 1000000]],
            ['AA:00:00:00:00:01' => ['up' => 4000, 'down' => 4750000]],
        ];
        $this->usage->connector = function () use (&$readings) {
            return new class(array_shift($readings)) extends RouterOsApi {
                private $counters;
                public function __construct($counters) { $this->counters = $counters; }
                public function command(string $path, array $args = []): array
                {
                    $rows = [];
                    foreach ($this->counters as $mac => $c) {
                        $rows[] = ['comment' => "panel-q {$mac} up", 'bytes' => (string) $c['up']];
                        $rows[] = ['comment' => "panel-q {$mac} down", 'bytes' => (string) $c['down']];
                    }
                    return $rows;
                }
                public function close(): void {}
            };
        };

        $first = $this->usage->liveRates(100.0);
        $this->assertSame(['down_bps' => null, 'up_bps' => null], $first['AA:00:00:00:00:01']);

        $second = $this->usage->liveRates(103.0);   // 3 seconds later
        $this->assertSame(['down_bps' => 10000000, 'up_bps' => 8000], $second['AA:00:00:00:00:01']);
    }

    public function test_api_settings_keep_the_password_encrypted_and_report_a_failed_test(): void
    {
        $this->login();

        $this->post(route('mikrotik.api'), ['api_host' => '127.0.0.1', 'api_port' => 1, 'api_user' => 'panel-read', 'api_password' => 'pw-123'])
            ->assertRedirect(route('mikrotik.index'));

        $stored = IspSetting::get(MikrotikUsageService::KEY_API_PASSWORD);
        $this->assertNotSame('pw-123', $stored);
        $this->assertSame('pw-123', Crypt::decryptString($stored));
        $this->assertStringStartsWith('Saved, but the test failed', session('flash_notification')->last()->message);

        // empty password field keeps the saved one
        $this->post(route('mikrotik.api'), ['api_host' => '127.0.0.1', 'api_port' => 1, 'api_user' => 'panel-read', 'api_password' => '']);
        $this->assertSame('pw-123', Crypt::decryptString(IspSetting::get(MikrotikUsageService::KEY_API_PASSWORD)));

        $this->getJson(route('mikrotik.live'))->assertOk()->assertJson(['ok' => false]);
    }

    public function test_pages_show_usage(): void
    {
        $this->login();
        $client = $this->client(['AA:00:00:00:00:01'], ['name' => 'Usage Rahim']);
        $this->sync->recordCheckIn("AA:00:00:00:00:01|10.20.0.11|bound|Rahim-TV\n", '192.168.10.1', 0);
        DB::table('hotspot_device_usage')->insert([
            'mac' => 'AA:00:00:00:00:01', 'hotspot_client_id' => $client->id, 'date' => '2026-11-22',
            'bytes_up' => 100 * 1024 * 1024, 'bytes_down' => 2 * 1024 * 1024 * 1024, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('mikrotik.index'))
            ->assertOk()
            ->assertSee('2.1 GB')
            ->assertSee('Data usage &amp; live speed', false)
            ->assertSee('/user add name=panel-read group=read address=', false);

        $this->get(route('hotspotClients.show', $client->id))
            ->assertOk()
            ->assertSee('Data usage')
            ->assertSee('usDailyChart', false)
            ->assertSee('only on the office PC');

        $empty = $this->client([], ['name' => 'No Device']);
        $this->get(route('hotspotClients.show', $empty->id))->assertOk()->assertSee('No device is linked to this client yet');
    }
}

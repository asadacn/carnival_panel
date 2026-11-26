<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\MikrotikBackupService;
use App\Services\MikrotikUsageService;
use App\Services\RouterOsApi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Router dashboard (read over the API) and the daily config backups (SSH export saved on the PC).
 * The router is faked; backups go to a temp folder. Local scratch database only.
 */
class MikrotikDashboardBackupTest extends LocalDatabaseTestCase
{
    private $usage;
    private $backups;
    private $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back
        IspSetting::clearCache();
        Cache::forget(MikrotikUsageService::LIVE_CACHE_KEY);
        Carbon::setTestNow(Carbon::parse('2026-11-23 16:00:00'));

        $this->usage = new MikrotikUsageService();
        $this->app->instance(MikrotikUsageService::class, $this->usage);

        $this->tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mk-backup-test-' . uniqid();
        mkdir($this->tmp);
        $this->backups = new MikrotikBackupService($this->usage);
        $this->backups->baseDir = $this->tmp;
        file_put_contents($this->tmp . DIRECTORY_SEPARATOR . 'panel_backup_key', 'x');
        file_put_contents($this->tmp . DIRECTORY_SEPARATOR . 'panel_backup_key.pub', "ssh-rsa AAAATEST carnival-panel-backup\n");
        $this->app->instance(MikrotikBackupService::class, $this->backups);

        $this->actingAs(User::forceCreate(['name' => 'Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (glob($this->tmp . DIRECTORY_SEPARATOR . '{,backups' . DIRECTORY_SEPARATOR . '}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && unlink($f);
        }
        @rmdir($this->tmp . DIRECTORY_SEPARATOR . 'backups');
        @rmdir($this->tmp);
        parent::tearDown();
    }

    private function configureApi(): void
    {
        $this->usage->saveApiSettings('192.168.10.1', 8728, 'panel-read', 'pw');
    }

    /** A fake router answering the menus the dashboard reads. */
    private function fakeRouter(array $counters = [], string $policy = 'local,telnet,ssh,read,test,winbox,web,sniff,sensitive,api,!ftp,!reboot,!write,!policy,!password,!romon,!dude,!tikapp'): void
    {
        $this->usage->connector = function () use ($counters, $policy) {
            return new class($counters, $policy) extends RouterOsApi {
                private $counters;
                private $policy;
                public $asked = [];
                public function __construct($counters, $policy) { $this->counters = $counters; $this->policy = $policy; }
                public function command(string $path, array $args = []): array
                {
                    switch ($path) {
                        case '/user/print':
                            return [['name' => $args['?name'] ?? '', 'group' => 'read']];
                        case '/user/group/print':
                            return [['name' => 'read', 'policy' => $this->policy]];
                        case '/system/resource/print':
                            return [['uptime' => '2d2h37m44s', 'version' => '6.49.17 (stable)', 'cpu-load' => '7', 'free-memory' => '805306368',
                                     'total-memory' => '1073741824', 'free-hdd-space' => '429496729', 'total-hdd-space' => '536870912', 'board-name' => 'RB4011iGS+']];
                        case '/system/health/print':
                            return [['voltage' => '12.3', 'temperature' => '41']];
                        case '/system/routerboard/print':
                            return [['model' => 'RB4011iGS+', 'current-firmware' => '6.45.8', 'upgrade-firmware' => '6.49.17']];
                        case '/interface/pppoe-client/print':
                            if (($args['.proplist'] ?? '') !== 'name,running,disabled') {
                                throw new \RuntimeException('the dashboard must not read the PPPoE password');
                            }
                            return [['name' => 'pppoe-out1', 'running' => 'true', 'disabled' => 'false']];
                        case '/interface/pppoe-client/monitor':
                            return [['status' => 'connected', 'uptime' => '1d3h', 'local-address' => '172.27.234.254']];
                        case '/interface/monitor-traffic':
                            return [['rx-bits-per-second' => '11050464', 'tx-bits-per-second' => '1838728']];
                        case '/ip/dhcp-server/lease/print':
                            return array_fill(0, 16, ['address' => '192.168.10.9']);
                        case '/ip/firewall/mangle/print':
                            $rows = [];
                            foreach ($this->counters as $mac => $c) {
                                $rows[] = ['comment' => "panel-q {$mac} up", 'bytes' => (string) $c['up']];
                                $rows[] = ['comment' => "panel-q {$mac} down", 'bytes' => (string) $c['down']];
                            }
                            return $rows;
                    }
                    throw new \RuntimeException("unexpected {$path}");
                }
                public function close(): void {}
            };
        };
    }

    public function test_dashboard_page_and_live_data(): void
    {
        $this->get(route('mikrotik.dashboard'))->assertOk()->assertSee('API login not set up');
        $this->getJson(route('mikrotik.dashboard.data'))->assertOk()->assertJson(['ok' => false]);

        $this->configureApi();
        $this->fakeRouter(['AA:00:00:00:00:01' => ['up' => 1000, 'down' => 1000]]);   // never the real router
        $client = HotspotClient::create(['name' => 'Top Rahim', 'cable_owner' => 'Company', 'status' => 'active', 'expires_at' => now()->addDays(5)]);
        $client->syncDeviceMacs(['AA:00:00:00:00:01']);
        DB::table('hotspot_device_usage')->insert(['mac' => 'AA:00:00:00:00:01', 'hotspot_client_id' => $client->id, 'date' => '2026-11-20',
            'bytes_up' => 1073741824, 'bytes_down' => 5 * 1073741824, 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('mikrotik.dashboard'))->assertOk()
            ->assertSee('Top data users this month')
            ->assertSee('Top Rahim')
            ->assertSee('6.0 GB')
            ->assertSee('/user ssh-keys import public-key-file=panel-backup.pub user=panel-read', false)
            ->assertSee('This group can read the router')
            ->assertSee('/user group add name=panel-ro policy=read,api,ssh', false);

        // after moving the login to a group without "sensitive"
        $this->fakeRouter(['AA:00:00:00:00:01' => ['up' => 1000, 'down' => 1000]], 'ssh,read,api,!sensitive,!write,!policy');
        $this->get(route('mikrotik.dashboard'))->assertSee('Read-only, no passwords')->assertDontSee('/user group add name=panel-ro', false);
        $first = $this->getJson(route('mikrotik.dashboard.data'))->assertOk()->json();
        $this->assertTrue($first['ok']);
        $r = $first['router'];
        $this->assertSame(['RB4011iGS+', 7, 25, 20, '41', '12.3', '6.49.17', 16], [
            $r['board'], $r['cpu_load'], $r['memory_used'], $r['disk_used'], $r['temperature'], $r['voltage'], $r['firmware_newer'], $r['dhcp_bound'],
        ]);
        $this->assertSame('2 days 2 h 37 min', $r['uptime_human']);
        $this->assertSame(['pppoe-out1', true, 'connected', '172.27.234.254', 11050464, 1838728], [
            $r['uplinks'][0]['name'], $r['uplinks'][0]['running'], $r['uplinks'][0]['status'], $r['uplinks'][0]['address'],
            $r['uplinks'][0]['rx_bps'], $r['uplinks'][0]['tx_bps'],
        ]);
        $this->assertSame('Top Rahim', $first['top'][0]['client']);
        $this->assertNull($first['top'][0]['down_bps'], 'first reading: no speed yet');
    }

    public function test_backup_saves_the_export_and_tells_changes(): void
    {
        $this->configureApi();
        $calls = [];
        $export = "# nov/23/2026 16:00:00 by RouterOS 6.49.17\n/interface bridge\nadd name=LAN_INT\n/ip address\nadd address=192.168.10.1/24\n";
        $this->backups->runner = function (array $cmd) use (&$calls, &$export) {
            $calls[] = $cmd;
            return [0, $export, ''];
        };

        $this->assertTrue($this->backups->due());
        $name = $this->backups->backup();
        $this->assertSame('2026-11-23_160000.rsc', $name);
        $this->assertStringEqualsFile($this->backups->path($name), $export);
        $cmd = implode(' ', $calls[0]);
        $this->assertStringContainsString('panel-read@192.168.10.1 /export', $cmd);
        $this->assertStringContainsString('BatchMode=yes', $cmd);
        $this->assertStringContainsString('MACs=+hmac-sha1', $cmd, 'RouterOS 6 only offers hmac-sha1 / md5');
        $this->assertFalse($this->backups->due(), 'done for today');

        // next day, only the date line differs: "same as before"
        Carbon::setTestNow('2026-11-24 16:00:00');
        $export = str_replace('nov/23', 'nov/24', $export);
        $this->backups->backup();
        // a real change
        Carbon::setTestNow('2026-11-25 16:00:00');
        $export .= "/ip firewall filter\nadd chain=forward action=drop\n";
        $this->backups->backup();

        $list = $this->backups->list();
        $this->assertSame(['2026-11-25_160000.rsc', '2026-11-24_160000.rsc', '2026-11-23_160000.rsc'], array_column($list, 'name'));
        $this->assertSame([true, false, null], array_column($list, 'changed'));

        $this->get(route('mikrotik.dashboard'))->assertOk()->assertSee('config changed')->assertSee('same as before');
        $this->get(route('mikrotik.backups.download', '2026-11-25_160000.rsc'))->assertOk()->assertHeader('content-disposition');
        $this->get(route('mikrotik.backups.download', '..%2F.env'))->assertNotFound();
        $this->assertNull($this->backups->path('../../.env'));
    }

    public function test_backup_failure_is_explained(): void
    {
        $this->configureApi();
        $this->backups->runner = fn () => [255, '', "panel-read@192.168.10.1: Permission denied (publickey,password).\n"];

        $this->post(route('mikrotik.backups.now'))->assertRedirect(route('mikrotik.dashboard'));
        $this->assertStringContainsString("refused the panel's key", session('flash_notification')->last()->message);
        $this->assertStringContainsString("refused the panel's key", $this->backups->lastError());
        $this->assertFalse($this->backups->due(), 'not retried within the hour');

        Carbon::setTestNow('2026-11-23 17:30:00');
        $this->assertTrue($this->backups->due());
    }

    public function test_router_can_fetch_the_public_key_with_the_token_only(): void
    {
        $token = app(\App\Services\MikrotikSyncService::class)->token();

        $this->get("/api/mikrotik/{$token}/backup-key.pub")->assertOk()->assertSee('ssh-rsa AAAATEST carnival-panel-backup');
        $this->get('/api/mikrotik/' . str_repeat('x', 40) . '/backup-key.pub')->assertNotFound();
    }
}

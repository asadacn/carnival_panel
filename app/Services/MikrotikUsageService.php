<?php

namespace App\Services;

use App\Models\IspSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data use per device: daily history (written by the router check-in, see MikrotikSyncService::recordUsage)
 * and live speed read straight from the MikroTik over its API (the panel PC is on the router's LAN).
 */
class MikrotikUsageService
{
    const KEY_API_HOST = 'mikrotik_api_host';
    const KEY_API_PORT = 'mikrotik_api_port';
    const KEY_API_USER = 'mikrotik_api_user';
    const KEY_API_PASSWORD = 'mikrotik_api_password';   // encrypted with the app key
    const KEY_API_PUBLIC_HOST = 'mikrotik_api_public_host';   // router's public IP / DDNS name, used by a hosted panel
    const KEY_API_SERVER_IP = 'mikrotik_api_server_ip';       // hosted panel server's IP, allowed on the router

    const LIVE_CACHE_KEY = 'mikrotik_live_previous_counters';

    /** @var callable|null test hook: fn () => RouterOsApi */
    public $connector;

    /** @var bool|null test hook: force "this panel is the hosted one" */
    public $hosted;

    /**
     * Router login. 'host' is the address this panel uses: the public address when the panel runs on
     * the internet (hosted) and one is saved, else the LAN address. Both panels share one database.
     */
    public function apiSettings(): array
    {
        $lan = (string) IspSetting::get(self::KEY_API_HOST, '');
        $public = (string) IspSetting::get(self::KEY_API_PUBLIC_HOST, '');
        $hosted = $this->runningHosted();

        return [
            'host'         => ($hosted && $public !== '') || $lan === '' ? $public : $lan,
            'lan_host'     => $lan,
            'public_host'  => $public,
            'server_ip'    => (string) IspSetting::get(self::KEY_API_SERVER_IP, ''),
            'hosted'       => $hosted,
            'port'         => (int) IspSetting::get(self::KEY_API_PORT, 8728) ?: 8728,
            'user'         => (string) IspSetting::get(self::KEY_API_USER, ''),
            'has_password' => (string) IspSetting::get(self::KEY_API_PASSWORD, '') !== '',
        ];
    }

    /**
     * This panel runs on the internet (e.g. https://isp.example.com), not on a PC in the office:
     * the address of the current request, or APP_URL for background jobs, is a public one.
     */
    public function runningHosted(): bool
    {
        if ($this->hosted !== null) {
            return $this->hosted;
        }
        try {
            return app(MikrotikSyncService::class)->isPublicUrl(url('/'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Addresses the router must let in: the office PC and, when saved, the hosted server. */
    public function allowedPanelIps(string $officeIp): array
    {
        $server = trim((string) IspSetting::get(self::KEY_API_SERVER_IP, ''));

        return array_values(array_unique(array_filter([trim($officeIp), $server])));
    }

    /** "/32" form for RouterOS address= lists: "192.168.10.25/32,103.161.46.131/32". */
    public function allowedAddressList(string $officeIp): string
    {
        return implode(',', array_map(fn ($ip) => $ip . '/32', $this->allowedPanelIps($officeIp)));
    }

    public function apiConfigured(): bool
    {
        $s = $this->apiSettings();

        return $s['host'] !== '' && $s['user'] !== '';
    }

    /** Live speed can work here: API set up, and not a hosted panel that has no public router address. */
    public function liveReachable(): bool
    {
        $s = $this->apiSettings();

        return $this->apiConfigured() && !($s['hosted'] && $s['public_host'] === '');
    }

    /** $password, $publicHost, $serverIp: null = keep the saved one, "" = clear it. */
    public function saveApiSettings(string $host, int $port, string $user, ?string $password, ?string $publicHost = null, ?string $serverIp = null): void
    {
        IspSetting::set(self::KEY_API_HOST, trim($host));
        IspSetting::set(self::KEY_API_PORT, (string) $port);
        IspSetting::set(self::KEY_API_USER, trim($user));
        if ($publicHost !== null) {
            IspSetting::set(self::KEY_API_PUBLIC_HOST, trim($publicHost));
        }
        if ($serverIp !== null) {
            IspSetting::set(self::KEY_API_SERVER_IP, trim($serverIp));
        }
        if ($password !== null) {
            IspSetting::set(self::KEY_API_PASSWORD, $password === '' ? '' : Crypt::encryptString($password));
        }
        Cache::forget(self::LIVE_CACHE_KEY);
    }

    private function password(): string
    {
        $stored = (string) IspSetting::get(self::KEY_API_PASSWORD, '');
        if ($stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function api(): RouterOsApi
    {
        if ($this->connector) {
            return ($this->connector)();
        }
        if (!$this->apiConfigured()) {
            throw new RuntimeException('Live speed is not set up: fill in the MikroTik API settings.');
        }
        if (app()->runningUnitTests()) {
            // tests must fake the router: never log in to a real one from a test run
            throw new RuntimeException('No real router in tests (set MikrotikUsageService::$connector).');
        }
        $s = $this->apiSettings();
        if ($s['hosted'] && $s['public_host'] === '') {
            // a LAN address (192.168.x.x) from a hosted server reaches some other device, which then
            // answers "invalid user name or password": say what is really missing instead
            throw new RuntimeException("This panel runs on the internet, but no router public address is saved: the local address {$s['host']} cannot be reached from here. Fill in \"Router public address\" and \"Server IP\" in the MikroTik API settings.");
        }
        if ((string) IspSetting::get(self::KEY_API_PASSWORD, '') !== '' && $this->password() === '') {
            throw new RuntimeException('The saved MikroTik API password cannot be read on this server (it was saved by a panel with a different APP_KEY). Type the password again in the MikroTik API settings, or use the same APP_KEY on both panels.');
        }

        return RouterOsApi::connect($s['host'], $s['port'], $s['user'], $this->password());
    }

    /** Byte counters of the panel-q mangle rules: MAC => ['up' => bytes, 'down' => bytes]. */
    public function readCounters(RouterOsApi $api): array
    {
        $rows = $api->command('/ip/firewall/mangle/print', ['?chain' => 'panel-q', '.proplist' => 'comment,bytes']);

        $counters = [];
        foreach ($rows as $row) {
            if (preg_match('/^panel-q ((?:[0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}) (up|down)$/', $row['comment'] ?? '', $m)) {
                $counters[strtoupper($m[1])][$m[2]] = (int) ($row['bytes'] ?? 0);
            }
        }

        return $counters;
    }

    /**
     * Speed of every metered device right now, from two counter readings.
     * MAC => ['down_bps' => int|null, 'up_bps' => int|null] (null on the first reading).
     */
    public function liveRates(?float $now = null): array
    {
        $now = $now ?? microtime(true);
        $api = $this->api();
        try {
            $counters = $this->readCounters($api);
        } finally {
            $api->close();
        }

        $prev = Cache::get(self::LIVE_CACHE_KEY, ['at' => null, 'counters' => []]);
        $dt = $prev['at'] ? $now - $prev['at'] : 0;
        Cache::put(self::LIVE_CACHE_KEY, ['at' => $now, 'counters' => $counters], 600);

        $rates = [];
        foreach ($counters as $mac => $c) {
            $p = $prev['counters'][$mac] ?? null;
            $rate = function ($dir) use ($c, $p, $dt) {
                if (!$p || $dt < 0.5 || $dt > 120 || !isset($c[$dir], $p[$dir]) || $c[$dir] < $p[$dir]) {
                    return null;
                }

                return (int) round(($c[$dir] - $p[$dir]) * 8 / $dt);
            };
            $rates[$mac] = ['down_bps' => $rate('down'), 'up_bps' => $rate('up')];
        }

        return $rates;
    }

    /** Today's and this month's bytes per MAC: MAC => ['today' => [up, down], 'month' => [up, down]]. */
    public function totals(array $macs, ?Carbon $now = null): array
    {
        if (!$macs) {
            return [];
        }
        $now = $now ?: Carbon::now();

        $rows = DB::table('hotspot_device_usage')
            ->whereIn('mac', $macs)
            ->where('date', '>=', $now->copy()->startOfMonth()->toDateString())
            ->get(['mac', 'date', 'bytes_up', 'bytes_down']);

        $today = $now->toDateString();
        $out = [];
        foreach ($rows as $r) {
            $out[$r->mac]['month'][0] = ($out[$r->mac]['month'][0] ?? 0) + $r->bytes_up;
            $out[$r->mac]['month'][1] = ($out[$r->mac]['month'][1] ?? 0) + $r->bytes_down;
            if (substr((string) $r->date, 0, 10) === $today) {
                $out[$r->mac]['today'] = [(int) $r->bytes_up, (int) $r->bytes_down];
            }
        }

        return $out;
    }

    /** Daily bytes of one client for the last $days days (oldest first, every day present). */
    public function dailyForClient(int $clientId, int $days = 30, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $from = $now->copy()->subDays($days - 1)->startOfDay();

        $rows = DB::table('hotspot_device_usage')
            ->where('hotspot_client_id', $clientId)
            ->where('date', '>=', $from->toDateString())
            ->groupBy('date')
            ->selectRaw('date, SUM(bytes_up) as up, SUM(bytes_down) as down')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->date, 0, 10));

        $series = [];
        for ($d = $from->copy(); $d->lte($now); $d->addDay()) {
            $key = $d->toDateString();
            $series[] = [
                'date' => $key,
                'up'   => (int) ($rows[$key]->up ?? 0),
                'down' => (int) ($rows[$key]->down ?? 0),
            ];
        }

        return $series;
    }

    public static function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $v = (float) $bytes;
        while ($v >= 1024 && $i < count($units) - 1) {
            $v /= 1024;
            $i++;
        }

        return ($i === 0 ? (string) (int) $v : number_format($v, $v >= 100 ? 0 : 1)) . ' ' . $units[$i];
    }
}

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

    const LIVE_CACHE_KEY = 'mikrotik_live_previous_counters';

    /** @var callable|null test hook: fn () => RouterOsApi */
    public $connector;

    public function apiSettings(): array
    {
        return [
            'host' => (string) IspSetting::get(self::KEY_API_HOST, ''),
            'port' => (int) IspSetting::get(self::KEY_API_PORT, 8728) ?: 8728,
            'user' => (string) IspSetting::get(self::KEY_API_USER, ''),
            'has_password' => (string) IspSetting::get(self::KEY_API_PASSWORD, '') !== '',
        ];
    }

    public function apiConfigured(): bool
    {
        $s = $this->apiSettings();

        return $s['host'] !== '' && $s['user'] !== '';
    }

    /** $password null = keep the saved one. */
    public function saveApiSettings(string $host, int $port, string $user, ?string $password): void
    {
        IspSetting::set(self::KEY_API_HOST, trim($host));
        IspSetting::set(self::KEY_API_PORT, (string) $port);
        IspSetting::set(self::KEY_API_USER, trim($user));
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

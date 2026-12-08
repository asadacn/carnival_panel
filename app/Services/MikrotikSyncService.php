<?php

namespace App\Services;

use App\Models\HotspotClient;
use App\Models\HotspotClientDevice;
use App\Models\IspSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * MikroTik auto block for hotspot (smart TV / CCTV) clients.
 *
 * The router never needs a public IP: every few minutes its "panel-sync" script POSTs its DHCP
 * lease table to /api/mikrotik/{token}/sync and gets back the list of MACs / IPs to block. It
 * drops those devices with /ip firewall raw rules tagged "panel-block <value>", and removes the
 * rules of everything that is no longer on the list. If the panel cannot be reached the router
 * keeps its current rules, so nobody is unblocked or blocked by mistake.
 */
class MikrotikSyncService
{
    const KEY_TOKEN = 'mikrotik_sync_token';
    const KEY_ENABLED = 'mikrotik_block_enabled';
    const KEY_GRACE_HOURS = 'mikrotik_grace_hours';
    const KEY_INTERVAL = 'mikrotik_sync_minutes';
    const KEY_LAST_SYNC_AT = 'mikrotik_last_sync_at';
    const KEY_LAST_SYNC_IP = 'mikrotik_last_sync_ip';
    const KEY_LAST_BLOCKED = 'mikrotik_last_blocked_count';
    const KEY_LEASES = 'mikrotik_leases';
    const KEY_PANEL_URL = 'mikrotik_panel_url';
    const KEY_PUBLIC_URL = 'mikrotik_public_url';   // learnt from the address the panel is opened with
    const KEY_SCRIPT_VERSION = 'mikrotik_script_version';
    const KEY_ROUTER_STATUS = 'mikrotik_router_status';   // JSON health + uplink the router sends itself (v4 script)
    const KEY_RESETS = 'mikrotik_connection_resets';      // JSON client id => reset asked for in the panel (v5 script)
    const RESET_SCRIPT_VERSION = 5;
    const KEY_FUP_MBPS = 'hotspot_fup_mbps';   // speed after the monthly data limit is used up
    const KEY_BLOCK_UNKNOWN = 'mikrotik_block_unknown';          // '1' = devices that belong to nobody get no internet
    const KEY_ALLOWED_DEVICES = 'mikrotik_allowed_devices';      // JSON MAC => [name, at]: always on, no client
    const KEY_SEEN_UNKNOWN = 'mikrotik_unknown_devices';         // JSON MAC => [ip, host, first_seen, last_seen]
    const UNKNOWN_KEEP_DAYS = 30;
    const MAX_SEEN_UNKNOWN = 500;

    /** First line of every block list: the router script refuses anything else. */
    const LIST_HEADER = '#panel-block-list';
    const LIST_FOOTER = '#end';

    /** Comment prefix of the router's firewall rules (the script assumes this exact length: 12). */
    const RULE_TAG = 'panel-block ';

    const MAX_LEASES = 2000;

    public function token(): string
    {
        $token = (string) IspSetting::get(self::KEY_TOKEN, '');
        if ($token === '') {
            $token = $this->regenerateToken();
        }

        return $token;
    }

    public function regenerateToken(): string
    {
        $token = Str::random(40);
        IspSetting::set(self::KEY_TOKEN, $token);

        return $token;
    }

    public function tokenMatches(?string $token): bool
    {
        $stored = (string) IspSetting::get(self::KEY_TOKEN, '');

        return $stored !== '' && is_string($token) && hash_equals($stored, $token);
    }

    /** Blocking switched off = the router gets an empty list = every device is let through. */
    public function enabled(): bool
    {
        return (string) IspSetting::get(self::KEY_ENABLED, '1') !== '0';
    }

    public function graceHours(): int
    {
        return max(0, min(720, (int) IspSetting::get(self::KEY_GRACE_HOURS, 0)));
    }

    public function intervalMinutes(): int
    {
        return max(1, min(60, (int) IspSetting::get(self::KEY_INTERVAL, 5)));
    }

    /**
     * Address the router uses to reach the panel, e.g. http://192.168.10.25:8099 when the panel runs
     * on a PC in the office. Empty = the address the page was opened with.
     */
    public function panelUrl(): string
    {
        return rtrim((string) IspSetting::get(self::KEY_PANEL_URL, ''), '/');
    }

    public function savePanelUrl(?string $url): void
    {
        IspSetting::set(self::KEY_PANEL_URL, rtrim(trim((string) $url), '/'));
    }

    /** Base URL for the router: the saved panel address, else $fallback (the current site URL). */
    public function routerBaseUrl(string $fallback): string
    {
        return $this->panelUrl() ?: rtrim($fallback, '/');
    }

    /** Public address the panel was last opened with (e.g. https://isp.example.com), learnt by itself. */
    public function publicUrl(): string
    {
        return rtrim((string) IspSetting::get(self::KEY_PUBLIC_URL, ''), '/');
    }

    /**
     * Remember $siteUrl when it is a public address (a domain the router can reach over the internet),
     * so the router script follows the domain the panel is hosted on, with nothing typed in.
     */
    public function rememberPublicUrl(string $siteUrl): void
    {
        $siteUrl = rtrim($siteUrl, '/');
        if ($this->isPublicUrl($siteUrl) && $siteUrl !== $this->publicUrl()) {
            IspSetting::set(self::KEY_PUBLIC_URL, $siteUrl);
        }
    }

    /** True for an address on the internet: not local-only and not a private / LAN IP. */
    public function isPublicUrl(string $url): bool
    {
        if ($this->isLocalOnlyUrl($url)) {
            return false;
        }
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return true;
    }

    /**
     * Panel addresses the router tries, in order: the public (hosted) address first, then the office PC.
     * $siteUrl is the address of the current request. Both panels share one database, so either answer is the same.
     *  - public: $siteUrl when it is public, else the public address learnt earlier
     *  - office: the saved panel address, else $siteUrl when it is a LAN address
     * Nothing usable (panel opened as localhost, nothing saved) = [$siteUrl], as before.
     */
    public function routerBases(string $siteUrl): array
    {
        $siteUrl = rtrim($siteUrl, '/');
        $public = $this->isPublicUrl($siteUrl) ? $siteUrl : $this->publicUrl();
        $office = $this->panelUrl()
            ?: (!$this->isPublicUrl($siteUrl) && !$this->isLocalOnlyUrl($siteUrl) ? $siteUrl : '');

        $bases = array_values(array_unique(array_filter([$public, $office])));

        return $bases ?: [$siteUrl];
    }

    /** IPv4 of a private (LAN) address in $url, else null. */
    public function privateIpOf(string $url): ?string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)
            ? $host : null;
    }

    /**
     * True when a router could never open this base URL: localhost, 127.x, or a name only this PC
     * knows (Laragon's *.test, *.local, *.localhost; names with "_" are not valid host names).
     */
    public function isLocalOnlyUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === ''
            || $host === 'localhost'
            || $host === '::1'
            || strpos($host, '127.') === 0
            || (bool) preg_match('/\.(test|local|localhost)$/', $host)
            || strpos($host, '_') !== false;
    }

    /** IPv4 addresses of this computer on a private network (suggestions for the panel address). */
    public function lanAddresses(): array
    {
        $ips = @gethostbynamel(gethostname()) ?: [];
        $ips = array_filter($ips, function ($ip) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)
                && strpos($ip, '127.') !== 0
                && strpos($ip, '169.254.') !== 0;
        });

        return array_values(array_unique($ips));
    }

    public function saveSettings(bool $enabled, int $graceHours, int $intervalMinutes): void
    {
        IspSetting::set(self::KEY_ENABLED, $enabled ? '1' : '0');
        IspSetting::set(self::KEY_GRACE_HOURS, (string) max(0, min(720, $graceHours)));
        IspSetting::set(self::KEY_INTERVAL, (string) max(1, min(60, $intervalMinutes)));
    }

    /**
     * Every MAC / IP the router must block right now, sorted.
     *
     * Devices of deleted clients stay blocked (the client left, the device may still be plugged
     * in), but if any current client is allowed on the same MAC / IP, "allowed" wins.
     */
    public function blockedEntries(?Carbon $now = null): array
    {
        if (!$this->enabled()) {
            return [];
        }

        $grace = $this->graceHours();
        $blocked = [];
        $allowed = [];

        HotspotClient::withTrashed()
            ->with('devices')
            ->where(function ($q) {
                $q->has('devices')
                  ->orWhere(function ($q) {
                      $q->whereNotNull('ip_address')->where('ip_address', '!=', '');
                  });
            })
            ->orderBy('id')
            ->chunk(500, function ($clients) use (&$blocked, &$allowed, $grace, $now) {
                foreach ($clients as $client) {
                    $isAllowed = $client->internetAllowed($grace, $now);
                    foreach ($this->identifiers($client) as $id) {
                        if ($isAllowed) {
                            $allowed[$id] = true;
                        } else {
                            $blocked[$id] = true;
                        }
                    }
                }
            });

        // "block new devices": every router device that belongs to nobody, until it is linked or allowed
        if ($this->blockUnknown()) {
            foreach (array_keys($this->unknownDevices($now)) as $mac) {
                $blocked[$mac] = true;
            }
        }

        $list = array_keys(array_diff_key($blocked, $allowed));
        sort($list, SORT_STRING);

        return $list;
    }

    /** "Block new devices" switched on: a device the panel does not know gets no internet. */
    public function blockUnknown(): bool
    {
        return (string) IspSetting::get(self::KEY_BLOCK_UNKNOWN, '0') === '1';
    }

    /**
     * Switch "block new devices" on / off. $allowCurrent: put every unknown device the router has now
     * on the allowed list first, so only devices that come later are blocked. Returns how many were allowed.
     */
    public function setBlockUnknown(bool $on, bool $allowCurrent = false): int
    {
        $count = 0;
        if ($on && $allowCurrent) {
            foreach ($this->unknownDevices() as $mac => $d) {
                $this->allowDevice($mac, $d['host'] ?: null);
                $count++;
            }
        }
        IspSetting::set(self::KEY_BLOCK_UNKNOWN, $on ? '1' : '0');

        return $count;
    }

    /** Devices that always get internet without being a client (office PC, staff phones): MAC => [name, at]. */
    public function allowedDevices(): array
    {
        $data = json_decode((string) IspSetting::get(self::KEY_ALLOWED_DEVICES, '{}'), true);

        return is_array($data) ? $data : [];
    }

    public function allowDevice(string $mac, ?string $name = null): void
    {
        $mac = (string) HotspotClient::normalizeMac($mac);
        if (!preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
            return;
        }
        $list = $this->allowedDevices();
        $list[$mac] = [
            'name' => Str::limit(trim((string) $name), 60, '') ?: ($list[$mac]['name'] ?? ''),
            'at'   => $list[$mac]['at'] ?? Carbon::now()->toDateTimeString(),
        ];
        ksort($list);
        IspSetting::set(self::KEY_ALLOWED_DEVICES, json_encode($list));
    }

    public function disallowDevice(string $mac): bool
    {
        $mac = (string) HotspotClient::normalizeMac($mac);
        $list = $this->allowedDevices();
        if (!isset($list[$mac])) {
            return false;
        }
        unset($list[$mac]);
        IspSetting::set(self::KEY_ALLOWED_DEVICES, json_encode($list));

        return true;
    }

    /**
     * IPv4 addresses of the PC the panel runs on (the saved panel address, this PC's LAN addresses).
     * Its device is never treated as unknown: blocking it would cut the panel off the internet.
     */
    public function panelPcIps(): array
    {
        $ips = $this->lanAddresses();
        $host = (string) parse_url($this->panelUrl(), PHP_URL_HOST);
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ips[] = $host;
        }

        return array_values(array_unique($ips));
    }

    /**
     * Router devices that belong to nobody: not linked to a client (by MAC or by the client's IP), not on
     * the allowed list, not the panel PC. From the router's current leases plus the ones seen in the last
     * days (a blocked device may lose its lease, it must stay blocked). MAC => [ip, host, first_seen, last_seen, online].
     */
    public function unknownDevices(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $seen = $this->seenUnknown();
        $online = [];
        foreach ($this->leases() as $lease) {
            if (($lease['status'] ?? '') === 'waiting') {
                continue;   // a static lease with nothing plugged in
            }
            $online[$lease['mac']] = true;
            $seen[$lease['mac']] = [
                'ip'         => $lease['ip'],
                'host'       => $lease['host'] ?? '',
                'first_seen' => $seen[$lease['mac']]['first_seen'] ?? ($this->lastSyncAt() ?: $now)->toDateTimeString(),
                'last_seen'  => ($this->lastSyncAt() ?: $now)->toDateTimeString(),
            ];
        }

        if (!$seen) {
            return [];
        }

        $knownMacs = array_flip(HotspotClientDevice::query()->pluck('mac')->all());
        $knownIps = array_flip(HotspotClient::withTrashed()->whereNotNull('ip_address')->where('ip_address', '!=', '')->pluck('ip_address')->all());
        $allowed = $this->allowedDevices();
        $pcIps = array_flip($this->panelPcIps());
        $oldest = $now->copy()->subDays(self::UNKNOWN_KEEP_DAYS);

        $out = [];
        foreach ($seen as $mac => $d) {
            if (isset($knownMacs[$mac]) || isset($allowed[$mac])
                || ($d['ip'] && (isset($knownIps[$d['ip']]) || isset($pcIps[$d['ip']])))) {
                continue;
            }
            if (!isset($online[$mac]) && Carbon::parse($d['last_seen'])->lessThan($oldest)) {
                continue;
            }
            $out[$mac] = $d + ['online' => isset($online[$mac])];
        }
        ksort($out);

        return $out;
    }

    /** Unknown devices remembered from earlier check-ins: MAC => [ip, host, first_seen, last_seen]. */
    private function seenUnknown(): array
    {
        $data = json_decode((string) IspSetting::get(self::KEY_SEEN_UNKNOWN, '{}'), true);

        return is_array($data) ? $data : [];
    }

    /** Remember the unknown devices of this check-in (kept UNKNOWN_KEEP_DAYS after they were last seen). */
    private function rememberUnknown(Carbon $now): void
    {
        $unknown = $this->unknownDevices($now);
        $keep = array_map(fn ($d) => array_diff_key($d, ['online' => 1]), $unknown);
        if (count($keep) > self::MAX_SEEN_UNKNOWN) {
            uasort($keep, fn ($a, $b) => strcmp($b['last_seen'], $a['last_seen']));
            $keep = array_slice($keep, 0, self::MAX_SEEN_UNKNOWN, true);
        }
        IspSetting::set(self::KEY_SEEN_UNKNOWN, json_encode($keep));
    }

    /**
     * Text the router script reads: header, one MAC or IP per line to block, then (v2+ script only,
     * $meter not null) "#meter" and the MACs to count data for, then (v3 script only, $speed not null)
     * "#speed" and "panel-s <client id>|<Mbps>|<MAC>" lines, footer.
     * An older script would block every line it reads, so it must never get the parts it does not know.
     */
    public function blockListText(?array $entries = null, ?array $meter = null, ?array $speed = null, ?array $reset = null): string
    {
        $entries = $entries ?? $this->blockedEntries();
        $lines = fn (array $list) => implode('', array_map(fn ($e) => $e . "\n", $list));

        return self::LIST_HEADER . "\n"
            . $lines($entries)
            . ($meter !== null ? "#meter\n" . $lines($meter) : '')
            . ($speed !== null ? "#speed\n" . $lines($speed) : '')
            . ($reset ? "#reset\n" . $lines($reset) : '')
            . self::LIST_FOOTER . "\n";
    }

    /**
     * "Reset connection" asked for in the panel: at the next sync the router (script v5) closes the
     * open connections of every device of the client, so a stuck / slow TV or camera reconnects fresh.
     * Stored as JSON client id => [requested_at, sent_at|null, by].
     */
    public function requestReset(HotspotClient $client, ?string $by = null): void
    {
        $all = $this->resets();
        $all[$client->id] = ['requested_at' => Carbon::now()->toDateTimeString(), 'sent_at' => null, 'by' => $by];
        IspSetting::set(self::KEY_RESETS, json_encode($all));
    }

    /** The reset of one client: ['requested_at' => Carbon, 'sent_at' => ?Carbon, 'by' => ?string], or null. */
    public function resetState(HotspotClient $client): ?array
    {
        $r = $this->resets()[$client->id] ?? null;
        if (!$r) {
            return null;
        }

        return ['requested_at' => Carbon::parse($r['requested_at']), 'sent_at' => $r['sent_at'] ? Carbon::parse($r['sent_at']) : null, 'by' => $r['by'] ?? null];
    }

    /** MACs / IPs the router should reset now: clients asked for in the last day and not sent yet. */
    public function pendingResetEntries(): array
    {
        $ids = [];
        foreach ($this->resets() as $id => $r) {
            if (empty($r['sent_at']) && Carbon::parse($r['requested_at'])->greaterThan(Carbon::now()->subDay())) {
                $ids[] = (int) $id;
            }
        }
        if (!$ids) {
            return [];
        }
        $entries = [];
        foreach (HotspotClient::with('devices')->whereIn('id', $ids)->get() as $client) {
            foreach ($this->identifiers($client) as $v) {
                $entries[$v] = true;
            }
        }

        return array_keys($entries);
    }

    /** The router got the reset list: mark them done and forget resets older than a week. */
    public function markResetsSent(): void
    {
        $all = $this->resets();
        $now = Carbon::now();
        foreach ($all as $id => $r) {
            if (empty($r['sent_at']) && Carbon::parse($r['requested_at'])->greaterThan($now->copy()->subDay())) {
                $all[$id]['sent_at'] = $now->toDateTimeString();
            }
            if (Carbon::parse($r['requested_at'])->lessThan($now->copy()->subWeek())) {
                unset($all[$id]);
            }
        }
        IspSetting::set(self::KEY_RESETS, json_encode($all));
    }

    private function resets(): array
    {
        $data = json_decode((string) IspSetting::get(self::KEY_RESETS, ''), true);

        return is_array($data) ? $data : [];
    }

    /** Version of the script the router runs now (1 when it never synced). */
    public function routerScriptVersion(): int
    {
        return (int) IspSetting::get(self::KEY_SCRIPT_VERSION, 1) ?: 1;
    }

    /** MACs whose data use the router should count: every device of a current (not deleted) client. */
    public function meterMacs(): array
    {
        $macs = HotspotClientDevice::query()
            ->whereIn('hotspot_client_id', HotspotClient::query()->select('id'))
            ->orderBy('mac')
            ->pluck('mac')
            ->all();

        return array_values(array_filter($macs, fn ($m) => preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $m)));
    }

    /**
     * Speed limits for the router: one line per device of every current client with a speed package,
     * "panel-s <client id>|<Mbps>|<MAC>". The router makes one simple queue per client for all its
     * devices together; clients without a package (unlimited) get no queue.
     */
    public function speedLines(?Carbon $now = null): array
    {
        $usage = $this->monthUsageByClient($now);
        $lines = [];
        HotspotClient::query()
            ->where(function ($q) {
                $q->where(fn ($q) => $q->whereNotNull('speed_mbps')->where('speed_mbps', '>', 0))
                  ->orWhere(fn ($q) => $q->whereNotNull('data_cap_gb')->where('data_cap_gb', '>', 0));
            })
            ->with('devices')
            ->orderBy('id')
            ->each(function (HotspotClient $client) use (&$lines, $usage) {
                $mbps = $this->effectiveSpeed($client, (int) ($usage[$client->id] ?? 0));
                if (!$mbps) {
                    return;
                }
                foreach ($client->deviceMacs() as $mac) {
                    if (preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
                        $lines[] = 'panel-s ' . $client->id . '|' . $mbps . '|' . $mac;
                    }
                }
            });

        return $lines;
    }

    /** Mbps the router should allow: the package speed, or the fair-usage speed once the month's data limit is used. */
    public function effectiveSpeed(HotspotClient $client, int $usedBytesThisMonth): ?int
    {
        $speed = $client->speed_mbps ? (int) $client->speed_mbps : null;
        if ($this->overDataCap($client, $usedBytesThisMonth)) {
            $fup = $this->fupMbps();

            return $speed ? min($speed, $fup) : $fup;
        }

        return $speed;
    }

    public function overDataCap(HotspotClient $client, int $usedBytesThisMonth): bool
    {
        return $client->data_cap_gb > 0 && $usedBytesThisMonth >= $client->data_cap_gb * 1073741824;
    }

    /** Bytes (up + down) every client used in the current calendar month: client id => bytes. */
    public function monthUsageByClient(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();

        return DB::table('hotspot_device_usage')
            ->where('date', '>=', $now->copy()->startOfMonth()->toDateString())
            ->whereNotNull('hotspot_client_id')
            ->groupBy('hotspot_client_id')
            ->selectRaw('hotspot_client_id, SUM(bytes_up + bytes_down) as total')
            ->pluck('total', 'hotspot_client_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    public function fupMbps(): int
    {
        return max(1, min(1000, (int) IspSetting::get(self::KEY_FUP_MBPS, 2)));
    }

    public function saveFupMbps(int $mbps): void
    {
        IspSetting::set(self::KEY_FUP_MBPS, (string) max(1, min(1000, $mbps)));
    }

    /** Version of the router script that sent this body: "#v3" / "#v2" line, else 1. */
    public function scriptVersion(string $body): int
    {
        if (preg_match('/^#v(\d+)\r?$/m', $body, $m)) {
            return (int) $m[1];
        }

        return 1;
    }

    /** Router body sent by the v2+ script can take the #meter part. */
    public function isV2Body(string $body): bool
    {
        return $this->scriptVersion($body) >= 2;
    }

    /**
     * Add what each device used since the previous check-in to today's total.
     * $counters: MAC => ['up' => bytes, 'down' => bytes] (router counters since rule creation / boot).
     * A counter lower than last time means the router restarted it: all of it is new use.
     * The first reading of a device is only remembered (nothing is known about before it).
     */
    public function recordUsage(array $counters, ?Carbon $now = null): array
    {
        if (!$counters) {
            return [];
        }

        $now = $now ?: Carbon::now();
        $date = $now->toDateString();
        $rates = [];   // MAC => average speed since the previous check-in

        DB::transaction(function () use ($counters, $now, $date, &$rates) {
            $devices = HotspotClientDevice::whereIn('mac', array_keys($counters))->lockForUpdate()->get();

            foreach ($devices as $device) {
                $c = $counters[$device->mac];
                $up = array_key_exists('up', $c) ? (int) $c['up'] : null;
                $down = array_key_exists('down', $c) ? (int) $c['down'] : null;

                $addUp = 0;
                $addDown = 0;
                if ($device->counter_at !== null) {
                    if ($up !== null) {
                        $addUp = $up >= (int) $device->counter_up ? $up - (int) $device->counter_up : $up;
                    }
                    if ($down !== null) {
                        $addDown = $down >= (int) $device->counter_down ? $down - (int) $device->counter_down : $down;
                    }
                }

                $seconds = $device->counter_at !== null ? Carbon::parse($device->counter_at)->diffInSeconds($now) : 0;
                if ($seconds >= 10) {
                    $rates[$device->mac] = ['down_bps' => (int) round($addDown * 8 / $seconds), 'up_bps' => (int) round($addUp * 8 / $seconds)];
                }

                if ($addUp > 0 || $addDown > 0) {
                    $row = DB::table('hotspot_device_usage')->where('mac', $device->mac)->where('date', $date)->first();
                    if ($row) {
                        DB::table('hotspot_device_usage')->where('id', $row->id)->update([
                            'bytes_up'          => DB::raw('bytes_up + ' . (int) $addUp),
                            'bytes_down'        => DB::raw('bytes_down + ' . (int) $addDown),
                            'hotspot_client_id' => $device->hotspot_client_id,
                            'updated_at'        => $now,
                        ]);
                    } else {
                        DB::table('hotspot_device_usage')->insert([
                            'mac' => $device->mac, 'hotspot_client_id' => $device->hotspot_client_id, 'date' => $date,
                            'bytes_up' => $addUp, 'bytes_down' => $addDown, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }

                $device->counter_up = $up ?? $device->counter_up;
                $device->counter_down = $down ?? $device->counter_down;
                $device->counter_at = $now;
                $device->save();
            }
        });

        return $rates;
    }

    /** "panel-q AA:BB:CC:DD:EE:FF up|12345" lines -> MAC => ['up' => .., 'down' => ..]. */
    public function parseUsageLines(array $lines): array
    {
        $counters = [];
        foreach ($lines as $line) {
            if (!preg_match('/^panel-q ((?:[0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}) (up|down)\|(\d+)\s*$/', $line, $m)) {
                continue;
            }
            $counters[strtoupper($m[1])][$m[2]] = (int) $m[3];
        }

        return $counters;
    }

    /** Valid identifiers of one client, in the exact form RouterOS uses. */
    public function identifiers(HotspotClient $client): array
    {
        $ids = [];

        foreach ($client->deviceMacs() as $mac) {
            $mac = HotspotClient::normalizeMac($mac);
            if ($mac && preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
                $ids[] = $mac;
            }
        }

        $ip = trim((string) $client->ip_address);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ids[] = $ip;
        }

        return $ids;
    }

    /**
     * Store what the router reported: one lease per line, "MAC|IP|status|host-name".
     */
    public function recordCheckIn(string $body, ?string $routerIp, int $blockedCount): void
    {
        $leases = [];
        $usageLines = [];
        $statusLines = [];
        $section = 'leases';
        foreach (preg_split('/\r\n|\n|\r/', $body) as $line) {
            if ($line === '#usage' || $line === '#status') {
                $section = substr($line, 1);
                continue;
            }
            if ($section === 'status') {
                $statusLines[] = $line;
                continue;
            }
            if ($section === 'usage') {
                $usageLines[] = $line;
                continue;
            }

            $parts = explode('|', $line, 4);
            if (count($parts) < 2) {
                continue;
            }

            $mac = HotspotClient::normalizeMac($parts[0]);
            if (!$mac || !preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
                continue;
            }

            $ip = trim($parts[1]);
            $leases[$mac] = [
                'mac'    => $mac,
                'ip'     => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : null,
                'status' => Str::limit(trim($parts[2] ?? ''), 20, ''),
                'host'   => Str::limit(trim($parts[3] ?? ''), 60, ''),
            ];

            if (count($leases) >= self::MAX_LEASES) {
                break;
            }
        }

        $rates = $this->recordUsage($this->parseUsageLines($usageLines));
        if ($statusLines) {
            $this->recordStatus($this->parseStatusLines($statusLines), $rates);
        }

        IspSetting::set(self::KEY_LEASES, json_encode(array_values($leases)));
        IspSetting::set(self::KEY_LAST_SYNC_AT, Carbon::now()->toDateTimeString());
        IspSetting::set(self::KEY_LAST_SYNC_IP, (string) $routerIp);
        IspSetting::set(self::KEY_LAST_BLOCKED, (string) $blockedCount);
        $this->rememberUnknown(Carbon::now());
    }

    /**
     * "#status" lines of the v4 script ("key|value", "uplink|name|running|disabled|uptime|address|rx|tx")
     * -> the same shape as MikrotikDashboardService::snapshot().
     */
    public function parseStatusLines(array $lines): array
    {
        $f = [];
        $uplinks = [];
        foreach ($lines as $line) {
            $parts = explode('|', trim($line));
            if (count($parts) < 2 || $parts[0] === '') {
                continue;
            }
            if ($parts[0] === 'uplink') {
                $running = ($parts[2] ?? '') === 'true';
                $num = fn ($v) => isset($v) && is_numeric($v) ? (int) $v : null;
                $uplinks[] = [
                    'name'     => Str::limit($parts[1], 40, ''),
                    'running'  => $running,
                    'disabled' => ($parts[3] ?? '') === 'true',
                    'status'   => $running ? 'connected' : null,
                    'uptime'   => $running ? self::routerOsDuration($parts[4] ?? null) : null,
                    'address'  => $running && filter_var($parts[5] ?? '', FILTER_VALIDATE_IP) ? $parts[5] : null,
                    'rx_bps'   => $running ? $num($parts[6] ?? null) : null,
                    'tx_bps'   => $running ? $num($parts[7] ?? null) : null,
                ];
                continue;
            }
            $f[$parts[0]] = Str::limit(trim($parts[1]), 60, '');
        }

        $int = fn ($k) => isset($f[$k]) && is_numeric($f[$k]) ? (int) $f[$k] : null;
        $totalMem = $int('total-memory');
        $totalHdd = $int('total-hdd-space');
        // RouterOS 6 scripts give the voltage in tenths of a volt ("123" = 12.3 V)
        $volt = $f['voltage'] ?? null;
        if ($volt !== null && ctype_digit($volt) && (int) $volt >= 60) {
            $volt = rtrim(rtrim(number_format((int) $volt / 10, 1, '.', ''), '0'), '.');
        }

        return [
            'board'          => $f['board'] ?? 'MikroTik',
            'version'        => $f['version'] ?? null,
            'uptime'         => self::routerOsDuration($f['uptime'] ?? null),
            'cpu_load'       => $int('cpu-load'),
            'cpu_count'      => $int('cpu-count'),
            'memory_used'    => $totalMem ? round(100 - ($int('free-memory') ?? 0) * 100 / $totalMem) : null,
            'disk_used'      => $totalHdd ? round(100 - ($int('free-hdd-space') ?? 0) * 100 / $totalHdd) : null,
            'temperature'    => $f['temperature'] ?? null,
            'voltage'        => $volt,
            'firmware'       => $f['firmware'] ?? null,
            'firmware_newer' => isset($f['firmware'], $f['firmware-upgrade']) && $f['firmware'] !== $f['firmware-upgrade'] ? $f['firmware-upgrade'] : null,
            'uplinks'        => $uplinks,
            'dhcp_bound'     => $int('dhcp-bound'),
        ];
    }

    /** Script time "2w3d04:23:18" / "04:23:18" -> API form "2w3d4h23m18s" (what humanUptime reads). */
    public static function routerOsDuration(?string $t): ?string
    {
        if ($t === null || $t === '') {
            return null;
        }
        if (!preg_match('/^((?:\d+[wd])*)(\d+):(\d+):(\d+)/', $t, $m)) {
            return $t;
        }

        return $m[1] . (int) $m[2] . 'h' . (int) $m[3] . 'm' . (int) $m[4] . 's';
    }

    /** Keep what the router sent: the latest reading plus the last 60 for the speed chart. */
    public function recordStatus(array $status, array $rates = [], ?Carbon $now = null): void
    {
        $now = $now ?: Carbon::now();
        $old = $this->pushedStatus();
        $history = $old['history'] ?? [];
        $up = $status['uplinks'][0] ?? null;
        $history[] = ['at' => $now->timestamp, 'rx' => $up['rx_bps'] ?? null, 'tx' => $up['tx_bps'] ?? null];
        $history = array_slice($history, -60);

        // only the busiest devices are kept
        uasort($rates, fn ($a, $b) => ($b['down_bps'] + $b['up_bps']) <=> ($a['down_bps'] + $a['up_bps']));

        IspSetting::set(self::KEY_ROUTER_STATUS, json_encode([
            'at'      => $now->toDateTimeString(),
            'router'  => $status,
            'rates'   => array_slice($rates, 0, 20, true),
            'history' => $history,
        ]));
    }

    /** What the router sent last (see recordStatus), [] when nothing yet. */
    public function pushedStatus(): array
    {
        $data = json_decode((string) IspSetting::get(self::KEY_ROUTER_STATUS, ''), true);

        return is_array($data) ? $data : [];
    }

    public function setLastBlockedCount(int $count): void
    {
        IspSetting::set(self::KEY_LAST_BLOCKED, (string) $count);
    }

    public function lastSyncAt(): ?Carbon
    {
        $at = IspSetting::get(self::KEY_LAST_SYNC_AT);

        return $at ? Carbon::parse($at) : null;
    }

    public function lastSyncIp(): ?string
    {
        return IspSetting::get(self::KEY_LAST_SYNC_IP) ?: null;
    }

    /** Router counts as connected when it called within 3 sync intervals. */
    public function routerOnline(): bool
    {
        $at = $this->lastSyncAt();

        return $at !== null && $at->greaterThan(Carbon::now()->subMinutes($this->intervalMinutes() * 3));
    }

    /** The devices the router reported last time. */
    public function leases(): array
    {
        $data = json_decode((string) IspSetting::get(self::KEY_LEASES, '[]'), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Panel base URLs from the "urls" parameter of install.rsc, e.g.
     * "https://isp.example.com,http://192.168.10.25:8099": the router tries them in this order.
     * Only http(s) addresses are kept, at most 3, no trailing "/". Empty = none given.
     */
    public function parseBaseUrls(?string $param): array
    {
        $out = [];
        foreach (explode(',', (string) $param) as $url) {
            $url = rtrim(trim($url), '/');
            if ($url === '' || preg_match('/["$\\\\\s?#]/', $url)) {
                continue;
            }
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                continue;
            }
            $out[$url] = true;
            if (count($out) >= 3) {
                break;
            }
        }

        return array_keys($out);
    }

    /**
     * Script the router runs every few minutes. $fallbackUrls: more sync URLs, tried in order when
     * $syncUrl gives no good answer (e.g. the hosted panel first, the office PC after it).
     */
    public function routerScript(string $syncUrl, array $fallbackUrls = []): string
    {
        $clean = fn ($u) => str_replace(['\\', '"', '$'], '', (string) $u);
        $url = $clean($syncUrl);
        $all = array_values(array_unique(array_merge([$url], array_map($clean, $fallbackUrls))));
        $urlList = implode(';', array_map(fn ($u) => '"' . $u . '"', $all));
        $header = self::LIST_HEADER;
        $headerLen = strlen($header);
        $footer = self::LIST_FOOTER;
        $tag = self::RULE_TAG;
        $tagLen = strlen($tag);

        return self::lf(<<<RSC
# panel-sync v5 - made by the panel (Hotspot clients > MikroTik auto block).
# 1. Sends the DHCP leases and the per-device byte counters to the panel.
# 2. Blocks / unblocks devices with /ip firewall raw rules "{$tag}<MAC or IP>".
# 3. Keeps per-device byte counters: mangle chain "panel-q" (rules "panel-q <MAC> up|down"),
#    address-list "panel-q", and keeps those devices out of FastTrack so nothing is missed.
# 4. Speed packages: one simple queue "panel-s <client id>" per client, for all its devices.
# 5. Sends the router's health and internet line, and closes the open connections of devices
#    the panel asked to reset (a slow or stuck TV / camera then reconnects fresh).
:local url "{$url}"
# panels tried in this order: the first good answer is used
:local urls {{$urlList}}

:local body "#v5\\n#leases\\n"
:foreach l in=[/ip dhcp-server lease find] do={
  :do {
    :local mac [/ip dhcp-server lease get \$l mac-address]
    :local ip [/ip dhcp-server lease get \$l address]
    :local st [/ip dhcp-server lease get \$l status]
    :local host [/ip dhcp-server lease get \$l host-name]
    :set body (\$body . \$mac . "|" . \$ip . "|" . \$st . "|" . \$host . "\\n")
  } on-error={}
}
:set body (\$body . "#usage\\n")
:foreach r in=[/ip firewall mangle find where chain="panel-q"] do={
  :do {
    :set body (\$body . [/ip firewall mangle get \$r comment] . "|" . [/ip firewall mangle get \$r bytes] . "\\n")
  } on-error={}
}
# 5. Router health and internet line, for the Router dashboard of a panel that cannot reach the API.
:set body (\$body . "#status\\n")
:do { :set body (\$body . "version|" . [/system resource get version] . "\\n") } on-error={}
:do { :set body (\$body . "uptime|" . [/system resource get uptime] . "\\n") } on-error={}
:do { :set body (\$body . "cpu-load|" . [/system resource get cpu-load] . "\\n") } on-error={}
:do { :set body (\$body . "cpu-count|" . [/system resource get cpu-count] . "\\n") } on-error={}
:do { :set body (\$body . "free-memory|" . [/system resource get free-memory] . "\\n") } on-error={}
:do { :set body (\$body . "total-memory|" . [/system resource get total-memory] . "\\n") } on-error={}
:do { :set body (\$body . "free-hdd-space|" . [/system resource get free-hdd-space] . "\\n") } on-error={}
:do { :set body (\$body . "total-hdd-space|" . [/system resource get total-hdd-space] . "\\n") } on-error={}
:do { :set body (\$body . "board|" . [/system routerboard get model] . "\\n") } on-error={}
:do { :set body (\$body . "firmware|" . [/system routerboard get current-firmware] . "\\n") } on-error={}
:do { :set body (\$body . "firmware-upgrade|" . [/system routerboard get upgrade-firmware] . "\\n") } on-error={}
# health: RouterOS 6 has fields, RouterOS 7 one row per sensor (parsed at run time, so either works)
:do { :set body (\$body . "temperature|" . [[:parse ":return [/system health get temperature]"]] . "\\n") } on-error={ :do { :set body (\$body . "temperature|" . [[:parse ":return [/system health get [find name=temperature] value]"]] . "\\n") } on-error={} }
:do { :set body (\$body . "voltage|" . [[:parse ":return [/system health get voltage]"]] . "\\n") } on-error={ :do { :set body (\$body . "voltage|" . [[:parse ":return [/system health get [find name=voltage] value]"]] . "\\n") } on-error={} }
:do { :set body (\$body . "dhcp-bound|" . [:len [/ip dhcp-server lease find where status="bound"]] . "\\n") } on-error={}
:foreach i in=[/interface pppoe-client find] do={
  :do {
    :local n [/interface pppoe-client get \$i name]
    :local run [/interface pppoe-client get \$i running]
    :local line ("uplink|" . \$n . "|" . \$run . "|" . [/interface pppoe-client get \$i disabled])
    :if (\$run) do={
      :do {
        :local m [/interface pppoe-client monitor \$i once as-value]
        :set line (\$line . "|" . (\$m->"uptime") . "|" . (\$m->"local-address"))
      } on-error={ :set line (\$line . "||") }
      :do {
        :local t [/interface monitor-traffic \$n once as-value]
        :set line (\$line . "|" . (\$t->"rx-bits-per-second") . "|" . (\$t->"tx-bits-per-second"))
      } on-error={ :set line (\$line . "||") }
    }
    :set body (\$body . \$line . "\\n")
  } on-error={}
}

:local ok false
:local data ""
:foreach u in=\$urls do={
  :if (!\$ok) do={
    :local got ""
    :local fetched false
    :do {
      :local res [/tool fetch url=\$u http-method=post http-data=\$body output=user as-value]
      :if ((\$res->"status") = "finished") do={
        :set got (\$res->"data")
        :set fetched true
      }
    } on-error={
      :log warning ("panel-sync: not reachable: " . \$u)
    }
    :if (\$fetched) do={
      :if ([:pick \$got 0 {$headerLen}] != "{$header}") do={
        :log warning ("panel-sync: unexpected answer from " . \$u)
      } else={
        :if ([:typeof [:find \$got "{$footer}"]] != "num") do={
          :log warning ("panel-sync: answer was cut off from " . \$u)
        } else={
          :set data \$got
          :set ok true
        }
      }
    }
  }
}
:if (!\$ok) do={
  :log warning "panel-sync: no panel answered, blocks left as they are"
}

:if (\$ok) do={
  :local want [:toarray ""]
  :local meter [:toarray ""]
  :local meterSent false
  :local speedSent false
  :local speedLimit [:toarray ""]
  :local speedTarget [:toarray ""]
  :local resetList [:toarray ""]
  :local mode "block"
  :local pos 0
  :local len [:len \$data]
  :while (\$pos < \$len) do={
    :local eol [:find \$data "\\n" \$pos]
    :if ([:typeof \$eol] != "num") do={ :set eol \$len }
    :local line [:pick \$data \$pos \$eol]
    :set pos (\$eol + 1)
    :if (\$line = "#meter") do={ :set mode "meter"; :set meterSent true }
    :if (\$line = "#speed") do={ :set mode "speed"; :set speedSent true }
    :if (\$line = "#reset") do={ :set mode "reset" }
    :if ([:len \$line] > 0 && [:pick \$line 0 1] != "#") do={
      :if (\$mode = "block") do={ :set (\$want->\$line) true }
      :if (\$mode = "meter") do={ :set (\$meter->\$line) true }
      :if (\$mode = "reset") do={ :set (\$resetList->\$line) true }
      :if (\$mode = "speed") do={
        # "panel-s <client id>|<Mbps>|<MAC>"
        :local p1 [:find \$line "|"]
        :local name [:pick \$line 0 \$p1]
        :local rest [:pick \$line (\$p1 + 1) [:len \$line]]
        :local p2 [:find \$rest "|"]
        :set (\$speedLimit->\$name) [:pick \$rest 0 \$p2]
        :local mac [:pick \$rest (\$p2 + 1) [:len \$rest]]
        :foreach l in=[/ip dhcp-server lease find where mac-address=\$mac] do={
          :local ip [:tostr [/ip dhcp-server lease get \$l address]]
          :if ([:typeof (\$speedTarget->\$name)] = "str") do={
            :set (\$speedTarget->\$name) ((\$speedTarget->\$name) . "," . \$ip . "/32")
          } else={
            :set (\$speedTarget->\$name) (\$ip . "/32")
          }
        }
      }
    }
  }

  # --- blocking ---
  :foreach r in=[/ip firewall raw find where comment~"^{$tag}"] do={
    :local c [/ip firewall raw get \$r comment]
    :local v [:pick \$c {$tagLen} [:len \$c]]
    :if ([:typeof (\$want->\$v)] != "bool") do={
      /ip firewall raw remove \$r
      :log info ("panel-sync: unblocked " . \$v)
    }
  }

  :foreach v,x in=\$want do={
    :if ([:len [/ip firewall raw find where comment=("{$tag}" . \$v)]] = 0) do={
      :if ([:len \$v] = 17) do={
        /ip firewall raw add chain=prerouting action=drop src-mac-address=\$v dst-address-type=!local comment=("{$tag}" . \$v)
        :foreach l in=[/ip dhcp-server lease find where mac-address=\$v] do={
          :do {
            :local ip [/ip dhcp-server lease get \$l address]
            /ip firewall connection remove [find where src-address~("^" . \$ip . ":")]
          } on-error={}
        }
      } else={
        /ip firewall raw add chain=prerouting action=drop src-address=\$v dst-address-type=!local comment=("{$tag}" . \$v)
        :do {
          /ip firewall connection remove [find where src-address~("^" . \$v . ":")]
        } on-error={}
      }
      :log info ("panel-sync: blocked " . \$v)
    }
  }

  # --- connection reset asked for in the panel: close the device's open connections ---
  :foreach v,x in=\$resetList do={
    :local ips [:toarray ""]
    :if ([:len \$v] = 17) do={
      :foreach l in=[/ip dhcp-server lease find where mac-address=\$v] do={
        :set ips (\$ips, [:tostr [/ip dhcp-server lease get \$l address]])
      }
    } else={
      :set ips (\$ips, \$v)
    }
    :foreach ip in=\$ips do={
      :do {
        /ip firewall connection remove [find where src-address~("^" . \$ip . ":")]
        /ip firewall connection remove [find where dst-address~("^" . \$ip . ":")]
      } on-error={}
    }
    :log info ("panel-sync: connections reset for " . \$v)
  }

  # --- data usage meters ---
  :if (\$meterSent) do={
    # forget devices the panel no longer meters
    :foreach r in=[/ip firewall mangle find where chain="panel-q"] do={
      :local c [/ip firewall mangle get \$r comment]
      :local k [:pick \$c 8 25]
      :if ([:typeof (\$meter->\$k)] != "bool") do={ /ip firewall mangle remove \$r }
    }
    :foreach a in=[/ip firewall address-list find where list="panel-q"] do={
      :local k [/ip firewall address-list get \$a comment]
      :if ([:typeof (\$meter->\$k)] != "bool") do={ /ip firewall address-list remove \$a }
    }

    :foreach m,x in=\$meter do={
      :local ip ""
      :foreach l in=[/ip dhcp-server lease find where mac-address=\$m] do={
        :set ip [:tostr [/ip dhcp-server lease get \$l address]]
      }
      :if ([:len \$ip] > 0) do={
        :local a [/ip firewall address-list find where list="panel-q" comment=\$m]
        :if ([:len \$a] = 0) do={
          /ip firewall address-list add list=panel-q address=\$ip comment=\$m
        } else={
          :if ([:tostr [/ip firewall address-list get [:pick \$a 0] address]] != \$ip) do={ /ip firewall address-list set [:pick \$a 0] address=\$ip }
        }
        :local up [/ip firewall mangle find where chain="panel-q" comment=("panel-q " . \$m . " up")]
        :if ([:len \$up] = 0) do={
          /ip firewall mangle add chain=panel-q action=passthrough src-address=\$ip comment=("panel-q " . \$m . " up")
        } else={
          :if ([:tostr [/ip firewall mangle get [:pick \$up 0] src-address]] != \$ip) do={ /ip firewall mangle set [:pick \$up 0] src-address=\$ip }
        }
        :local down [/ip firewall mangle find where chain="panel-q" comment=("panel-q " . \$m . " down")]
        :if ([:len \$down] = 0) do={
          /ip firewall mangle add chain=panel-q action=passthrough dst-address=\$ip comment=("panel-q " . \$m . " down")
        } else={
          :if ([:tostr [/ip firewall mangle get [:pick \$down 0] dst-address]] != \$ip) do={ /ip firewall mangle set [:pick \$down 0] dst-address=\$ip }
        }
      }
    }

    # send metered traffic through the panel-q chain (once)
    :if ([:len [/ip firewall mangle find where comment="panel-q jump up"]] = 0) do={
      /ip firewall mangle add chain=forward action=jump jump-target=panel-q src-address-list=panel-q comment="panel-q jump up"
    }
    :if ([:len [/ip firewall mangle find where comment="panel-q jump down"]] = 0) do={
      /ip firewall mangle add chain=forward action=jump jump-target=panel-q dst-address-list=panel-q comment="panel-q jump down"
    }

    # FastTrack skips mangle: keep metered devices out of it (once, only if FastTrack is used)
    :local ft [/ip firewall filter find where action=fasttrack-connection]
    :if ([:len \$ft] > 0 && [:len [/ip firewall filter find where comment="panel-q no-fasttrack"]] = 0) do={
      /ip firewall filter add chain=forward action=accept connection-state=established,related src-address-list=panel-q comment="panel-q no-fasttrack" place-before=[:pick \$ft 0]
      /ip firewall filter add chain=forward action=accept connection-state=established,related dst-address-list=panel-q comment="panel-q no-fasttrack" place-before=[:pick \$ft 0]
    }
  }

  # --- speed packages: one simple queue per client, all its devices together ---
  :if (\$speedSent) do={
    :foreach q in=[/queue simple find where name~"^panel-s "] do={
      :local n [/queue simple get \$q name]
      :if ([:typeof (\$speedTarget->\$n)] != "str") do={ /queue simple remove \$q }
    }
    :foreach n,t in=\$speedTarget do={
      :local mbps (\$speedLimit->\$n)
      :local lim (\$mbps . "M/" . \$mbps . "M")
      :local q [/queue simple find where name=\$n]
      :if ([:len \$q] = 0) do={
        :local first [/queue simple find where dynamic=no]
        :if ([:len \$first] > 0) do={
          :do {
            /queue simple add name=\$n target=\$t max-limit=\$lim comment="panel speed package" place-before=[:pick \$first 0]
          } on-error={
            /queue simple add name=\$n target=\$t max-limit=\$lim comment="panel speed package"
          }
        } else={
          /queue simple add name=\$n target=\$t max-limit=\$lim comment="panel speed package"
        }
        :log info ("panel-sync: speed " . \$n . " = " . \$mbps . " Mbps")
      } else={
        /queue simple set \$q target=\$t max-limit=\$lim
      }
    }
  }
}

RSC
        );
    }

    /**
     * .rsc file for /import: (re)creates the "panel-sync" script and its scheduler, then runs it once.
     */
    public function installScript(string $syncUrl, array $fallbackUrls = []): string
    {
        $source = $this->routerOsString($this->routerScript($syncUrl, $fallbackUrls));
        $interval = $this->intervalMinutes() . 'm';

        return self::lf(<<<RSC
# Panel <-> MikroTik auto block installer
/system scheduler remove [find name="panel-sync"]
/system script remove [find name="panel-sync"]
/system script add name="panel-sync" policy=read,write,policy,test source="{$source}"
/system scheduler add name="panel-sync" interval={$interval} start-time=startup policy=read,write,policy,test on-event="/system script run panel-sync"
:log info "panel-sync installed"
/system script run panel-sync

RSC
        );
    }

    /**
     * One line to paste into the MikroTik terminal. $otherBases: the other panel addresses of the
     * script (an office PC among them gets its DHCP address pinned too).
     */
    public function installCommand(string $installUrl, array $otherBases = []): string
    {
        $url = str_replace(['\\', '"', '$'], '', $installUrl);
        $command = '/tool fetch url="' . $url . '" dst-path=panel-sync-install.rsc; :delay 2s; /import file-name=panel-sync-install.rsc; /file remove [find name="panel-sync-install.rsc"]';

        // Panel on a PC in the office: pin that PC's DHCP address so the link keeps working.
        $pins = [];
        foreach (array_merge([$url], $otherBases) as $base) {
            if ($ip = $this->privateIpOf((string) $base)) {
                $pins[$ip] = true;
            }
        }
        foreach (array_reverse(array_keys($pins)) as $ip) {
            $command = ':do { /ip dhcp-server lease make-static [find where address=' . $ip . ' dynamic=yes] } on-error={}; ' . $command;
        }

        return $command;
    }

    /** The router files are sent with plain LF line ends, whatever this PHP file uses. */
    private static function lf(string $text): string
    {
        return str_replace("\r\n", "\n", $text);
    }

    /** Escape text for a double-quoted RouterOS string. */
    public function routerOsString(string $text): string
    {
        $text = str_replace("\r", '', $text);

        return strtr($text, [
            '\\' => '\\\\',
            '"'  => '\\"',
            '$'  => '\\$',
            '?'  => '\\?',
            "\n" => '\\n',
            "\t" => '\\t',
        ]);
    }
}

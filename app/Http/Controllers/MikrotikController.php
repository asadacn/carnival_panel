<?php

namespace App\Http\Controllers;

use App\Models\HotspotClient;
use App\Models\HotspotClientDevice;
use App\Services\MikrotikSyncService;
use App\Services\MikrotikUsageService;
use Flash;
use Illuminate\Http\Request;

/**
 * Hotspot clients > MikroTik auto block: setup, status and linking router devices to clients.
 */
class MikrotikController extends AppBaseController
{
    private $sync;
    private $usage;

    public function __construct(MikrotikSyncService $sync, MikrotikUsageService $usage)
    {
        $this->sync = $sync;
        $this->usage = $usage;
    }

    public function index(Request $request)
    {
        $token = $this->sync->token();
        // opened from the hosted domain: remember it, so the router follows the domain by itself
        $this->sync->rememberPublicUrl(url('/'));
        // the router tries these in order: hosted (public) address first, then the office PC
        $bases = $this->sync->routerBases(url('/'));
        $base = $bases[0];
        $syncUrls = array_map(fn ($b) => $b . '/api/mikrotik/' . $token . '/sync', $bases);
        $syncUrl = $syncUrls[0];
        $installUrl = $base . '/api/mikrotik/' . $token . '/install.rsc';
        $grace = $this->sync->graceHours();

        $clients = HotspotClient::query()->with('devices')->withCount(['extensions as extensions_recent_count' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30))])->orderBy('name')->get();

        // MAC / IP -> client, to show which router device belongs to whom
        $byId = [];
        foreach ($clients as $client) {
            foreach ($this->sync->identifiers($client) as $id) {
                $byId[$id] = $client;
            }
        }

        $blocked = $this->sync->blockedEntries();
        $blockedSet = array_flip($blocked);

        $unknown = $this->sync->unknownDevices();
        $allowedDevices = $this->sync->allowedDevices();
        $pcIps = array_flip($this->sync->panelPcIps());

        $devices = [];
        $listed = [];
        foreach ($this->sync->leases() as $lease) {
            $client = $byId[$lease['mac']] ?? ($lease['ip'] ? ($byId[$lease['ip']] ?? null) : null);
            $lease['client'] = $client;
            $lease['blocked'] = isset($blockedSet[$lease['mac']]) || ($lease['ip'] && isset($blockedSet[$lease['ip']]));
            $lease['unknown'] = isset($unknown[$lease['mac']]);
            $lease['allowed'] = $allowedDevices[$lease['mac']] ?? null;
            $lease['panel_pc'] = !$client && $lease['ip'] && isset($pcIps[$lease['ip']]);
            $lease['offline'] = false;
            $devices[] = $lease;
            $listed[$lease['mac']] = true;
        }
        // blocked new devices that lost their lease: still blocked, still linkable
        foreach ($unknown as $mac => $d) {
            if (!isset($listed[$mac])) {
                $devices[] = ['mac' => $mac, 'ip' => $d['ip'], 'status' => 'not on the router now', 'host' => $d['host'], 'client' => null,
                              'blocked' => isset($blockedSet[$mac]), 'unknown' => true, 'allowed' => null, 'panel_pc' => false, 'offline' => true];
            }
        }
        // devices nobody owns yet first (new ones on top): those are the ones to link
        usort($devices, function ($a, $b) {
            $rank = fn ($d) => $d['client'] ? 2 : ($d['unknown'] ? 0 : 1);

            return [$rank($a), $a['ip'] ? ip2long($a['ip']) : PHP_INT_MAX]
               <=> [$rank($b), $b['ip'] ? ip2long($b['ip']) : PHP_INT_MAX];
        });

        $withDevice = $clients->filter(fn ($c) => count($this->sync->identifiers($c)) > 0);
        $withoutDevice = $clients->filter(fn ($c) => count($this->sync->identifiers($c)) === 0);
        $blockedClients = $withDevice->filter(fn ($c) => !$c->internetAllowed($grace));

        return view('mikrotik.index', [
            'enabled'        => $this->sync->enabled(),
            'grace'          => $grace,
            'interval'       => $this->sync->intervalMinutes(),
            'lastSyncAt'     => $this->sync->lastSyncAt(),
            'lastSyncIp'     => $this->sync->lastSyncIp(),
            'routerOnline'   => $this->sync->routerOnline(),
            'installCommand' => $this->sync->installCommand($installUrl, array_slice($bases, 1)),
            'routerScript'   => $this->sync->routerScript($syncUrl, array_slice($syncUrls, 1)),
            'syncUrl'        => $syncUrl,
            'routerBases'    => $bases,
            'panelUrl'       => $this->sync->panelUrl(),
            'siteUrl'        => rtrim(url('/'), '/'),
            'baseLocalOnly'  => $this->sync->isLocalOnlyUrl($base),
            'lanAddresses'   => $this->sync->lanAddresses(),
            'devices'        => $devices,
            'blocked'        => $blocked,
            'blockedClients' => $blockedClients,
            'withDevice'     => $withDevice,
            'withoutDevice'  => $withoutDevice,
            'linkableClients'=> $clients,
            'usageTotals'    => $this->usage->totals(array_column($devices, 'mac')),
            'api'            => $this->usage->apiSettings(),
            'apiConfigured'  => $this->usage->apiConfigured(),
            'apiHostGuess'   => $this->sync->lastSyncIp() ?: '192.168.10.1',
            'fupMbps'        => $this->sync->fupMbps(),
            'monthUsage'     => $this->sync->monthUsageByClient(),
            'oldScript'      => in_array(\App\Models\IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION), ['1', '2', '3', '4'], true),
            'pcIp'           => $this->pcIp(),
            'apiAllowList'   => $this->usage->allowedAddressList($this->pcIp()),
            'blockUnknown'   => $this->sync->blockUnknown(),
            'unknown'        => $unknown,
            'allowedDevices' => $allowedDevices,
        ]);
    }

    /** "Block new devices" on / off. Turning it on can first allow the devices that are on the router now. */
    public function blockUnknown(Request $request)
    {
        $request->validate(['on' => 'required|boolean', 'allow_current' => 'nullable|boolean']);

        if (!$request->boolean('on')) {
            $this->sync->setBlockUnknown(false);
            Flash::success('New devices are not blocked any more: a device that belongs to nobody gets internet (from the next router sync).');

            return redirect()->route('mikrotik.index');
        }

        $allowed = $this->sync->setBlockUnknown(true, $request->boolean('allow_current'));
        $waiting = count($this->sync->unknownDevices());
        Flash::success('Block new devices is ON. '
            . ($allowed ? "{$allowed} device(s) on the router now were put on the allowed list. " : '')
            . ($waiting ? "{$waiting} device(s) that belong to nobody lose internet on the next sync, until you link or allow them." : 'From now on a new device gets internet only after you link it to a client or allow it.'));

        return redirect()->route('mikrotik.index');
    }

    /** Always let a device through without a client (office PC, staff phone, the router's own gear). */
    public function allow(Request $request)
    {
        $request->merge(['mac' => HotspotClient::normalizeMac($request->input('mac'))]);
        $data = $request->validate([
            'mac'  => ['required', 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/'],
            'name' => 'nullable|string|max:60',
        ]);

        if (HotspotClientDevice::where('mac', $data['mac'])->exists()) {
            Flash::error("{$data['mac']} belongs to a client: unlink it first if it should be allowed without a client.");

            return redirect()->route('mikrotik.index');
        }

        $this->sync->allowDevice($data['mac'], $data['name'] ?? null);
        Flash::success("{$data['mac']}" . (!empty($data['name']) ? " ({$data['name']})" : '') . ' is allowed: it gets internet without a client (from the next router sync).');

        return redirect()->route('mikrotik.index');
    }

    public function disallow(Request $request)
    {
        $mac = (string) HotspotClient::normalizeMac($request->input('mac'));

        if (!$this->sync->disallowDevice($mac)) {
            Flash::error('That device is not on the allowed list.');
        } else {
            Flash::success("{$mac} removed from the allowed list."
                . ($this->sync->blockUnknown() ? ' It loses internet on the next router sync (block new devices is on).' : ''));
        }

        return redirect()->route('mikrotik.index');
    }

    /**
     * This PC's address as the router sees it: the saved panel address if it is an IP, else the LAN
     * address in the same /24 as the router, else the first LAN address.
     */
    private function pcIp(): string
    {
        $host = (string) parse_url($this->sync->panelUrl(), PHP_URL_HOST);
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $host;
        }

        $lan = $this->sync->lanAddresses();
        $router = (string) $this->sync->lastSyncIp();
        foreach ($lan as $ip) {
            if ($router !== '' && substr($ip, 0, strrpos($ip, '.')) === substr($router, 0, (int) strrpos($router, '.'))) {
                return $ip;
            }
        }

        return $lan[0] ?? '192.168.10.25';
    }

    /** Live speed of every metered device (polled by the pages every few seconds). */
    public function live()
    {
        try {
            $rates = $this->usage->liveRates();
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'at' => now()->toIso8601String(), 'devices' => $rates]);
    }

    /** MikroTik API login for live speed; "Save & test" tries it right away. */
    public function saveApi(Request $request)
    {
        $data = $request->validate([
            'api_host'     => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'api_port'     => 'required|integer|min:1|max:65535',
            'api_user'     => 'required|string|max:60',
            'api_password' => 'nullable|string|max:200',
            'api_public_host' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'api_server_ip'   => 'nullable|ipv4',
        ]);

        // empty password field = keep the saved one; the two hosted-panel fields are saved as typed
        // (left out of the form = keep, so an older form does not clear them)
        $password = $request->filled('api_password') ? (string) $data['api_password'] : null;
        $publicHost = $request->has('api_public_host') ? (string) ($data['api_public_host'] ?? '') : null;
        $serverIp = $request->has('api_server_ip') ? (string) ($data['api_server_ip'] ?? '') : null;
        $this->usage->saveApiSettings($data['api_host'], (int) $data['api_port'], $data['api_user'], $password, $publicHost, $serverIp);

        try {
            $api = $this->usage->api();
            $meters = count($this->usage->readCounters($api));
            $api->close();
            $via = $this->usage->apiSettings()['host'];
            Flash::success("Connected to the MikroTik API at {$via}. {$meters} usage counters found"
                . ($meters ? '.' : ' yet (they appear after the router\'s next sync with the new script).'));
        } catch (\Throwable $e) {
            Flash::error('Saved, but the test failed (router address used by this panel: '
                . ($this->usage->apiSettings()['host'] ?: '-') . '): ' . $e->getMessage());
        }

        return redirect()->route('mikrotik.index');
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'enabled'     => 'nullable|boolean',
            'panel_url'   => ['nullable', 'string', 'max:200', 'regex:#^https?://[^\s/"$]+/?$#i'],
            'grace_hours' => 'required|integer|min:0|max:720',
            'interval'    => 'required|integer|min:1|max:60',
            'fup_mbps'    => 'nullable|integer|min:1|max:1000',
        ]);

        $this->sync->saveSettings($request->boolean('enabled'), (int) $data['grace_hours'], (int) $data['interval']);
        $this->sync->savePanelUrl($data['panel_url'] ?? '');
        if (!empty($data['fup_mbps'])) {
            $this->sync->saveFupMbps((int) $data['fup_mbps']);
        }

        Flash::success('MikroTik auto block settings saved.'
            . ($request->boolean('enabled') ? '' : ' Blocking is OFF: the router will let every device through on its next sync.'));

        return redirect()->route('mikrotik.index');
    }

    public function regenerateToken()
    {
        $this->sync->regenerateToken();

        Flash::warning('New secret link made. The old one stops working now: paste the new install command into the MikroTik terminal.');

        return redirect()->route('mikrotik.index');
    }

    /** Add a device the router reported to a hotspot client (a client may have several). */
    public function link(Request $request)
    {
        $request->merge(['mac' => HotspotClient::normalizeMac($request->input('mac'))]);
        $data = $request->validate([
            'mac'       => ['required', 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/'],
            'client_id' => 'required|integer|exists:hotspot_clients,id',
        ]);

        $client = HotspotClient::findOrFail($data['client_id']);
        $existing = HotspotClientDevice::with('client')->where('mac', $data['mac'])->first();
        $movedFrom = $existing && (int) $existing->hotspot_client_id !== (int) $client->id && $existing->client
            ? $existing->client->name : null;

        // one device belongs to one client: linking moves it
        HotspotClientDevice::updateOrCreate(['mac' => $data['mac']], ['hotspot_client_id' => $client->id]);
        $this->sync->disallowDevice($data['mac']);   // now the client's package decides, not the allowed list

        $state = $client->internetAllowed($this->sync->graceHours())
            ? 'internet stays ON until ' . ($client->expires_at ? $client->expires_at->format('d M Y') : '-')
            : 'internet will be BLOCKED on the next sync (package expired / not active)';

        Flash::success("Device {$data['mac']} linked to {$client->name}"
            . ($movedFrom ? " (moved from {$movedFrom})" : '')
            . ": {$state}.");

        return redirect()->route('mikrotik.index');
    }

    /** Take a device away from its client: the router stops managing it. */
    public function unlink(Request $request)
    {
        $mac = HotspotClient::normalizeMac($request->input('mac'));
        $device = HotspotClientDevice::with('client')->where('mac', (string) $mac)->first();

        if (!$device) {
            Flash::error('That device is not linked to anyone.');
        } else {
            $name = $device->client ? $device->client->name : 'its client';
            $device->delete();
            Flash::success("Device {$mac} removed from {$name}. "
                . ($this->sync->blockUnknown()
                    ? 'It now belongs to nobody, so it gets NO internet from the next sync (block new devices is on). Allow it if it should stay on.'
                    : 'The router lets it through from the next sync.'));
        }

        return redirect()->route('mikrotik.index');
    }
}

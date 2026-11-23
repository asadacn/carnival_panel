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
        $base = $this->sync->routerBaseUrl(url('/'));
        $syncUrl = $base . '/api/mikrotik/' . $token . '/sync';
        $installUrl = $base . '/api/mikrotik/' . $token . '/install.rsc';
        $grace = $this->sync->graceHours();

        $clients = HotspotClient::query()->with('devices')->orderBy('name')->get();

        // MAC / IP -> client, to show which router device belongs to whom
        $byId = [];
        foreach ($clients as $client) {
            foreach ($this->sync->identifiers($client) as $id) {
                $byId[$id] = $client;
            }
        }

        $blocked = $this->sync->blockedEntries();
        $blockedSet = array_flip($blocked);

        $devices = [];
        foreach ($this->sync->leases() as $lease) {
            $client = $byId[$lease['mac']] ?? ($lease['ip'] ? ($byId[$lease['ip']] ?? null) : null);
            $lease['client'] = $client;
            $lease['blocked'] = isset($blockedSet[$lease['mac']]) || ($lease['ip'] && isset($blockedSet[$lease['ip']]));
            $devices[] = $lease;
        }
        // devices nobody owns yet first: those are the ones to link
        usort($devices, function ($a, $b) {
            return [$a['client'] ? 1 : 0, $a['ip'] ? ip2long($a['ip']) : PHP_INT_MAX]
               <=> [$b['client'] ? 1 : 0, $b['ip'] ? ip2long($b['ip']) : PHP_INT_MAX];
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
            'installCommand' => $this->sync->installCommand($installUrl),
            'routerScript'   => $this->sync->routerScript($syncUrl),
            'syncUrl'        => $syncUrl,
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
            'oldScript'      => in_array(\App\Models\IspSetting::get(MikrotikSyncService::KEY_SCRIPT_VERSION), ['1', '2'], true),
            'pcIp'           => $this->pcIp(),
        ]);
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
        ]);

        // empty password field = keep the saved one
        $password = $request->filled('api_password') ? (string) $data['api_password'] : null;
        $this->usage->saveApiSettings($data['api_host'], (int) $data['api_port'], $data['api_user'], $password);

        try {
            $api = $this->usage->api();
            $meters = count($this->usage->readCounters($api));
            $api->close();
            Flash::success("Connected to the MikroTik API. {$meters} usage counters found"
                . ($meters ? '.' : ' yet (they appear after the router\'s next sync with the new script).'));
        } catch (\Throwable $e) {
            Flash::error('Saved, but the test failed: ' . $e->getMessage());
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
        ]);

        $this->sync->saveSettings($request->boolean('enabled'), (int) $data['grace_hours'], (int) $data['interval']);
        $this->sync->savePanelUrl($data['panel_url'] ?? '');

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
            Flash::success("Device {$mac} removed from {$name}. The router lets it through from the next sync.");
        }

        return redirect()->route('mikrotik.index');
    }
}

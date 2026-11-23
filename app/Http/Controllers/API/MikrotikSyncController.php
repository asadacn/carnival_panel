<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\MikrotikSyncService;
use Illuminate\Http\Request;

/**
 * Endpoints the MikroTik itself calls (no login; the secret token in the URL is the key).
 */
class MikrotikSyncController extends Controller
{
    private $sync;

    public function __construct(MikrotikSyncService $sync)
    {
        $this->sync = $sync;
    }

    /** Router check-in: body = its DHCP leases, answer = the MACs / IPs to block. */
    public function sync(Request $request, string $token)
    {
        if (!$this->sync->tokenMatches($token)) {
            abort(404);
        }

        $entries = $this->sync->blockedEntries();
        $body = (string) $request->getContent();

        if ($request->isMethod('post')) {
            $this->sync->recordCheckIn($body, $request->ip(), count($entries));
            // the page warns when the router still runs the old script (no data usage meters)
            \App\Models\IspSetting::set(MikrotikSyncService::KEY_SCRIPT_VERSION, (string) $this->sync->scriptVersion($body));
        }

        // only the v2 script understands the #meter part (v1 would block those devices)
        $version = $this->sync->scriptVersion($body);
        $meter = $version >= 2 ? $this->sync->meterMacs() : null;
        $speed = $version >= 3 ? $this->sync->speedLines() : null;

        return response($this->sync->blockListText($entries, $meter, $speed), 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }

    /** .rsc the router /imports once to install the script + scheduler. */
    public function install(Request $request, string $token)
    {
        if (!$this->sync->tokenMatches($token)) {
            abort(404);
        }

        $syncUrl = $this->sync->routerBaseUrl(url('/')) . '/api/mikrotik/' . $token . '/sync';

        return response($this->sync->installScript($syncUrl), 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }
}

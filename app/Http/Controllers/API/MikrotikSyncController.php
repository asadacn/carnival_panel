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

        $body = (string) $request->getContent();

        if ($request->isMethod('post')) {
            // leases first, so a device that just appeared is already on this answer's block list
            $this->sync->recordCheckIn($body, $request->ip(), 0);
            // the page warns when the router still runs the old script (no data usage meters)
            \App\Models\IspSetting::set(MikrotikSyncService::KEY_SCRIPT_VERSION, (string) $this->sync->scriptVersion($body));

            // daily config backup: started in the background, so the router's answer is not delayed
            $backups = app(\App\Services\MikrotikBackupService::class);
            if ($backups->due()) {
                try {
                    $backups->startInBackground();
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // client SMS + owner alerts, in the background (at most every few minutes)
            try {
                app(\App\Services\HotspotNotifier::class)->kickIfDue('router');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $entries = $this->sync->blockedEntries();
        if ($request->isMethod('post')) {
            $this->sync->setLastBlockedCount(count($entries));
        }

        // only the v2 script understands the #meter part (v1 would block those devices)
        $version = $this->sync->scriptVersion($body);
        $meter = $version >= 2 ? $this->sync->meterMacs() : null;
        $speed = $version >= 3 ? $this->sync->speedLines() : null;
        // "Reset connection" from the client page: only v5 understands #reset, and only a check-in takes it
        $reset = $version >= MikrotikSyncService::RESET_SCRIPT_VERSION && $request->isMethod('post') ? $this->sync->pendingResetEntries() : null;
        if ($reset) {
            $this->sync->markResetsSent();
        }

        return response($this->sync->blockListText($entries, $meter, $speed, $reset), 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }

    /** The panel's SSH public key, for "/user ssh-keys import" on the router (config backups). */
    public function backupKey(string $token)
    {
        if (!$this->sync->tokenMatches($token)) {
            abort(404);
        }

        return response(app(\App\Services\MikrotikBackupService::class)->publicKey() . "\n", 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }

    /** .rsc the router /imports once to install the script + scheduler. */
    public function install(Request $request, string $token)
    {
        if (!$this->sync->tokenMatches($token)) {
            abort(404);
        }

        // panels tried in this order: the hosted (public) address first, then the office PC.
        // ?urls=https://isp.example.com,http://192.168.10.25:8099 overrides the list.
        $this->sync->rememberPublicUrl(url('/'));
        $bases = $this->sync->parseBaseUrls($request->query('urls')) ?: $this->sync->routerBases(url('/'));
        $syncUrls = array_map(fn ($base) => $base . '/api/mikrotik/' . $token . '/sync', $bases);

        return response($this->sync->installScript(array_shift($syncUrls), $syncUrls), 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }
}

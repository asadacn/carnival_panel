<?php

namespace App\Http\Controllers;

use App\Models\HotspotClient;
use App\Models\HotspotClientDevice;
use App\Services\MikrotikBackupService;
use App\Services\MikrotikDashboardService;
use App\Services\MikrotikSyncService;
use App\Services\MikrotikUsageService;
use Flash;
use Illuminate\Support\Facades\DB;

/**
 * Router dashboard (health, uplink, top users) and the daily config backups.
 */
class MikrotikDashboardController extends AppBaseController
{
    private $sync;
    private $usage;
    private $backups;

    public function __construct(MikrotikSyncService $sync, MikrotikUsageService $usage, MikrotikBackupService $backups)
    {
        $this->sync = $sync;
        $this->usage = $usage;
        $this->backups = $backups;
    }

    public function index()
    {
        $grace = $this->sync->graceHours();
        $clients = HotspotClient::with('devices')->get();
        $withDevice = $clients->filter(fn ($c) => count($this->sync->identifiers($c)) > 0);
        $monthUsage = $this->sync->monthUsageByClient();

        $topMonth = DB::table('hotspot_device_usage')
            ->where('date', '>=', now()->startOfMonth()->toDateString())
            ->whereNotNull('hotspot_client_id')
            ->groupBy('hotspot_client_id')
            ->selectRaw('hotspot_client_id, SUM(bytes_down) as down, SUM(bytes_up) as up, SUM(bytes_down + bytes_up) as total')
            ->orderByDesc('total')->limit(10)->get();
        $names = $clients->pluck('name', 'id');

        $token = $this->sync->token();
        $base = $this->sync->routerBaseUrl(url('/'));
        $pcIp = (string) parse_url($base, PHP_URL_HOST);

        // what the panel's router login may do (read passwords? change things?)
        $login = null;
        if ($this->usage->apiConfigured()) {
            try {
                $login = app(MikrotikDashboardService::class)->loginCheck();
            } catch (\Throwable $e) {
                $login = null;
            }
        }

        return view('mikrotik.dashboard', [
            'login'         => $login,
            'apiConfigured' => $this->usage->apiConfigured(),
            'api'           => $this->usage->apiSettings(),
            'routerOnline'  => $this->sync->routerOnline(),
            'lastSyncAt'    => $this->sync->lastSyncAt(),
            'counts'        => [
                'clients'    => $clients->count(),
                'devices'    => $withDevice->count(),
                'blocked'    => $this->sync->enabled() ? $withDevice->filter(fn ($c) => !$c->internetAllowed($grace))->count() : 0,
                'pay_later'  => $clients->filter(fn ($c) => $c->onExtension())->count(),
                'over_limit' => $clients->filter(fn ($c) => $this->sync->overDataCap($c, (int) ($monthUsage[$c->id] ?? 0)))->count(),
            ],
            'topMonth'      => $topMonth,
            'names'         => $names,
            'backups'       => $this->backups->list(),
            'backupLastOk'  => $this->backups->lastOk(),
            'backupError'   => $this->backups->lastError(),
            'backupKeyUrl'  => $base . '/api/mikrotik/' . $token . '/backup-key.pub',
            'pcIp'          => filter_var($pcIp, FILTER_VALIDATE_IP) ? $pcIp : '192.168.10.25',
        ]);
    }

    /** Router health + uplink + who uses the most right now (polled every few seconds). */
    public function data(MikrotikDashboardService $dashboard)
    {
        try {
            $snap = $dashboard->snapshot();
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }

        $top = [];
        try {
            $rates = $this->usage->liveRates();
            $owners = HotspotClientDevice::with('client')->whereIn('mac', array_keys($rates))->get()->keyBy('mac');
            foreach ($rates as $mac => $r) {
                $total = (int) ($r['down_bps'] ?? 0) + (int) ($r['up_bps'] ?? 0);
                $owner = $owners[$mac]->client ?? null;
                $top[] = ['mac' => $mac, 'client' => $owner ? $owner->name : null, 'client_id' => $owner ? $owner->id : null,
                          'down_bps' => $r['down_bps'], 'up_bps' => $r['up_bps'], 'total' => $total];
            }
            usort($top, fn ($a, $b) => $b['total'] <=> $a['total']);
            $top = array_slice($top, 0, 10);
        } catch (\Throwable $e) {
            // no live counters: the rest of the dashboard still works
        }

        $snap['uptime_human'] = MikrotikDashboardService::humanUptime($snap['uptime']);
        foreach ($snap['uplinks'] as &$u) {
            $u['uptime_human'] = MikrotikDashboardService::humanUptime($u['uptime']);
        }

        return response()->json(['ok' => true, 'router' => $snap, 'top' => $top]);
    }

    public function backupNow()
    {
        try {
            $name = $this->backups->backup();
            Flash::success("Router configuration saved ({$name}).");
        } catch (\RuntimeException $e) {
            Flash::error('Backup failed: ' . $e->getMessage());
        }

        return redirect()->route('mikrotik.dashboard');
    }

    public function download(string $name)
    {
        $path = $this->backups->path($name);
        abort_if(!$path, 404);

        return response()->download($path, 'mikrotik-' . $name, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}

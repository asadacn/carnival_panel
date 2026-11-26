<?php

namespace App\Services;

use App\Models\HotspotClient;
use App\Models\HotspotPayment;
use App\Models\HotspotZone;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything the Hotspot overview page and the hotspot tab bar show, worked out once per request:
 * who needs a renewal, today's and this month's money, the router, new devices.
 */
class HotspotHubService
{
    const SOON_DAYS = 3;

    private $sync;
    private $renewals;
    private $summary;
    private $counts;

    public function __construct(MikrotikSyncService $sync, HotspotRenewalService $renewals)
    {
        $this->sync = $sync;
        $this->renewals = $renewals;
    }

    /**
     * Client groups:
     *  - expiring: internet on, package ends within SOON_DAYS (or already ended, still in grace)
     *  - expired:  auto clients whose internet is off (package ended / never set), not "always off", not inactive
     *  - payLater: on a "pay later" extension right now
     */
    public function clientGroups(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $grace = $this->sync->graceHours();
        $soon = $now->copy()->addDays(self::SOON_DAYS)->endOfDay();

        $clients = HotspotClient::query()
            ->with('devices')
            ->withCount(['extensions as extensions_recent_count' => fn ($q) => $q->where('created_at', '>=', $now->copy()->subDays(30))])
            ->get();

        $groups = ['all' => $clients, 'online' => collect(), 'expiring' => collect(), 'expired' => collect(), 'payLater' => collect()];
        foreach ($clients as $client) {
            $auto = ($client->internet_access ?: HotspotClient::ACCESS_AUTO) === HotspotClient::ACCESS_AUTO;
            $allowed = $client->internetAllowed($grace, $now);
            if ($allowed) {
                $groups['online']->push($client);
            }
            if ($auto && $client->onExtension($now)) {
                $groups['payLater']->push($client);
            } elseif ($auto && $allowed && $client->expires_at && $client->expires_at->lessThanOrEqualTo($soon)) {
                $groups['expiring']->push($client);
            } elseif ($auto && !$allowed && $client->status !== 'inactive') {
                $groups['expired']->push($client);
            }
        }

        $groups['expiring'] = $groups['expiring']->sortBy(fn ($c) => $c->expires_at->timestamp)->values();
        $groups['expired'] = $groups['expired']->sortByDesc(fn ($c) => $c->expires_at ? $c->expires_at->timestamp : 0)->values();
        $groups['payLater'] = $groups['payLater']->sortBy(fn ($c) => $c->grace_until->timestamp)->values();

        return $groups;
    }

    /** Small numbers for the tab bar on every hotspot page (cheap, once per request). */
    public function navCounts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        // any hotspot page view also starts the background checks when they are due
        try {
            app(HotspotNotifier::class)->kickIfDue('page');
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $groups = $this->clientGroups();
            $unknown = $this->sync->blockUnknown() && $this->sync->enabled() ? count($this->sync->unknownDevices()) : 0;

            return $this->counts = [
                'expiring'     => $groups['expiring']->count(),
                'expired'      => $groups['expired']->count(),
                'unknown'      => $unknown,
                'routerOnline' => $this->sync->routerOnline(),
                'routerSeen'   => $this->sync->lastSyncAt() !== null,
                'setupNeeded'  => app(HotspotNotifier::class)->ready() ? 0 : 1,   // SMS / alerts table not migrated yet
            ];
        } catch (\Throwable $e) {
            report($e);

            return $this->counts = ['expiring' => 0, 'expired' => 0, 'unknown' => 0, 'routerOnline' => false, 'routerSeen' => false, 'setupNeeded' => 0];
        }
    }

    /** The overview page. */
    public function summary(?Carbon $now = null): array
    {
        if ($this->summary !== null) {
            return $this->summary;
        }
        $now = $now ?: Carbon::now();
        $groups = $this->clientGroups($now);

        $month = $this->renewals->totals($now->copy()->startOfMonth(), $now->copy()->endOfDay());
        $lastMonth = $this->renewals->totals($now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfDay());

        $usage = DB::table('hotspot_device_usage')
            ->where('date', '>=', $now->copy()->startOfMonth()->toDateString())
            ->selectRaw('COALESCE(SUM(bytes_up + bytes_down), 0) as total')
            ->value('total');

        $backups = app(MikrotikBackupService::class);

        return $this->summary = [
            'groups'        => $groups,
            'total'         => $groups['all']->count(),
            'online'        => $groups['online']->count(),
            'today'         => $this->renewals->totals($now->copy()->startOfDay(), $now->copy()->endOfDay()),
            'month'         => $month,
            'lastMonthSame' => $lastMonth['total'],
            'monthUsage'    => (int) $usage,
            'recent'        => HotspotPayment::with(['client', 'receiver'])->orderByDesc('paid_at')->orderByDesc('id')->limit(6)->get(),
            'zones'         => HotspotZone::count(),
            'router'        => [
                'online'       => $this->sync->routerOnline(),
                'lastSyncAt'   => $this->sync->lastSyncAt(),
                'enabled'      => $this->sync->enabled(),
                'blockUnknown' => $this->sync->blockUnknown(),
                'unknown'      => $this->sync->blockUnknown() && $this->sync->enabled() ? count($this->sync->unknownDevices()) : 0,
                'apiConfigured'=> app(MikrotikUsageService::class)->apiConfigured(),
                'backupOk'     => $backups->lastOk(),
                'backupError'  => $backups->lastError(),
                'leases'       => count($this->sync->leases()),
            ],
        ];
    }
}

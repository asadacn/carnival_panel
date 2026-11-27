<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who is leaving: the churn tracker page (/reports/churn), and the churn part of the
 * monthly AI summary and the dashboard "Ask AI" box.
 *
 * Words used on the page:
 *  - lapsed:  status Expired and the expiry date passed less than LOST_AFTER_DAYS ago
 *             (still likely to renew if someone calls).
 *  - lost:    status Expired for LOST_AFTER_DAYS days or more.
 *  - closed:  put on the Closed list (closed_at).
 *  - at risk: Active, but the line expires within the next AT_RISK_DAYS days.
 * Clients on the Closed list are never counted as lapsed / lost / at risk.
 */
class ChurnReport
{
    public const LOST_AFTER_DAYS = 30;
    public const AT_RISK_DAYS = 7;

    /** Counts for the cards and the AI. */
    public function summary(): array
    {
        $today = now()->startOfDay();
        $lostLine = $today->copy()->subDays(self::LOST_AFTER_DAYS);
        $open = Client::query()->whereNull('closed_at');

        return [
            'active'          => (clone $open)->where('status', 'Active')->count(),
            'pending'         => (clone $open)->where('status', Client::STATUS_PENDING)->count(),
            'lapsed'          => (clone $open)->where('status', 'Expired')->where(function ($q) use ($lostLine) {
                $q->whereNull('expiration')->orWhere('expiration', '>=', $lostLine->toDateString());
            })->count(),
            'lost'            => (clone $open)->where('status', 'Expired')->where('expiration', '<', $lostLine->toDateString())->count(),
            'at_risk'         => (clone $open)->where('status', 'Active')
                ->whereBetween('expiration', [$today->toDateString(), $today->copy()->addDays(self::AT_RISK_DAYS)->toDateString()])->count(),
            'closed_total'    => Client::query()->whereNotNull('closed_at')->count(),
            'closed_this_month' => Client::query()->where('closed_at', '>=', now()->startOfMonth())->count(),
            'new_this_month'  => Client::query()->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /**
     * Month by month for the last $months months (oldest first): new clients, closed, and
     * clients whose line ran out that month and are still Expired today. Churn % is
     * (closed + still expired) / clients we had at the start of the month.
     */
    public function trend(int $months = 6): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $end = $start->copy()->endOfMonth();

            $new = Client::withTrashed()->whereBetween('created_at', [$start, $end])->count();
            $closed = Client::query()->whereBetween('closed_at', [$start, $end])->count();
            $expired = Client::query()->whereNull('closed_at')->where('status', 'Expired')
                ->whereBetween('expiration', [$start->toDateString(), $end->toDateString()])->count();
            $base = Client::query()->where('created_at', '<', $start)
                ->where(function ($q) use ($start) {
                    $q->whereNull('closed_at')->orWhere('closed_at', '>=', $start);
                })->count();

            $out[] = [
                'month'   => $start->format('Y-m'),
                'label'   => $start->format('M Y'),
                'new'     => $new,
                'closed'  => $closed,
                'expired' => $expired,
                'left'    => $closed + $expired,
                'net'     => $new - $closed - $expired,
                'rate'    => $base > 0 ? round(($closed + $expired) / $base * 100, 1) : null,
            ];
        }

        return $out;
    }

    /** Per ISP: active, lapsed, lost, closed this month. */
    public function byIsp(): array
    {
        $lostLine = now()->startOfDay()->subDays(self::LOST_AFTER_DAYS)->toDateString();
        $monthStart = now()->startOfMonth()->toDateTimeString();

        return Client::query()
            ->selectRaw("LOWER(COALESCE(NULLIF(isp_code, ''), 'other')) AS isp")
            ->selectRaw("SUM(closed_at IS NULL AND status = 'Active') AS active")
            ->selectRaw("SUM(closed_at IS NULL AND status = 'Expired' AND (expiration IS NULL OR expiration >= ?)) AS lapsed", [$lostLine])
            ->selectRaw("SUM(closed_at IS NULL AND status = 'Expired' AND expiration < ?) AS lost", [$lostLine])
            ->selectRaw('SUM(closed_at >= ?) AS closed_month', [$monthStart])
            ->groupBy('isp')
            ->orderByDesc('active')
            ->get()
            ->map(function ($r) {
                $active = (int) $r->active;
                $gone = (int) $r->lapsed + (int) $r->lost;

                return [
                    'isp'          => $r->isp,
                    'active'       => $active,
                    'lapsed'       => (int) $r->lapsed,
                    'lost'         => (int) $r->lost,
                    'closed_month' => (int) $r->closed_month,
                    'share'        => ($active + $gone) > 0 ? round($gone / ($active + $gone) * 100, 1) : 0,
                ];
            })->all();
    }

    /** Packages that lose the most clients (lapsed + lost), top $limit. */
    public function byPackage(int $limit = 8): array
    {
        return Client::query()->whereNull('closed_at')
            ->selectRaw("COALESCE(NULLIF(package, ''), '—') AS package")
            ->selectRaw("SUM(status = 'Active') AS active")
            ->selectRaw("SUM(status = 'Expired') AS expired")
            ->groupBy('package')
            ->havingRaw("SUM(status = 'Expired') > 0")
            ->orderByDesc('expired')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['package' => $r->package, 'active' => (int) $r->active, 'expired' => (int) $r->expired])
            ->all();
    }

    /**
     * The people to call: lapsed (default), lost or at risk, with what they owe and when they
     * last paid. Newest expiry first for lapsed / lost, soonest first for at risk.
     */
    public function clients(string $group = 'lapsed', ?string $isp = null, int $perPage = 50)
    {
        $today = now()->startOfDay();
        $lostLine = $today->copy()->subDays(self::LOST_AFTER_DAYS)->toDateString();

        $q = Client::query()->whereNull('closed_at')
            ->select('clients.*');

        if ($group === 'lost') {
            $q->where('status', 'Expired')->where('expiration', '<', $lostLine)->orderByDesc('expiration');
        } elseif ($group === 'at_risk') {
            $q->where('status', 'Active')
                ->whereBetween('expiration', [$today->toDateString(), $today->copy()->addDays(self::AT_RISK_DAYS)->toDateString()])
                ->orderBy('expiration');
        } else {
            $q->where('status', 'Expired')->where(function ($w) use ($lostLine) {
                $w->whereNull('expiration')->orWhere('expiration', '>=', $lostLine);
            })->orderByDesc('expiration');
        }

        if ($isp) {
            $q->where('isp_code', $isp);
        }

        if (Schema::hasTable('due_bills')) {
            $q->selectSub(
                DB::table('due_bills')->selectRaw('COALESCE(SUM(amount - paid_amount), 0)')
                    ->whereColumn('due_bills.client_id', 'clients.id')
                    ->whereIn('status', ['unpaid', 'partially_paid', 'overdue']),
                'due_total'
            );
        }
        if (Schema::hasTable('due_bill_payments')) {
            $q->selectSub(
                DB::table('due_bill_payments')->selectRaw('MAX(payment_date)')->whereColumn('due_bill_payments.client_id', 'clients.id'),
                'last_paid_at'
            );
        }

        return $q->orderBy('clients.id')->paginate($perPage)->withQueryString();
    }

    /** Short, number-only version for the AI (no names, no phones). */
    public function forAi(): array
    {
        return [
            'definitions' => 'lapsed = expired less than ' . self::LOST_AFTER_DAYS . ' days ago and not renewed; lost = expired '
                . self::LOST_AFTER_DAYS . '+ days ago; at_risk = active but expiring within ' . self::AT_RISK_DAYS . ' days; closed = on the closed list',
            'now'         => $this->summary(),
            'by_month'    => array_map(fn ($m) => array_diff_key($m, ['label' => 1]), $this->trend(6)),
            'by_isp'      => $this->byIsp(),
            'by_package'  => $this->byPackage(),
        ];
    }

    public static function daysAgo(?string $date): ?int
    {
        return $date ? Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay(), false) : null;
    }
}

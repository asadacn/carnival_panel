<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The business in numbers for one month: clients, billing and collection, tickets, expenses,
 * investments and hotspot, plus churn. Used by the dashboard "Ask AI" box and the monthly
 * AI summary. Only totals and counts: no client names, phones or addresses, so it is safe
 * to hand to the AI. A part whose table is missing is left out instead of failing.
 */
class BusinessSnapshot
{
    public function forMonth(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $out = [
            'month'        => $start->format('F Y'),
            'period'       => $start->toDateString() . ' to ' . min($end, now())->toDateString(),
            'generated_at' => now()->format('Y-m-d H:i'),
            'currency'     => 'BDT (taka)',
        ];

        foreach (['clients', 'billing', 'tickets', 'expenses', 'investments', 'hotspot'] as $part) {
            try {
                $value = $this->{$part}($start, $end);
                if ($value !== null) {
                    $out[$part] = $value;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /** This month and last month together, plus churn: what "Ask AI" works from. */
    public function forQuestions(): array
    {
        return [
            'today'      => now()->format('l, d F Y'),
            'this_month' => $this->forMonth(now()),
            'last_month' => $this->forMonth(now()->subMonthNoOverflow()),
            'churn'      => app(ChurnReport::class)->forAi(),
        ];
    }

    private function clients(Carbon $start, Carbon $end): array
    {
        $byStatus = Client::query()->whereNull('closed_at')
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();

        $byIsp = Client::query()->whereNull('closed_at')->where('status', 'Active')
            ->selectRaw("LOWER(COALESCE(NULLIF(isp_code, ''), 'other')) AS isp, COUNT(*) AS n")
            ->groupBy('isp')->pluck('n', 'isp')->map(fn ($n) => (int) $n)->all();

        return [
            'now_by_status'          => $byStatus,
            'now_active_by_isp'      => $byIsp,
            'new_in_month'           => Client::withTrashed()->whereBetween('created_at', [$start, $end])->count(),
            'closed_in_month'        => Client::query()->whereBetween('closed_at', [$start, $end])->count(),
            'expired_in_month_still_expired' => Client::query()->whereNull('closed_at')->where('status', 'Expired')
                ->whereBetween('expiration', [$start->toDateString(), $end->toDateString()])->count(),
            'expiring_next_7_days'   => Client::query()->whereNull('closed_at')->where('status', 'Active')
                ->whereBetween('expiration', [now()->toDateString(), now()->addDays(7)->toDateString()])->count(),
        ];
    }

    private function billing(Carbon $start, Carbon $end): ?array
    {
        if (!Schema::hasTable('due_bills')) {
            return null;
        }

        $bills = DB::table('due_bills')->where('year', $start->year)->where('month', $start->month);
        $unpaidStatuses = ['unpaid', 'partially_paid', 'overdue'];

        $perClient = DB::table('due_bills')->whereIn('status', $unpaidStatuses)
            ->selectRaw('client_id, COUNT(*) AS n')->groupBy('client_id')->pluck('n')->map(fn ($n) => (int) $n);

        $collected = 0.0;
        $byMethod = [];
        $byIsp = [];
        if (Schema::hasTable('due_bill_payments')) {
            $payments = DB::table('due_bill_payments')->whereBetween(DB::raw(\App\Models\DueBillPayment::countedOnSql()), [$start->toDateString(), $end->toDateString()]);
            $collected = (float) (clone $payments)->sum('amount');
            $byMethod = (clone $payments)->selectRaw("COALESCE(NULLIF(payment_method, ''), 'other') AS m, SUM(amount) AS t")
                ->groupBy('m')->pluck('t', 'm')->map(fn ($t) => round((float) $t))->all();
            $byIsp = (clone $payments)->join('clients', 'clients.id', '=', 'due_bill_payments.client_id')
                ->selectRaw("LOWER(COALESCE(NULLIF(clients.isp_code, ''), 'other')) AS isp, SUM(due_bill_payments.amount) AS t")
                ->groupBy('isp')->pluck('t', 'isp')->map(fn ($t) => round((float) $t))->all();
        }

        return [
            'bills_for_month_count'    => (clone $bills)->count(),
            'bills_for_month_amount'   => round((float) (clone $bills)->sum('amount')),
            'bills_for_month_paid'     => round((float) (clone $bills)->sum('paid_amount')),
            'collected_in_month'       => round($collected),
            'collected_by_method'      => $byMethod,
            'collected_by_isp'         => $byIsp,
            'outstanding_now_total'    => round((float) DB::table('due_bills')->whereIn('status', $unpaidStatuses)->sum(DB::raw('amount - paid_amount'))),
            'clients_owing_now'        => $perClient->count(),
            'clients_owing_1_bill'     => $perClient->filter(fn ($n) => $n === 1)->count(),
            'clients_owing_2_bills'    => $perClient->filter(fn ($n) => $n === 2)->count(),
            'clients_owing_3plus_bills' => $perClient->filter(fn ($n) => $n >= 3)->count(),
        ];
    }

    private function tickets(Carbon $start, Carbon $end): ?array
    {
        if (!Schema::hasTable('tickets')) {
            return null;
        }

        $opened = DB::table('tickets')->whereBetween(DB::raw('COALESCE(tickets.opened_at, tickets.created_at)'), [$start, $end]);
        $closed = DB::table('tickets')->whereIn('tickets.status', ['closed', 'resolved'])->whereBetween('tickets.closed_at', [$start, $end]);

        $avgHours = (clone $closed)->whereRaw('tickets.closed_at >= COALESCE(tickets.opened_at, tickets.created_at)')->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, COALESCE(tickets.opened_at, tickets.created_at), tickets.closed_at)) AS m')->value('m');

        $types = Schema::hasTable('complain_types')
            ? (clone $opened)->leftJoin('complain_types', 'complain_types.id', '=', 'tickets.complain_type_id')
                ->selectRaw("COALESCE(complain_types.name, IF(tickets.kind = 'new_connection', 'New connection', 'Other')) AS t, COUNT(*) AS n")
                ->groupBy('t')->orderByDesc('n')->limit(6)->pluck('n', 't')->map(fn ($n) => (int) $n)->all()
            : [];

        $byTech = Schema::hasTable('technicians')
            ? (clone $closed)->join('technicians', 'technicians.id', '=', 'tickets.technician_id')
                ->selectRaw('technicians.name AS t, COUNT(*) AS n')->groupBy('t')->orderByDesc('n')->limit(8)
                ->pluck('n', 't')->map(fn ($n) => (int) $n)->all()
            : [];

        return [
            'opened_in_month'          => (clone $opened)->count(),
            'new_connections_in_month' => (clone $opened)->where('tickets.kind', 'new_connection')->count(),
            'closed_in_month'          => (clone $closed)->count(),
            'avg_hours_to_close'       => $avgHours !== null ? round($avgHours / 60, 1) : null,
            'top_types_opened'         => $types,
            'closed_by_technician'     => $byTech,
            'open_now'                 => DB::table('tickets')->whereNotIn('status', ['closed', 'resolved'])->count(),
        ];
    }

    private function expenses(Carbon $start, Carbon $end): ?array
    {
        if (!Schema::hasTable('office_expenses')) {
            return null;
        }

        $rows = DB::table('office_expenses')->whereNull('deleted_at')
            ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()]);

        return [
            'total'       => round((float) (clone $rows)->sum('amount')),
            'by_category' => (clone $rows)->selectRaw("COALESCE(NULLIF(category, ''), 'other') AS c, SUM(amount) AS t")
                ->groupBy('c')->orderByDesc('t')->limit(8)->pluck('t', 'c')->map(fn ($t) => round((float) $t))->all(),
        ];
    }

    private function investments(Carbon $start, Carbon $end): ?array
    {
        if (!Schema::hasTable('investments')) {
            return null;
        }

        $rows = DB::table('investments')->whereNull('deleted_at')->whereBetween('created_at', [$start, $end]);

        return [
            'total'   => round((float) (clone $rows)->sum('amount')),
            'by_type' => (clone $rows)->selectRaw("COALESCE(NULLIF(type, ''), 'other') AS c, SUM(amount) AS t")
                ->groupBy('c')->pluck('t', 'c')->map(fn ($t) => round((float) $t))->all(),
        ];
    }

    private function hotspot(Carbon $start, Carbon $end): ?array
    {
        if (!Schema::hasTable('hotspot_payments') || !Schema::hasTable('hotspot_clients')) {
            return null;
        }

        $pay = DB::table('hotspot_payments')->whereNull('deleted_at')->whereBetween('paid_at', [$start, $end]);

        return [
            'renewals_in_month'  => (clone $pay)->count(),
            'collected_in_month' => round((float) (clone $pay)->sum('amount')),
            'active_now'         => DB::table('hotspot_clients')->whereNull('deleted_at')->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })->count(),
        ];
    }
}

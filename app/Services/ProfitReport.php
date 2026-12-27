<?php

namespace App\Services;

use App\Models\ClientWalletTransaction;
use App\Models\DueBillPayment;
use App\Models\HotspotPayment;
use App\Models\Investment;
use App\Models\OfficeExpense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Profit and loss per month, by the money that moved in that month.
 *
 * Income: the office's own part (isps.commission_percentage) of the bills paid, all of the hotspot
 * renewals, and deposits kept. The rest of a bill belongs to the ISP and is never income.
 * An advance is income when it pays a bill, not when it is received, so it is not counted twice.
 * Costs: office expenses. Salaries and salary advances are written there by the payroll, so they are
 * not added again. Investments and stock are only shown next to the result.
 */
class ProfitReport
{
    /** Own part for a client whose ISP is unknown: the same default the dashboard uses. */
    const DEFAULT_SHARE = 40.0;

    /**
     * $count months ending with $last, oldest first, keyed "Y-m": collected, isps, isp_part, own_bills,
     * hotspot, deposits, income, costs [category => amount], cost, profit
     */
    public function months(Carbon $last, int $count = 12): array
    {
        $from = $last->copy()->startOfMonth()->subMonths($count - 1);
        $to = $last->copy()->endOfMonth();
        $months = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['month' => $m->copy(), 'collected' => 0.0, 'isps' => [], 'own_bills' => 0.0, 'hotspot' => 0.0, 'deposits' => 0.0, 'costs' => []];
        }

        foreach ($this->bills($from, $to) as $r) {
            $share = max(0, min(100, (float) ($r->share ?? self::DEFAULT_SHARE)));
            $own = round((float) $r->total * $share / 100, 2);
            $months[$r->m]['collected'] += (float) $r->total;
            $months[$r->m]['own_bills'] += $own;
            $months[$r->m]['isps'][] = ['name' => $r->isp_name ?: ($r->isp_code ?: 'No ISP'), 'collected' => (float) $r->total, 'share' => $share, 'own' => $own];
        }
        if (Schema::hasTable('hotspot_payments')) {
            $this->fill($months, 'hotspot', HotspotPayment::query()->whereBetween('paid_at', [$from, $to]), 'paid_at');
        }
        if (Schema::hasTable('client_wallet_transactions')) {
            $this->fill($months, 'deposits', ClientWalletTransaction::query()->active()->where('type', ClientWalletTransaction::TYPE_FORFEITED)
                ->whereBetween('txn_date', [$from->toDateString(), $to->toDateString()]), 'txn_date');
        }
        $costs = OfficeExpense::query()->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->toBase()
            ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') as m, category, SUM(amount) as total")->groupBy('m', 'category')->orderByDesc('total')->get();
        foreach ($costs as $r) {
            $months[$r->m]['costs'][$r->category] = round((float) $r->total, 2);
        }

        return array_map(function ($m) {
            $m['isp_part'] = round($m['collected'] - $m['own_bills'], 2);
            $m['income'] = round($m['own_bills'] + $m['hotspot'] + $m['deposits'], 2);
            $m['cost'] = round(array_sum($m['costs']), 2);
            $m['profit'] = round($m['income'] - $m['cost'], 2);

            return $m;
        }, $months);
    }

    /** Things of the month that are not in the result: unpaid (own part), investments, stock. */
    public function aside(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        return [
            'unpaid' => round((float) DB::table('due_bills')
                ->join('clients', 'clients.id', '=', 'due_bills.client_id')->leftJoin('isps', 'isps.isp_code', '=', 'clients.isp_code')
                ->where('due_bills.year', $month->year)->where('due_bills.month', $month->month)
                ->whereIn('due_bills.status', ['unpaid', 'partially_paid', 'overdue'])
                ->sum(DB::raw('GREATEST(due_bills.amount - due_bills.paid_amount, 0) * COALESCE(isps.commission_percentage, ' . self::DEFAULT_SHARE . ') / 100')), 2),
            'investments' => Schema::hasTable('investments') ? (float) Investment::query()->whereBetween('created_at', [$from, $to])->sum('amount') : 0.0,
            'stock' => Schema::hasTable('inventory_movements') ? round((float) DB::table('inventory_movements')->where('type', 'in')
                ->whereBetween('created_at', [$from, $to])->sum(DB::raw('quantity * COALESCE(unit_cost, 0)')), 2) : 0.0,
        ];
    }

    private function bills(Carbon $from, Carbon $to)
    {
        $day = DueBillPayment::countedOnSql();

        return DB::table('due_bill_payments')
            ->leftJoin('clients', 'clients.id', '=', 'due_bill_payments.client_id')
            ->leftJoin('isps', 'isps.isp_code', '=', 'clients.isp_code')
            ->whereRaw("{$day} BETWEEN ? AND ?", [$from->toDateString(), $to->toDateString()])
            ->selectRaw("DATE_FORMAT({$day}, '%Y-%m') as m, clients.isp_code, isps.isp_name, isps.commission_percentage as share, SUM(due_bill_payments.amount) as total")
            ->groupBy('m', 'clients.isp_code', 'isps.isp_name', 'isps.commission_percentage')
            ->orderByDesc('total')->get();
    }

    private function fill(array &$months, string $key, $query, string $column): void
    {
        foreach ($query->toBase()->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as m, SUM(amount) as total")->groupBy('m')->get() as $r) {
            $months[$r->m][$key] = round((float) $r->total, 2);
        }
    }
}

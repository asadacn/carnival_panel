<?php

namespace App\Http\Controllers;

use App\Models\OfficeExpense;
use App\Services\ProfitReport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Office → Profit and loss. */
class ProfitReportController extends Controller
{
    public function index(Request $request, ProfitReport $report)
    {
        $now = Carbon::now()->startOfMonth();
        $month = $now;
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $request->query('month'))) {
            $asked = Carbon::createFromFormat('!Y-m', $request->query('month'));
            $month = $asked->lte($now) ? $asked : $now;
        }
        $months = $report->months($month, 12);

        return view('reports.profit', [
            'month'      => $month,
            'isNow'      => $month->isSameMonth(Carbon::now()),
            'now'        => $now,
            'cur'        => $months[$month->format('Y-m')],
            'before'     => $months[$month->copy()->subMonth()->format('Y-m')],
            // from the first month with any entry; earlier ones are empty, not a zero result
            'months'     => collect($months)->skipUntil(fn ($m) => $m['income'] > 0 || $m['cost'] > 0)->reverse()->all(),
            'aside'      => $report->aside($month),
            'categories' => OfficeExpense::categories(),
        ]);
    }
}

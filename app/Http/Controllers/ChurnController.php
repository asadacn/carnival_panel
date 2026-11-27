<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\ChurnReport;
use Illuminate\Http\Request;

/** Churn tracker: who stopped renewing, who is about to, and which ISP / package loses most. */
class ChurnController extends Controller
{
    public function index(Request $request, ChurnReport $report)
    {
        $group = in_array($request->query('group'), ['lapsed', 'lost', 'at_risk'], true) ? $request->query('group') : 'lapsed';

        $isps = Client::query()->whereNotNull('isp_code')->where('isp_code', '!=', '')
            ->distinct()->orderBy('isp_code')->pluck('isp_code')->map(fn ($i) => strtolower($i))->unique()->values();
        $isp = $isps->contains(strtolower((string) $request->query('isp'))) ? strtolower($request->query('isp')) : null;

        return view('reports.churn', [
            'summary'   => $report->summary(),
            'trend'     => $report->trend(6),
            'byIsp'     => $report->byIsp(),
            'byPackage' => $report->byPackage(),
            'list'      => $report->clients($group, $isp),
            'group'     => $group,
            'isp'       => $isp,
            'isps'      => $isps,
            'lostAfter' => ChurnReport::LOST_AFTER_DAYS,
            'riskDays'  => ChurnReport::AT_RISK_DAYS,
        ]);
    }
}

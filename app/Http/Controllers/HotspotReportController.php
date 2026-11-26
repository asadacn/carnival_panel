<?php

namespace App\Http\Controllers;

use App\Models\HotspotClient;
use App\Models\HotspotPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Hotspot > Report: one month at a glance (money, clients won / kept / lost, data) and a 12-month trend.
 */
class HotspotReportController extends AppBaseController
{
    private function month(Request $request): Carbon
    {
        $m = (string) $request->input('month', '');
        $month = preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', $m . '-01')->startOfDay() : Carbon::now()->startOfMonth();

        return $month->greaterThan(Carbon::now()) ? Carbon::now()->startOfMonth() : $month;
    }

    public function index(Request $request)
    {
        $from = $this->month($request);
        $to = $from->copy()->endOfMonth();
        $toNow = $to->greaterThan(Carbon::now()) ? Carbon::now() : $to;

        $payments = HotspotPayment::query()->whereBetween('paid_at', [$from, $to]);
        $total = (float) (clone $payments)->sum('amount');
        $count = (int) (clone $payments)->count();
        $byMethod = (clone $payments)->groupBy('payment_method')->selectRaw('payment_method, SUM(amount) t, COUNT(*) n')->get()
            ->mapWithKeys(fn ($r) => [$r->payment_method => ['total' => (float) $r->t, 'count' => (int) $r->n]])->all();
        $daily = (clone $payments)->selectRaw('DATE(paid_at) d, SUM(amount) t')->groupBy('d')->pluck('t', 'd')->map(fn ($v) => (float) $v)->all();
        $renewedClients = (int) (clone $payments)->distinct()->count('hotspot_client_id');

        // 12 months up to the chosen one
        $trendFrom = $from->copy()->subMonths(11);
        $trendRows = HotspotPayment::query()->whereBetween('paid_at', [$trendFrom, $to])
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') m, SUM(amount) t, COUNT(*) n")->groupBy('m')->get()->keyBy('m');
        $trend = [];
        for ($m = $trendFrom->copy(); $m->lessThanOrEqualTo($from); $m->addMonth()) {
            $row = $trendRows[$m->format('Y-m')] ?? null;
            $trend[] = ['month' => $m->copy(), 'total' => $row ? (float) $row->t : 0.0, 'count' => $row ? (int) $row->n : 0];
        }
        $prev = $trend[count($trend) - 2] ?? null;

        $newClients = HotspotClient::query()->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get();
        // packages that ended this month and were not renewed since: the ones to win back
        $lapsed = HotspotClient::query()
            ->whereBetween('expires_at', [$from, $toNow])
            ->where(fn ($q) => $q->whereNull('internet_access')->orWhere('internet_access', HotspotClient::ACCESS_AUTO))
            ->where('status', '!=', 'inactive')
            ->orderBy('expires_at')->get()
            ->filter(fn ($c) => !$c->onExtension());
        $extensions = (int) DB::table('hotspot_extensions')->whereBetween('created_at', [$from, $to])->count();

        $usage = DB::table('hotspot_device_usage')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
        $usageTotal = (int) (clone $usage)->sum(DB::raw('bytes_up + bytes_down'));
        $topUsers = (clone $usage)->whereNotNull('hotspot_client_id')->groupBy('hotspot_client_id')
            ->selectRaw('hotspot_client_id, SUM(bytes_up + bytes_down) b')->orderByDesc('b')->limit(10)->get();
        $names = HotspotClient::withTrashed()->whereIn('id', $topUsers->pluck('hotspot_client_id'))->get()->keyBy('id');

        $topPayers = HotspotPayment::with('client')->whereBetween('paid_at', [$from, $to])
            ->groupBy('hotspot_client_id')->selectRaw('hotspot_client_id, SUM(amount) t, COUNT(*) n')->orderByDesc('t')->limit(8)->get();

        return view('hotspot.report', [
            'from' => $from, 'to' => $to, 'total' => $total, 'count' => $count, 'byMethod' => $byMethod, 'daily' => $daily,
            'renewedClients' => $renewedClients, 'trend' => $trend, 'prev' => $prev, 'newClients' => $newClients,
            'lapsed' => $lapsed, 'extensions' => $extensions, 'usageTotal' => $usageTotal, 'topUsers' => $topUsers, 'names' => $names,
            'topPayers' => $topPayers, 'activeNow' => app(\App\Services\HotspotHubService::class)->clientGroups()['online']->count(),
            'months' => collect(range(0, 11))->map(fn ($i) => Carbon::now()->startOfMonth()->subMonths($i)),
        ]);
    }

    /** The month's renewals as a CSV file (opens in Excel). */
    public function csv(Request $request)
    {
        $from = $this->month($request);
        $to = $from->copy()->endOfMonth();
        $rows = HotspotPayment::with(['client', 'receiver'])->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->get();

        $name = 'hotspot-collections-' . $from->format('Y-m') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows Bangla names
            fputcsv($out, ['Date', 'Client', 'Phone', 'Amount', 'Method', 'Transaction ID', 'Days', 'Expiry before', 'Expiry after', 'Received by', 'Note']);
            foreach ($rows as $p) {
                fputcsv($out, [
                    optional($p->paid_at)->format('Y-m-d H:i'),
                    $p->client ? $p->client->name : 'Deleted client',
                    $p->client ? $p->client->contact : '',
                    (float) $p->amount,
                    HotspotPayment::METHODS[$p->payment_method] ?? $p->payment_method,
                    $p->transaction_id,
                    $p->days,
                    optional($p->expires_before)->format('Y-m-d'),
                    optional($p->expires_after)->format('Y-m-d'),
                    $p->receiver ? $p->receiver->name : '',
                    $p->note,
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

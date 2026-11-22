<?php

namespace App\Http\Controllers;

use App\Models\HotspotPayment;
use App\Services\HotspotRenewalService;
use Carbon\Carbon;
use Flash;
use Illuminate\Http\Request;

/**
 * Hotspot collections: every renewal with the money taken, filterable, with totals; undo a mistake.
 */
class HotspotPaymentController extends AppBaseController
{
    private $renewals;

    public function __construct(HotspotRenewalService $renewals)
    {
        $this->renewals = $renewals;
    }

    public function index(Request $request)
    {
        $request->validate([
            'from'   => 'nullable|date',
            'to'     => 'nullable|date',
            'method' => 'nullable|in:' . implode(',', array_keys(HotspotPayment::METHODS)),
        ]);

        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : Carbon::now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : Carbon::now()->endOfDay();
        if ($to->lessThan($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $query = HotspotPayment::with(['client', 'receiver'])
            ->whereBetween('paid_at', [$from, $to])
            ->when($request->filled('method'), fn ($q) => $q->where('payment_method', $request->input('method')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->input('search');
                $q->whereHas('client', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('contact', 'like', "%{$s}%"));
            })
            ->orderByDesc('paid_at')->orderByDesc('id');

        $totals = $this->renewals->totals($from, $to);
        $today = $this->renewals->totals(Carbon::now()->startOfDay(), Carbon::now()->endOfDay());
        $filteredTotal = (float) (clone $query)->sum('amount');

        return view('hotspot_payments.index', [
            'payments'      => $query->paginate(25)->withQueryString(),
            'from'          => $from,
            'to'            => $to,
            'totals'        => $totals,
            'today'         => $today,
            'filteredTotal' => $filteredTotal,
            'methods'       => HotspotPayment::METHODS,
        ]);
    }

    /** Undo a renewal made by mistake (the client's latest one only). */
    public function destroy(Request $request, $id)
    {
        $payment = HotspotPayment::with('client')->findOrFail($id);

        try {
            $this->renewals->undo($payment, optional($request->user())->id);
            $name = $payment->client ? $payment->client->name : 'the client';
            Flash::success("Renewal undone: ৳" . number_format((float) $payment->amount) . " removed, {$name}'s expiry is back to "
                . ($payment->expires_before ? $payment->expires_before->format('d M Y') : 'none') . '.');
        } catch (\RuntimeException $e) {
            Flash::error($e->getMessage());
        }

        return redirect()->back();
    }
}

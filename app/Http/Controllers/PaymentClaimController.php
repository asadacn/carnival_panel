<?php

namespace App\Http\Controllers;

use App\Models\PaymentClaim;
use App\Services\ClientWalletService;
use App\Services\DueBillException;
use App\Services\PaymentClaims;
use App\Services\PaymentGuide;
use Illuminate\Http\Request;

/** Billing → Portal payments: TrxIDs clients sent, to check in the bKash / Nagad app. */
class PaymentClaimController extends Controller
{
    private $claims;

    public function __construct(PaymentClaims $claims)
    {
        $this->claims = $claims;
    }

    public function index(Request $request, ClientWalletService $wallet)
    {
        $ready = PaymentClaims::ready();
        $tab = in_array($request->query('list'), [PaymentClaim::APPROVED, PaymentClaim::REJECTED], true) ? $request->query('list') : PaymentClaim::PENDING;
        $rows = null;
        $extra = [];
        if ($ready) {
            $rows = PaymentClaim::with(['client', 'decider'])->where('status', $tab)
                ->orderBy('id', $tab === PaymentClaim::PENDING ? 'asc' : 'desc')->paginate(30)->withQueryString();
            if ($tab === PaymentClaim::PENDING) {
                $trx = $rows->pluck('trx_id')->unique()->values()->all();
                $booked = $this->claims->booked($trx);
                $others = PaymentClaim::with('client')->whereIn('trx_id', $trx)->where('status', '!=', PaymentClaim::REJECTED)->get()->groupBy('trx_id');
                foreach ($rows as $c) {
                    $extra[$c->id] = [
                        'due'    => $wallet->outstandingDues($c->client_id),
                        'mine'   => $booked->get($c->trx_id, collect())->where('client_id', $c->client_id),
                        'taken'  => $booked->get($c->trx_id, collect())->where('client_id', '!=', $c->client_id)->pluck('name')
                            ->merge($others->get($c->trx_id, collect())->where('client_id', '!=', $c->client_id)->map(fn ($o) => optional($o->client)->name))->filter()->unique(),
                    ];
                }
            }
        }

        return view('due_bills.payment_claims', [
            'ready'   => $ready,
            'tab'     => $tab,
            'rows'    => $rows,
            'extra'   => $extra,
            'waiting' => PaymentClaims::waiting(),
        ]);
    }

    public function approve(Request $request, $id)
    {
        abort_unless(PaymentClaims::ready(), 404);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:1000000']);
        try {
            $r = $this->claims->approve(PaymentClaim::findOrFail($id), (float) $data['amount'], (int) $request->user()->id);
        } catch (DueBillException $e) {
            return redirect()->route('payment-claims.index')->with('pc_bad', $e->getMessage());
        }

        $name = optional($r['claim']->client)->name;
        $text = $r['booked']
            ? "{$name}: ৳" . PaymentGuide::money((float) $r['claim']->received_amount) . ' saved' . ($r['advance'] > 0 ? ', ৳' . PaymentGuide::money($r['advance']) . ' of it as advance' : '')
                . '. ' . ($r['due'] > 0 ? 'Still due ৳' . PaymentGuide::money($r['due']) : 'Nothing due') . '.'
            : "{$name}: this payment was already in the books, so nothing was added.";

        return $this->answer($request, $r['claim'], $text, $r['due']);
    }

    public function reject(Request $request, $id)
    {
        abort_unless(PaymentClaims::ready(), 404);
        $data = $request->validate([
            'reason' => 'required|in:other,' . implode(',', array_keys(PaymentClaims::REASONS)),
            'note'   => 'required_if:reason,other|nullable|string|max:200',
        ], ['note.required_if' => 'Write the reason, the client reads it.']);
        $reason = $data['reason'] === 'other' ? trim($data['note']) : PaymentClaims::REASONS[$data['reason']][1];
        try {
            $claim = $this->claims->reject(PaymentClaim::findOrFail($id), $reason, (int) $request->user()->id);
        } catch (DueBillException $e) {
            return redirect()->route('payment-claims.index')->with('pc_bad', $e->getMessage());
        }

        return $this->answer($request, $claim, optional($claim->client)->name . ': rejected.');
    }

    private function answer(Request $request, PaymentClaim $claim, string $text, float $due = 0)
    {
        if ($request->boolean('sms')) {
            $sent = $this->claims->tell($claim, $due);
            $text .= $sent ? ' SMS sent.' : ($sent === null ? ' No phone number, so no SMS.' : ' The SMS was not sent.');
        }

        return redirect()->route('payment-claims.index')->with('pc_ok', $text);
    }
}

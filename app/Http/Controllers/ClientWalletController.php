<?php

namespace App\Http\Controllers;

use App\Exceptions\WalletException;
use App\Models\Client;
use App\Models\ClientWalletTransaction as Tx;
use App\Models\DueBillPayment;
use App\Services\ClientWalletService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\DataTables;

/**
 * Client advance (অগ্রিম) and security deposit (জামানত).
 *
 * All money rules live in ClientWalletService; this controller only validates input,
 * calls the service, sends the confirmation SMS and shapes the JSON / pages.
 */
class ClientWalletController extends Controller
{
    /** @var ClientWalletService */
    protected $wallet;

    public function __construct(ClientWalletService $wallet)
    {
        $this->wallet = $wallet;
    }

    // ── Report page ──────────────────────────────────────────────────────────

    /**
     * Advance & deposit report: money we are holding, a cash book for a date range,
     * every ledger entry, and the clients who currently hold a balance.
     */
    public function index(Request $request)
    {
        if ($request->ajax() && $request->query('table') === 'balances') {
            return $this->balancesTable();
        }

        if ($request->ajax()) {
            return $this->transactionsTable($request);
        }

        $ready = $this->wallet->isReady();

        $held = ['advance' => 0.0, 'deposit' => 0.0];
        $holders = ['advance' => 0, 'deposit' => 0];

        if ($ready) {
            foreach ($this->balancePerClient() as $row) {
                foreach (['advance', 'deposit'] as $w) {
                    if ($row->{$w} > 0) {
                        $held[$w] += (float) $row->{$w};
                        $holders[$w]++;
                    }
                }
            }
        }

        return view('client_wallet.index', [
            'ready'   => $ready,
            'held'    => array_map(function ($v) {
                return round($v, 2);
            }, $held),
            'holders' => $holders,
            'wallets' => Tx::WALLETS,
            'types'   => Tx::TYPES,
        ]);
    }

    protected function transactionsTable(Request $request)
    {
        $query = Tx::query()->with(['client' => function ($q) {
            $q->select('id', 'name', 'username', 'isp_code', 'deleted_at')->withTrashed();
        }, 'creator:id,name', 'dueBill:id,month,year'])
            ->orderBy('txn_date', 'desc')
            ->orderBy('id', 'desc');

        if ($request->filled('wallet')) {
            $query->where('wallet', $request->wallet);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->query('state') === 'voided') {
            $query->whereNotNull('voided_at');
        } elseif ($request->query('state') !== 'all') {
            $query->whereNull('voided_at');
        }
        if ($request->filled('client_id')) {
            $query->where('client_id', (int) $request->client_id);
        }
        if ($request->filled('from')) {
            $query->whereDate('txn_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('txn_date', '<=', $request->to);
        }

        // The cash book follows the same date range as the list (empty = all time).
        $from = $request->filled('from') ? Carbon::parse($request->from)->toDateString() : null;
        $to = $request->filled('to') ? Carbon::parse($request->to)->toDateString() : null;

        return DataTables::of($query)
            ->addIndexColumn()
            ->filterColumn('client', function ($q, $keyword) {
                $q->whereIn('client_id', function ($sub) use ($keyword) {
                    $sub->select('id')->from('clients')->where(function ($w) use ($keyword) {
                        $w->where('name', 'like', "%{$keyword}%")
                            ->orWhere('username', 'like', "%{$keyword}%")
                            ->orWhere('contact', 'like', "%{$keyword}%");
                    });
                });
            })
            ->addColumn('date', function (Tx $t) {
                return $t->txn_date ? $t->txn_date->format('d M Y') : '-';
            })
            ->addColumn('receipt', function (Tx $t) {
                return $t->is_cash_movement
                    ? '<a href="' . route('client-wallet.receipt', $t->id) . '" target="_blank" class="font-monospace small">' . e($t->receipt_number) . '</a>'
                    : '<span class="text-muted small">—</span>';
            })
            ->addColumn('client', function (Tx $t) {
                $c = $t->client;
                if (!$c) {
                    return '-';
                }
                $deleted = $c->deleted_at ? ' <span class="badge bg-secondary">deleted</span>' : '';

                return '<a href="' . route('clients.show', $c->id) . '" class="fw-semibold">' . e($c->name) . '</a>' . $deleted
                    . '<div class="small text-muted">' . e($c->username) . '</div>';
            })
            ->addColumn('wallet_badge', function (Tx $t) {
                $cls = $t->wallet === Tx::WALLET_ADVANCE ? 'info' : 'warning';

                return '<span class="badge bg-' . $cls . '">' . e($t->wallet_label) . '</span>';
            })
            ->addColumn('type_label', function (Tx $t) {
                $icons = [
                    Tx::TYPE_RECEIVED  => ['success', 'fa-arrow-down', 'Received'],
                    Tx::TYPE_REFUNDED  => ['danger', 'fa-arrow-up', 'Refunded'],
                    Tx::TYPE_APPLIED   => ['primary', 'fa-file-invoice', 'Adjusted to bill'],
                    Tx::TYPE_FORFEITED => ['dark', 'fa-scissors', 'Deducted (income)'],
                ];
                [$color, $icon, $label] = $icons[$t->type] ?? ['secondary', 'fa-circle', $t->type_label];
                $extra = '';
                if ($t->type === Tx::TYPE_APPLIED && $t->dueBill) {
                    $extra = '<div class="small text-muted">' . e($t->dueBill->month_year) . '</div>';
                }

                return '<span class="text-' . $color . ' fw-semibold"><i class="fas ' . $icon . ' me-1"></i>' . $label . '</span>' . $extra;
            })
            ->addColumn('amount_formatted', function (Tx $t) {
                $sign = $t->is_credit ? '+' : '−';
                $cls = $t->is_credit ? 'text-success' : 'text-danger';
                $struck = $t->is_voided ? ' text-decoration-line-through opacity-50' : '';

                return '<span class="fw-bold ' . $cls . $struck . '">' . $sign . ' ৳' . number_format((float) $t->amount, 2) . '</span>';
            })
            ->addColumn('method', function (Tx $t) {
                if (!$t->payment_method) {
                    return '<span class="text-muted">—</span>';
                }
                $txn = $t->transaction_id ? '<div class="small text-muted font-monospace">' . e($t->transaction_id) . '</div>' : '';

                return e(DueBillPayment::METHOD_LABELS[$t->payment_method] ?? ucfirst($t->payment_method)) . $txn;
            })
            ->addColumn('note_text', function (Tx $t) {
                $out = e((string) $t->note);
                if ($t->is_voided) {
                    $out .= '<div class="small text-danger"><i class="fas fa-ban me-1"></i>Cancelled'
                        . ($t->void_reason ? ': ' . e($t->void_reason) : '') . '</div>';
                }

                return $out ?: '<span class="text-muted">—</span>';
            })
            ->addColumn('by', function (Tx $t) {
                return e(optional($t->creator)->name ?: '-');
            })
            ->addColumn('action', function (Tx $t) {
                $html = '<div class="d-flex gap-1 justify-content-end">';
                if ($t->is_cash_movement && !$t->is_voided) {
                    $html .= '<a href="' . route('client-wallet.receipt', ['id' => $t->id, 'print' => 1]) . '" target="_blank" class="btn btn-sm btn-outline-primary" title="Print receipt"><i class="fas fa-print"></i></a>';
                }
                if (!$t->is_voided && $t->type !== Tx::TYPE_APPLIED) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger" title="Cancel this entry" onclick="voidWalletTx(' . (int) $t->id . ')"><i class="fas fa-ban"></i></button>';
                }

                return $html . '</div>';
            })
            ->setRowClass(function (Tx $t) {
                return $t->is_voided ? 'table-light' : '';
            })
            ->with('summary', $this->cashBook($from, $to))
            ->rawColumns(['receipt', 'client', 'wallet_badge', 'type_label', 'amount_formatted', 'method', 'note_text', 'action'])
            ->make(true);
    }

    /**
     * Cash book for a date range: what actually moved through the cash drawer,
     * and what was settled without cash.
     */
    protected function cashBook(?string $from, ?string $to): array
    {
        $billCash = DueBillPayment::whereIn('payment_method', DueBillPayment::CASH_METHODS)
            ->when($from, function ($q) use ($from) {
                $q->whereDate('payment_date', '>=', $from);
            })
            ->when($to, function ($q) use ($to) {
                $q->whereDate('payment_date', '<=', $to);
            })
            ->sum('amount');

        $ledger = Tx::active()
            ->when($from, function ($q) use ($from) {
                $q->whereDate('txn_date', '>=', $from);
            })
            ->when($to, function ($q) use ($to) {
                $q->whereDate('txn_date', '<=', $to);
            })
            ->selectRaw('wallet, type, COALESCE(SUM(amount), 0) AS total')
            ->groupBy('wallet', 'type')
            ->get()
            ->mapWithKeys(function ($r) {
                return [$r->wallet . '.' . $r->type => (float) $r->total];
            });

        $get = function ($key) use ($ledger) {
            return round((float) ($ledger[$key] ?? 0), 2);
        };

        $billCash = round((float) $billCash, 2);
        $advanceIn = $get('advance.received');
        $depositIn = $get('deposit.received');
        $advanceOut = $get('advance.refunded');
        $depositOut = $get('deposit.refunded');

        return [
            'from'              => $from,
            'to'                => $to,
            'bill_cash'         => $billCash,
            'advance_in'        => $advanceIn,
            'deposit_in'        => $depositIn,
            'advance_out'       => $advanceOut,
            'deposit_out'       => $depositOut,
            'net_cash'          => round($billCash + $advanceIn + $depositIn - $advanceOut - $depositOut, 2),
            'from_advance'      => $get('advance.applied'),
            'from_deposit'      => $get('deposit.applied'),
            'deposit_deducted'  => $get('deposit.forfeited'),
        ];
    }

    /** One row per client that has something in a wallet: advance + deposit balances. */
    protected function balancePerClient()
    {
        $signed = Tx::signedAmountSql();

        return DB::table('client_wallet_transactions as t')
            ->join('clients as c', 'c.id', '=', 't.client_id')
            ->whereNull('t.voided_at')
            ->groupBy('c.id', 'c.name', 'c.username', 'c.isp_code', 'c.contact', 'c.closed_at', 'c.deleted_at')
            ->selectRaw(
                "c.id, c.name, c.username, c.isp_code, c.contact, c.closed_at, c.deleted_at,
                 COALESCE(SUM(CASE WHEN t.wallet = 'advance' THEN {$signed} ELSE 0 END), 0) AS advance,
                 COALESCE(SUM(CASE WHEN t.wallet = 'deposit' THEN {$signed} ELSE 0 END), 0) AS deposit"
            )
            ->havingRaw('advance > 0 OR deposit > 0')
            ->orderByRaw('(c.closed_at IS NULL) ASC')
            ->orderBy('c.name')
            ->get();
    }

    protected function balancesTable()
    {
        return DataTables::of($this->balancePerClient())
            ->addIndexColumn()
            ->addColumn('client', function ($r) {
                $flag = $r->deleted_at
                    ? ' <span class="badge bg-secondary">deleted</span>'
                    : ($r->closed_at ? ' <span class="badge bg-warning text-dark">closed</span>' : '');

                return '<a href="' . route('clients.show', $r->id) . '" class="fw-semibold">' . e($r->name) . '</a>' . $flag
                    . '<div class="small text-muted">' . e($r->username) . ' · ' . e($r->contact) . '</div>';
            })
            ->addColumn('isp', function ($r) {
                return e(strtoupper((string) $r->isp_code));
            })
            ->addColumn('advance_formatted', function ($r) {
                return $r->advance > 0 ? '<span class="fw-bold text-info">৳' . number_format((float) $r->advance, 2) . '</span>' : '<span class="text-muted">—</span>';
            })
            ->addColumn('deposit_formatted', function ($r) {
                return $r->deposit > 0 ? '<span class="fw-bold text-warning">৳' . number_format((float) $r->deposit, 2) . '</span>' : '<span class="text-muted">—</span>';
            })
            ->addColumn('action', function ($r) {
                $name = e(addslashes($r->name));
                $btns = '<div class="d-flex gap-1 justify-content-end">';
                if ($r->advance > 0) {
                    $btns .= '<button type="button" class="btn btn-sm btn-outline-info" onclick="walletRefund(' . (int) $r->id . ', \'' . $name . '\', \'advance\')">Refund advance</button>';
                }
                if ($r->deposit > 0) {
                    $btns .= '<button type="button" class="btn btn-sm btn-outline-warning" onclick="walletSettleDeposit(' . (int) $r->id . ', \'' . $name . '\')">Settle deposit</button>';
                }

                return $btns . '</div>';
            })
            ->rawColumns(['client', 'advance_formatted', 'deposit_formatted', 'action'])
            ->make(true);
    }

    // ── Client snapshot (feeds the pop-up forms) ─────────────────────────────

    public function snapshot($clientId)
    {
        $client = Client::withTrashed()->findOrFail($clientId);
        $balances = $this->wallet->balances($client);

        return response()->json([
            'success'   => true,
            'client'    => [
                'id'       => $client->id,
                'name'     => $client->name,
                'username' => $client->username,
                'closed'   => $client->closed_at !== null,
            ],
            'currency'  => isp_setting('currency_symbol', '৳', $client->isp_code),
            'advance'   => $balances['advance'],
            'deposit'   => $balances['deposit'],
            'dues'      => $this->wallet->outstandingDues($client),
        ]);
    }

    // ── Actions ──────────────────────────────────────────────────────────────

    /** Take advance or security-deposit money from a client. */
    public function receive(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $data = $request->validate([
            'wallet'         => 'required|in:advance,deposit',
            'amount'         => 'required|numeric|min:0.01|max:99999999',
            'payment_method' => 'required|in:cash,bkash,nagad,bank,other',
            'transaction_id' => 'nullable|string|max:191',
            'txn_date'       => 'nullable|date|before_or_equal:today',
            'note'           => 'nullable|string|max:500',
            'send_sms'       => 'nullable|boolean',
        ]);

        try {
            $result = $this->wallet->receive($client, $data['wallet'], $data['amount'], $data);
        } catch (WalletException $e) {
            return $this->fail($e);
        }

        /** @var Tx $tx */
        $tx = $result['transaction'];
        $label = Tx::WALLETS[$data['wallet']];

        $message = $label . ' of ৳' . number_format((float) $tx->amount, 2) . ' received.';
        if ($result['applied_total'] > 0) {
            $message .= ' ৳' . number_format($result['applied_total'], 2) . ' was adjusted against unpaid bills.';
        }

        $smsSent = false;
        if ($request->boolean('send_sms')) {
            $smsSent = $this->sendSms($client, $this->receiveSms($client, $tx, $result));
        }

        return response()->json([
            'success'       => true,
            'message'       => $message,
            'receipt_url'   => route('client-wallet.receipt', ['id' => $tx->id, 'print' => 1]),
            'receipt_no'    => $tx->receipt_number,
            'applied'       => $result['applied'],
            'applied_total' => $result['applied_total'],
            'balances'      => $result['balances'],
            'sms_sent'      => $smsSent,
        ]);
    }

    /** Give money back (cash out) from advance or deposit. */
    public function refund(Request $request, $clientId)
    {
        $client = Client::withTrashed()->findOrFail($clientId);

        $data = $request->validate([
            'wallet'         => 'required|in:advance,deposit',
            'amount'         => 'required|numeric|min:0.01|max:99999999',
            'payment_method' => 'required|in:cash,bkash,nagad,bank,other',
            'transaction_id' => 'nullable|string|max:191',
            'txn_date'       => 'nullable|date|before_or_equal:today',
            'note'           => 'nullable|string|max:500',
            'send_sms'       => 'nullable|boolean',
        ]);

        try {
            $tx = $this->wallet->refund($client, $data['wallet'], $data['amount'], $data);
        } catch (WalletException $e) {
            return $this->fail($e);
        }

        $balances = $this->wallet->balances($client);

        $smsSent = false;
        if ($request->boolean('send_sms')) {
            $currency = isp_setting('currency_symbol', '৳', $client->isp_code);
            $what = $tx->wallet === Tx::WALLET_ADVANCE ? 'অগ্রিম' : 'জামানত';
            $smsSent = $this->sendSms($client, $this->smsHead($client)
                . "আপনার {$what} থেকে {$currency}" . number_format((float) $tx->amount, 2) . " ফেরত দেওয়া হয়েছে।\n"
                . "অবশিষ্ট {$what}: {$currency}" . number_format($balances[$tx->wallet], 2)
                . $this->smsFoot($client));
        }

        return response()->json([
            'success'     => true,
            'message'     => '৳' . number_format((float) $tx->amount, 2) . ' refunded from ' . strtolower(Tx::WALLETS[$tx->wallet]) . '.',
            'receipt_url' => route('client-wallet.receipt', ['id' => $tx->id, 'print' => 1]),
            'receipt_no'  => $tx->receipt_number,
            'balances'    => $balances,
            'sms_sent'    => $smsSent,
        ]);
    }

    /** Close out a security deposit: refund + adjust against dues + deduct. */
    public function settleDeposit(Request $request, $clientId)
    {
        $client = Client::withTrashed()->findOrFail($clientId);

        $data = $request->validate([
            'refund'         => 'nullable|numeric|min:0|max:99999999',
            'adjust'         => 'nullable|numeric|min:0|max:99999999',
            'forfeit'        => 'nullable|numeric|min:0|max:99999999',
            'payment_method' => 'nullable|in:cash,bkash,nagad,bank,other',
            'transaction_id' => 'nullable|string|max:191',
            'txn_date'       => 'nullable|date|before_or_equal:today',
            'note'           => 'nullable|string|max:500',
            'send_sms'       => 'nullable|boolean',
        ]);

        try {
            $result = $this->wallet->settleDeposit(
                $client,
                $data['refund'] ?? 0,
                $data['adjust'] ?? 0,
                $data['forfeit'] ?? 0,
                $data + ['payment_method' => $data['payment_method'] ?? 'cash']
            );
        } catch (WalletException $e) {
            return $this->fail($e);
        }

        $refund = $result['refund'];
        $parts = [];
        if ($refund) {
            $parts[] = '৳' . number_format((float) $refund->amount, 2) . ' refunded';
        }
        if ($result['applied_total'] > 0) {
            $parts[] = '৳' . number_format($result['applied_total'], 2) . ' adjusted against dues';
        }
        if ($result['forfeit']) {
            $parts[] = '৳' . number_format((float) $result['forfeit']->amount, 2) . ' deducted';
        }

        $smsSent = false;
        if ($request->boolean('send_sms')) {
            $currency = isp_setting('currency_symbol', '৳', $client->isp_code);
            $lines = $this->smsHead($client) . "আপনার জামানত নিষ্পত্তি করা হয়েছে।\n";
            if ($refund) {
                $lines .= "ফেরত: {$currency}" . number_format((float) $refund->amount, 2) . "\n";
            }
            if ($result['applied_total'] > 0) {
                $lines .= "বকেয়া বিলে সমন্বয়: {$currency}" . number_format($result['applied_total'], 2) . "\n";
            }
            if ($result['forfeit']) {
                $lines .= "কর্তন: {$currency}" . number_format((float) $result['forfeit']->amount, 2) . "\n";
            }
            $smsSent = $this->sendSms($client, rtrim($lines) . $this->smsFoot($client));
        }

        return response()->json([
            'success'     => true,
            'message'     => 'Deposit settled: ' . implode(', ', $parts) . '.',
            'receipt_url' => $refund ? route('client-wallet.receipt', ['id' => $refund->id, 'print' => 1]) : null,
            'balances'    => $result['balances'],
            'sms_sent'    => $smsSent,
        ]);
    }

    /** Spend the client's advance on their unpaid bills right now. */
    public function applyAdvance($clientId)
    {
        $client = Client::findOrFail($clientId);

        try {
            $applied = $this->wallet->applyAdvanceToDues($client);
        } catch (WalletException $e) {
            return $this->fail($e);
        }

        $total = round(array_sum(array_column($applied, 'amount')), 2);

        return response()->json([
            'success'       => true,
            'message'       => $total > 0
                ? '৳' . number_format($total, 2) . ' of advance was adjusted against ' . count($applied) . ' bill(s).'
                : 'Nothing to adjust: the client has no advance or no unpaid bills.',
            'applied'       => $applied,
            'applied_total' => $total,
            'balances'      => $this->wallet->balances($client),
        ]);
    }

    /** Cancel a wrongly entered receipt / refund / deduction. */
    public function void(Request $request, $id)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        $tx = Tx::findOrFail($id);

        try {
            $this->wallet->void($tx, $data['reason'] ?? null);
        } catch (WalletException $e) {
            return $this->fail($e);
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Entry ' . $tx->receipt_number . ' cancelled.',
            'balances' => $this->wallet->balances($tx->client_id),
        ]);
    }

    // ── Receipt ──────────────────────────────────────────────────────────────

    public function receipt($id)
    {
        $tx = Tx::with(['client' => function ($q) {
            $q->withTrashed();
        }, 'creator:id,name'])->findOrFail($id);

        abort_unless($tx->is_cash_movement, 404);

        return view('client_wallet.receipt', [
            'tx'       => $tx,
            'client'   => $tx->client,
            'balances' => $this->wallet->balances($tx->client_id),
        ]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    protected function fail(WalletException $e)
    {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    protected function smsHead(Client $client): string
    {
        return "প্রিয় {$client->name},\nগ্রাহক আইডি: {$client->username}\n";
    }

    protected function smsFoot(Client $client): string
    {
        return "\nধন্যবাদ।\n- " . isp_name($client->isp_code, ucfirst($client->isp_code ?? 'Carnival'));
    }

    protected function receiveSms(Client $client, Tx $tx, array $result): string
    {
        $currency = isp_setting('currency_symbol', '৳', $client->isp_code);
        $amount = $currency . number_format((float) $tx->amount, 2);
        $balances = $result['balances'];

        if ($tx->wallet === Tx::WALLET_ADVANCE) {
            $text = $this->smsHead($client) . "আপনার অগ্রিম {$amount} গ্রহণ করা হয়েছে।\n";
            if ($result['applied_total'] > 0) {
                $text .= "বকেয়া বিলে সমন্বয়: {$currency}" . number_format($result['applied_total'], 2) . "\n";
            }
            $text .= "বর্তমান অগ্রিম: {$currency}" . number_format($balances['advance'], 2);
        } else {
            $text = $this->smsHead($client) . "আপনার জামানত {$amount} গ্রহণ করা হয়েছে (ফেরতযোগ্য)।\n"
                . "মোট জামানত: {$currency}" . number_format($balances['deposit'], 2);
        }

        return $text . $this->smsFoot($client);
    }

    /** SMS must never break the money transaction that already succeeded. */
    protected function sendSms(Client $client, string $message): bool
    {
        if (!$client->contact) {
            return false;
        }

        try {
            return (bool) logSms($client->contact, $message, 'unicode', $client->id, $client->username, 'wallet');
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}

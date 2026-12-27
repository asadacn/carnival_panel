<?php

namespace App\Http\Controllers;

use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Client;
use App\Services\ClientWalletService;
use App\Services\DueBillException;
use App\Services\DueBillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\DataTables;
use Carbon\Carbon;

class DueBillPaymentController extends Controller
{
    /**
     * Display all payments with filtering
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = DueBillPayment::with(['dueBill', 'client', 'receiver:id,name']);

            // Filter by client if provided
            if ($request->filled('client_id')) {
                $query->where('client_id', $request->client_id);
            }

            // Filter by payment method if provided
            if ($request->filled('payment_method')) {
                $query->where('payment_method', $request->payment_method);
            }

            // Filter by date range if provided
            if ($request->filled('from_date') && $request->filled('to_date')) {
                $query->whereBetween('payment_date', [
                    $request->from_date,
                    $request->to_date
                ]);
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('client_name', function ($row) {
                    return $row->client->name ?? '-';
                })
                ->addColumn('bill_month', function ($row) {
                    return $row->dueBill ? $row->dueBill->month . '/' . $row->dueBill->year : '-';
                })
                ->addColumn('amount_formatted', function ($row) {
                    return number_format($row->amount, 2);
                })
                ->addColumn('payment_date_formatted', function ($row) {
                    return $row->payment_date ? $row->payment_date->format('M d, Y') : '-';
                })
                ->addColumn('method_badge', function ($row) {
                    $colors = [
                        'cash' => 'success',
                        'bkash' => 'info',
                        'nagad' => 'primary',
                        'bank' => 'warning',
                        'other' => 'secondary',
                        // Not new cash: bill settled from money already held in the client's wallet
                        'advance' => 'dark',
                        'deposit' => 'dark',
                    ];
                    $color = $colors[$row->payment_method] ?? 'secondary';
                    return "<span class='badge bg-{$color}'>" . e($row->method_label) . "</span>";
                })
                ->addColumn('bill_status', function ($row) {
                    $status = $row->dueBill ? $row->dueBill->status : 'unpaid';
                    $label = $status === 'paid' ? 'Paid' : ($status === 'partially_paid' ? 'Partial' : ($status === 'overdue' ? 'Overdue' : 'Unpaid'));
                    $cls = $status === 'paid' ? 'status-paid' : ($status === 'partially_paid' ? 'status-partial' : ($status === 'overdue' ? 'status-overdue' : 'status-unpaid'));
                    return "<span class='status-badge {$cls}'>{$label}</span>";
                })
                ->addColumn('received_by_name', function ($row) {
                    return $row->received_by_name ?? '-';
                })
                ->addColumn('transaction_id', function ($row) {
                    return $row->transaction_id ?? '-';
                })
                ->addColumn('remaining', function ($row) {
                    return $row->dueBill ? $row->dueBill->remaining_balance : 0;
                })
                ->addColumn('action', function ($row) {
                    // Wallet-funded payments cannot be edited, only deleted (which refunds the wallet).
                    $editBtn = $row->isWalletFunded()
                        ? ''
                        : "<button class='action-btn btn-edit' onclick=\"editPayment({$row->id})\" title='Edit'><i data-lucide='edit-2' style='width:16px;height:16px;'></i></button>";

                    return "
                        <div class='dt-action-btns'>
                            <a href='/due-bill-payments/{$row->id}' class='action-btn btn-view' title='View Details'><i data-lucide='eye' style='width:16px;height:16px;'></i></a>
                            <a href='/due-bill-payments/{$row->id}/invoice' class='action-btn' title='Print Invoice' style='background:#eff6ff;color:#2563eb;'><i data-lucide='printer' style='width:16px;height:16px;'></i></a>
                            {$editBtn}
                            <button class='action-btn btn-delete' onclick=\"deletePayment({$row->id})\" title='Delete'><i data-lucide='trash-2' style='width:16px;height:16px;'></i></button>
                        </div>
                    ";
                })
                ->rawColumns(['method_badge', 'bill_status', 'action'])
                ->make(true);
        }

        $clients = Client::select('id', 'name', 'username')->orderBy('name')->get();
        $methods = ['cash', 'bkash', 'nagad', 'bank', 'other'];

        // "Collected" means money that actually came in. A bill settled from the client's advance or
        // security deposit is not new cash (that money was counted when it was received), so it is
        // kept out of these tiles and shown on its own. Until the wallet is used the numbers are unchanged.
        $stats = Cache::remember('due_bill_payments_stats_v2', 300, function () {
            $cash = function () {
                return DueBillPayment::whereIn('payment_method', DueBillPayment::CASH_METHODS);
            };

            return [
                'totalCollected' => $cash()->sum('amount'),
                'monthCollections' => $cash()->whereMonth('payment_date', now()->month)
                    ->whereYear('payment_date', now()->year)
                    ->sum('amount'),
                'todayCollections' => $cash()->whereDate('payment_date', today())->sum('amount'),
                'totalPayments' => DueBillPayment::count(),
                'averagePayment' => $cash()->avg('amount'),
                'walletSettledMonth' => DueBillPayment::whereIn('payment_method', DueBillPayment::WALLET_METHODS)
                    ->whereMonth('payment_date', now()->month)
                    ->whereYear('payment_date', now()->year)
                    ->sum('amount'),
            ];
        });

        extract($stats);

        return view('due_bill_payments.index', compact(
            'clients', 'methods',
            'totalCollected', 'monthCollections',
            'todayCollections', 'totalPayments', 'averagePayment',
            'walletSettledMonth'
        ));
    }

    /**
     * Show form for recording a new payment
     */
    public function create(Request $request)
    {
        $clients = Client::select('id', 'name', 'username')->orderBy('name')->get();
        $bill_id = $request->query('bill_id');
        $bill = null;

        if ($bill_id) {
            $bill = DueBill::find($bill_id);
        }

        // Get all bills grouped by client for client-side filtering
        $allBills = DueBill::with('client')
            ->orderBy('client_id')
            ->orderBy('due_date', 'desc')
            ->get()
            ->groupBy('client_id')
            ->map(function ($bills) {
                return $bills->map(function ($bill) {
                    return [
                        'id' => $bill->id,
                        'client_id' => $bill->client_id,
                        'month' => $bill->month,
                        'year' => $bill->year,
                        'amount' => $bill->amount,
                        'paid_amount' => $bill->paid_amount,
                        'status' => $bill->status,
                        'due_date' => $bill->due_date->format('Y-m-d'),
                    ];
                })->toArray();
            })
            ->toArray();

        return view('due_bill_payments.create', compact('clients', 'bill', 'allBills'));
    }

    /**
     * Store a new payment
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'due_bill_id' => 'required|exists:due_bills,id',
            'client_id' => 'required|exists:clients,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bkash,nagad,bank,other',
            'transaction_id' => 'nullable|string',
            'notes' => 'nullable|string'
        ]);

        $bill = DueBill::with('client')->findOrFail($validated['due_bill_id']);

        if ((int) $bill->client_id !== (int) $validated['client_id']) {
            return back()->withErrors(['client_id' => 'The selected client does not own this bill.'])->withInput();
        }

        // Same rules as the "Collect payment" dialog: no silent overpayment, extra only as advance when ticked.
        try {
            $result = app(DueBillService::class)->collect($bill, $validated, [
                'keep_excess_as_advance' => $request->boolean('excess_as_advance'),
            ]);
        } catch (DueBillException $e) {
            return back()->withErrors([$e->field === 'message' ? 'amount' : $e->field => $e->getMessage()])->withInput();
        } catch (\App\Exceptions\WalletException $e) {
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
        }

        return redirect()->route('due-bills.invoice', ['id' => $bill->id, 'print' => 1])
            ->with('success', 'Payment recorded successfully'
                . ($result['excess'] > 0 ? '. The extra ৳' . number_format($result['excess'], 2) . ' was kept as advance.' : ''));
    }

    /**
     * Display payment details
     */
    public function show($id)
    {
        $payment = DueBillPayment::with('dueBill', 'client')->findOrFail($id);
        return view('due_bill_payments.show', compact('payment'));
    }

    /**
     * Edit payment form
     */
    public function edit($id)
    {
        $payment = DueBillPayment::findOrFail($id);

        if ($payment->isWalletFunded()) {
            return back()->with('error', $this->walletPaymentLockedMessage($payment));
        }

        $clients = Client::select('id', 'name', 'username')->orderBy('name')->get();
        return view('due_bill_payments.edit', compact('payment', 'clients'));
    }

    /**
     * Update payment
     */
    public function update(Request $request, $id)
    {
        $payment = DueBillPayment::findOrFail($id);

        if ($payment->isWalletFunded()) {
            return back()->with('error', $this->walletPaymentLockedMessage($payment));
        }

        $validated = $request->validate([
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bkash,nagad,bank,other',
            'transaction_id' => 'nullable|string',
            'notes' => 'nullable|string'
        ]);

        $remainingBeforePayment = (float) $payment->dueBill->amount
            - (float) $payment->dueBill->paid_amount
            + (float) $payment->amount;
        if ((float) $validated['amount'] > $remainingBeforePayment) {
            return back()->withErrors(['amount' => 'Payment cannot exceed the remaining balance of ৳' . number_format($remainingBeforePayment, 2)])->withInput();
        }

        $payment->update($validated);

        // Recalculate bill's paid amount
        $bill = $payment->dueBill;
        $totalPaid = DueBillPayment::where('due_bill_id', $bill->id)->sum('amount');
        $bill->paid_amount = $totalPaid;

        // Update bill status
        if ($totalPaid >= $bill->amount) {
            $bill->status = 'paid';
        } elseif ($totalPaid > 0) {
            $bill->status = 'partially_paid';
        } else {
            $bill->status = 'unpaid';
        }

        $bill->save();

        return redirect()->route('due-bills.invoice', ['id' => $bill->id, 'print' => 1])
            ->with('success', 'Payment updated successfully');
    }

    /**
     * Delete payment
     */
    public function destroy($id)
    {
        $payment = DueBillPayment::findOrFail($id);
        $billId = $payment->due_bill_id;

        // A payment that came from the client's advance / security deposit hands the
        // money back to that wallet when it is deleted (see DueBillPayment::booted()).
        $returnedToWallet = $payment->isWalletFunded()
            ? ['wallet' => $payment->payment_method, 'amount' => (float) $payment->amount]
            : null;

        DB::transaction(function () use ($payment, $billId) {
            $payment->delete();

            // Recalculate bill's paid amount and status
            DueBill::findOrFail($billId)->syncPaymentStatus();
        });

        $message = 'Payment deleted successfully';
        if ($returnedToWallet) {
            $message .= '. ৳' . number_format($returnedToWallet['amount'], 2) . ' went back to the client\'s '
                . ($returnedToWallet['wallet'] === 'advance' ? 'advance' : 'security deposit') . '.';
        }

        return response()->json(['success' => true, 'message' => $message]);
    }

    /**
     * Payments taken from advance / deposit are created by the wallet, not typed in by hand,
     * so editing their amount or method would break the wallet balance.
     */
    private function walletPaymentLockedMessage(DueBillPayment $payment): string
    {
        return 'This payment was adjusted from the client\'s ' . strtolower($payment->method_label)
            . ' and cannot be edited. Delete it to return the money to the client, then record it again if needed.';
    }

    /**
     * Get client's payment history
     */
    public function clientPaymentHistory($clientId, Request $request)
    {
        $client = Client::findOrFail($clientId);

        $query = DueBillPayment::where('client_id', $clientId);

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('payment_date', [
                $request->from_date,
                $request->to_date
            ]);
        }

        $payments = $query->with('dueBill')
            ->orderBy('payment_date', 'desc')
            ->paginate(20);

        $totalPaid = $client->dueBillPayments()->sum('amount');
        $totalDue = $client->dueBills()->sum('amount');

        return view('due_bill_payments.client_history', compact(
            'client',
            'payments',
            'totalPaid',
            'totalDue'
        ));
    }

    /**
     * Payment report for a date range: totals per method, who received how much, and every payment.
     * received_by = a user id, or "none" for payments whose receiver was never recorded.
     */
    public function report(Request $request)
    {
        $request->validate([
            'from_date'   => 'nullable|date',
            'to_date'     => 'nullable|date',
            'received_by' => ['nullable', 'regex:/^(\d+|none)$/'],
        ]);

        $tracksReceiver = DueBillPayment::tracksReceiver();
        $inRange = DueBillPayment::query()
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->where('payment_date', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->where('payment_date', '<=', $request->to_date);
            });

        // Money handed to a person, so not the bills settled from advance / deposit. Always lists everyone
        // in the date range, whoever the rest of the page is filtered to.
        $byReceiver = collect();
        if ($tracksReceiver) {
            $byReceiver = (clone $inRange)->whereIn('payment_method', DueBillPayment::CASH_METHODS)
                ->selectRaw('received_by, COUNT(*) AS payments, SUM(amount) AS total')
                ->groupBy('received_by')
                ->orderByRaw('received_by IS NULL, total DESC')
                ->with('receiver:id,name')
                ->get();
        }

        $query = clone $inRange;
        if ($tracksReceiver && $request->filled('received_by')) {
            $query->whereIn('payment_method', DueBillPayment::CASH_METHODS);
            $request->received_by === 'none'
                ? $query->whereNull('received_by')
                : $query->where('received_by', (int) $request->received_by);
        }

        $byMethod = (clone $query)->selectRaw('payment_method, SUM(amount) AS total')
            ->groupBy('payment_method')->pluck('total', 'payment_method');
        $totalAmount = $byMethod->sum();

        $payments = $query->with(['client', 'dueBill', 'receiver:id,name'])
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('due_bill_payments.report', compact(
            'payments',
            'totalAmount',
            'byMethod',
            'byReceiver',
            'tracksReceiver'
        ));
    }

    /**
     * Generate and download payment statement PDF for a client
     */
    public function paymentStatementPdf($clientId)
    {
        try {
            $client = Client::findOrFail($clientId);
            $payments = DueBillPayment::where('client_id', $clientId)
                ->with('dueBill')
                ->orderBy('payment_date', 'desc')
                ->get();

            $totalAmount = $payments->sum('amount');
            $byMethod = $payments->groupBy('payment_method')
                ->map(fn($items) => $items->sum('amount'));

            // Generate HTML
            $html = view('due_bill_payments.statement-pdf', compact(
                'client',
                'payments',
                'totalAmount',
                'byMethod'
            ))->render();

            // Return as downloadable HTML (print-to-PDF via browser)
            return response($html, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'inline; filename="payment-statement-' . $client->username . '.html"'
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error generating payment statement: ' . $e->getMessage());
        }
    }

    /**
     * Redirect to printable invoice for a payment
     */
    public function invoice($id)
    {
        $payment = DueBillPayment::findOrFail($id);
        return redirect()->route('due-bills.invoice', ['id' => $payment->due_bill_id, 'print' => 1]);
    }
}

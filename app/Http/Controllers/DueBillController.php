<?php

namespace App\Http\Controllers;

use App\Exceptions\WalletException;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Client;
use App\Services\BillCallList;
use App\Services\ClientWalletService;
use App\Services\DueBillException;
use App\Services\DueBillListQuery;
use App\Services\DueBillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Yajra\DataTables\DataTables;
use Dompdf\Dompdf;
use Dompdf\Options;

class DueBillController extends Controller
{
    /**
     * Bills list. The page itself only holds the toolbar; rows, chip counts and the summary
     * cards come from billsTable() so they always agree with each other.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->billsTable($request);
        }

        $ispOptions = Client::query()->whereNotNull('isp_code')->where('isp_code', '!=', '')
            ->distinct()->orderBy('isp_code')->pluck('isp_code')
            ->map(function ($isp) {
                return strtolower($isp);
            })->unique()->values();

        // Months that have bills, newest first, for the period picker.
        $periods = DueBill::query()->select('year', 'month')->distinct()
            ->orderByDesc('year')->orderByDesc('month')->limit(36)->get()
            ->map(function ($row) {
                return [
                    'value' => sprintf('%04d-%02d', $row->year, $row->month),
                    'label' => Carbon::createFromDate((int) $row->year, (int) $row->month, 1)->format('F Y'),
                ];
            });

        $walletReady = app(ClientWalletService::class)->isReady();
        $currency = isp_setting('currency_symbol', '৳');

        // Opened as "bills of one client" (?client_id=…): name them in the summary line.
        $filterClient = $request->filled('client_id')
            ? Client::withTrashed()->select('id', 'name', 'username')->find((int) $request->input('client_id'))
            : null;

        return view('due_bills.index', compact('ispOptions', 'periods', 'walletReady', 'currency', 'filterClient'));
    }

    private function billsTable(Request $request)
    {
        $filters = [
            'period'    => $request->input('period'),
            'isp'       => $request->input('isp'),
            'client_id' => $request->input('client_id'),
        ];
        $status = in_array($request->input('status'), DueBillListQuery::STATUSES, true) ? $request->input('status') : 'open';
        $sort = in_array($request->input('sort'), DueBillListQuery::SORTS, true) ? $request->input('sort') : 'newest';
        $term = trim((string) data_get($request->input('search'), 'value', ''));

        $query = DueBillListQuery::base();
        DueBillListQuery::applyScope($query, $filters);
        DueBillListQuery::applyStatus($query, $status);

        $today = now()->startOfDay();

        return DataTables::of($query)
            // Our own search (phone formats, month names) replaces the built-in one, which cannot
            // search the joined client columns.
            ->filter(function ($q) use ($term) {
                if ($term !== '') {
                    DueBillListQuery::applySearch($q, $term);
                }
            })
            // Sorting comes from the sort box, not from column headers.
            ->order(function ($q) use ($sort) {
                DueBillListQuery::applySort($q, $sort);
            })
            ->setRowId(function ($bill) {
                return 'bill-' . $bill->id;
            })
            ->addColumn('period', function ($bill) {
                return $bill->month_year;
            })
            ->addColumn('remaining', function ($bill) {
                return max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2));
            })
            ->addColumn('is_open', function ($bill) {
                return in_array($bill->status, DueBillService::OPEN_STATUSES, true);
            })
            ->addColumn('due_label', function ($bill) {
                return $bill->due_date ? $bill->due_date->format('d M Y') : null;
            })
            ->addColumn('due_in_days', function ($bill) use ($today) {
                // negative = days overdue
                return $bill->due_date ? (int) $today->diffInDays($bill->due_date->copy()->startOfDay(), false) : null;
            })
            ->addColumn('reminded_label', function ($bill) {
                return $bill->reminder_sent_at ? $bill->reminder_sent_at->diffForHumans() : null;
            })
            ->addColumn('reminded_today', function ($bill) {
                return $bill->reminder_sent_at ? $bill->reminder_sent_at->isToday() : false;
            })
            ->editColumn('amount', function ($bill) {
                return round((float) $bill->amount, 2);
            })
            ->editColumn('paid_amount', function ($bill) {
                return round((float) $bill->paid_amount, 2);
            })
            ->editColumn('notes', function ($bill) {
                return $bill->notes ? Str::limit($bill->notes, 120) : null;
            })
            ->removeColumn('bill_date', 'due_date', 'reminder_sent_at', 'created_at', 'updated_at')
            // Plain data: the page escapes every value when it builds the row (escaping here as well
            // showed names like "Karim &amp; Sons" with the entities visible).
            ->escapeColumns([])
            ->with([
                'stats'       => DueBillListQuery::stats($filters, $term),
                'collections' => DueBillListQuery::collections(),
            ])
            ->make(true);
    }

    /**
     * The bill the clients list "Pay" button should collect for: the client's OLDEST open bill.
     * Extra money kept as advance then pays the newer ones, the same oldest-first order the wallet uses.
     * bill_id is null when nothing is due (the page then offers advance / a new bill instead).
     */
    public function clientCollectBill($clientId)
    {
        $client = Client::findOrFail($clientId);
        $open = app(DueBillService::class)->openBills($client->id);
        $oldest = $open->last(); // openBills() is newest first

        return response()->json([
            'bill_id'    => $oldest['id'] ?? null,
            'open_count' => $open->count(),
            'total_due'  => round($open->sum('remaining'), 2),
            'client'     => ['id' => $client->id, 'name' => $client->name],
        ]);
    }

    /**
     * Everything the "Collect payment" dialog needs about one bill.
     */
    public function collectInfo($id)
    {
        $bill = DueBill::with('client')->findOrFail($id);
        $client = $bill->client;
        $service = app(DueBillService::class);
        $wallet = app(ClientWalletService::class);

        $otherBills = $service->openBills($bill->client_id, $bill->id);

        return response()->json([
            'bill' => [
                'id'        => $bill->id,
                'period'    => $bill->month_year,
                'amount'    => round((float) $bill->amount, 2),
                'paid'      => round((float) $bill->paid_amount, 2),
                'remaining' => max(0, round((float) $bill->remaining_balance, 2)),
                'status'    => $bill->status,
                'due_date'  => $bill->due_date ? $bill->due_date->format('d M Y') : null,
            ],
            'client' => $client ? [
                'id'       => $client->id,
                'name'     => $client->name,
                'username' => $client->username,
                'contact'  => $client->contact,
            ] : null,
            'other_bills'  => $otherBills,
            'other_due'    => round($otherBills->sum('remaining'), 2),
            'advance'      => $wallet->isReady() ? $wallet->balance($bill->client_id, 'advance') : 0,
            'wallet_ready' => $wallet->isReady(),
            'auto_print'   => (bool) isp_setting('auto_push_paid_invoice', false, $client->isp_code ?? null),
            'currency'     => isp_setting('currency_symbol', '৳', $client->isp_code ?? null),
            'invoice_url'  => route('due-bills.invoice', ['id' => $bill->id, 'print' => 1]),
            'today'        => now()->toDateString(),
        ]);
    }

    /**
     * Take a payment for one bill from the list / bill page dialog (full or part, any method).
     */
    public function collect(Request $request, $id)
    {
        $bill = DueBill::with('client')->findOrFail($id);

        $validated = $request->validate([
            'amount'         => 'required|numeric|min:0.01|max:99999999',
            'payment_method' => 'required|in:' . implode(',', DueBillPayment::CASH_METHODS),
            'payment_date'   => 'required|date|before_or_equal:' . now()->addDay()->toDateString(),
            'transaction_id' => 'nullable|string|max:191',
            'notes'          => 'nullable|string|max:1000',
        ], [
            'payment_date.before_or_equal' => 'The payment date cannot be in the future.',
        ]);

        try {
            $result = app(DueBillService::class)->collect($bill, $validated, [
                'keep_excess_as_advance' => $request->boolean('keep_excess_as_advance'),
                'send_sms'               => $request->boolean('send_sms', true),
            ]);
        } catch (DueBillException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => [$e->field => [$e->getMessage()]]], 422);
        } catch (WalletException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $bill = $result['bill'];
        $currency = isp_setting('currency_symbol', '৳', $bill->client->isp_code ?? null);
        $remaining = max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2));

        $message = $currency . number_format((float) $validated['amount'], 2) . ' received from ' . ($bill->client->name ?? 'client')
            . ' for ' . $bill->month_year . '.';
        $message .= $remaining > 0 ? ' Still due: ' . $currency . number_format($remaining, 2) . '.' : ' Bill fully paid.';
        if ($result['excess'] > 0) {
            // The extra goes into advance, and advance pays the client's older unpaid bills straight away.
            $appliedTotal = round((float) ($result['advance']['applied_total'] ?? 0), 2);
            $periods = collect($result['advance']['applied'] ?? [])->pluck('period')->filter()->unique()->implode(', ');
            if ($appliedTotal > 0) {
                $message .= ' ' . $currency . number_format($appliedTotal, 2) . ' of the extra paid other unpaid bills' . ($periods ? ' (' . $periods . ')' : '') . '.';
            }
            $kept = round($result['excess'] - $appliedTotal, 2);
            if ($kept > 0) {
                $message .= ' ' . $currency . number_format($kept, 2) . ' kept as advance.';
            }
        }

        return response()->json([
            'success'     => true,
            'message'     => $message,
            'bill'        => [
                'id'        => $bill->id,
                'status'    => $bill->status,
                'paid'      => round((float) $bill->paid_amount, 2),
                'remaining' => $remaining,
            ],
            'sms_sent'    => $result['sms_sent'],
            'auto_print'  => (bool) isp_setting('auto_push_paid_invoice', false, $bill->client->isp_code ?? null),
            'invoice_url' => route('due-bills.invoice', ['id' => $bill->id, 'print' => 1]),
        ]);
    }

    // ── Monthly bill generation ─────────────────────────────────────────────

    /**
     * Page for creating one month's bills for many clients at once.
     */
    public function generate(Request $request)
    {
        $ispOptions = Client::query()->whereNotNull('isp_code')->where('isp_code', '!=', '')
            ->distinct()->orderBy('isp_code')->pluck('isp_code')
            ->map(function ($isp) {
                return strtolower($isp);
            })->unique()->values();

        $period = DueBillListQuery::parsePeriod($request->query('period')) ?: [now()->year, now()->month];

        return view('due_bills.generate', [
            'ispOptions' => $ispOptions,
            'period'     => sprintf('%04d-%02d', $period[0], $period[1]),
            'currency'   => isp_setting('currency_symbol', '৳'),
        ]);
    }

    /**
     * Who would get a bill for the chosen month, and who is left out and why.
     */
    public function generatePreview(Request $request)
    {
        $request->validate([
            'period'          => ['required', 'regex:/^20\d\d-(0[1-9]|1[0-2])$/'],
            'isp'             => 'nullable|string|max:50',
            'include_expired' => 'nullable|boolean',
        ]);

        [$year, $month] = DueBillListQuery::parsePeriod($request->input('period'));

        $clients = $this->generateCandidates($request->input('isp'), $request->boolean('include_expired'))->get();
        $prices = app(DueBillService::class)->packagePrices($clients);
        $billed = DueBill::where('year', $year)->where('month', $month)
            ->whereIn('client_id', $clients->pluck('id'))
            ->pluck('amount', 'client_id');

        $rows = $clients->map(function (Client $c) use ($prices, $billed) {
            $price = $prices[$c->id];
            if ($billed->has($c->id)) {
                $state = 'billed';
            } elseif ($price === null || $price <= 0) {
                $state = 'no_price';
            } else {
                $state = 'ready';
            }

            return [
                'id'       => $c->id,
                'name'     => $c->name,
                'username' => $c->username,
                'contact'  => $c->contact,
                'package'  => $c->package,
                'isp'      => $c->isp_code,
                'status'   => $c->status,
                'price'    => $price,
                'billed'   => $billed->has($c->id) ? round((float) $billed[$c->id], 2) : null,
                'state'    => $state,
            ];
        })->values();

        $ready = $rows->where('state', 'ready');

        return response()->json([
            'period_label' => Carbon::createFromDate($year, $month, 1)->format('F Y'),
            'rows'         => $rows,
            'summary'      => [
                'ready'       => $ready->count(),
                'ready_total' => round($ready->sum('price'), 2),
                'billed'      => $rows->where('state', 'billed')->count(),
                'no_price'    => $rows->where('state', 'no_price')->count(),
            ],
        ]);
    }

    /**
     * Create the bills for one batch of clients (the page sends them in small batches and shows progress,
     * so a few hundred clients and their SMS never run into a request timeout).
     */
    public function generateRun(Request $request)
    {
        $validated = $request->validate([
            'period'       => ['required', 'regex:/^20\d\d-(0[1-9]|1[0-2])$/'],
            'bill_date'    => 'required|date',
            'due_date'     => 'required|date|after_or_equal:bill_date',
            'send_sms'     => 'nullable|boolean',
            'client_ids'   => 'required|array|min:1|max:50',
            'client_ids.*' => 'integer|distinct',
        ]);

        [$year, $month] = DueBillListQuery::parsePeriod($validated['period']);
        $service = app(DueBillService::class);

        $clients = Client::whereIn('id', $validated['client_ids'])->whereNull('closed_at')->get()->keyBy('id');
        $prices = $service->packagePrices($clients);

        $results = [];
        foreach ($validated['client_ids'] as $clientId) {
            $client = $clients->get($clientId);
            if (!$client) {
                $results[] = ['client_id' => $clientId, 'ok' => false, 'message' => 'Client not found or closed.'];
                continue;
            }

            // The price is looked up again here: never trust an amount sent by the browser.
            $price = $prices[$client->id];
            if ($price === null || $price <= 0) {
                $results[] = ['client_id' => $clientId, 'ok' => false, 'message' => 'No price for package "' . $client->package . '".'];
                continue;
            }

            try {
                $created = $service->createBill($client, [
                    'month'     => $month,
                    'year'      => $year,
                    'bill_date' => $validated['bill_date'],
                    'due_date'  => $validated['due_date'],
                    'amount'    => $price,
                ], ['send_sms' => $request->boolean('send_sms')]);

                $results[] = [
                    'client_id'       => $clientId,
                    'ok'              => true,
                    'bill_id'         => $created['bill']->id,
                    'amount'          => round($price, 2),
                    'advance_applied' => $created['advance_applied'],
                    'sms_sent'        => $created['sms_sent'],
                ];
            } catch (DueBillException $e) {
                $results[] = ['client_id' => $clientId, 'ok' => false, 'skipped' => true, 'message' => $e->getMessage()];
            } catch (\Throwable $e) {
                \Log::error('Bill generation failed', ['client_id' => $clientId, 'error' => $e->getMessage()]);
                $results[] = ['client_id' => $clientId, 'ok' => false, 'message' => 'Could not create the bill.'];
            }
        }

        return response()->json(['results' => $results]);
    }

    private function generateCandidates(?string $isp, bool $includeExpired)
    {
        return Client::query()
            ->select('id', 'name', 'username', 'contact', 'package', 'isp_code', 'status')
            ->whereNull('closed_at')
            ->whereIn('status', $includeExpired ? ['Active', 'Expired'] : ['Active'])
            ->when(trim((string) $isp) !== '', function ($q) use ($isp) {
                $q->where('isp_code', strtolower(trim($isp)));
            })
            ->orderBy('name');
    }
    /**
     * Show form for creating a new due bill
     */
    public function create(Request $request)
    {
        $clients = Client::select('id', 'name', 'username', 'status', 'closed_at')->orderBy('name')->get();
        $period = DueBillListQuery::parsePeriod($request->query('period')) ?: [now()->year, now()->month];
        $selectedClient = (int) $request->query('client_id') ?: null;

        return view('due_bills.create', [
            'clients'        => $clients,
            'period'         => sprintf('%04d-%02d', $period[0], $period[1]),
            'selectedClient' => $selectedClient,
            'currency'       => isp_setting('currency_symbol', '৳'),
        ]);
    }

    /**
     * Store a newly created due bill (the "New bill" form and the client list's quick bill).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2020|max:2100',
            'bill_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:bill_date',
            'amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string',
            // from tomorrow: today's reminder may have gone out already
            'pay_on' => 'nullable|date_format:Y-m-d|after:today|before_or_equal:+90 days',
        ], [
            'pay_on.after' => 'The day they will pay must be tomorrow or later.',
            'pay_on.before_or_equal' => 'Pick a day within 90 days.',
        ]);

        $client = Client::findOrFail($validated['client_id']);

        try {
            $created = app(DueBillService::class)->createBill($client, $validated, [
                'send_sms' => $request->boolean('send_sms', true),
            ]);
        } catch (DueBillException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['month' => $e->getMessage()])->withInput();
        }

        $bill = $created['bill'];
        $payOn = $this->savePayDay($client, $validated, $created['total_due']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Due bill created successfully.',
                'bill_id' => $bill->id,
                'amount' => round((float) $validated['amount'], 2),
                'previous_due' => $created['previous_due'],
                'total_due' => $created['total_due'],
                'previous_bills' => $created['previous_bills'],
                // Advance (অগ্রিম) that was used on the client's bills just now
                'advance_applied' => $created['advance_applied'],
                'advance_balance' => $created['advance_balance'],
                'bill_remaining' => $created['bill_remaining'],
                'bill_status' => $bill->status,
                'notes' => trim((string) $bill->notes),
                'pay_on' => $payOn,
            ]);
        }

        $message = 'Bill for ' . $client->name . ' (' . $bill->month_year . ') created.';
        if ($created['advance_applied'] > 0) {
            $message .= ' ৳' . number_format($created['advance_applied'], 2) . ' was paid from the client\'s advance.';
        }

        if ($request->input('after') === 'another') {
            return redirect()->route('due-bills.create', ['period' => sprintf('%04d-%02d', $bill->year, $bill->month)])
                ->with('success', $message);
        }

        return redirect()->route('due-bills.index', ['period' => sprintf('%04d-%02d', $bill->year, $bill->month), 'status' => 'all'])
            ->with('success', $message);
    }

    /**
     * "Will pay on" of the quick bill: goes to the call list, which reminds on that day.
     * Returns the day to show, or null when there is nothing to remind about.
     */
    private function savePayDay(Client $client, array $data, float $totalDue): ?string
    {
        $calls = app(BillCallList::class);
        if (empty($data['pay_on']) || $totalDue <= 0 || !$calls->ready()) {
            return null;
        }

        try {
            return $calls->promise($client, $data['pay_on'], $data['notes'] ?? null, $totalDue)->next_on->format('d M Y');
        } catch (\Throwable $e) {
            report($e); // the bill itself is already made

            return null;
        }
    }

    /**
     * Display the specified due bill
     */
    public function show($id)
    {
        $bill = DueBill::with('client', 'payments')->findOrFail($id);
        return view('due_bills.show', compact('bill'));
    }

    /**
     * Show form for editing due bill
     */
    public function edit($id)
    {
        $bill = DueBill::findOrFail($id);
        $clients = Client::select('id', 'name', 'username')->orderBy('name')->get();
        return view('due_bills.edit', compact('bill', 'clients'));
    }

    /**
     * Update the specified due bill.
     *
     * The status is not typed in: it follows the money. A bill is paid when its payments cover it,
     * so the only way to mark it paid is to record the payment ("Collect").
     */
    public function update(Request $request, $id)
    {
        $bill = DueBill::findOrFail($id);
        $paid = round((float) $bill->paid_amount, 2);

        $validated = $request->validate([
            'bill_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:bill_date',
            'amount' => 'required|numeric|min:' . max(0.01, $paid),
            'notes' => 'nullable|string'
        ], [
            'amount.min' => $paid > 0
                ? 'The amount cannot be less than what has already been paid (৳' . number_format($paid, 2) . '). Delete a payment first if it was wrong.'
                : 'The amount must be above zero.',
        ]);

        $amountChanged = round((float) $validated['amount'], 2) !== round((float) $bill->amount, 2);
        $bill->fill($validated);

        // Only a changed amount can change the status; an old bill whose status was set by hand keeps it.
        if ($amountChanged) {
            $bill->status = $paid >= round((float) $bill->amount, 2) ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid');
        }

        $bill->save();

        return redirect()->route('due-bills.show', $bill->id)
            ->with('success', 'Bill updated.');
    }

    /**
     * Delete the specified due bill (its payments go with it; advance / deposit used on it is given back).
     */
    public function destroy($id)
    {
        $bill = DueBill::withCount('payments')->findOrFail($id);
        $label = $bill->month_year;

        \DB::transaction(function () use ($bill) {
            $bill->delete();
        });

        return response()->json(['success' => true, 'message' => 'The ' . $label . ' bill was deleted.']);
    }

    /**
     * Get client's due bills
     */
    public function clientBills($clientId)
    {
        $client = Client::findOrFail($clientId);
        $bills = $client->dueBills()->orderBy('due_date', 'desc')->paginate(20);

        return view('due_bills.client_bills', compact('client', 'bills'));
    }

    /**
     * Mark bill as paid: the whole remaining balance, in cash. (Older entry point; the bills list and
     * bill page now use the "Collect payment" dialog, which also takes part payments and other methods.)
     */
    public function markAsPaid($id)
    {
        $bill = DueBill::with('client')->findOrFail($id);
        $autoPushInvoice = (bool) isp_setting('auto_push_paid_invoice', false, $bill->client->isp_code ?? null);

        $remaining = max(0, round((float) $bill->remaining_balance, 2));
        if ($remaining <= 0) {
            return redirect()->route('due-bills.show', $bill->id)->with('info', 'This bill is already fully paid.');
        }

        try {
            app(DueBillService::class)->collect($bill, [
                'amount'         => $remaining,
                'payment_method' => 'cash',
                'payment_date'   => now()->toDateString(),
                'notes'          => 'Marked as paid',
            ]);
        } catch (DueBillException $e) {
            return redirect()->route('due-bills.show', $bill->id)->with('error', $e->getMessage());
        }

        if ($autoPushInvoice) {
            return redirect()->route('due-bills.invoice', ['id' => $bill->id, 'print' => 1])
                ->with('success', 'Bill marked as paid successfully!');
        }

        return redirect()->route('due-bills.show', $bill->id)->with('success', 'Bill marked as paid.');
    }

    /**
     * Display printable invoice for a due bill
     */
    public function invoice($id)
    {
        $bill = DueBill::with(['client', 'payments' => function ($q) {
            $q->orderBy('payment_date', 'asc')->orderBy('id', 'asc');
        }])->findOrFail($id);

        return view('due_bills.invoice', compact('bill'));
    }

    /**
     * Send a manual SMS reminder for an unpaid bill.
     */
    public function sendReminder($id)
    {
        $bill = DueBill::with('client')->findOrFail($id);

        if ($bill->sendReminder()) {
            if (request()->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Payment reminder sent successfully.']);
            }

            return redirect()->back()->with('success', 'Payment reminder sent successfully.');
        }

        if (request()->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Reminder was not sent. It may already have been sent today, or the client has no contact number.'
            ], 422);
        }

        return redirect()->back()->with('error', 'Reminder was not sent. The bill may be paid, already reminded today, or have no contact number.');
    }

    /**
     * Send reminders for multiple selected bills.
     */
    public function sendBulkReminders(Request $request)
    {
        $validated = $request->validate([
            'bill_ids' => 'required|array|min:1',
            'bill_ids.*' => 'integer|distinct|exists:due_bills,id',
        ]);

        $sent = 0;
        $skipped = 0;

        DueBill::with('client')
            ->whereIn('id', $validated['bill_ids'])
            ->get()
            ->each(function (DueBill $bill) use (&$sent, &$skipped) {
                if ($bill->sendReminder()) {
                    $sent++;
                } else {
                    $skipped++;
                }
            });

        return response()->json([
            'success' => $sent > 0,
            'sent' => $sent,
            'skipped' => $skipped,
            'message' => "{$sent} reminder(s) sent. {$skipped} skipped."
        ], $sent > 0 ? 200 : 422);
    }



    /**
     * Get unpaid bills for a client (API endpoint)
     */
    public function getBillsForClient($clientId)
    {
        try {
            // Get all bills for client (including paid ones for reference)
            $bills = DueBill::where('client_id', $clientId)
                ->orderBy('due_date', 'desc')
                ->get()
                ->map(function ($bill) {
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
                });

            return response()->json([
                'success' => true,
                'bills' => $bills,
                'total_count' => count($bills)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'total_count' => 0
            ], 500);
        }
    }

    /**
     * Generate and download bill statement PDF for a client
     */
    public function billStatementPdf($clientId)
    {
        try {
            $client = Client::findOrFail($clientId);
            $bills = DueBill::where('client_id', $clientId)
                ->with('payments')
                ->orderBy('year', 'desc')
                ->orderBy('month', 'desc')
                ->get();

            $totalAmount = $bills->sum('amount');
            $totalPaid = $bills->sum('paid_amount');
            $totalRemaining = $totalAmount - $totalPaid;

            // Generate HTML
            $html = view('due_bills.statement-pdf', compact(
                'client',
                'bills',
                'totalAmount',
                'totalPaid',
                'totalRemaining'
            ))->render();

            // Return as downloadable PDF using browser print
            return response($html, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'inline; filename="bill-statement-' . $client->username . '.html"'
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error generating bill statement: ' . $e->getMessage());
        }
    }

    /**
     * Billing report: summary, month-by-month, aging of what is owed, ISPs, top debtors, and every bill.
     * Same filter rules as the bills list (DueBillListQuery), so both pages always agree.
     */
    public function report(Request $request)
    {
        if ($request->ajax()) {
            return $this->reportTable($request);
        }

        $ispOptions = Client::query()->whereNotNull('isp_code')->where('isp_code', '!=', '')
            ->distinct()->orderBy('isp_code')->pluck('isp_code')
            ->map(function ($isp) {
                return strtolower($isp);
            })->unique()->values();

        $range = DueBill::query()->selectRaw('MIN(year * 100 + month) AS first, MAX(year * 100 + month) AS last')->first();
        $firstPeriod = $range && $range->first ? sprintf('%04d-%02d', intdiv((int) $range->first, 100), (int) $range->first % 100) : now()->format('Y-m');

        $filterClient = $request->filled('client_id')
            ? Client::withTrashed()->select('id', 'name', 'username')->find((int) $request->input('client_id'))
            : null;

        return view('due_bills.report', [
            'ispOptions'   => $ispOptions,
            'firstPeriod'  => $firstPeriod,
            'currency'     => isp_setting('currency_symbol', '৳'),
            'filterClient' => $filterClient,
        ]);
    }

    /** Filters of the report page, from the request. */
    private function reportFilters(Request $request): array
    {
        return [
            'filters' => [
                'from'      => $request->input('from'),
                'to'        => $request->input('to'),
                'isp'       => $request->input('isp'),
                'client_id' => $request->input('client_id'),
                'age'       => $request->input('age'),
            ],
            'status' => in_array($request->input('status'), DueBillListQuery::STATUSES, true) ? $request->input('status') : 'all',
            'sort'   => in_array($request->input('sort'), DueBillListQuery::SORTS, true) ? $request->input('sort') : 'newest',
            'search' => trim((string) ($request->input('q') ?? data_get($request->input('search'), 'value', ''))),
        ];
    }

    private function reportTable(Request $request)
    {
        ['filters' => $filters, 'status' => $status, 'sort' => $sort, 'search' => $term] = $this->reportFilters($request);

        $query = DueBillListQuery::withReceivers(DueBillListQuery::base());
        DueBillListQuery::applyScope($query, $filters);
        DueBillListQuery::applyStatus($query, $status);
        $today = now()->startOfDay();

        $table = DataTables::of($query)
            ->filter(function ($q) use ($term) {
                if ($term !== '') {
                    DueBillListQuery::applySearch($q, $term);
                }
            })
            ->order(function ($q) use ($sort) {
                DueBillListQuery::applySort($q, $sort);
            })
            ->addColumn('period', function ($bill) {
                return $bill->month_year;
            })
            ->addColumn('remaining', function ($bill) {
                return max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2));
            })
            ->addColumn('is_open', function ($bill) {
                return in_array($bill->status, DueBillService::OPEN_STATUSES, true);
            })
            ->addColumn('due_label', function ($bill) {
                return $bill->due_date ? $bill->due_date->format('d M Y') : null;
            })
            ->addColumn('due_in_days', function ($bill) use ($today) {
                return $bill->due_date ? (int) $today->diffInDays($bill->due_date->copy()->startOfDay(), false) : null;
            })
            ->editColumn('amount', function ($bill) {
                return round((float) $bill->amount, 2);
            })
            ->editColumn('paid_amount', function ($bill) {
                return round((float) $bill->paid_amount, 2);
            })
            ->removeColumn('bill_date', 'due_date', 'reminder_sent_at', 'notes', 'created_at', 'updated_at')
            ->escapeColumns([]);

        // The breakdowns only change with the filters, not with paging: the page asks for them on the first draw
        // after a filter change (with_summary=1) and keeps them while paging.
        if ($request->boolean('with_summary')) {
            $table->with([
                'stats'   => DueBillListQuery::stats($filters, $term),
                'monthly' => DueBillListQuery::monthly($filters, $status, $term),
                'aging'   => DueBillListQuery::aging($filters, $term),
                'isps'    => DueBillListQuery::byIsp($filters, $status, $term),
                'debtors' => DueBillListQuery::topDebtors($filters, $term),
                'totals'  => $this->reportTotals($filters, $status, $term),
            ]);
        }

        return $table->make(true);
    }

    /** Billed / collected / due of exactly the bills the report lists (status filter included). */
    private function reportTotals(array $filters, string $status, string $term): array
    {
        $open = DueBillListQuery::openSql();
        $remaining = DueBillListQuery::remainingSql();
        $row = DueBillListQuery::reportQuery($filters, $status, $term)
            ->selectRaw("COUNT(*) AS bills, COUNT(DISTINCT due_bills.client_id) AS clients,
                COALESCE(SUM(due_bills.amount), 0) AS billed, COALESCE(SUM(due_bills.paid_amount), 0) AS collected,
                COALESCE(SUM(CASE WHEN {$open} THEN {$remaining} ELSE 0 END), 0) AS due")
            ->first();
        $billed = round((float) $row->billed, 2);
        $collected = round((float) $row->collected, 2);

        return [
            'bills'     => (int) $row->bills,
            'clients'   => (int) $row->clients,
            'billed'    => $billed,
            'collected' => $collected,
            'due'       => round((float) $row->due, 2),
            'rate'      => $billed > 0 ? (int) floor($collected / $billed * 100) : 0,
        ];
    }

    /**
     * Every bill the report shows, as a CSV file (opens in Excel; UTF-8 with BOM so Bangla names survive).
     * The old Excel / CSV / PDF buttons exported only the rows of the page on screen.
     */
    public function reportExport(Request $request)
    {
        ['filters' => $filters, 'status' => $status, 'sort' => $sort, 'search' => $term] = $this->reportFilters($request);

        $query = DueBillListQuery::withReceivers(DueBillListQuery::base());
        DueBillListQuery::applyScope($query, $filters);
        DueBillListQuery::applyStatus($query, $status);
        if ($term !== '') {
            DueBillListQuery::applySearch($query, $term);
        }
        DueBillListQuery::applySort($query, $sort);

        $filename = 'bills-report-' . now()->format('Y-m-d-His') . '.csv';
        $today = now()->startOfDay();

        return response()->streamDownload(function () use ($query, $today) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Bill ID', 'Client', 'Customer ID', 'Phone', 'Address', 'ISP', 'Package', 'Month', 'Bill date', 'Due date',
                'Amount', 'Paid', 'Due', 'Status', 'Days late', 'Received by']);

            foreach ($query->cursor() as $b) {
                $remaining = max(0, round((float) $b->amount - (float) $b->paid_amount, 2));
                $open = in_array($b->status, DueBillService::OPEN_STATUSES, true);
                $late = $open && $b->due_date ? max(0, (int) $b->due_date->copy()->startOfDay()->diffInDays($today, false)) : 0;
                fputcsv($out, [
                    $b->id, $b->client_name, $b->client_username, $b->client_contact, $b->client_address, $b->client_isp, $b->client_package,
                    $b->month_year, optional($b->bill_date)->format('Y-m-d'), optional($b->due_date)->format('Y-m-d'),
                    number_format((float) $b->amount, 2, '.', ''), number_format((float) $b->paid_amount, 2, '.', ''), number_format($open ? $remaining : 0, 2, '.', ''),
                    !$open ? 'Paid' : ($late > 0 ? 'Overdue' : ((float) $b->paid_amount > 0 ? 'Partly paid' : 'Unpaid')),
                    $late ?: '',
                    $b->received_by_names,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A printable page of the report (summary, months, aging and every bill), for printing or "Save as PDF".
     */
    public function reportPrint(Request $request)
    {
        ['filters' => $filters, 'status' => $status, 'sort' => $sort, 'search' => $term] = $this->reportFilters($request);

        $query = DueBillListQuery::withReceivers(DueBillListQuery::base());
        DueBillListQuery::applyScope($query, $filters);
        DueBillListQuery::applyStatus($query, $status);
        if ($term !== '') {
            DueBillListQuery::applySearch($query, $term);
        }
        DueBillListQuery::applySort($query, $sort);

        $limit = 3000;
        $bills = $query->limit($limit + 1)->get();
        $truncated = $bills->count() > $limit;

        return view('due_bills.report-print', [
            'bills'     => $bills->take($limit),
            'truncated' => $truncated,
            'limit'     => $limit,
            'totals'    => $this->reportTotals($filters, $status, $term),
            'monthly'   => DueBillListQuery::monthly($filters, $status, $term),
            'aging'     => DueBillListQuery::aging($filters, $term),
            'title'     => $this->reportTitle($filters, $status, $term),
            'currency'  => isp_setting('currency_symbol', '৳'),
        ]);
    }

    private function reportTitle(array $filters, string $status, string $term): string
    {
        $parts = [];
        $from = DueBillListQuery::parsePeriod($filters['from'] ?? null);
        $to = DueBillListQuery::parsePeriod($filters['to'] ?? null);
        $fmt = function ($p) {
            return Carbon::createFromDate($p[0], $p[1], 1)->format('M Y');
        };
        if ($from && $to) {
            $parts[] = $from === $to ? $fmt($from) : $fmt($from) . ' – ' . $fmt($to);
        } elseif ($from) {
            $parts[] = 'From ' . $fmt($from);
        } elseif ($to) {
            $parts[] = 'Up to ' . $fmt($to);
        } else {
            $parts[] = 'All months';
        }
        $labels = ['open' => 'To collect', 'overdue' => 'Overdue', 'unpaid' => 'Nothing paid', 'partial' => 'Partly paid', 'paid' => 'Paid'];
        if (isset($labels[$status])) {
            $parts[] = $labels[$status];
        }
        if (!empty($filters['age']) && isset(DueBillListQuery::AGE_LABELS[$filters['age']])) {
            $parts[] = DueBillListQuery::AGE_LABELS[$filters['age']];
        }
        if (!empty($filters['isp'])) {
            $parts[] = ucfirst($filters['isp']);
        }
        if (!empty($filters['client_id']) && ($c = Client::withTrashed()->find((int) $filters['client_id']))) {
            $parts[] = $c->name;
        }
        if ($term !== '') {
            $parts[] = '"' . $term . '"';
        }

        return 'Bills report · ' . implode(' · ', $parts);
    }

    /**
     * Send bill details to Telegram
     */
    public function sendTelegramNotification(Request $request)
    {
        $request->validate([
            'message' => 'required|string'
        ]);

        try {
            // Replace <br> or HTML tags with appropriate newlines or tags for Telegram
            $msg = $request->message;
            $msg = str_replace(['<br>', '<br/>', '<br />'], "\n", $msg);

            // Strip any unsupported HTML tags but leave bold/code/italic/a tags supported by Telegram HTML parse_mode
            $msg = strip_tags($msg, '<b><strong><i><em><u><ins><s><strike><del><code><pre><a>');

            // Use dedicated billing channel ID if configured in env, else fallback to standard chat ID
            $channelId = config('services.telegram.group_chat_id') ?? config('services.telegram.chat_id');

            $status = sendTelegram($msg, $channelId);
            if ($status) {
                return response()->json(['success' => true, 'message' => 'Message sent to Telegram Channel!']);
            }
            return response()->json(['success' => false, 'message' => 'Failed to send message.'], 500);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Share invoice via WhatsApp, Telegram, or Email
     */
    public function shareInvoice(Request $request, $id)
    {
        $request->validate([
            'channel' => 'required|in:whatsapp,telegram,email'
        ]);

        $bill = DueBill::with('client')->findOrFail($id);
        $client = $bill->client;
        $ispCode = $client->isp_code ?? null;
        $ispName = isp_name($ispCode, 'Carnival Networks');
        $currency = isp_setting('currency_symbol', '৳', $ispCode);
        $paymentNumber = isp_setting('payment_number', config('sms.payment_number', ''), $ispCode);
        $instruction = isp_setting('payment_instruction', config('sms.payment_instruction', 'Please pay through bKash/Nagad.'), $ispCode);
        $methods = isp_setting('payment_methods', config('sms.payment_methods', 'bKash/Nagad'), $ispCode);
        $statusLabel = ucfirst(str_replace('_', ' ', $bill->status));
        $invoiceNumber = '#INV-' . $bill->year . str_pad($bill->month, 2, '0', STR_PAD_LEFT) . '-' . str_pad($bill->id, 5, '0', STR_PAD_LEFT);
        $pdfUrl = route('due-bills.invoice-pdf', $bill->id);

        $message = "🏢 {$ispName}\n";
        $message .= "📄 INVOICE {$invoiceNumber}\n\n";
        $message .= "👤 Client: {$client->name}\n";
        $message .= "🆔 User ID: {$client->username}\n";
        if ($client->contact) {
            $message .= "📱 Contact: {$client->contact}\n";
        }
        $message .= "📅 Bill Month: " . \Carbon\Carbon::createFromDate($bill->year, $bill->month, 1)->format('F Y') . "\n";
        $message .= "💰 Total Amount: {$currency}" . number_format($bill->amount, 2) . "\n";
        $message .= "✅ Paid: {$currency}" . number_format($bill->paid_amount, 2) . "\n";
        $message .= "🔴 Balance Due: {$currency}" . number_format(max(0, $bill->remaining_balance), 2) . "\n\n";
        $message .= "📊 Status: {$statusLabel}\n";
        $note = trim((string) $bill->notes);
        if ($note !== '') {
            $message .= "🗒️ Note: {$note}\n";
        }
        $message .= "\n";
        $message .= "💳 Payment Methods: {$methods}\n";
        if ($paymentNumber) {
            $message .= "📞 Payment Number: {$paymentNumber}\n";
        }
        $message .= "\n📝 {$instruction}\n";
        $message .= "\n📎 Download Invoice PDF: {$pdfUrl}\n";
        $message .= "\nThank you for being with us!\n- {$ispName}";

        $channel = $request->channel;

        if ($channel === 'telegram') {
            try {
            $channelId = config('services.telegram.group_chat_id') ?? config('services.telegram.chat_id');
            $botToken = config('services.telegram.bot_token');

                if ($botToken && $channelId) {
                    $html = view('due_bills.invoice-pdf', compact('bill'))->render();

                    $options = new Options();
                    $options->set('isRemoteEnabled', true);
                    $options->set('isHtml5ParserEnabled', true);
                    $options->set('isPhpEnabled', true);
                    $options->set('defaultFont', 'DejaVu Sans');

                    $dompdf = new Dompdf($options);
                    $dompdf->loadHtml($html);
                    $dompdf->setPaper('A4', 'portrait');
                    $dompdf->render();
                    $pdfContent = $dompdf->output();

                    $caption = "🏢 {$ispName}\n📄 {$invoiceNumber}\n👤 {$client->name}\n💰 {$currency}" . number_format($bill->amount, 2) . "\n📊 {$statusLabel}"
                        . ($note !== '' ? "\n🗒️ " . e(Str::limit($note, 300)) : '');

                    $response = Http::attach(
                        'document',
                        $pdfContent,
                        'invoice-' . $bill->year . str_pad($bill->month, 2, '0', STR_PAD_LEFT) . '-' . $bill->id . '.pdf'
                    )->post("https://api.telegram.org/bot{$botToken}/sendDocument", [
                        'chat_id' => $channelId,
                        'caption' => $caption,
                        'parse_mode' => 'HTML'
                    ]);

                    if ($response->successful()) {
                        return response()->json(['success' => true, 'message' => 'Invoice shared to Telegram Channel!']);
                    }
                }

                return response()->json(['success' => false, 'message' => 'Failed to send to Telegram.'], 500);
            } catch (\Exception $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
        }

        if ($channel === 'whatsapp') {
            $phone = $client->contact ?? '';
            $encodedMessage = urlencode($message);
            if ($phone) {
                $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
                if (strpos($cleanPhone, '0') === 0) {
                    $cleanPhone = '88' . $cleanPhone;
                } elseif (strpos($cleanPhone, '88') === 0 && ($cleanPhone[2] ?? '') !== '0') {
                    $cleanPhone = '880' . substr($cleanPhone, 2);
                }
                $url = "https://api.whatsapp.com/send?phone={$cleanPhone}&text={$encodedMessage}";
            } else {
                $url = "https://api.whatsapp.com/send?text={$encodedMessage}";
            }
            return response()->json(['success' => true, 'url' => $url, 'pdf_url' => $pdfUrl]);
        }

        if ($channel === 'email') {
            $email = $client->email ?? '';
            $subject = "Invoice {$invoiceNumber} - {$ispName}";
            $body = urlencode($message);
            $url = $email ? "mailto:{$email}?subject=" . urlencode($subject) . "&body={$body}" : "mailto:?subject=" . urlencode($subject) . "&body={$body}";
            return response()->json(['success' => true, 'url' => $url, 'pdf_url' => $pdfUrl]);
        }

        return response()->json(['success' => false, 'message' => 'Unsupported channel.'], 400);
    }

    /**
     * Generate and download invoice PDF
     */
    public function invoicePdf($id)
    {
        try {
            $bill = DueBill::with(['client', 'payments' => function ($q) {
                $q->orderBy('payment_date', 'asc')->orderBy('id', 'asc');
            }])->findOrFail($id);

            $html = view('due_bills.invoice-pdf', compact('bill'))->render();

            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isPhpEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            $options->set('isEnablePhp', true);
            $options->set('tempDir', storage_path('tmp'));
            if (!file_exists(storage_path('tmp'))) {
                mkdir(storage_path('tmp'), 0755, true);
            }

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $filename = 'invoice-' . $bill->year . str_pad($bill->month, 2, '0', STR_PAD_LEFT) . '-' . $bill->id . '.pdf';

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"'
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'PDF generation failed: ' . $e->getMessage()], 500);
        }
    }
}

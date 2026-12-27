<?php

namespace App\Http\Controllers;

use App\Exports\ClientExport;
use App\Http\Requests\CreateClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Repositories\ClientRepository;
use App\Http\Controllers\AppBaseController;
use Illuminate\Http\Request;
use Flash;
use Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

use App\Imports\ClientsImport;
use App\Models\Client;
use App\Models\Isp;
use App\Models\Package;
use App\Models\SMS_TEMPALTE;
use App\Services\ClientListQuery;
use App\Services\ClientProfileService;
use App\Services\ClosedClientsQuery;
use Maatwebsite\Excel\Facades\Excel;

use Yajra\DataTables\DataTables;

class ClientController extends AppBaseController
{
    /** @var ClientRepository */
    private $clientRepository;

    public function __construct(ClientRepository $clientRepo)
    {
        $this->clientRepository = $clientRepo;
    }

    /**
     * Display a listing of the Client.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->clientsTable($request);
        }

        $templates = SMS_TEMPALTE::all();

        // ISPs that actually have clients: they become the ISP filter chips.
        $ispOptions = Client::query()->whereNotNull('isp_code')->distinct()->orderBy('isp_code')->pluck('isp_code');

        Cache::forget('clients_index_stats');

        $stats = Cache::remember('clients_index_stats', 300, function () {
            $ActiveClientsCount        = Client::where('status', 'Active')->count();
            $expiredClientsCount       = Client::whereNotNull('expiration')->where('expiration', '<', now())->count();
            $closedClientsCount        = Client::closed()->count();
            $freeOnuClientsCount       = Client::where('onu_free', 1)->count();
            $cableReturnedClientsCount = Client::where('cable_returned', 1)->count();

            $totalDueAmount = DB::table('due_bills')
                ->where('status', '!=', 'paid')
                ->selectRaw('SUM(amount - paid_amount) as total')
                ->value('total') ?? 0;

            $unpaidBillsCount = DB::table('due_bills')
                ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
                ->count();

            $overdueBillsCount = DB::table('due_bills')
                ->where('due_date', '<', now()->toDateString())
                ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
                ->count();

            $ispWiseActiveClients = Client::where('status', 'Active')
                ->selectRaw('isp_code, COUNT(*) as count')
                ->groupBy('isp_code')
                ->get()
                ->pluck('count', 'isp_code');

            return compact(
                'ActiveClientsCount',
                'expiredClientsCount',
                'closedClientsCount',
                'freeOnuClientsCount',
                'cableReturnedClientsCount',
                'totalDueAmount',
                'unpaidBillsCount',
                'overdueBillsCount',
                'ispWiseActiveClients'
            );
        });

        extract($stats);

        return view('clients.index', compact(
            'templates',
            'ispOptions',
            'ActiveClientsCount',
            'expiredClientsCount',
            'closedClientsCount',
            'freeOnuClientsCount',
            'cableReturnedClientsCount',
            'totalDueAmount',
            'unpaidBillsCount',
            'overdueBillsCount',
            'ispWiseActiveClients'
        ));
    }

    /**
     * Rows for the Clients table (/clients, ajax / DataTables server-side).
     *
     * Every cell that is HTML comes from a small Blade partial (resources/views/clients/partials/row/),
     * so names, addresses and notes are escaped by Blade instead of being glued into strings here.
     * The Due and Advance figures are part of the one list query (see ClientListQuery), so a page costs
     * a fixed handful of queries however many rows it shows, and "Total Due" can be sorted.
     */
    private function clientsTable(Request $request)
    {
        $data = ClientListQuery::applyFilters(ClientListQuery::base(), [
            'status' => $request->input('status_filter'),
            'isp'    => $request->input('isp_filter'),
            'due'    => $request->input('due_filter'),
            'onu'    => $request->input('onu_filter'),
            'cable'  => $request->input('cable_filter'),
        ]);

        $table = DataTables::of($data);

        // Our own search (phone formats, second number, d-m-Y dates) replaces the built-in one.
        $term = trim((string) data_get($request->input('search'), 'value', ''));
        if ($term !== '') {
            $table->filter(function ($query) use ($term) {
                ClientListQuery::applySearch($query, $term);
            });
        }

        $cell = function (string $partial) {
            return function ($client) use ($partial) {
                return view('clients.partials.row.' . $partial, ['client' => $client])->render();
            };
        };

        return $table
            // Sorting by columns that are not plain table columns.
            ->orderColumn('total_due', 'due_total $1')
            ->orderColumn('expiration', 'expiration IS NULL, expiration $1')   // clients without an expiry go last either way
            ->setRowId(function ($client) {
                return 'client-' . $client->id;
            })
            ->setRowClass(function ($client) {
                $classes = [];
                if ($client->closed_at) {
                    $classes[] = 'is-closed';
                }
                if ($client->expiration && $client->expiration->copy()->startOfDay()->lte(now()->startOfDay())) {
                    $classes[] = 'is-expired';
                }

                return implode(' ', $classes);
            })
            ->addColumn('select_cell', $cell('select'))
            ->addColumn('client_cell', $cell('client'))
            ->addColumn('contact_cell', $cell('contact'))
            ->addColumn('status_cell', $cell('status'))
            ->addColumn('total_due', $cell('due'))
            ->addColumn('latest_comment', $cell('note'))
            ->addColumn('action', $cell('actions'))
            ->editColumn('expiration', $cell('validity'))
            ->rawColumns(['select_cell', 'client_cell', 'contact_cell', 'status_cell', 'expiration', 'total_due', 'latest_comment', 'action'])
            ->make(true);
    }

    /**
     * Navbar quick search (GET /ajax/clients-quick-search?q=...).
     *
     * Same matching as the Clients list search box (name, customer ID, either phone however it is typed,
     * address, package, d-m-Y dates), but only a handful of rows, best matches first:
     * exact customer ID / phone, then names starting with the term, then open clients before closed ones.
     */
    public function quickSearch(Request $request)
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 120);

        if (mb_strlen($term) < 2) {
            return response()->json(['term' => $term, 'total' => 0, 'results' => []]);
        }

        $limit  = 8;
        $digits = ClientListQuery::phoneDigits($term);
        $like   = ClientListQuery::escapeLike($term);

        $query = ClientListQuery::applySearch(Client::query(), $term);
        $total = (clone $query)->count();

        $rank = 'CASE WHEN username = ? THEN 0';
        $bindings = [$term];
        if (strlen($digits) >= 7) {
            $rank .= " WHEN REPLACE(REPLACE(REPLACE(contact, '-', ''), ' ', ''), '+', '') LIKE ? THEN 1";
            $bindings[] = '%' . $digits;
        }
        $rank .= ' WHEN name LIKE ? THEN 2 ELSE 3 END';
        $bindings[] = $like . '%';

        $clients = $query
            ->select(['id', 'isp_code', 'name', 'contact', 'username', 'package', 'address', 'status', 'expiration', 'closed_at'])
            ->selectRaw(ClientListQuery::dueSql() . ' AS due_total')
            ->orderByRaw($rank, $bindings)
            ->orderByRaw('closed_at IS NOT NULL')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $today = now()->startOfDay();

        $results = $clients->map(function (Client $client) use ($today) {
            if ($client->closed_at) {
                $state = 'Closed';
            } elseif ($client->expiration && $client->expiration->copy()->startOfDay()->lt($today)) {
                $state = 'Expired';
            } else {
                $state = $client->status ?: 'Active';
            }

            return [
                'id'         => $client->id,
                'name'       => $client->name,
                'username'   => $client->username,
                'contact'    => $client->contact,
                'package'    => $client->package,
                'address'    => $client->address ? \Illuminate\Support\Str::limit($client->address, 60) : null,
                'isp_code'   => $client->isp_code,
                'state'      => $state,
                'expiration' => $client->expiration ? $client->expiration->format('d-m-Y') : null,
                'due'        => round((float) $client->due_total, 2),
                'url'        => route('clients.show', $client->id),
                'bills_url'  => route('clients.due-bills', $client->id),
                'panel_url'  => $client->isp_panel_url,   // the client in the ISP's own panel
            ];
        })->values();

        return response()->json([
            'term'     => $term,
            'total'    => $total,
            'results'  => $results,
            'list_url' => route('clients.index', ['q' => $term]),
        ]);
    }

    /**
     * Show the form for creating a new Client.
     */
    public function create()
    {
        $packages = Package::all();
        $isps = Isp::getAllCached();
        return view('clients.create', compact('packages', 'isps'));
    }

    /**
     * Show the import form.
     */
    public function create_import()
    {
        return view('clients.import');
    }

    /**
     * Get client's package price via AJAX
     */
    public function getPackagePrice($clientId)
    {
        try {
            $client  = Client::findOrFail($clientId);
            $ispCode = $client->isp_code ?? config('app.isp_code', 'carnival');
            $package = Package::findByTitleForIsp($client->package, $ispCode);

            if ($package) {
                return response()->json([
                    'success' => true,
                    'price' => $package->price,
                    'package_name' => $package->title
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Package not found'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Previous unpaid dues + total due for a client (used by the Quick Bill modal)
     */
    public function getClientDueSummary($clientId)
    {
        try {
            $client = Client::findOrFail($clientId);
            $ispCode = $client->isp_code ?? config('app.isp_code', 'carnival');
            $currency = isp_setting('currency_symbol', '৳', $ispCode);

            $unpaidStatuses = ['unpaid', 'partially_paid', 'overdue'];
            $currentPeriodLabel = now()->format('F Y');

            $previousBills = DB::table('due_bills')
                ->where('client_id', $client->id)
                ->whereIn('status', $unpaidStatuses)
                ->orderBy('year', 'desc')
                ->orderBy('month', 'desc')
                ->get([
                    'id', 'month', 'year', 'amount', 'paid_amount', 'due_date', 'status',
                ])
                ->map(function ($bill) use ($currency, $currentPeriodLabel) {
                    $remaining = round((float) $bill->amount - (float) $bill->paid_amount, 2);
                    $period = \Carbon\Carbon::createFromDate((int) $bill->year, (int) $bill->month, 1)->format('F Y');

                    return [
                        'id'          => $bill->id,
                        'period'      => $period,
                        'amount'      => round((float) $bill->amount, 2),
                        'paid_amount' => round((float) $bill->paid_amount, 2),
                        'remaining'   => $remaining,
                        'due_date'    => $bill->due_date,
                        'status'      => $bill->status,
                        'is_current_period' => $period === $currentPeriodLabel,
                    ];
                })
                ->values();

            // Current period bill is the one being created now, so it is not "previous" due.
            $previousDue = round($previousBills->where('is_current_period', false)->sum('remaining'), 2);

            // Months around today that already have a bill (any status), as "YYYY-MM":
            // the dialog greys them out instead of letting the user hit "already billed" on save.
            $from = now()->startOfMonth()->subMonths(2);
            $to = now()->startOfMonth()->addMonths(2);
            $billedPeriods = DB::table('due_bills')
                ->where('client_id', $client->id)
                ->whereRaw('(year * 12 + month) between ? and ?', [$from->year * 12 + $from->month, $to->year * 12 + $to->month])
                ->get(['year', 'month'])
                ->map(function ($b) {
                    return sprintf('%04d-%02d', $b->year, $b->month);
                })
                ->unique()->values();

            return response()->json([
                'success'       => true,
                'billed_periods' => $billedPeriods,
                'currency'      => $currency,
                'previous_due'  => $previousDue,
                'bill_count'    => $previousBills->where('is_current_period', false)->count(),
                'previous_bills' => $previousBills->values(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get bulk bill info (package rates & current month bill status) for selected clients
     */
    public function getBulkBillInfo(Request $request)
    {
        try {
            $clientIds = $request->input('client_ids', []);
            if (empty($clientIds)) {
                return response()->json(['success' => false, 'message' => 'No clients selected'], 400);
            }

            $currentMonth = now()->month;
            $currentYear  = now()->year;

            $clients = Client::whereIn('id', $clientIds)->get();
            $packages = Package::all()->keyBy(function ($pkg) {
                return $pkg->isp_code . '|' . $pkg->title;
            });

            $existingBillClientIds = DB::table('due_bills')
                ->whereIn('client_id', $clientIds)
                ->where('month', $currentMonth)
                ->where('year', $currentYear)
                ->pluck('client_id')
                ->toArray();

            // Outstanding dues from earlier periods, per client.
            $previousDueMap = DB::table('due_bills')
                ->whereIn('client_id', $clientIds)
                ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
                ->where(function ($q) use ($currentMonth, $currentYear) {
                    $q->where('year', '<', $currentYear)
                        ->orWhere(function ($q) use ($currentMonth, $currentYear) {
                            $q->where('year', $currentYear)->where('month', '<', $currentMonth);
                        });
                })
                ->groupBy('client_id')
                ->selectRaw('client_id, SUM(amount - paid_amount) as previous_due, COUNT(*) as previous_bill_count')
                ->get()
                ->keyBy('client_id');

            $result = [];
            foreach ($clients as $client) {
                $ispCode = $client->isp_code ?? config('app.isp_code', 'carnival');
                $pkg = Package::findByTitleForIsp($client->package, $ispCode);
                $previous = $previousDueMap->get($client->id);

                $result[] = [
                    'id' => $client->id,
                    'name' => $client->name,
                    'username' => $client->username,
                    'contact' => $client->contact ?? '',
                    'package_name' => $client->package ?? 'N/A',
                    'price' => $pkg ? (float)$pkg->price : 0,
                    'has_existing_bill' => in_array($client->id, $existingBillClientIds),
                    'previous_due' => $previous ? round((float) $previous->previous_due, 2) : 0.0,
                    'previous_bill_count' => $previous ? (int) $previous->previous_bill_count : 0,
                    'currency' => isp_setting('currency_symbol', '৳', $ispCode),
                ];
            }

            return response()->json([
                'success' => true,
                'clients' => $result,
                'current_month_name' => now()->format('F Y'),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created Client in storage.
     */
    public function store(CreateClientRequest $request)
    {
        $input  = $request->all();
        $client = $this->clientRepository->create($input);

        Flash::success(__('messages.saved', ['model' => __('models/clients.singular')]));

        return redirect(route('clients.index'));
    }

    /**
     * Display the specified Client.
     */
    public function show($id)
    {
        $client = $this->clientRepository->find($id);

        if (empty($client)) {
            Flash::error(__('messages.not_found', ['model' => __('models/clients.singular')]));
            return redirect(route('clients.index'));
        }

        $client->loadCount(['comments', 'smsLogs']);
        $templates = SMS_TEMPALTE::all();
        $packages  = Package::all();

        $clientSmsStats = [
            'total'     => $client->sms_logs_count,
            'delivered' => $client->smsLogs()->where('status', '1')->count(),
            'failed'    => $client->smsLogs()->where('status', '0')->count(),
        ];
        $clientSmsLogs = $client->smsLogs()
            ->with(['sender:id,name', 'campaign:id,title'])
            ->paginate(15, ['*'], 'sms_page');

        // Advance (অগ্রিম) and security deposit (জামানত) held for this client
        $wallet         = app(\App\Services\ClientWalletService::class);
        $walletReady    = $wallet->isReady();
        $walletBalances = $walletReady ? $wallet->balances($client) : ['advance' => 0.0, 'deposit' => 0.0];
        $walletDues     = $walletReady ? $wallet->outstandingDues($client) : 0.0;
        $walletLedger   = $walletReady
            ? $client->walletTransactions()->with(['dueBill:id,month,year', 'creator:id,name'])->limit(100)->get()
            : collect();

        // Bills, payments, due summary and activity (one place for the whole profile)
        $profile  = app(ClientProfileService::class);
        $billing  = $profile->billing($client);
        $activity = $profile->activity($client, $billing);

        return view('clients.show', compact(
            'client', 'templates', 'packages', 'clientSmsStats', 'clientSmsLogs',
            'walletReady', 'walletBalances', 'walletDues', 'walletLedger', 'billing', 'activity'
        ));
    }

    /**
     * The money panels of the client profile, re-rendered after an action on the page
     * (collect a payment, create a bill, send a reminder) so it updates without a reload.
     */
    public function billingPanel($clientId)
    {
        $client  = Client::findOrFail($clientId);
        $profile = app(ClientProfileService::class);
        $billing = $profile->billing($client);
        $data    = ['client' => $client, 'billing' => $billing];

        return response()->json([
            'html' => [
                'summary'  => view('clients.profile.summary', $data)->render(),
                'bills'    => view('clients.profile.bills', $data)->render(),
                'payments' => view('clients.profile.payments', $data)->render(),
                'activity' => view('clients.profile.activity', ['activity' => $profile->activity($client, $billing), 'billing' => $billing])->render(),
            ],
            'counts' => [
                'bills'    => $billing['bills']->count(),
                'open'     => $billing['open_count'],
                'payments' => $billing['payments_total_count'],
            ],
            'total_due'       => $billing['total_due'],
            'collect_bill_id' => $billing['collect_bill_id'],
            'has_current_bill' => (bool) $billing['current_bill'],
            'billed_periods'  => $billing['bills']->map(function ($b) {
                return sprintf('%04d-%02d', $b->year, $b->month);
            })->values(),
        ]);
    }

    /**
     * Show the form for editing the specified Client.
     */
    public function edit($id)
    {
        $client   = $this->clientRepository->find($id);
        $packages = Package::all();
        $isps     = Isp::getAllCached();

        if (empty($client)) {
            Flash::error(__('messages.not_found', ['model' => __('models/clients.singular')]));
            return redirect(route('clients.index'));
        }

        return view('clients.edit', compact('client', 'packages', 'isps'));
    }

    /**
     * Update the specified Client in storage.
     */
    public function update($id, UpdateClientRequest $request)
    {
        $client = $this->clientRepository->find($id);

        if (empty($client)) {
            Flash::error(__('messages.not_found', ['model' => __('models/clients.singular')]));
            return redirect(route('clients.index'));
        }

        $this->clientRepository->update($request->all(), $id);

        Flash::success(__('messages.updated', ['model' => __('models/clients.singular')]));

        return redirect(route('clients.index'));
    }

    /**
     * Remove the specified Client from storage with password verification.
     */
    public function destroy($id)
    {
        if (request()->ajax() || request()->wantsJson()) {
            $password = request('password');

            if (!$password) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Password is required for verification.'
                ], 400);
            }

            if (!Hash::check($password, Auth::user()->password)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Password verification failed.'
                ], 401);
            }
        }

        $client = $this->clientRepository->find($id);

        if (empty($client)) {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => __('messages.not_found', ['model' => __('models/clients.singular')])
                ], 404);
            }
            Flash::error(__('messages.not_found', ['model' => __('models/clients.singular')]));
            return redirect(route('clients.index'));
        }

        // A client who still holds advance / security deposit must be settled first. Otherwise
        // that money (which we owe back) would silently disappear from every client list.
        $walletService = app(\App\Services\ClientWalletService::class);
        if ($walletService->isReady()) {
            $held = $walletService->balances($client);

            if ($held['advance'] > 0 || $held['deposit'] > 0) {
                $parts = [];
                if ($held['advance'] > 0) {
                    $parts[] = 'advance ৳' . number_format($held['advance'], 2);
                }
                if ($held['deposit'] > 0) {
                    $parts[] = 'security deposit ৳' . number_format($held['deposit'], 2);
                }
                $message = 'This client still holds ' . implode(' and ', $parts)
                    . '. Refund or settle it first (Advance & Deposit), then delete the client.';

                if (request()->ajax() || request()->wantsJson()) {
                    // 200 on purpose: the delete dialog shows `message` for any non-success status
                    return response()->json(['status' => 'error', 'message' => $message]);
                }
                Flash::error($message);
                return redirect(route('clients.show', $id));
            }
        }

        $this->clientRepository->delete($id);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'status'  => 'success',
                'message' => __('messages.deleted', ['model' => __('models/clients.singular')])
            ]);
        }

        Flash::success(__('messages.deleted', ['model' => __('models/clients.singular')]));
        return redirect(route('clients.index'));
    }

    /**
     * Get ISP-wise statistics - API endpoint for AJAX requests
     */
    public function getIspStatistics(Request $request)
    {
        $ispCode = $request->input('isp_code');

        if (!$ispCode) {
            return response()->json(['error' => 'ISP code is required'], 400);
        }

        // Get all counts for the specific ISP
        $ispClientsActive = Client::where('isp_code', $ispCode)
            ->where('status', 'Active')
            ->count();

        $ispClientsTotal = Client::where('isp_code', $ispCode)
            ->count();

        $ispClientsExpired = Client::where('isp_code', $ispCode)
            ->where(function($q) {
                $q->where('status', '!=', 'Active')
                  ->orWhereNotNull('expiration')
                  ->where('expiration', '<', now());
            })
            ->count();

        $ispClientsFreeONU = Client::where('isp_code', $ispCode)
            ->where('onu_free', 1)
            ->count();

        $ispClientsCableReturned = Client::where('isp_code', $ispCode)
            ->where('cable_returned', 1)
            ->count();

        // Calculate market share
        $totalActive = Client::where('status', 'Active')->count();
        $percentage = $totalActive > 0 ? round(($ispClientsActive / $totalActive) * 100, 1) : 0;

        return response()->json([
            'isp_code' => $ispCode,
            'active_clients' => $ispClientsActive,
            'total_clients' => $ispClientsTotal,
            'expired_clients' => $ispClientsExpired,
            'free_onu_clients' => $ispClientsFreeONU,
            'cable_returned_clients' => $ispClientsCableReturned,
            'market_share_percentage' => $percentage
        ]);
    }

    /**
     * Export all clients to Excel.
     */
    public function export()
    {
        \App\Services\ActivityRecorder::note('exported', 'client', 'Client list (Excel)');

        return Excel::download(new ClientExport, 'clients.xlsx');
    }

    /**
     * Import clients from Excel file.
     * Tracks: new inserts, changed fields, skipped rows.
     */
    public function import(Request $request)
    {
        // 1. Validate file and ISP
        $request->validate([
            'clients_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'isp_code'     => 'required|in:carnival,bijoy,icc',
        ]);

        $file     = $request->file('clients_file');
        $isp_code = strtolower(trim($request->input('isp_code')));

        // 2. Clear all previous session logs before import
        session()->forget([
            'debug_logs',
            'import_errors',
            'import_changes',
            'import_new',
            'import_skipped',
            'import_error_fatal',
        ]);

        try {
            $readerType = null;

            if ($file->getClientOriginalExtension() === 'xls'
                && $this->isSpreadsheetXml($file)) {
                // .xls এক্সটেনশন থাকলেও ভেতরে Excel 2003 XML (SpreadsheetML) থাকতে পারে।
                // ডিফল্ট Xls (BIFF) রিডার সেই ফাইল ফেল করবে, তাই Xml রিডার বাধ্য করি।
                $readerType = Excel::XML;
            }

            Excel::import(new ClientsImport($isp_code), $file, null, $readerType);
            Cache::forget('clients_index_stats');

            // 3. Collect results from session (set by ClientsImport)
            $errors    = session('import_errors', []);
            $changes   = session('import_changes', []);
            $newRows   = session('import_new', []);
            $unchanged = session('import_skipped', []);

            // 4. Summary flash message: say what really happened to the rows
            $updatedClients = collect($changes)->pluck('username')->unique()->count();
            $moved          = collect($changes)->where('field', 'isp_code')->count();

            Flash::success(sprintf(
                'Import done for %s — %d new, %d existing client(s) updated (%d field changes%s), %d unchanged, %d row(s) with errors.',
                ucfirst($isp_code),
                count($newRows),
                $updatedClients,
                count($changes),
                $moved ? ", {$moved} moved here from another ISP" : '',
                count($unchanged),
                count($errors)
            ));

            // 5. Pass all result data back to the view
            return back()->with([
                'isp_code'       => $isp_code,
                'import_errors'  => $errors,
                'import_changes' => $changes,
                'import_new'     => $newRows,
                'import_skipped' => $unchanged,
            ]);

        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            // Row-level Excel validation failures
            $failures = collect($e->failures())->map(fn($f) =>
                "Row {$f->row()}: " . implode(', ', $f->errors())
            )->toArray();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Import failed — validation errors found.', 'errors' => ['file' => $failures]], 422);
            }

            Flash::error('Import failed — validation errors found.');
            return back()->with('import_errors', $failures);

        } catch (\Throwable $e) {
            // Fatal error — bad file, wrong format, DB error etc.
            \Log::error('Import failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            // The import page uploads with XHR and shows this message in a pop-up.
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            Flash::error('Import failed: ' . $e->getMessage());
            return back()->with('import_error_fatal', $e->getMessage());
        }
    }

    /**
     * একটি .xls ফাইলের আসল কন্টেন্ট Excel 2003 XML (SpreadsheetML) কিনা চেক করে।
     * এক্সটেনশন ವಿಶ್ವস্ত নয় — অনেক সফটওয়্যার শুধু এক্সটেনশন .xls দিয়েই XML রেকর্ড লিখে ফেলে।
     */
    private function isSpreadsheetXml($file): bool
    {
        $handle = $file->openFile('r');
        $head   = $handle->fread(8192);
        $handle->close();

        if (!is_string($head) || $head === '') {
            return false;
        }

        if (!str_starts_with(ltrim($head), '<?xml')) {
            return false;
        }

        return stripos($head, 'schemas-microsoft-com:office:spreadsheet') !== false
            || stripos($head, '<workbook') !== false;
    }

    /**
     * Truncate all clients.
     */
    public function erase()
    {
        $count = Client::withTrashed()->count();
        Client::query()->truncate();
        \App\Services\ActivityRecorder::note('erased', 'client', $count . ' clients');
        Flash::success('Truncate Successful');
        return back();
    }

    /**
     * Display the Closed Clients cable return management page.
     */
    public function closed(Request $request)
    {
        if ($request->ajax()) {
            return $this->closedTable($request);
        }

        return view('clients.closed', [
            'stats'            => ClosedClientsQuery::stats(),
            'ispOptions'       => Client::closed()->whereNotNull('isp_code')->distinct()->orderBy('isp_code')->pluck('isp_code'),
            'overdueAfterDays' => ClosedClientsQuery::OVERDUE_AFTER_DAYS,
        ]);
    }

    /**
     * Rows for the Closed Clients table (ajax / DataTables server-side).
     *
     * Cells are Blade partials (resources/views/clients/partials/closed_row/ and .../row/), so names and notes are
     * escaped by Blade. Money held comes with the list query (no query per row), and every draw carries fresh
     * counters ("stats") for the KPI cards and the filter chips.
     */
    private function closedTable(Request $request)
    {
        $data = ClosedClientsQuery::applyFilters(ClosedClientsQuery::base(), [
            'focus' => $request->input('focus'),
            'isp'   => $request->input('isp_filter'),
            'cable' => $request->input('cable_filter'),
            'onu'   => $request->input('onu_filter'),
        ]);

        $table = DataTables::of($data);

        $term = trim((string) data_get($request->input('search'), 'value', ''));
        if ($term !== '') {
            $table->filter(function ($query) use ($term) {
                ClientListQuery::applySearch($query, $term);
            });
        }

        $cell = function (string $partial, array $extra = []) {
            return function ($client) use ($partial, $extra) {
                return view($partial, ['client' => $client] + $extra)->render();
            };
        };

        return $table
            ->orderColumn('wallet', '(deposit_total + advance_total) $1')
            ->setRowId(function ($client) {
                return 'client-' . $client->id;
            })
            ->setRowClass(function ($client) {
                $states = [ClosedClientsQuery::equipmentState($client, 'cable'), ClosedClientsQuery::equipmentState($client, 'onu')];
                if (in_array('overdue', $states, true)) {
                    return 'is-overdue';
                }

                return in_array('pending', $states, true) ? '' : 'is-done';
            })
            ->addColumn('select_cell', $cell('clients.partials.row.select'))
            ->addColumn('client_cell', $cell('clients.partials.row.client', ['compact' => true]))
            ->addColumn('contact_cell', $cell('clients.partials.row.contact'))
            ->addColumn('cable_cell', $cell('clients.partials.closed_row.equipment', ['kind' => 'cable']))
            ->addColumn('onu_cell', $cell('clients.partials.closed_row.equipment', ['kind' => 'onu']))
            ->addColumn('wallet', $cell('clients.partials.closed_row.money'))
            ->addColumn('closed_cell', $cell('clients.partials.closed_row.closed'))
            ->addColumn('action', $cell('clients.partials.closed_row.actions'))
            ->rawColumns(['select_cell', 'client_cell', 'contact_cell', 'cable_cell', 'onu_cell', 'wallet', 'closed_cell', 'action'])
            ->with('stats', function () {
                return ClosedClientsQuery::stats();
            })
            ->make(true);
    }

    /**
     * Bulk action on closed clients (AJAX): mark the cable / ONU as returned, or take them off the closed list.
     * Only clients that are on the closed list are touched, and equipment that is already back keeps its date.
     */
    public function bulkClosedAction(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:cable_returned,onu_returned,restore',
            'ids'    => 'required|array|min:1|max:200',
            'ids.*'  => 'integer|distinct',
            'date'   => 'nullable|date',
            'note'   => 'nullable|string|max:500',
        ]);

        $asked = count($data['ids']);
        $query = Client::closed()->whereIn('id', $data['ids']);

        if ($data['action'] === 'restore') {
            $names = (clone $query)->pluck('name')->implode(', ');
            $updated = $query->update(['closed_at' => null]);
            \App\Services\ActivityRecorder::note('updated', 'client', $updated . ' taken off the closed list: ' . $names);
            $message = $updated . ' ' . \Illuminate\Support\Str::plural('client', $updated) . ' restored to the active list.';
        } else {
            $kind   = $data['action'] === 'cable_returned' ? 'cable' : 'onu';
            $values = [
                $kind . '_returned'    => 1,
                $kind . '_returned_at' => filled($data['date'] ?? null) ? $data['date'] : now(),
            ];
            if (filled($data['note'] ?? null)) {
                $values[$kind . '_return_reason'] = $data['note'];
            }

            $names = (clone $query)->where($kind . '_returned', 0)->pluck('name')->implode(', ');
            $updated = $query->where($kind . '_returned', 0)->update($values);
            \App\Services\ActivityRecorder::note('updated', 'client', $updated . ' ' . strtoupper($kind) . ' marked as returned: ' . $names);
            $message = ($kind === 'cable' ? 'Cable' : 'ONU') . ' marked as returned for '
                . $updated . ' ' . \Illuminate\Support\Str::plural('client', $updated) . '.';
        }

        $skipped = $asked - $updated;
        if ($skipped > 0) {
            $message .= ' ' . $skipped . ' skipped (already done, or not on the closed list).';
        }

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $message,
        ]);
    }

    /**
     * Give a pending client (new connection) the customer ID the ISP sent (AJAX or form).
     * Also usable to correct an ID. The client becomes Active when its install ticket is closed.
     */
    public function setCustomerId(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);
        $id = trim((string) $request->input('username'));

        // The ID already belongs to a client with the same phone: same person, merge the new record into it.
        $merger = app(\App\Services\ClientMerger::class);
        $owner = $id !== '' ? $merger->owner($client, $id) : null;
        if ($owner && $merger->canMerge($client, $owner)) {
            $owner = $merger->merge($client, $owner);
            foreach (\App\Models\Ticket::where('client_id', $owner->id)->where('kind', \App\Models\Ticket::KIND_NEW_CONNECTION)->active()->get() as $t) {
                $t->log('Merged with existing client', "Customer ID {$id} already belonged to {$owner->name} with the same phone, so this new connection was moved to that client.");
            }
            $message = "Customer ID {$id} already belonged to {$owner->name} with the same phone number. The new connection was merged into that client.";

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'merged' => true, 'message' => $message, 'client_id' => $owner->id,
                    'redirect' => route('clients.show', $owner->id), 'username' => $id, 'status' => $owner->status]);
            }

            return redirect()->route('clients.show', $owner->id)->with('customer_id_ok', $message);
        }

        $validator =\Illuminate\Support\Facades\Validator::make(['username' => $id], [
            'username' => [
                'required', 'string', 'max:255',
                // deleted clients count too: the database key (isp_code, username) includes them
                \Illuminate\Validation\Rule::unique('clients', 'username')->ignore($client->id)
                    ->where(fn ($q) => $q->where('isp_code', $client->isp_code)),
            ],
        ], ['username.unique' => $this->customerIdTakenMessage($client, $id)]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first('username')], 422);
            }

            return back()->withErrors($validator, 'customerId')->withInput();
        }

        $old = $client->username;
        $client->forceFill(['username' => $id])->save();
        $activated = $client->activateIfReady();

        foreach (\App\Models\Ticket::where('client_id', $client->id)->where('kind', \App\Models\Ticket::KIND_NEW_CONNECTION)->get() as $t) {
            $t->log('Customer ID added', ($old ? "Changed from {$old} to {$id}" : "Customer ID {$id}") . ($activated ? '. Client is now Active.' : '.'));
        }

        $message = "Customer ID {$id} saved for {$client->name}." . ($activated ? ' The client is now Active.' : ($client->isPending() ? ' The client stays Pending until the install ticket is closed.' : ''));

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'username' => $id, 'status' => $client->status]);
        }

        return back()->with('customer_id_ok', $message);
    }

    /** Why a customer ID cannot be used: who has it, and what to check. */
    private function customerIdTakenMessage(Client $client, string $id): string
    {
        $owner = Client::withTrashed()->where('isp_code', $client->isp_code)->where('username', $id)->where('id', '!=', $client->id)->first();
        if (!$owner) {
            return 'Another client of this ISP already has this customer ID.';
        }
        if ($owner->trashed()) {
            return "Customer ID {$id} belongs to the deleted client {$owner->name}. Restore that client instead, or check the ID.";
        }
        if (!$client->isPending()) {
            return "Customer ID {$id} already belongs to {$owner->name}.";
        }

        return "Customer ID {$id} already belongs to {$owner->name}" . ($owner->contact ? " ({$owner->contact})" : '')
            . ', but the phone number is different, so it was not merged. Check the ID, or correct the phone number first.';
    }

    /**
     * Add a client to the closed list (AJAX).
     */
    public function addToClosedList(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $client->update(['closed_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Client added to the closed list.',
            'client_id' => $client->id,
            'closed_at' => $client->closed_at->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Remove a client from the closed list (AJAX).
     */
    public function removeFromClosedList(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $client->update(['closed_at' => null]);

        return response()->json([
            'success' => true,
            'message' => 'Client removed from the closed list.',
            'client_id' => $client->id,
        ]);
    }

    /**
     * Update cable return status for a closed client (AJAX).
     */
    public function updateCableReturn(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $request->validate([
            'cable_returned' => 'required|boolean',
            'cable_return_reason' => 'nullable|string|max:500',
        ]);

        $data = [
            'cable_returned' => (bool) $request->cable_returned,
            'cable_return_reason' => $request->cable_return_reason,
        ];

        if ($data['cable_returned']) {
            $data['cable_returned_at'] = $request->cable_returned_at ?: now();
        } else {
            $data['cable_returned_at'] = null;
        }

        $client->update($data);

        return response()->json([
            'success' => true,
            'message' => $data['cable_returned']
                ? 'Cable return status updated. Cable marked as returned.'
                : 'Cable return status updated. Cable marked as not returned.',
            'cable_return_status' => $client->fresh()->cable_return_status,
        ]);
    }

    /**
     * Get a copy-friendly details payload for a closed client.
     */
    public function getClientDetails(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $cableStatus  = $client->cable_returned ? 'Returned' : ($client->cable_return_reason ? 'Not Returned (' . $client->cable_return_reason . ')' : 'Not Returned');
        $onuStatus    = $client->onu_returned ? 'Returned' : ($client->onu_return_reason ? 'Not Returned (' . $client->onu_return_reason . ')' : 'Not Returned');

        $payload = [
            'name'             => $client->name,
            'username'         => $client->username,
            'contact'          => $client->contact,
            'secondary_contact'=> $client->secondary_contact,
            'email'            => $client->email,
            'address'          => $client->address,
            'isp'              => strtoupper($client->isp_code ?? ''),
            'package'          => $client->package_name ?? null,
            'gps_location'     => $client->gps_location,
            'onu_brand'        => $client->onu_brand,
            'onu_serial'       => $client->onu_serial,
            'onu_mac'          => $client->Onu_mac,
            'onu_owner'        => $client->onu_owner,
            'cable_owner'      => $client->cable_owner,
            'cable_status'     => $cableStatus,
            'onu_status'       => $onuStatus,
            'closed_at'        => $client->closed_at ? \Carbon\Carbon::parse($client->closed_at)->setTimezone('Asia/Dhaka')->format('d-m-Y H:i') : null,
        ];

        return response()->json(['success' => true, 'data' => $payload]);
    }

    /**
     * Update ONU return status for a closed client (AJAX).
     */
    public function updateOnuReturn(Request $request, $clientId)
    {
        $client = Client::findOrFail($clientId);

        $request->validate([
            'onu_returned' => 'required|boolean',
            'onu_return_reason' => 'nullable|string|max:500',
        ]);

        $data = [
            'onu_returned' => (bool) $request->onu_returned,
            'onu_return_reason' => $request->onu_return_reason,
        ];

        if ($data['onu_returned']) {
            $data['onu_returned_at'] = $request->onu_returned_at ?: now();
        } else {
            $data['onu_returned_at'] = null;
        }

        $client->update($data);

        return response()->json([
            'success' => true,
            'message' => $data['onu_returned']
                ? 'ONU return status updated. ONU marked as returned.'
                : 'ONU return status updated. ONU marked as not returned.',
            'onu_return_status' => $client->fresh()->onu_return_status,
        ]);
    }

    /**
     * Get paginated SMS logs for this client (for AJAX tab refresh or filter).
     */
    public function smsLogs(Request $request, $id)
    {
        $client = $this->clientRepository->find($id);

        if (empty($client)) {
            return response()->json(['success' => false, 'message' => 'Client not found'], 404);
        }

        $query = $client->smsLogs()->with(['sender:id,name', 'campaign:id,title']);

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('sms', 'like', $search)
                  ->orWhere('contact', 'like', $search);
            });
        }

        $smsLogs = $query->paginate(15, ['*'], 'sms_page');

        $stats = [
            'total'     => $client->smsLogs()->count(),
            'delivered' => $client->smsLogs()->where('status', '1')->count(),
            'failed'    => $client->smsLogs()->where('status', '0')->count(),
        ];

        if ($request->ajax()) {
            $view = view('clients.tabs.sms_logs_table', compact('client', 'smsLogs'))->render();
            return response()->json([
                'success' => true,
                'html'    => $view,
                'stats'   => $stats,
            ]);
        }

        return view('clients.tabs.sms_logs_table', compact('client', 'smsLogs', 'stats'));
    }
}


<?php

namespace App\Services;

use App\Models\DueBill;
use App\Models\DueBillPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Query building for the Bills list (/due-bills).
 *
 * One definition of every status the page shows, used by the table, the chip counts and the
 * summary cards, so a card that says "12 overdue" opens a list of exactly those 12 bills.
 *
 *  - open     still has money to collect (unpaid, partially paid, or the legacy "overdue" status)
 *  - unpaid   open and nothing paid yet
 *  - partial  open and something paid
 *  - overdue  open and its due date has passed (judged by the date, not by the status column:
 *             nothing in the app keeps the "overdue" status up to date)
 *  - paid     nothing left to collect
 */
class DueBillListQuery
{
    public const STATUSES = ['open', 'unpaid', 'partial', 'overdue', 'paid', 'all'];

    public const SORTS = ['newest', 'due_date', 'remaining', 'name', 'oldest'];

    private const MAX_SEARCH_WORDS = 6;

    /**
     * Columns sent to the browser. Not "clients.*": the list must not carry passwords, ONU data and so on.
     */
    public static function base(): Builder
    {
        return DueBill::query()
            ->leftJoin('clients', 'clients.id', '=', 'due_bills.client_id')
            ->select([
                'due_bills.id', 'due_bills.client_id', 'due_bills.month', 'due_bills.year',
                'due_bills.bill_date', 'due_bills.due_date', 'due_bills.amount', 'due_bills.paid_amount',
                'due_bills.status', 'due_bills.reminder_sent_at', 'due_bills.notes',
            ])
            ->addSelect([
                'clients.name as client_name', 'clients.username as client_username',
                'clients.contact as client_contact', 'clients.address as client_address', 'clients.isp_code as client_isp',
                'clients.package as client_package', 'clients.status as client_status',
                'clients.deleted_at as client_deleted_at',
            ])
            ->selectRaw('(SELECT COUNT(*) FROM due_bill_payments p WHERE p.due_bill_id = due_bills.id) AS payments_count');
    }

    /** A client's address for display, or null when it is empty or only a placeholder such as "N/A". */
    public static function address(?string $address): ?string
    {
        $address = trim((string) $address);

        return in_array(strtoupper($address), ['', '-', 'N/A', 'NA'], true) ? null : $address;
    }

    /**
     * Adds received_by_names: who took the money for each bill ("Rahim, Karim"; "From advance" when the
     * wallet paid). Null when nothing is paid, or the payment is older than this record keeping.
     */
    public static function withReceivers(Builder $query): Builder
    {
        $name = DueBillPayment::tracksReceiver()
            ? '(SELECT u.name FROM users u WHERE u.id = rp.received_by)'
            : 'NULL';

        return $query->selectRaw("(SELECT GROUP_CONCAT(DISTINCT CASE rp.payment_method
                WHEN 'advance' THEN 'From advance' WHEN 'deposit' THEN 'From security deposit' ELSE {$name} END SEPARATOR ', ')
            FROM due_bill_payments rp WHERE rp.due_bill_id = due_bills.id) AS received_by_names");
    }

    // ── SQL fragments ─────────────────────────────────────────────────────────

    public static function openSql(): string
    {
        return "due_bills.status IN ('" . implode("','", DueBillService::OPEN_STATUSES) . "')";
    }

    public static function overdueSql(): string
    {
        return self::openSql() . ' AND due_bills.due_date < ' . DB::getPdo()->quote(now()->toDateString());
    }

    public static function remainingSql(): string
    {
        return 'GREATEST(due_bills.amount - due_bills.paid_amount, 0)';
    }

    // ── Filters ───────────────────────────────────────────────────────────────

    public static function applyStatus(Builder $query, ?string $status): Builder
    {
        switch ($status) {
            case 'unpaid':
                return $query->whereRaw(self::openSql())->where('due_bills.paid_amount', '<=', 0);
            case 'partial':
                return $query->whereRaw(self::openSql())->where('due_bills.paid_amount', '>', 0);
            case 'overdue':
                return $query->whereRaw(self::overdueSql());
            case 'paid':
                return $query->where('due_bills.status', 'paid');
            case 'all':
                return $query;
            case 'open':
            default:
                return $query->whereRaw(self::openSql());
        }
    }

    /**
     * Filters other than the status: period (YYYY-MM), isp, client_id.
     *
     * @param array<string, mixed> $filters
     */
    public static function applyScope(Builder $query, array $filters): Builder
    {
        $period = self::parsePeriod($filters['period'] ?? null);
        if ($period) {
            $query->where('due_bills.year', $period[0])->where('due_bills.month', $period[1]);
        }

        $isp = strtolower(trim((string) ($filters['isp'] ?? '')));
        if ($isp !== '') {
            $query->where('clients.isp_code', $isp);
        }

        // A range of bill months (report): from / to as YYYY-MM, either end optional.
        $from = self::parsePeriod($filters['from'] ?? null);
        if ($from) {
            $query->whereRaw('(due_bills.year * 100 + due_bills.month) >= ' . ($from[0] * 100 + $from[1]));
        }
        $to = self::parsePeriod($filters['to'] ?? null);
        if ($to) {
            $query->whereRaw('(due_bills.year * 100 + due_bills.month) <= ' . ($to[0] * 100 + $to[1]));
        }

        $clientId = (int) ($filters['client_id'] ?? 0);
        if ($clientId > 0) {
            $query->where('due_bills.client_id', $clientId);
        }

        // How late an open bill is (report "aging"): current | 1_30 | 31_60 | 61_90 | 90_plus
        $age = (string) ($filters['age'] ?? '');
        if (isset(self::AGE_BUCKETS[$age])) {
            [$min, $max] = self::AGE_BUCKETS[$age];
            $query->whereRaw(self::openSql());
            $late = self::daysLateSql();
            if ($min === null) {
                $query->whereRaw("{$late} <= 0");
            } else {
                $query->whereRaw("{$late} >= ?", [$min]);
                if ($max !== null) {
                    $query->whereRaw("{$late} <= ?", [$max]);
                }
            }
        }

        return $query;
    }

    /** Open bills by how many days they are past the due date: [min, max] days late (null = open end / not late). */
    public const AGE_BUCKETS = [
        'current' => [null, 0],
        '1_30'    => [1, 30],
        '31_60'   => [31, 60],
        '61_90'   => [61, 90],
        '90_plus' => [91, null],
    ];

    public const AGE_LABELS = [
        'current' => 'Not due yet',
        '1_30'    => '1–30 days late',
        '31_60'   => '31–60 days late',
        '61_90'   => '61–90 days late',
        '90_plus' => 'Over 90 days late',
    ];

    public static function daysLateSql(): string
    {
        return 'DATEDIFF(' . DB::getPdo()->quote(now()->toDateString()) . ', due_bills.due_date)';
    }

    // ── Report breakdowns ─────────────────────────────────────────────────────

    /** The report's base: bills joined to clients, every filter (scope, status, search) applied. */
    public static function reportQuery(array $filters, string $status, string $search = ''): Builder
    {
        $query = DueBill::query()->leftJoin('clients', 'clients.id', '=', 'due_bills.client_id');
        self::applyScope($query, $filters);
        self::applyStatus($query, $status);
        if (trim($search) !== '') {
            self::applySearch($query, $search);
        }

        return $query;
    }

    /**
     * Billed / collected / due per bill month, newest first.
     * "Collected" is what has been paid on that month's bills (whenever it was paid).
     */
    public static function monthly(array $filters, string $status, string $search = ''): array
    {
        $open = self::openSql();
        $remaining = self::remainingSql();

        return self::reportQuery($filters, $status, $search)
            ->selectRaw("due_bills.year, due_bills.month, COUNT(*) AS bills,
                SUM(CASE WHEN due_bills.status = 'paid' THEN 1 ELSE 0 END) AS paid_bills,
                COALESCE(SUM(due_bills.amount), 0) AS billed,
                COALESCE(SUM(due_bills.paid_amount), 0) AS collected,
                COALESCE(SUM(CASE WHEN {$open} THEN {$remaining} ELSE 0 END), 0) AS due")
            ->groupBy('due_bills.year', 'due_bills.month')
            ->orderByDesc('due_bills.year')->orderByDesc('due_bills.month')
            ->limit(60)
            ->get()
            ->map(function ($r) {
                $billed = round((float) $r->billed, 2);
                $collected = round((float) $r->collected, 2);

                return [
                    'period'     => sprintf('%04d-%02d', $r->year, $r->month),
                    'label'      => \Carbon\Carbon::createFromDate((int) $r->year, (int) $r->month, 1)->format('F Y'),
                    'bills'      => (int) $r->bills,
                    'paid_bills' => (int) $r->paid_bills,
                    'billed'     => $billed,
                    'collected'  => $collected,
                    'due'        => round((float) $r->due, 2),
                    'rate'       => $billed > 0 ? (int) floor($collected / $billed * 100) : 0,
                ];
            })->all();
    }

    /** Outstanding money by how late it is. Ignores the status filter: only open bills can be late. */
    public static function aging(array $filters, string $search = ''): array
    {
        $scope = $filters;
        unset($scope['age']);
        $late = self::daysLateSql();
        $remaining = self::remainingSql();

        $select = [];
        foreach (self::AGE_BUCKETS as $key => [$min, $max]) {
            $cond = $min === null ? "{$late} <= 0" : ("{$late} >= {$min}" . ($max !== null ? " AND {$late} <= {$max}" : ''));
            $select[] = "SUM(CASE WHEN {$cond} THEN 1 ELSE 0 END) AS n_{$key}";
            $select[] = "COALESCE(SUM(CASE WHEN {$cond} THEN {$remaining} ELSE 0 END), 0) AS a_{$key}";
        }

        $row = self::reportQuery($scope, 'open', $search)->selectRaw(implode(', ', $select))->first();

        $out = [];
        foreach (self::AGE_LABELS as $key => $label) {
            $out[] = [
                'key'    => $key,
                'label'  => $label,
                'bills'  => (int) $row->{'n_' . $key},
                'amount' => round((float) $row->{'a_' . $key}, 2),
            ];
        }

        return $out;
    }

    /** Billed / collected / due per ISP. */
    public static function byIsp(array $filters, string $status, string $search = ''): array
    {
        $open = self::openSql();
        $remaining = self::remainingSql();

        return self::reportQuery($filters, $status, $search)
            ->selectRaw("LOWER(COALESCE(clients.isp_code, '')) AS isp, COUNT(*) AS bills,
                COALESCE(SUM(due_bills.amount), 0) AS billed, COALESCE(SUM(due_bills.paid_amount), 0) AS collected,
                COALESCE(SUM(CASE WHEN {$open} THEN {$remaining} ELSE 0 END), 0) AS due")
            ->groupByRaw("LOWER(COALESCE(clients.isp_code, ''))")
            ->orderByDesc('billed')
            ->get()
            ->map(function ($r) {
                $billed = round((float) $r->billed, 2);
                $collected = round((float) $r->collected, 2);

                return [
                    'isp'       => $r->isp,
                    'bills'     => (int) $r->bills,
                    'billed'    => $billed,
                    'collected' => $collected,
                    'due'       => round((float) $r->due, 2),
                    'rate'      => $billed > 0 ? (int) floor($collected / $billed * 100) : 0,
                ];
            })->all();
    }

    /** Clients who owe the most (open bills only). */
    public static function topDebtors(array $filters, string $search = '', int $limit = 10): array
    {
        $remaining = self::remainingSql();

        return self::reportQuery($filters, 'open', $search)
            ->selectRaw("due_bills.client_id, clients.name, clients.username, clients.contact,
                COUNT(*) AS bills, COALESCE(SUM({$remaining}), 0) AS due, MIN(due_bills.due_date) AS oldest_due")
            ->groupBy('due_bills.client_id', 'clients.name', 'clients.username', 'clients.contact')
            ->orderByDesc('due')
            ->limit($limit)
            ->get()
            ->map(function ($r) {
                return [
                    'client_id'  => (int) $r->client_id,
                    'name'       => $r->name,
                    'username'   => $r->username,
                    'contact'    => $r->contact,
                    'bills'      => (int) $r->bills,
                    'due'        => round((float) $r->due, 2),
                    'days_late'  => $r->oldest_due ? max(0, (int) \Carbon\Carbon::parse($r->oldest_due)->startOfDay()->diffInDays(now()->startOfDay(), false)) : 0,
                ];
            })->all();
    }

    /**
     * Every word has to match: client name, customer ID, phone (any format), address, package,
     * a month name ("nov", "November") or a year ("2026").
     */
    public static function applySearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // "+880 1511-562645" is one phone number, not three words.
        if (count($words) > 1 && preg_match('/^[+()\d\s.-]+$/', $term) && strlen(preg_replace('/\D+/', '', $term)) >= 7) {
            $words = [$term];
        }

        foreach (array_slice($words, 0, self::MAX_SEARCH_WORDS) as $word) {
            $like = '%' . ClientListQuery::escapeLike($word) . '%';
            $digits = ClientListQuery::phoneDigits($word);
            $month = self::monthFromWord($word);

            $query->where(function ($q) use ($like, $digits, $month, $word) {
                foreach (['clients.name', 'clients.username', 'clients.contact', 'clients.secondary_contact', 'clients.address', 'clients.package'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }

                if (strlen($digits) >= 3) {
                    $digitsLike = '%' . $digits . '%';
                    foreach (['clients.contact', 'clients.secondary_contact'] as $column) {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE({$column}, '-', ''), ' ', ''), '+', '') LIKE ?", [$digitsLike]);
                    }
                }

                if ($month) {
                    $q->orWhere('due_bills.month', $month);
                }

                if (preg_match('/^20\d\d$/', $word)) {
                    $q->orWhere('due_bills.year', (int) $word);
                }
            });
        }

        return $query;
    }

    public static function applySort(Builder $query, ?string $sort): Builder
    {
        switch ($sort) {
            case 'due_date':     // what to chase first: oldest due date
                return $query->orderBy('due_bills.due_date')->orderBy('due_bills.id');
            case 'remaining':
                return $query->orderByRaw(self::remainingSql() . ' DESC')->orderByDesc('due_bills.id');
            case 'name':
                return $query->orderBy('clients.name')->orderByDesc('due_bills.year')->orderByDesc('due_bills.month');
            case 'oldest':
                return $query->orderBy('due_bills.year')->orderBy('due_bills.month')->orderBy('due_bills.id');
            case 'newest':
            default:
                return $query->orderByDesc('due_bills.year')->orderByDesc('due_bills.month')
                    ->orderByRaw(self::remainingSql() . ' DESC')->orderByDesc('due_bills.id');
        }
    }

    // ── Summary ───────────────────────────────────────────────────────────────

    /**
     * Counts and money for every status chip and the summary cards, for the current period / ISP / search.
     * One query. Live: never cached, so a payment shows up the moment it is taken.
     *
     * @param array<string, mixed> $filters
     */
    public static function stats(array $filters, string $search = ''): array
    {
        $query = DueBill::query()->leftJoin('clients', 'clients.id', '=', 'due_bills.client_id');
        self::applyScope($query, $filters);
        if (trim($search) !== '') {
            self::applySearch($query, $search);
        }

        $open = self::openSql();
        $overdue = self::overdueSql();
        $remaining = self::remainingSql();

        $row = $query->selectRaw(
            "COUNT(*) AS all_count,
             SUM(CASE WHEN {$open} THEN 1 ELSE 0 END) AS open_count,
             SUM(CASE WHEN {$open} AND due_bills.paid_amount <= 0 THEN 1 ELSE 0 END) AS unpaid_count,
             SUM(CASE WHEN {$open} AND due_bills.paid_amount > 0 THEN 1 ELSE 0 END) AS partial_count,
             SUM(CASE WHEN {$overdue} THEN 1 ELSE 0 END) AS overdue_count,
             SUM(CASE WHEN due_bills.status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
             COALESCE(SUM(CASE WHEN {$open} THEN {$remaining} ELSE 0 END), 0) AS open_due,
             COALESCE(SUM(CASE WHEN {$overdue} THEN {$remaining} ELSE 0 END), 0) AS overdue_due,
             COALESCE(SUM(due_bills.amount), 0) AS billed,
             COALESCE(SUM(due_bills.paid_amount), 0) AS collected"
        )->first();

        $billed = round((float) $row->billed, 2);
        $collected = round((float) $row->collected, 2);

        return [
            'counts' => [
                'all'     => (int) $row->all_count,
                'open'    => (int) $row->open_count,
                'unpaid'  => (int) $row->unpaid_count,
                'partial' => (int) $row->partial_count,
                'overdue' => (int) $row->overdue_count,
                'paid'    => (int) $row->paid_count,
            ],
            'open_due'      => round((float) $row->open_due, 2),
            'overdue_due'   => round((float) $row->overdue_due, 2),
            'billed'        => $billed,
            'collected'     => $collected,
            'collected_pct' => $billed > 0 ? (int) floor($collected / $billed * 100) : 0,
        ];
    }

    /**
     * Money that actually came in (cash methods; bills settled from advance / deposit are not new cash).
     */
    public static function collections(): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $day = DueBillPayment::countedOnSql();

        $row = DueBillPayment::query()
            ->whereIn('payment_method', DueBillPayment::CASH_METHODS)
            ->countedBetween($monthStart, null)
            ->selectRaw("COALESCE(SUM(amount), 0) AS month_total,
                         COALESCE(SUM(CASE WHEN {$day} = ? THEN amount ELSE 0 END), 0) AS today_total,
                         SUM(CASE WHEN {$day} = ? THEN 1 ELSE 0 END) AS today_count", [$today, $today])
            ->first();

        return [
            'today'       => round((float) $row->today_total, 2),
            'today_count' => (int) $row->today_count,
            'month'       => round((float) $row->month_total, 2),
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** "2026-11" → [2026, 11]; anything else → null. */
    public static function parsePeriod($value): ?array
    {
        if (is_string($value) && preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', trim($value), $m)) {
            return [(int) $m[1], (int) $m[2]];
        }

        return null;
    }

    /** "nov", "November", "নভেম্বর" → 11. Needs at least 3 letters so "a" or "ma" do not match. */
    public static function monthFromWord(string $word): ?int
    {
        $w = mb_strtolower(trim($word));
        if (mb_strlen($w) < 3 || preg_match('/\d/', $w)) {
            return null;
        }

        $bn = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
        for ($m = 1; $m <= 12; $m++) {
            $en = strtolower(date('F', mktime(0, 0, 0, $m, 1)));
            if (strpos($en, $w) === 0 || $w === $bn[$m - 1]) {
                return $m;
            }
        }

        return null;
    }
}

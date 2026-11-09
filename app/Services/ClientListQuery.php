<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientWalletTransaction as Wallet;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query building for the Clients list (/clients).
 *
 * One place for the filters, the search and the "due" / "advance" figures, so the table,
 * its sorting and the tests all agree.
 *
 * The two money figures are computed inside the list query itself (a correlated sub-select
 * each). The list used to run one query per row for each of them: that is dozens of round trips
 * for every page, search and sort, and it made "Total Due" impossible to sort by.
 */
class ClientListQuery
{
    /** Bill statuses that still have money to collect. */
    public const UNPAID_BILL_STATUSES = ['unpaid', 'partially_paid', 'overdue'];

    /** Most words of a search that are used (a pasted paragraph must not build a monster query). */
    private const MAX_SEARCH_WORDS = 6;

    // ── SQL fragments ─────────────────────────────────────────────────────────

    /** Money still owed on unpaid bills, per client (correlated to the outer "clients" row). */
    public static function dueSql(): string
    {
        $statuses = "'" . implode("','", self::UNPAID_BILL_STATUSES) . "'";

        return '(SELECT COALESCE(SUM(db.amount - db.paid_amount), 0) FROM due_bills db'
            . " WHERE db.client_id = clients.id AND db.status IN ({$statuses}))";
    }

    /** Advance (অগ্রিম) the client holds, per client. 0 while the wallet table has not been migrated yet. */
    public static function advanceSql(): string
    {
        return self::walletSql(Wallet::WALLET_ADVANCE);
    }

    /**
     * Balance of one wallet (advance or security deposit) per client, as a correlated sub-select on the outer
     * "clients" row. "0" while the wallet table has not been migrated yet, so callers need no guard of their own.
     */
    public static function walletSql(string $wallet): string
    {
        if (!in_array($wallet, [Wallet::WALLET_ADVANCE, Wallet::WALLET_DEPOSIT], true)) {
            throw new \InvalidArgumentException("Unknown wallet '{$wallet}'.");
        }

        if (!app(ClientWalletService::class)->isReady()) {
            return '0';
        }

        return '(SELECT COALESCE(SUM(' . Wallet::signedAmountSql() . '), 0) FROM client_wallet_transactions cw'
            . " WHERE cw.client_id = clients.id AND cw.wallet = '" . $wallet . "' AND cw.voided_at IS NULL)";
    }

    // ── Query ─────────────────────────────────────────────────────────────────

    /**
     * Columns the list needs. Deliberately not "clients.*": every row of the list is sent to the browser as JSON,
     * and that must not carry the client's password, ONU details, GPS position and so on.
     */
    public const LIST_COLUMNS = [
        'clients.id', 'clients.isp_code', 'clients.name', 'clients.contact', 'clients.secondary_contact',
        'clients.address', 'clients.package', 'clients.username', 'clients.status', 'clients.expiration',
        'clients.closed_at', 'clients.onu_free', 'clients.cable_returned',
    ];

    /** Clients with everything the list shows, loaded in a fixed number of queries. */
    public static function base(): Builder
    {
        return Client::query()
            ->select(self::LIST_COLUMNS)
            ->selectRaw(self::dueSql() . ' AS due_total')
            ->selectRaw(self::advanceSql() . ' AS advance_total')
            ->withCount('comments')
            ->with('latestComment');
    }

    /**
     * Narrow the list down. Keys: status (Active|Expired|Registered|Closed), isp, due
     * (has_due|no_due|has_advance), onu (free), cable (returned). Empty / unknown values do nothing.
     *
     * @param array<string, mixed> $filters
     */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'Expired') {
            $query->where(function ($q) {
                $q->where('status', 'Expired')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('expiration')->where('expiration', '<', now());
                    });
            });
        } elseif ($status === 'Closed') {
            $query->whereNotNull('closed_at');
        } elseif ($status !== '') {
            $query->where('status', $status);
        }

        $isp = trim((string) ($filters['isp'] ?? ''));
        if ($isp !== '') {
            $query->where('isp_code', strtolower($isp));
        }

        // "Has due" is judged the way the Due column is: the SUM over unpaid bills is above zero.
        switch ($filters['due'] ?? '') {
            case 'has_due':
                $query->whereRaw(self::dueSql() . ' > 0');
                break;
            case 'no_due':
                $query->whereRaw(self::dueSql() . ' <= 0');
                break;
            case 'has_advance':
                $query->whereRaw(self::advanceSql() . ' > 0');
                break;
        }

        if (($filters['onu'] ?? '') === 'free') {
            $query->where('onu_free', 1);
        }

        if (($filters['cable'] ?? '') === 'returned') {
            $query->where('cable_returned', 1);
        }

        return $query;
    }

    /**
     * Search box: every word has to match somewhere (name, customer ID, either phone number,
     * address, package, ISP, status, expiry date). Phone numbers match however they are typed:
     * "+880 1712-345678", "01712345678" and "712 345" all find 01712345678.
     */
    public static function applySearch(Builder $query, string $term): Builder
    {
        $term  = trim($term);
        $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // A phone number typed with spaces or dashes ("+880 1511-562645") is one word, not three.
        if (count($words) > 1 && preg_match('/^[+()\d\s.-]+$/', $term) && strlen(preg_replace('/\D+/', '', $term)) >= 7) {
            $words = [$term];
        }

        foreach (array_slice($words, 0, self::MAX_SEARCH_WORDS) as $word) {
            $like   = '%' . self::escapeLike($word) . '%';
            $digits = self::phoneDigits($word);

            $query->where(function ($q) use ($word, $like, $digits) {
                foreach (['name', 'username', 'contact', 'secondary_contact', 'address', 'package', 'isp_code', 'status', 'expiration'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }

                // Numbers stored with dashes or spaces still match the digits that were typed.
                if (strlen($digits) >= 3) {
                    $digitsLike = '%' . $digits . '%';
                    foreach (['contact', 'secondary_contact'] as $column) {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE({$column}, '-', ''), ' ', ''), '+', '') LIKE ?", [$digitsLike]);
                    }
                }

                // The list shows validity as 20-11-2026, the database holds 2026-11-20.
                if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $word, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                    $q->orWhereDate('expiration', sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]));
                }
            });
        }

        return $query;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Digits of a phone-like word, without the Bangladesh country code (+880 / 880 / 88). */
    public static function phoneDigits(string $word): string
    {
        $digits = preg_replace('/\D+/', '', $word) ?? '';

        if (strlen($digits) === 13 && strpos($digits, '8801') === 0) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /** Make % _ and \ in user input match literally in a LIKE. */
    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}

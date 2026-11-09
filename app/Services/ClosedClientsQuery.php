<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query building for the Closed Clients page (/clients/closed): the equipment still to be collected
 * (cable, ONU), the money held (security deposit, advance), the filters, the search and the live counters.
 *
 * "Pending" means one thing everywhere (KPI cards, filter chips, table cells, row colours):
 * the company owns the equipment and it has not come back. Equipment the client owns is never pending.
 */
class ClosedClientsQuery
{
    /** A closed client whose equipment is still out after this many days is overdue (red). */
    public const OVERDUE_AFTER_DAYS = 14;

    public const CABLE_PENDING = "(clients.cable_returned = 0 AND clients.cable_owner = 'company')";
    public const ONU_PENDING   = "(clients.onu_returned = 0 AND clients.onu_owner = 'company')";

    /** Focus filters (the chips): what the staff wants to chase. */
    public const FOCUS = ['cable_pending', 'onu_pending', 'both_pending', 'overdue', 'nothing_pending', 'money'];

    /** Columns the page needs: the rows reach the browser as JSON, so not "clients.*" (password, GPS, ...). */
    public const LIST_COLUMNS = [
        'clients.id', 'clients.isp_code', 'clients.name', 'clients.contact', 'clients.secondary_contact',
        'clients.address', 'clients.package', 'clients.username', 'clients.status', 'clients.closed_at',
        'clients.cable_owner', 'clients.cable_returned', 'clients.cable_returned_at', 'clients.cable_return_reason',
        'clients.onu_owner', 'clients.onu_returned', 'clients.onu_returned_at', 'clients.onu_return_reason',
    ];

    // ── Query ─────────────────────────────────────────────────────────────────

    /** Closed clients with the money they hold, in a fixed number of queries. */
    public static function base(): Builder
    {
        return Client::closed()
            ->select(self::LIST_COLUMNS)
            ->selectRaw(ClientListQuery::walletSql('deposit') . ' AS deposit_total')
            ->selectRaw(ClientListQuery::walletSql('advance') . ' AS advance_total')
            ->withCount('comments');
    }

    /**
     * Narrow the list down. Keys: focus (see FOCUS), isp, and the older cable / onu keys
     * (returned | not_returned) that the page used before the chips were reworked.
     *
     * @param array<string, mixed> $filters
     */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        $isp = trim((string) ($filters['isp'] ?? ''));
        if ($isp !== '') {
            $query->where('clients.isp_code', strtolower($isp));
        }

        switch ($filters['focus'] ?? '') {
            case 'cable_pending':
                $query->whereRaw(self::CABLE_PENDING);
                break;
            case 'onu_pending':
                $query->whereRaw(self::ONU_PENDING);
                break;
            case 'both_pending':
                $query->whereRaw(self::CABLE_PENDING)->whereRaw(self::ONU_PENDING);
                break;
            case 'overdue':
                $query->whereRaw('(' . self::CABLE_PENDING . ' OR ' . self::ONU_PENDING . ')')
                    ->where('clients.closed_at', '<', self::overdueCutoff());
                break;
            case 'nothing_pending':
                $query->whereRaw('NOT ' . self::CABLE_PENDING)->whereRaw('NOT ' . self::ONU_PENDING);
                break;
            case 'money':
                $query->whereRaw('(' . ClientListQuery::walletSql('deposit') . ' > 0 OR ' . ClientListQuery::walletSql('advance') . ' > 0)');
                break;
        }

        $cable = $filters['cable'] ?? '';
        if ($cable === 'returned') {
            $query->where('clients.cable_returned', 1);
        } elseif ($cable === 'not_returned') {
            $query->whereRaw(self::CABLE_PENDING);
        }

        $onu = $filters['onu'] ?? '';
        if ($onu === 'returned') {
            $query->where('clients.onu_returned', 1);
        } elseif ($onu === 'not_returned') {
            $query->whereRaw(self::ONU_PENDING);
        }

        return $query;
    }

    // ── Counters ──────────────────────────────────────────────────────────────

    /**
     * Live numbers for the KPI cards and the chip counts (one query, never cached: a counter that
     * lags five minutes behind the button the staff just pressed looks broken).
     *
     * @return array<string, int|float>
     */
    public static function stats(): array
    {
        $deposit = ClientListQuery::walletSql('deposit');
        $advance = ClientListQuery::walletSql('advance');
        $anyPending = '(' . self::CABLE_PENDING . ' OR ' . self::ONU_PENDING . ')';

        $row = Client::closed()
            ->toBase()
            ->selectRaw(
                'COUNT(*) AS total,'
                . ' COALESCE(SUM(clients.cable_returned = 1), 0) AS cable_returned,'
                . ' COALESCE(SUM(' . self::CABLE_PENDING . '), 0) AS cable_pending,'
                . ' COALESCE(SUM(clients.onu_returned = 1), 0) AS onu_returned,'
                . ' COALESCE(SUM(' . self::ONU_PENDING . '), 0) AS onu_pending,'
                . ' COALESCE(SUM(' . self::CABLE_PENDING . ' AND ' . self::ONU_PENDING . '), 0) AS both_pending,'
                . ' COALESCE(SUM(' . $anyPending . ' AND clients.closed_at < ?), 0) AS overdue,'
                . ' COALESCE(SUM(NOT ' . $anyPending . '), 0) AS nothing_pending,'
                . ' COALESCE(SUM((' . $deposit . ' > 0) OR (' . $advance . ' > 0)), 0) AS money_clients,'
                . ' COALESCE(SUM(' . $deposit . '), 0) AS deposit_sum,'
                . ' COALESCE(SUM(' . $advance . '), 0) AS advance_sum',
                [self::overdueCutoff()]
            )
            ->first();

        $stats = [];
        foreach ((array) $row as $key => $value) {
            $stats[$key] = in_array($key, ['deposit_sum', 'advance_sum'], true) ? round((float) $value, 2) : (int) $value;
        }

        return $stats;
    }

    /**
     * Closed before this moment = closed OVERDUE_AFTER_DAYS calendar days ago or longer (start of day, so the time of
     * day the client was closed at does not matter; equipmentState() counts days the same way).
     */
    public static function overdueCutoff(): string
    {
        return now()->startOfDay()->subDays(self::OVERDUE_AFTER_DAYS - 1)->toDateTimeString();
    }

    // ── Per-client state (same rules as the SQL above) ────────────────────────

    /** Calendar days since the client was closed. */
    public static function daysClosed($client): int
    {
        return $client->closed_at ? max(0, (int) $client->closed_at->copy()->startOfDay()->diffInDays(now()->startOfDay())) : 0;
    }

    /**
     * What to show for one piece of equipment ('cable' or 'onu'):
     * returned | own (the client's own, nothing to collect) | pending | overdue.
     */
    public static function equipmentState($client, string $kind): string
    {
        if ($client->{$kind . '_returned'}) {
            return 'returned';
        }

        if ($client->{$kind . '_owner'} !== 'company') {
            return 'own';
        }

        return self::daysClosed($client) >= self::OVERDUE_AFTER_DAYS ? 'overdue' : 'pending';
    }
}

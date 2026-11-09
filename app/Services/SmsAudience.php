<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who a bulk SMS / voice campaign goes to: the group the staff picked, narrowed by ISP, address and month,
 * or a pasted list of numbers.
 *
 * The same selection used to be written out three times in SmsController (preview, SMS, voice) and the three
 * copies counted differently. Everything now asks this class, so the preview shows exactly who will be messaged.
 *
 * resolve()   -> the people (one row per client / pasted number: id, username, name, contact)
 * summarize() -> what will really be sent: each valid number once, how many were skipped and why
 */
class SmsAudience
{
    /** Groups of clients a campaign can target, and how they read in the preview. */
    public const GROUPS = [
        'expiring'                => 'Expiring Tomorrow',
        'registered'              => 'Registered',
        'active'                  => 'Active',
        'expired'                 => 'Expired',
        'expired_today'           => 'Expired Today',
        'expired_this_month'      => 'Expired This Month',
        'expired_selected_months' => 'Expired Selected Months',
        'area_wise'               => 'Area Wise Clients',
    ];

    private const COLUMNS = ['id', 'username', 'name', 'contact'];

    // ── What was asked for ────────────────────────────────────────────────────

    public static function months(Request $request): array
    {
        $months = $request->input('months', []);

        if (!is_array($months)) {
            $months = is_string($months) ? preg_split('/[,\s]+/', trim($months)) : [];
        }

        return array_values(array_unique(array_filter(array_map(function ($month) {
            $month = (int) trim((string) $month);

            return $month >= 1 && $month <= 12 ? $month : null;
        }, (array) $months))));
    }

    public static function years(Request $request): array
    {
        $raw         = $request->input('years', []);
        $currentYear = (int) Carbon::now('Asia/Dhaka')->format('Y');
        $minYear     = $currentYear - 10;

        if (!is_array($raw)) {
            $raw = is_string($raw) ? preg_split('/[,\s]+/', trim($raw)) : [];
        }

        return array_values(array_unique(array_filter(array_map(function ($year) use ($minYear, $currentYear) {
            $year = (int) trim((string) $year);

            return ($year >= $minYear && $year <= $currentYear) ? $year : null;
        }, (array) $raw))));
    }

    public static function ispCodes(Request $request): array
    {
        return self::words($request->input('isp_code', []));
    }

    public static function areas(Request $request): array
    {
        return self::words($request->input('area', []));
    }

    /** "a, b" or ["a", "b"] -> lower-case, trimmed, each once. */
    private static function words($raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', trim($raw)) ?: [];
        } elseif (!is_array($raw)) {
            $raw = [];
        }

        return array_values(array_unique(array_filter(array_map(function ($word) {
            $word = strtolower(trim((string) $word));

            return $word !== '' ? $word : null;
        }, $raw))));
    }

    /** The numbers pasted into the "custom numbers" box: one per line (commas and semicolons work too). */
    public static function customNumbers(Request $request): array
    {
        $lines = preg_split('/[\r\n,;]+/', (string) $request->input('custom_contacts', '')) ?: [];

        return array_values(array_filter(array_map('trim', $lines), function ($line) {
            return $line !== '';
        }));
    }

    // ── Who that is ───────────────────────────────────────────────────────────

    /**
     * @return array{rows: Collection, label: string, status: string, error: ?string, warning: ?string}
     */
    public static function resolve(Request $request): array
    {
        $status = (string) $request->input('client_status', '');
        $out    = ['rows' => collect(), 'label' => '', 'status' => $status, 'error' => null, 'warning' => null];

        if ($status === '') {
            $out['error'] = 'No group selected.';

            return $out;
        }

        if ($status === 'custom') {
            $out['label'] = 'Custom Numbers';
            $out['rows']  = self::customRows(self::customNumbers($request));

            return $out;
        }

        if (!isset(self::GROUPS[$status])) {
            $out['error'] = 'Invalid group.';

            return $out;
        }

        $out['label'] = self::GROUPS[$status];

        $query = Client::query()->whereNotNull('contact')->where('contact', '!=', '');

        $isp = self::ispCodes($request);
        if (!empty($isp)) {
            $query->whereIn('isp_code', $isp);
        }

        $areas = self::areas($request);
        if (!empty($areas)) {
            $query = self::areaFilter($query, $areas);
        }

        $today = Carbon::today('Asia/Dhaka');
        $now   = Carbon::now('Asia/Dhaka');

        switch ($status) {
            case 'expiring':
                $scoped = (clone $query)->whereDate('expiration', Carbon::tomorrow('Asia/Dhaka')->toDateString());
                break;
            case 'registered':
            case 'active':
            case 'expired':
                $scoped = (clone $query)->whereRaw('LOWER(status) = ?', [$status]);
                break;
            case 'expired_today':
                $scoped = (clone $query)->whereDate('expiration', $today->toDateString());
                break;
            case 'expired_this_month':
                $scoped = (clone $query)->whereRaw('LOWER(status) = ?', ['expired'])
                    ->whereYear('expiration', $now->format('Y'))
                    ->whereMonth('expiration', $now->format('m'));
                break;
            case 'expired_selected_months':
                $months = self::months($request);
                if (empty($months)) {
                    $out['error'] = 'Choose at least one expired month.';

                    return $out;
                }
                $scoped = self::expiredInMonths($query, $months, self::years($request));
                break;
            default: // area_wise: the ISP / address filters above are the whole selection
                $scoped = (clone $query);
        }

        $out['rows'] = $scoped->get(self::COLUMNS);

        if ($out['rows']->isEmpty()) {
            $out['warning'] = self::emptyWarning($query, $status);
        }

        return $out;
    }

    /**
     * What will really be sent: every valid number once.
     * Clients who share a phone number (a family, a shop) used to be messaged, and charged, once each.
     *
     * @return array{unique: Collection, invalid: string[], duplicates: int}
     */
    public static function summarize(Collection $rows): array
    {
        $seen       = [];
        $unique     = collect();
        $invalid    = [];
        $duplicates = 0;

        foreach ($rows as $row) {
            $number = SmsGateway::normalize($row->contact);

            if ($number === null) {
                $invalid[] = (string) $row->contact;
                continue;
            }

            if (isset($seen[$number])) {
                $duplicates++;
                continue;
            }

            $seen[$number] = true;
            $row->number   = $number;
            $unique->push($row);
        }

        return ['unique' => $unique, 'invalid' => $invalid, 'duplicates' => $duplicates];
    }

    // ── Pieces ────────────────────────────────────────────────────────────────

    /** Pasted numbers, matched to a client when one has that number (in any way of writing it). */
    private static function customRows(array $numbers): Collection
    {
        if (empty($numbers)) {
            return collect();
        }

        $forms = [];
        foreach ($numbers as $raw) {
            $forms[] = $raw;
            $normal  = SmsGateway::normalize($raw);
            if ($normal !== null) {
                $forms[] = substr($normal, 2);   // 01XXXXXXXXX, the way clients are usually saved
                $forms[] = $normal;
            }
        }

        $clients = [];
        foreach (Client::whereIn('contact', array_values(array_unique($forms)))->get(self::COLUMNS) as $client) {
            $key = SmsGateway::normalize($client->contact) ?? $client->contact;
            $clients[$key] = $client;
        }

        return collect($numbers)->map(function ($raw) use ($clients) {
            $found = $clients[SmsGateway::normalize($raw) ?? $raw] ?? null;

            return (object) [
                'id'       => $found ? $found->id : null,
                'username' => $found ? $found->username : null,
                'name'     => $found ? $found->name : null,
                'contact'  => $raw,
            ];
        });
    }

    private static function areaFilter($query, array $areas)
    {
        return (clone $query)->where(function ($q) use ($areas) {
            foreach ($areas as $area) {
                $q->orWhereRaw('LOWER(address) LIKE ?', ['%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $area) . '%']);
            }
        });
    }

    private static function expiredInMonths($query, array $months, array $years)
    {
        $scoped = (clone $query)
            ->whereRaw('LOWER(status) = ?', ['expired'])
            ->whereNotNull('expiration')
            ->whereDate('expiration', '<=', Carbon::today('Asia/Dhaka'))
            ->where(function ($q) use ($months) {
                foreach ($months as $month) {
                    $q->orWhereRaw('MONTH(expiration) = ?', [$month]);
                }
            });

        if (!empty($years)) {
            $scoped->whereIn(DB::raw('YEAR(expiration)'), $years);
        }

        return $scoped;
    }

    /**
     * Date based groups depend entirely on clients.expiration. When nothing matches, say how many clients in the
     * same scope have no expiration date at all, instead of just "0 contacts".
     */
    private static function emptyWarning($scope, string $status): ?string
    {
        if (!in_array($status, ['expiring', 'expired_today', 'expired_selected_months'], true)) {
            return null;
        }

        $missing = (clone $scope)->whereNull('expiration')->count();

        if ($missing === 0) {
            return null;
        }

        return $missing . ' client(s) in this selection have no expiration date, so they can never match a date based group. Re-import the ISP client sheet with a valid expiration column.';
    }
}

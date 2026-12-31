<?php

namespace App\Support;

/** The shortest way past several houses, in straight lines (no road data). */
class RoutePlan
{
    /** Google Maps takes nine places on the way and one at the end. */
    public const MAX_STOPS = 10;

    /** Up to here every order is looked at; for more stops a good way is close enough. */
    private const EXACT = 9;

    /**
     * @param  array  $from   [lat, lng]
     * @param  array  $stops  key => [lat, lng]
     * @return array  key => metres from the stop before, in the order to visit
     */
    public static function order(array $from, array $stops): array
    {
        $way = count($stops) <= self::EXACT ? self::shortest($from, $stops) : self::good($from, $stops);
        $out = [];
        $at = $from;
        foreach ($way as $key) {
            $out[$key] = self::far($at, $stops[$key]);
            $at = $stops[$key];
        }

        return $out;
    }

    private static function far(array $a, array $b): float
    {
        return Geo::metres($a[0], $a[1], $b[0], $b[1]);
    }

    /** The best end of every set of stops, built up from small sets (Held-Karp). */
    private static function shortest(array $from, array $stops): array
    {
        $keys = array_keys($stops);
        $p = array_values($stops);
        $n = count($p);
        if (!$n) {
            return [];
        }
        $cost = $before = [];
        for ($i = 0; $i < $n; $i++) {
            $cost[1 << $i][$i] = self::far($from, $p[$i]);
        }
        for ($set = 1; $set < 1 << $n; $set++) {
            foreach ($cost[$set] as $end => $so) {
                for ($j = 0; $j < $n; $j++) {
                    if ($set & 1 << $j) {
                        continue;
                    }
                    $next = $set | 1 << $j;
                    $d = $so + self::far($p[$end], $p[$j]);
                    if ($d < ($cost[$next][$j] ?? INF)) {
                        $cost[$next][$j] = $d;
                        $before[$next][$j] = $end;
                    }
                }
            }
        }
        $set = (1 << $n) - 1;
        $end = array_search(min($cost[$set]), $cost[$set], true);
        $way = [];
        while ($end !== null) {
            $way[] = $keys[$end];
            $prev = $before[$set][$end] ?? null;
            $set ^= 1 << $end;
            $end = $prev;
        }

        return array_reverse($way);
    }

    /** Nearest one next, then crossings taken out. */
    private static function good(array $from, array $stops): array
    {
        $way = [];
        $at = $from;
        $left = $stops;
        while ($left) {
            $near = null;
            foreach ($left as $key => $p) {
                $d = self::far($at, $p);
                if ($near === null || $d < $near[1]) {
                    $near = [$key, $d];
                }
            }
            $way[] = $near[0];
            $at = $left[$near[0]];
            unset($left[$near[0]]);
        }

        // turn a part of the way around as long as that makes it shorter
        $n = count($way);
        $point = fn ($i) => $i < 0 ? $from : $stops[$way[$i]];
        for ($round = 0, $better = $n < 60; $better && $round < 30; $round++) {
            $better = false;
            for ($i = 0; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $now = self::far($point($i - 1), $point($i)) + ($j + 1 < $n ? self::far($point($j), $point($j + 1)) : 0);
                    $new = self::far($point($i - 1), $point($j)) + ($j + 1 < $n ? self::far($point($i), $point($j + 1)) : 0);
                    if ($new < $now - 0.5) {
                        array_splice($way, $i, $j - $i + 1, array_reverse(array_slice($way, $i, $j - $i + 1)));
                        $better = true;
                    }
                }
            }
        }

        return $way;
    }

    /** Google Maps, starting from where the phone is. Null without stops. */
    public static function googleUrl(array $places): ?string
    {
        $places = array_map(fn ($p) => $p[0] . ',' . $p[1], array_slice(array_values($places), 0, self::MAX_STOPS));
        if (!$places) {
            return null;
        }
        $end = array_pop($places);

        return 'https://www.google.com/maps/dir/?api=1&destination=' . $end . ($places ? '&waypoints=' . rawurlencode(implode('|', $places)) : '');
    }
}

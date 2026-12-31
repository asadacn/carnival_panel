<?php

namespace App\Support;

/** The "lat, lng" text kept in gps_location fields. */
class Geo
{
    /** [lat, lng], or null when it is not a place in Bangladesh (typing mistakes, old free text). */
    public static function parse($text): ?array
    {
        if (!preg_match('/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', (string) $text, $m)) {
            return null;
        }

        return self::inBangladesh((float) $m[1], (float) $m[2]) ? [(float) $m[1], (float) $m[2]] : null;
    }

    /** Straight line, in metres. */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $x = deg2rad($lng2 - $lng1) * cos(deg2rad(($lat1 + $lat2) / 2));
        $y = deg2rad($lat2 - $lat1);

        return sqrt($x * $x + $y * $y) * 6371000;
    }

    public static function inBangladesh(float $lat, float $lng): bool
    {
        return $lat >= 20 && $lat <= 27 && $lng >= 87.5 && $lng <= 93;
    }
}

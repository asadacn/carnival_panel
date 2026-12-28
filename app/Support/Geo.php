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

    public static function inBangladesh(float $lat, float $lng): bool
    {
        return $lat >= 20 && $lat <= 27 && $lng >= 87.5 && $lng <= 93;
    }
}

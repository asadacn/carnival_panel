<?php

namespace App\Services;

use App\Models\Client;
use App\Support\Geo;

/**
 * Where a client's house is (clients.gps_location). Four ways in: the technician and the collector from their phone,
 * the client in the portal, the office with a tap on Clients → Map. The rules are the same for all of them.
 */
class ClientLocation
{
    /** metres; worse than this the pin lands on another house */
    public const MAX_ACCURACY = 100;

    public const WRONG = 'wrong';
    public const VAGUE = 'vague';

    /** Null when it can be saved. $accuracy is what the phone said, in metres; a tap on the map has none. */
    public static function problem($lat, $lng, $accuracy = 0): ?string
    {
        if (!is_numeric($lat) || !is_numeric($lng) || !is_numeric($accuracy) || !Geo::inBangladesh((float) $lat, (float) $lng)) {
            return self::WRONG;
        }

        return $accuracy > self::MAX_ACCURACY ? self::VAGUE : null;
    }

    public static function text($lat, $lng): string
    {
        return sprintf('%.6F, %.6F', $lat, $lng);
    }

    /** Returns true when an earlier location was replaced. */
    public static function save(Client $client, $lat, $lng): bool
    {
        $had = (bool) Geo::parse($client->gps_location);
        $client->forceFill(['gps_location' => self::text($lat, $lng)])->save();

        return $had;
    }
}

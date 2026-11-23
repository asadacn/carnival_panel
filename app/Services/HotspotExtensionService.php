<?php

namespace App\Services;

use App\Models\HotspotClient;
use App\Models\HotspotExtension;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * "Pay tomorrow" extension: keep an expired (or expiring) hotspot client online for a few days
 * without payment. The router lets the client through until grace_until; the next renewal counts
 * the extension days that were used (see HotspotRenewalService::newExpiry), so they are not free.
 */
class HotspotExtensionService
{
    const MAX_DAYS = 7;

    public function extend(HotspotClient $client, int $days, ?string $note = null, ?int $userId = null, ?Carbon $now = null): HotspotExtension
    {
        $now = $now ?: Carbon::now();

        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new RuntimeException('An extension is 1 to ' . self::MAX_DAYS . ' days.');
        }
        if ($client->internet_access === HotspotClient::ACCESS_BLOCK) {
            throw new RuntimeException("{$client->name} is set to \"Always off\": change that on the Edit page first.");
        }
        if ($client->internet_access === HotspotClient::ACCESS_ALLOW) {
            throw new RuntimeException("{$client->name} is \"Always on\" already: no extension needed.");
        }
        if ($client->expires_at && $client->expires_at->greaterThan($now->copy()->addDay())) {
            throw new RuntimeException("{$client->name}'s package is still running until " . $client->expires_at->format('d M Y') . '.');
        }

        return DB::transaction(function () use ($client, $days, $note, $userId, $now) {
            $fresh = HotspotClient::whereKey($client->id)->lockForUpdate()->firstOrFail();

            // starts when the package ends (or now, if it already ended)
            $start = $fresh->expires_at && $fresh->expires_at->greaterThan($now) ? $fresh->expires_at->copy() : $now->copy();
            $until = $start->copy()->addDays($days)->endOfDay();

            $running = $fresh->onExtension($now);
            if ($running && $fresh->grace_until->greaterThan($until)) {
                $until = $fresh->grace_until->copy();
            }

            $extension = HotspotExtension::create([
                'hotspot_client_id' => $fresh->id,
                'days'              => $days,
                'starts_at'         => $running ? $fresh->grace_until : $start,
                'ends_at'           => $until,
                'note'              => $note ? trim($note) : null,
                'given_by'          => $userId,
            ]);

            if (!$running) {
                $fresh->grace_from = $start;
            }
            $fresh->grace_until = $until;
            $fresh->save();

            $client->setRawAttributes($fresh->getAttributes(), true);

            return $extension;
        });
    }

    /** How many extensions the client got in the last 30 days (shown as a warning). */
    public function recentCount(HotspotClient $client, ?Carbon $now = null): int
    {
        $now = $now ?: Carbon::now();

        return HotspotExtension::where('hotspot_client_id', $client->id)
            ->where('created_at', '>=', $now->copy()->subDays(30))
            ->count();
    }
}

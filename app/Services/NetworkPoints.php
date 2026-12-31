<?php

namespace App\Services;

use App\Models\Client;
use App\Models\NetworkPoint;
use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Our own boxes and poles (Clients → Map → Boxes), and which client hangs on which one. */
class NetworkPoints
{
    private static $ready = false;

    /** False until the migration has run. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasColumn('clients', 'network_point_id');   // made last
    }

    public static function all(): Collection
    {
        return self::ready() ? NetworkPoint::orderBy('name')->get() : collect();
    }

    /** Open clients straight on each point: [point id => count]. */
    public static function counts(): Collection
    {
        return DB::table('clients')->whereNull('deleted_at')->whereNull('closed_at')->whereNotNull('network_point_id')
            ->groupBy('network_point_id')->selectRaw('network_point_id, COUNT(*) AS n')->pluck('n', 'network_point_id')->map(fn ($n) => (int) $n);
    }

    /** The point and everything its line passes on the way back, nearest first. */
    public static function chain(?int $id, Collection $byId): array
    {
        $chain = [];
        while ($id && $byId->has($id) && !in_array($id, $chain, true)) {   // a loop in the data must not hang the page
            $chain[] = $id;
            $id = $byId[$id]->parent_id;
        }

        return $chain;
    }

    /** Hang clients on a point, or on none. Returns how many. */
    public static function connect(?NetworkPoint $point, array $clientIds): int
    {
        $clients = Client::whereIn('id', $clientIds)->pluck('name', 'id');
        if ($clients->isEmpty()) {
            return 0;
        }
        Client::whereIn('id', $clients->keys())->update(['network_point_id' => optional($point)->id]);
        ActivityRecorder::note('updated', 'network_point', ($point ? $point->label() . ': connected ' : 'Taken off their box: ') . $clients->take(8)->implode(', ')
            . ($clients->count() > 8 ? ' and ' . ($clients->count() - 8) . ' more' : ''), [], $clients->count() === 1 ? (int) $clients->keys()->first() : null);

        return $clients->count();
    }

    /** Nearest first when $at is known, else by name. Poles carry the line, clients do not hang on them. */
    public static function choices(Collection $points, ?array $at): Collection
    {
        $points = $points->where('type', '!=', 'pole');

        return ($at ? $points->sortBy(fn ($p) => Geo::metres($at[0], $at[1], $p->lat, $p->lng)) : $points)->values();
    }
}

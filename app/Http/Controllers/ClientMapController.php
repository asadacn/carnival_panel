<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Isp;
use App\Models\Ticket;
use App\Services\ClientLocation;
use App\Services\OutageWatch;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Clients → Map: every client whose location is saved, with open complaints in red. The office places the others by hand. */
class ClientMapController extends Controller
{
    private const FIELDS = ['id', 'name', 'username', 'contact', 'address', 'package', 'isp_code', 'status', 'expiration', 'gps_location'];

    /** Clients without a location in one answer; the search finds the rest. */
    public const MISSING_SHOWN = 50;

    private $outage;

    public function __construct(OutageWatch $outage)
    {
        $this->outage = $outage;
    }

    public function index()
    {
        $clients = Client::notClosed()->get(self::FIELDS);
        $open = $this->openTickets();

        return view('clients.map', [
            'points'  => $clients->map(fn (Client $c) => $this->point($c, $open))->filter()->values(),
            'total'   => $clients->count(),
            'isps'    => Isp::getAllCached()->pluck('isp_name', 'isp_code'),
            'outages' => $this->outage->current(),
        ]);
    }

    /** Clients that are not on the map yet, the ones with an open ticket first: somebody has to go there. */
    public function missing(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'isp' => 'nullable|string|max:50']);
        // old free text in the field is not a location, so it is read here and not in SQL
        $placed = Client::notClosed()->where('gps_location', '>', '')->pluck('gps_location', 'id')->filter(fn ($at) => Geo::parse($at))->keys();
        $open = $this->openTickets();
        $query = Client::notClosed()->whereNotIn('id', $placed)->when($data['isp'] ?? null, fn ($q, $isp) => $q->where('isp_code', $isp));
        foreach (preg_split('/\s+/u', trim($data['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('username', 'like', $like)->orWhere('contact', 'like', $like)->orWhere('address', 'like', $like));
        }
        $count = (clone $query)->count();
        $first = $open->keys()->filter()->map(fn ($id) => (int) $id)->implode(',');
        $rows = $query->when($first !== '', fn ($q) => $q->orderByRaw("id IN ($first) DESC"))->orderBy('address')->orderBy('id')->limit(self::MISSING_SHOWN)->get(self::FIELDS);

        return response()->json(['count' => $count, 'rows' => $rows->map(fn (Client $c) => $this->facts($c, $open))]);
    }

    /** A tap on the map, or a pin moved to the right house. */
    public function save(Request $request, $clientId)
    {
        $client = Client::notClosed()->findOrFail($clientId);
        if (ClientLocation::problem($request->input('lat'), $request->input('lng'))) {
            return response()->json(['message' => 'That place is not in Bangladesh. Tap the house on the map again.'], 422);
        }
        ClientLocation::save($client, $request->input('lat'), $request->input('lng'));

        return response()->json(['point' => $this->point($client, $this->openTickets())]);
    }

    private function openTickets(): Collection
    {
        return Ticket::with('complainType')->active()->orderByDesc('id')->get()->groupBy('client_id');
    }

    private function point(Client $c, Collection $open): ?array
    {
        $at = Geo::parse($c->gps_location);

        return $at ? ['lat' => $at[0], 'lng' => $at[1]] + $this->facts($c, $open) : null;
    }

    private function facts(Client $c, Collection $open): array
    {
        $ticket = optional($open->get($c->id))->first();

        return [
            'id' => $c->id, 'name' => (string) $c->name, 'code' => (string) $c->username, 'phone' => (string) $c->contact, 'address' => (string) $c->address,
            'package' => (string) $c->package, 'isp' => (string) $c->isp_code,
            'expired' => $c->status === 'Expired' || $c->is_expired,
            'ticket' => $ticket ? ['id' => $ticket->id, 'type' => $ticket->typeName(), 'down' => $this->outage->isDownTicket($ticket)] : null,
        ];
    }
}

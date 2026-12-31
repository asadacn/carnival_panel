<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Isp;
use App\Models\NetworkPoint;
use App\Models\Ticket;
use App\Services\ClientLocation;
use App\Services\DueBillService;
use App\Services\FieldCollections;
use App\Services\NetworkPoints;
use App\Services\OutageWatch;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Clients → Map: every client whose location is saved. Four ways to look at it: line status, unpaid bills,
 * boxes and poles, and how far a new connection is from the nearest box. The page itself is public/js/client-map.js.
 */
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

    public function index(Request $request)
    {
        $clients = Client::notClosed()->get($this->fields());
        $open = $this->openTickets();
        $collect = Gate::allows('billing.collect') && FieldCollections::ready();
        $more = [
            'due'  => DB::table('due_bills')->whereIn('status', DueBillService::OPEN_STATUSES)->groupBy('client_id')
                ->selectRaw('client_id, SUM(amount - paid_amount) AS due, COUNT(*) AS bills')->get()->keyBy('client_id'),
            'with' => $collect ? DB::table('field_assignments')->pluck('user_id', 'client_id') : collect(),
        ];

        return view('clients.map', [
            'points'  => $clients->map(fn (Client $c) => $this->point($c, $open, $more))->filter()->values(),
            'total'   => $clients->count(),
            'isps'    => Isp::getAllCached()->pluck('isp_name', 'isp_code'),
            'outages' => $this->outage->current(),
            'boxes'   => NetworkPoints::ready() ? $this->boxes($open) : null,
            'people'  => $collect ? app(FieldCollections::class)->collectors()->pluck('name', 'id') : collect(),
            'openBox' => (int) $request->query('box'),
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
        $rows = $query->when($first !== '', fn ($q) => $q->orderByRaw("id IN ($first) DESC"))->orderBy('address')->orderBy('id')->limit(self::MISSING_SHOWN)->get($this->fields());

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
        $bills = DB::table('due_bills')->where('client_id', $client->id)->whereIn('status', DueBillService::OPEN_STATUSES)->selectRaw('client_id, SUM(amount - paid_amount) AS due, COUNT(*) AS bills')->groupBy('client_id')->get()->keyBy('client_id');
        $with = FieldCollections::ready() && Gate::allows('billing.collect') ? DB::table('field_assignments')->where('client_id', $client->id)->pluck('user_id', 'client_id') : collect();

        return response()->json(['point' => $this->point($client, $this->openTickets(), ['due' => $bills, 'with' => $with])]);
    }

    /** Everybody on one box, also those without a location. */
    public function box($id)
    {
        abort_unless(NetworkPoints::ready(), 404);
        $point = NetworkPoint::findOrFail($id);
        $open = $this->openTickets();
        $clients = Client::notClosed()->where('network_point_id', $point->id)->orderBy('name')->get($this->fields());

        return response()->json(['rows' => $clients->map(fn (Client $c) => $this->facts($c, $open) + ['placed' => (bool) Geo::parse($c->gps_location)])]);
    }

    /** Boxes and poles with how full they are and how many of their clients have no internet. */
    public function boxes(?Collection $open = null): Collection
    {
        $points = NetworkPoints::all();
        $counts = $points->isEmpty() ? collect() : NetworkPoints::counts();
        $down = collect();
        if ($counts->isNotEmpty()) {
            $ids = ($open ?: $this->openTickets())->filter(fn ($t) => $t->contains(fn ($x) => $this->outage->isDownTicket($x)))->keys();
            $down = Client::notClosed()->whereIn('id', $ids)->whereNotNull('network_point_id')->pluck('network_point_id')->countBy();
        }
        $suspects = $counts->isEmpty() ? collect() : collect($this->outage->current())->pluck('box.id')->filter();
        $fed = $points->countBy('parent_id');

        return $points->map(function (NetworkPoint $p) use ($counts, $down, $suspects, $fed) {
            $n = $counts->get($p->id, 0);
            $bad = $down->get($p->id, 0);

            return [
                'id' => $p->id, 'type' => $p->type, 'kind' => NetworkPoint::TYPES[$p->type] ?? 'Box', 'name' => $p->name, 'lat' => $p->lat, 'lng' => $p->lng,
                'parent' => $p->parent_id, 'ports' => $p->ports, 'note' => (string) $p->note,
                'clients' => $n, 'used' => $n + $fed->get($p->id, 0), 'down' => $bad,
                'alert' => $suspects->contains($p->id) || ($bad >= 2 && $bad * 2 >= $n),
            ];
        })->values();
    }

    private function fields(): array
    {
        return NetworkPoints::ready() ? array_merge(self::FIELDS, ['network_point_id']) : self::FIELDS;
    }

    private function openTickets(): Collection
    {
        return Ticket::with('complainType')->active()->orderByDesc('id')->get()->groupBy('client_id');
    }

    /** $more: due => rows by client, with => collector by client. */
    private function point(Client $c, Collection $open, array $more): ?array
    {
        $at = Geo::parse($c->gps_location);
        if (!$at) {
            return null;
        }
        $bill = $more['due']->get($c->id);

        return ['lat' => $at[0], 'lng' => $at[1], 'due' => $bill ? max(0, round((float) $bill->due, 2)) : 0, 'bills' => $bill ? (int) $bill->bills : 0,
            'with' => $more['with']->get($c->id)] + $this->facts($c, $open);
    }

    private function facts(Client $c, Collection $open): array
    {
        $ticket = optional($open->get($c->id))->first();

        return [
            'id' => $c->id, 'name' => (string) $c->name, 'code' => (string) $c->username, 'phone' => (string) $c->contact, 'address' => (string) $c->address,
            'package' => (string) $c->package, 'isp' => (string) $c->isp_code, 'box' => $c->network_point_id ? (int) $c->network_point_id : null,
            'expired' => $c->status === 'Expired' || $c->is_expired,
            'ticket' => $ticket ? ['id' => $ticket->id, 'type' => $ticket->typeName(), 'down' => $this->outage->isDownTicket($ticket)] : null,
        ];
    }
}

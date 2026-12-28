<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Isp;
use App\Models\Ticket;
use App\Services\OutageWatch;
use App\Support\Geo;

/** Clients → Map: every client whose location is saved, with open complaints in red. */
class ClientMapController extends Controller
{
    public function index(OutageWatch $outage)
    {
        $clients = Client::notClosed()->get(['id', 'name', 'username', 'contact', 'address', 'package', 'isp_code', 'status', 'expiration', 'gps_location']);
        $open = Ticket::with('complainType')->active()->orderByDesc('id')->get()->groupBy('client_id');

        $points = $clients->map(function (Client $c) use ($open, $outage) {
            $at = Geo::parse($c->gps_location);
            if (!$at) {
                return null;
            }
            $ticket = optional($open->get($c->id))->first();

            return [
                'id' => $c->id, 'lat' => $at[0], 'lng' => $at[1],
                'name' => (string) $c->name, 'code' => (string) $c->username, 'phone' => (string) $c->contact, 'address' => (string) $c->address,
                'package' => (string) $c->package, 'isp' => (string) $c->isp_code,
                'expired' => $c->status === 'Expired' || $c->is_expired,
                'ticket' => $ticket ? ['id' => $ticket->id, 'type' => $ticket->typeName(), 'down' => $outage->isDownTicket($ticket)] : null,
            ];
        })->filter()->values();

        return view('clients.map', [
            'points'  => $points,
            'total'   => $clients->count(),
            'isps'    => Isp::getAllCached()->pluck('isp_name', 'isp_code'),
            'outages' => $outage->current(),
        ]);
    }
}

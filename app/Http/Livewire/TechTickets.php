<?php

namespace App\Http\Livewire;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\NetworkPoint;
use App\Models\Ticket;
use App\Services\ClientLocation;
use App\Services\InventoryService;
use App\Services\NetworkPoints;
use App\Services\TicketAi;
use App\Services\TicketCloser;
use App\Support\Geo;
use App\Support\RoutePlan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * "My tickets": the phone page of a technician account (role technician, users.technician_id).
 * Shows only the tickets assigned to that technician; every action checks that again, because
 * Livewire actions can be called directly.
 */
class TechTickets extends Component
{
    public $tab = 'active';       // active | done
    public $panel = [];           // ticket id => note | supplies | close
    public $note = [];            // ticket id => note text
    public $closeNote = [];       // ticket id => what was done
    public $closeSms = [];        // ticket id => SMS text ('' = standard)
    public $sendSms = [];         // ticket id => bool
    public $supplyItem = [];
    public $supplyQty = [];
    public $from = null;           // [lat, lng] the route was planned from
    public $boxType = 'splitter';
    public $boxName = '';

    protected $queryString = ['tab' => ['except' => 'active']];

    private function technicianId(): ?int
    {
        $user = auth()->user();

        return $user && $user->technician_id ? (int) $user->technician_id : null;
    }

    /** The ticket, only when it is assigned to this technician. */
    private function mine($ticketId): ?Ticket
    {
        $tech = $this->technicianId();
        $ticket = $tech ? Ticket::with(['client', 'complainType'])->where('technician_id', $tech)->find((int) $ticketId) : null;
        if (!$ticket) {
            $this->toast('error', 'This ticket is not assigned to you (any more).');
        }

        return $ticket;
    }

    public function setTab($tab)
    {
        $this->tab = $tab === 'done' ? 'done' : 'active';
    }

    public function openPanel($ticketId, $panel)
    {
        $id = (int) $ticketId;
        $panel = in_array($panel, ['note', 'supplies', 'close'], true) ? $panel : null;
        $this->panel[$id] = ($this->panel[$id] ?? null) === $panel ? null : $panel;
        if ($panel === 'close' && !isset($this->sendSms[$id])) {
            $this->sendSms[$id] = true;
        }
    }

    /** Saves where the client's house is, from the technician's phone (shown on Clients → Map). */
    public function saveLocation($ticketId, $lat, $lng, $accuracy)
    {
        $ticket = $this->mine($ticketId);
        if (!$ticket || !$ticket->client) {
            return;
        }
        $problem = ClientLocation::problem($lat, $lng, $accuracy);
        if ($problem === ClientLocation::WRONG) {
            $this->toast('error', 'That location does not look right. Try again.');

            return;
        }
        if ($problem) {
            $this->toast('error', 'The location is only accurate to ' . round($accuracy) . ' m. Turn GPS on, go outside and try again.');

            return;
        }
        $had = ClientLocation::save($ticket->client, $lat, $lng);
        $ticket->log($had ? 'Location updated' : 'Location saved', 'Accurate to about ' . round($accuracy) . ' m.');
        $this->toast('success', 'Location of ' . $ticket->client->name . ' saved.');
    }

    /** Put my open tickets in a short order, starting from where I am. */
    public function planRoute($lat, $lng)
    {
        // a rough place is good enough to order houses
        $this->from = ClientLocation::problem($lat, $lng) ? null : [(float) $lat, (float) $lng];
        if (!$this->from) {
            $this->toast('error', 'Your location was not found. Try again.');
        }
    }

    public function clearRoute()
    {
        $this->from = null;
    }

    /** The technician stands at a box or pole: put it on the client map. */
    public function saveBox($lat, $lng, $accuracy)
    {
        if (!$this->technicianId() || !NetworkPoints::ready()) {
            return;
        }
        $name = trim((string) $this->boxName);
        if ($name === '' || mb_strlen($name) > 80 || !isset(NetworkPoint::TYPES[$this->boxType])) {
            $this->toast('warning', 'Write the name or number of the box first (80 letters at most).');

            return;
        }
        if ($problem = ClientLocation::problem($lat, $lng, $accuracy)) {
            $this->toast('error', $problem === ClientLocation::VAGUE ? 'The location is only accurate to ' . round($accuracy) . ' m. Turn GPS on, step into the open and try again.' : 'That location does not look right. Try again.');

            return;
        }
        if (NetworkPoint::where('name', $name)->exists()) {
            $this->toast('warning', "{$name} is on the map already. Use another name, or ask the office to move it.");

            return;
        }
        $point = NetworkPoint::create(['type' => $this->boxType, 'name' => $name, 'lat' => round($lat, 6), 'lng' => round($lng, 6)]);
        $this->boxName = '';
        $this->toast('success', $point->label() . ' is on the map.');
    }

    /** Which box this client hangs on. '' = not known. */
    public function setBox($ticketId, $pointId)
    {
        $ticket = $this->mine($ticketId);
        if (!$ticket || !$ticket->client || !NetworkPoints::ready()) {
            return;
        }
        $point = $pointId ? NetworkPoint::where('type', '!=', 'pole')->find((int) $pointId) : null;
        if ($pointId && !$point) {
            return;
        }
        NetworkPoints::connect($point, [$ticket->client_id]);
        $ticket->log('Box saved', $point ? $point->label() : 'Not known');
        $this->toast('success', $point ? $ticket->client->name . ' is on ' . $point->label() . '.' : 'Box removed.');
    }

    /** "I have reached the client": a line on the timeline the office can see. */
    public function arrived($ticketId)
    {
        $ticket = $this->mine($ticketId);
        if (!$ticket || $ticket->is_closed) {
            return;
        }
        $ticket->log('Technician arrived', 'Reached the client.');
        $this->toast('success', "Marked: you reached the client of #{$ticket->id}.");
    }

    public function addNote($ticketId)
    {
        $id = (int) $ticketId;
        $text = trim((string) ($this->note[$id] ?? ''));
        if ($text === '' || mb_strlen($text) > 1000) {
            $this->toast('warning', $text === '' ? 'Write the note first.' : 'The note is too long (1000 characters at most).');

            return;
        }
        $ticket = $this->mine($id);
        if (!$ticket) {
            return;
        }

        $ticket->log('Comment Added', $text);
        $this->note[$id] = '';
        $this->panel[$id] = null;
        $this->toast('success', "Note added to #{$ticket->id}.");
    }

    public function useSupply($ticketId)
    {
        $id = (int) $ticketId;
        if (!Schema::hasTable('inventory_movements')) {
            $this->toast('error', 'Inventory is not set up yet.');

            return;
        }
        $qty = (float) str_replace(',', '.', (string) ($this->supplyQty[$id] ?? ''));
        $item = InventoryItem::where('is_active', true)->find($this->supplyItem[$id] ?? 0);
        if (!$item || !($qty > 0)) {
            $this->toast('warning', !$item ? 'Pick the item you used.' : 'Type how much you used.');

            return;
        }
        $ticket = $this->mine($id);
        if (!$ticket) {
            return;
        }

        try {
            app(InventoryService::class)->useOnTicket($ticket, $item, $qty);
        } catch (\Throwable $e) {
            $this->toast('warning', $e->getMessage());

            return;
        }

        $fresh = $item->fresh();
        $ticket->log('Supplies used', InventoryItem::qty($qty) . " {$item->unit} {$item->name} (stock now {$fresh->stockLabel()})");
        $this->supplyItem[$id] = '';
        $this->supplyQty[$id] = '';
        $this->toast('success', 'Saved: ' . InventoryItem::qty($qty) . " {$item->unit} {$item->name} on #{$ticket->id}.");
    }

    /** Undo a supplies line of one of my own tickets (typed by mistake). */
    public function returnSupply($movementId)
    {
        $use = InventoryMovement::with('item')->where('type', 'used')->find((int) $movementId);
        $ticket = $use ? $this->mine($use->ticket_id) : null;
        if (!$use || !$ticket) {
            return;
        }

        try {
            app(InventoryService::class)->returnUse($use);
        } catch (\Throwable $e) {
            $this->toast('warning', $e->getMessage());

            return;
        }
        $ticket->log('Supplies returned', InventoryItem::qty(abs($use->quantity)) . ' ' . optional($use->item)->unit . ' ' . optional($use->item)->name . ' put back in stock');
        $this->toast('success', optional($use->item)->name . ' put back in stock.');
    }

    /** Draft the client SMS from what was done (AI). Returns '' when AI is off or failed. */
    public function aiCloseSms($ticketId)
    {
        $id = (int) $ticketId;
        $ticket = $this->mine($id);
        if (!$ticket) {
            return '';
        }
        $text = (string) app(TicketAi::class)->closeSms($ticket, (string) ($this->closeNote[$id] ?? ''));
        if ($text !== '') {
            $this->closeSms[$id] = $text;
        } else {
            $this->toast('warning', 'AI could not write it now. The standard SMS will be sent.');
        }

        return $text;
    }

    public function close($ticketId)
    {
        $id = (int) $ticketId;
        $ticket = $this->mine($id);
        if (!$ticket) {
            return;
        }
        if ($ticket->is_closed) {
            $this->toast('info', "#{$ticket->id} is already closed.");

            return;
        }

        $note = trim((string) ($this->closeNote[$id] ?? ''));
        if (mb_strlen($note) < 3) {
            $this->addError('closeNote.' . $id, 'Write in a few words what you did.');

            return;
        }

        $result = app(TicketCloser::class)->close($ticket, $note, (string) ($this->closeSms[$id] ?? ''), (bool) ($this->sendSms[$id] ?? true));
        unset($this->panel[$id], $this->closeNote[$id], $this->closeSms[$id], $this->sendSms[$id]);

        $msg = "#{$ticket->id} closed" . $result['install_note'] . '.';
        if ($result['problems']) {
            $msg .= ' But ' . implode(' and ', $result['problems']) . '.';
        }
        $this->toast($result['problems'] ? 'warning' : 'success', $msg);
    }

    public function render()
    {
        $tech = $this->technicianId();
        $technician = $tech ? \App\Models\Technician::find($tech) : null;

        $active = collect();
        $done = collect();
        if ($technician) {
            $with = ['client' => fn ($q) => $q->withTrashed(), 'complainType', 'timeline' => fn ($q) => $q->latest()->limit(3)];
            if (Schema::hasTable('inventory_movements')) {
                $with['supplyMovements'] = fn ($q) => $q->with('item')->where('type', 'used');
            }

            $active = Ticket::with($with)->where('technician_id', $technician->id)->active()
                ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
                ->orderBy('assigned_at')->orderBy('id')->get();
            $done = Ticket::with($with)->where('technician_id', $technician->id)
                ->whereIn('status', Ticket::STATUS_GROUPS['closed'])
                ->where('closed_at', '>=', now()->startOfDay())->latest('closed_at')->get();
        }

        $route = [];
        if ($this->from) {
            $stops = $active->mapWithKeys(fn ($t) => [$t->id => $t->client ? Geo::parse($t->client->gps_location) : null])->filter()->all();
            $route = RoutePlan::order($this->from, $stops);
            $place = array_flip(array_keys($route));
            $active = $active->sortBy(fn ($t) => $place[$t->id] ?? 1000)->values();   // the ones without a location stay behind, as they were
        }

        return view('livewire.tech-tickets', [
            'route'      => $route,
            'routeUrl'   => $route ? RoutePlan::googleUrl(array_map(fn ($id) => $stops[$id], array_keys($route))) : null,
            'boxes'      => $technician ? NetworkPoints::all() : collect(),
            'technician' => $technician,
            'active'     => $active,
            'done'       => $done,
            'overdue'    => $active->filter(fn ($t) => $t->overdue_minutes > 0)->count(),
            'items'      => Schema::hasTable('inventory_items') ? InventoryItem::where('is_active', true)->orderBy('name')->get() : collect(),
            'aiEnabled'  => app(TicketAi::class)->enabled(),
        ]);
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatchBrowserEvent('mt-toast', ['type' => $type, 'message' => $message]);
    }

    /** Google Maps link from the GPS field ("23.8,90.4") or else the address. */
    public static function mapLink($client): ?string
    {
        if (!$client) {
            return null;
        }
        if (preg_match('/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', (string) $client->gps_location, $m)) {
            return "https://www.google.com/maps/search/?api=1&query={$m[1]},{$m[2]}";
        }
        $address = trim((string) $client->address);

        return $address !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(Str::limit($address, 200, '')) : null;
    }
}

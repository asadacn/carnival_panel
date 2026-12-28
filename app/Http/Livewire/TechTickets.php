<?php

namespace App\Http\Livewire;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Ticket;
use App\Services\InventoryService;
use App\Services\TicketAi;
use App\Services\TicketCloser;
use App\Support\Geo;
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
    /** metres; worse than this the pin lands on another house */
    public const MAX_ACCURACY = 100;

    public $tab = 'active';       // active | done
    public $panel = [];           // ticket id => note | supplies | close
    public $note = [];            // ticket id => note text
    public $closeNote = [];       // ticket id => what was done
    public $closeSms = [];        // ticket id => SMS text ('' = standard)
    public $sendSms = [];         // ticket id => bool
    public $supplyItem = [];
    public $supplyQty = [];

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
        if (!is_numeric($lat) || !is_numeric($lng) || !is_numeric($accuracy) || !Geo::inBangladesh((float) $lat, (float) $lng)) {
            $this->toast('error', 'That location does not look right. Try again.');

            return;
        }
        if ($accuracy > self::MAX_ACCURACY) {
            $this->toast('error', 'The location is only accurate to ' . round($accuracy) . ' m. Turn GPS on, go outside and try again.');

            return;
        }
        $had = Geo::parse($ticket->client->gps_location);
        $ticket->client->forceFill(['gps_location' => sprintf('%.6F, %.6F', $lat, $lng)])->save();
        $ticket->log($had ? 'Location updated' : 'Location saved', 'Accurate to about ' . round($accuracy) . ' m.');
        $this->toast('success', 'Location of ' . $ticket->client->name . ' saved.');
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

        return view('livewire.tech-tickets', [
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

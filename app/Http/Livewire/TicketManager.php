<?php

namespace App\Http\Livewire;

use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Services\ChatClients;
use App\Services\NoticeSettings;
use App\Services\OutageWatch;
use App\Services\RepeatComplaints;
use App\Services\TeamChat;
use App\Services\TicketAi;
use App\Services\TicketNotifier;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Ticket operations screen: find a ticket fast, open one in a few clicks, assign, note, close, reopen.
 *
 * Every action answers with a toast (instead of a banner at the top of the page) and warns when
 * the client SMS or a Telegram message could not be delivered.
 */
class TicketManager extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public const STATUS_FILTERS = ['active', 'all', 'pending', 'progress', 'unassigned', 'overdue', 'closed'];
    public const SORTS = ['newest', 'oldest', 'priority'];
    public const PER_PAGE = [10, 15, 25, 50];

    // ── List controls (kept in the URL: refresh, bookmark and share keep the same view) ──
    public $q = '';
    public $status = 'active';
    public $priorityFilter = '';
    public $technicianFilter = '';   // '' = anyone, 'none' = unassigned, otherwise a technician id
    public $typeFilter = '';
    public $sort = 'newest';
    public $perPage = 15;
    public $autoRefresh = false;

    protected $queryString = [
        'q'                => ['except' => ''],
        'status'           => ['except' => 'active'],
        'priorityFilter'   => ['except' => '', 'as' => 'priority'],
        'technicianFilter' => ['except' => '', 'as' => 'tech'],
        'typeFilter'       => ['except' => '', 'as' => 'type'],
        'sort'             => ['except' => 'newest'],
        'perPage'          => ['except' => 15],
    ];

    // ── New ticket form ──
    public $showCreateForm = false;
    public $clientSearch = '';
    public $selectedClient = null;
    public $complain_type_id = '';
    public $priority = 'medium';
    public $description = '';
    public $new_technician_id = '';
    public $fromChat = null;      // team chat message this ticket is made from
    public $aiSuggestion = null;  // last AI pick for this form: [type, priority, reason]

    // ── New connection (ticket kind "new_connection") ──
    public $ticketKind = 'support';
    public $nc_name = '';
    public $nc_contact = '';
    public $nc_contact2 = '';
    public $nc_address = '';
    public $nc_isp = '';
    public $nc_package = '';
    public $nc_username = '';

    // ── Customer ID typed on a pending new-connection ticket (keyed by ticket id) ──
    public $customerId = [];

    // ── Notifications: apply to every action on this screen ──
    public $send_sms = true;
    public $send_telegram = true;

    // ── Per-ticket inline state (all keyed by ticket id) ──
    public $assign = [];        // technician picked in the assign box
    public $reassigning = [];   // "Change technician" box is open
    public $notes = [];         // text typed in the note box
    public $expanded = [];      // history panel is open
    public $highlight = null;   // ticket that was just changed: flash it once

    // ── Supplies used on a ticket (inventory) ──
    public $suppliesOpen = [];  // supplies panel is open
    public $supplyItem = [];    // item picked in the panel
    public $supplyQty = [];     // quantity typed in the panel

    protected $validationAttributes = [
        'selectedClient'    => 'client',
        'complain_type_id'  => 'complain type',
        'new_technician_id' => 'technician',
    ];

    public function mount()
    {
        $this->normalizeFilters();

        // "Open Ticket" shortcut from the clients list pre-fills the client
        $clientId = request()->query('client_id');
        if ($clientId && ($client = Client::find($clientId))) {
            $this->selectedClient = $client->id;
            $this->clientSearch = $client->name;
            $this->showCreateForm = true;
        }

        // "Make ticket" on a team chat message
        $message = app(TeamChat::class)->messageForTicket(auth()->user(), request()->query('from_chat'));
        if ($message && $message->ticket_id) {
            $this->focusTicket($message->ticket_id);     // someone made it already
        } elseif ($message) {
            $this->fillFromChat($message);
        }
    }

    private function fillFromChat(ChatMessage $message): void
    {
        $guess = app(ChatClients::class)->guess($message->words());
        if ($guess['search'] === '' && $message->replyTo && !$message->replyTo->isDeleted()) {
            $guess = app(ChatClients::class)->guess($message->replyTo->words());      // "ei client" as an answer
        }
        $this->fromChat = $message->id;
        $this->selectedClient = optional($guess['client'])->id;
        $this->clientSearch = $guess['search'];
        $this->description = mb_substr($message->words(), 0, 2000);
        $this->showCreateForm = true;
    }

    private function linkChat(Ticket $ticket): void
    {
        if ($this->fromChat) {
            app(TeamChat::class)->linkTicket(auth()->user(), $this->fromChat, $ticket);
        }
    }

    // ── Filters ───────────────────────────────────────────────────────────────

    public function updated($name)
    {
        if (in_array($name, ['q', 'status', 'priorityFilter', 'technicianFilter', 'typeFilter', 'sort', 'perPage'], true)) {
            $this->normalizeFilters();
            $this->resetPage();
        }
    }

    public function updatedClientSearch()
    {
        // Typing again after picking a client means "I want a different client"
        if ($this->selectedClient) {
            $selected = Client::find($this->selectedClient);

            if (!$selected || $selected->name !== $this->clientSearch) {
                $this->selectedClient = null;
            }
        }
    }

    public function setStatus($status)
    {
        $this->status = $status;
        $this->normalizeFilters();
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->q = '';
        $this->status = 'active';
        $this->priorityFilter = '';
        $this->technicianFilter = '';
        $this->typeFilter = '';
        $this->sort = 'newest';
        $this->resetPage();
    }

    /** Jump to one ticket (used by the "this client already has an open ticket" notice). */
    public function focusTicket($ticketId)
    {
        $this->resetFilters();
        $this->status = 'all';
        $this->q = (string) (int) $ticketId;
        $this->showCreateForm = false;
        $this->highlight = (int) $ticketId;
    }

    protected function normalizeFilters(): void
    {
        $this->status = in_array($this->status, self::STATUS_FILTERS, true) ? $this->status : 'active';
        $this->sort = in_array($this->sort, self::SORTS, true) ? $this->sort : 'newest';
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 15;
        $this->priorityFilter = in_array($this->priorityFilter, Ticket::PRIORITIES, true) ? $this->priorityFilter : '';
        $this->technicianFilter = ($this->technicianFilter === 'none' || ctype_digit((string) $this->technicianFilter))
            ? (string) $this->technicianFilter : '';
        $this->typeFilter = ($this->typeFilter === 'new' || ctype_digit((string) $this->typeFilter)) ? (string) $this->typeFilter : '';
        $this->q = mb_substr(trim((string) $this->q), 0, 100);
    }

    // ── New ticket ────────────────────────────────────────────────────────────

    public function toggleCreateForm()
    {
        $this->showCreateForm = !$this->showCreateForm;

        if ($this->showCreateForm) {
            $this->dispatchBrowserEvent('tk-focus', ['id' => $this->selectedClient ? 'tkType' : 'tkClientSearch']);
        }
    }

    public function selectClient($clientId)
    {
        $client = Client::find($clientId);

        if (!$client) {
            return;
        }

        $this->selectedClient = $client->id;
        $this->clientSearch = $client->name;
        $this->dispatchBrowserEvent('tk-focus', ['id' => 'tkType']);
    }

    public function clearClient()
    {
        $this->selectedClient = null;
        $this->clientSearch = '';
        $this->dispatchBrowserEvent('tk-focus', ['id' => 'tkClientSearch']);
    }

    public function resetForm()
    {
        $this->reset(['clientSearch', 'selectedClient', 'complain_type_id', 'description', 'new_technician_id',
            'nc_name', 'nc_contact', 'nc_contact2', 'nc_address', 'nc_package', 'nc_username', 'aiSuggestion', 'fromChat']);
        $this->priority = 'medium';
        $this->resetValidation();
    }

    // ── AI (Claude) ──────────────────────────────────────────────────────────

    /** Read the details box and pick the complaint type and priority. Staff can still change both. */
    public function aiSuggest()
    {
        $ai = app(TicketAi::class);
        if (!$ai->enabled()) {
            $this->toast('info', 'AI is switched off (no API key).');

            return;
        }
        if (mb_strlen(trim((string) $this->description)) < 3) {
            $this->addError('description', 'Write what the client said first, then ask AI.');

            return;
        }

        $types = ComplainType::orderBy('name')->get(['id', 'name']);
        $pick = $ai->suggest((string) $this->description, $types);
        if (!$pick) {
            $this->toast('warning', 'AI could not suggest right now. Please choose yourself.');

            return;
        }

        if ($pick['complain_type_id']) {
            $this->complain_type_id = (string) $pick['complain_type_id'];
        }
        $this->priority = $pick['priority'];
        $this->resetValidation(['complain_type_id', 'priority', 'description']);
        $this->aiSuggestion = [
            'type'     => $pick['complain_type_id'] ? optional($types->firstWhere('id', $pick['complain_type_id']))->name : null,
            'priority' => $pick['priority'],
            'reason'   => $pick['reason'],
        ];
    }

    /**
     * Draft the client's close SMS from the technician's note (called from the close dialog).
     * Returns the text, or '' when AI is off or failed: the dialog then keeps the standard text.
     */
    public function aiCloseSms($ticketId, $note = '')
    {
        $ticket = $this->findTicket($ticketId);
        if (!$ticket) {
            return '';
        }

        return (string) app(TicketAi::class)->closeSms($ticket, (string) $note);
    }

    public function updatedNcIsp()
    {
        $this->nc_package = '';
    }

    public function submitTicket()
    {
        if ($this->ticketKind === Ticket::KIND_NEW_CONNECTION) {
            return $this->submitNewConnection();
        }

        $this->validate([
            'selectedClient'    => 'required|exists:clients,id,deleted_at,NULL',
            'complain_type_id'  => 'required|exists:complain_types,id',
            'priority'          => 'required|in:low,medium,high',
            'description'       => 'nullable|string|max:2000',
            'new_technician_id' => 'nullable|exists:technicians,id',
        ], [
            'selectedClient.required' => 'Please search for the client and pick one from the list.',
            'selectedClient.exists'   => 'This client no longer exists.',
            'complain_type_id.required' => 'Please choose what the complaint is about.',
        ]);

        $client = Client::find($this->selectedClient);

        $technician = null;
        if ($this->new_technician_id !== '' && $this->new_technician_id !== null) {
            $technician = Technician::where('status', 'active')->find($this->new_technician_id);

            if (!$technician) {
                $this->addError('new_technician_id', 'This technician is not active. Please pick another one.');

                return;
            }
        }

        $ticket = Ticket::create([
            'client_id'        => $client->id,
            'complain_type_id' => $this->complain_type_id,
            'description'      => trim((string) $this->description),
            'priority'         => $this->priority,
            'status'           => 'pending',
            'opened_at'        => now(),
        ]);
        $ticket->load('complainType');
        $ticket->setRelation('client', $client);

        $ticket->log(
            'Ticket Created',
            $ticket->description !== '' ? Str::limit($ticket->description, 200) : 'No details provided'
        );

        $this->linkChat($ticket);

        $problems = [];

        if ($technician) {
            // Created and assigned in one go: the client gets one SMS (with technician + ETA), not two.
            $this->assignNow($ticket, $technician, $problems);
        } else {
            $this->smsClient($client, $this->notifier()->receivedSms($ticket), $problems);
        }

        if ($this->send_telegram) {
            $sent = $this->notifier()->telegramGroup($this->notifier()->groupText($ticket, $client));

            if ($sent === false) {
                $problems[] = 'the Telegram group message failed';
            } elseif ($sent === null) {
                $problems[] = 'the Telegram group is not configured';
            }
        }

        // several "no internet" tickets from one area in a short time: likely a line outage
        $outage = app(OutageWatch::class)->check($ticket, (bool) $this->send_telegram);

        $again = app(RepeatComplaints::class)->check($ticket, (bool) $this->send_telegram);

        $share = $this->sharePayload($ticket);

        $this->resetForm();
        $this->showCreateForm = false;
        $this->resetFilters();   // so the new ticket is visible
        $this->highlight = $ticket->id;

        $this->toastResult(
            "Ticket #{$ticket->id} created" . ($technician ? " and assigned to {$technician->name}" : ''),
            $problems
        );
        if ($again) {
            $this->toast('warning', "{$client->name} has complained {$again} times in the last " . app(NoticeSettings::class)->get('repeat_days') . ' days. Have the whole line checked this time.');
        }
        if ($outage) {
            $this->toast('warning', "Possible line outage in {$outage['label']}: {$outage['clients']} clients without internet in the last "
                . app(OutageWatch::class)->windowMinutes() . ' minutes.' . (!empty($outage['alerted']) ? ' Telegram alert sent.' : ''));
        }
        $this->dispatchBrowserEvent('ticket-created', $share);
    }

    /** New connection: save the client as Pending (customer ID may come later) and open the install ticket. */
    protected function submitNewConnection()
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'kind')) {
            $this->toast('error', 'New connections need the database update first (run the migrations).');

            return;
        }

        $this->nc_isp = $this->nc_isp ?: $this->defaultIsp();
        $this->nc_contact = preg_replace('/[^\d+]/', '', (string) $this->nc_contact);
        $this->nc_contact2 = preg_replace('/[^\d+]/', '', (string) $this->nc_contact2);
        $this->nc_username = trim((string) $this->nc_username);

        $this->validate([
            'nc_name'           => 'required|string|max:255',
            'nc_contact'        => 'required|string|min:10|max:15',
            'nc_contact2'       => 'nullable|string|max:15',
            'nc_address'        => 'required|string|max:500',
            'nc_isp'            => 'required|string|max:50',
            'nc_package'        => 'nullable|string|max:255',
            'nc_username'       => ['nullable', 'string', 'max:255', \Illuminate\Validation\Rule::unique('clients', 'username')
                                        ->where(fn ($q) => $q->where('isp_code', $this->nc_isp)->whereNull('deleted_at'))],
            'priority'          => 'required|in:low,medium,high',
            'description'       => 'nullable|string|max:2000',
            'new_technician_id' => 'nullable|exists:technicians,id',
        ], [
            'nc_name.required'    => 'Type the customer\'s name.',
            'nc_contact.required' => 'Type a phone number (the client gets SMS updates on it).',
            'nc_contact.min'      => 'That phone number looks too short.',
            'nc_address.required' => 'Type the address where the line goes.',
            'nc_username.unique'  => 'Another client of this ISP already has this customer ID.',
        ]);

        $technician = null;
        if ($this->new_technician_id !== '' && $this->new_technician_id !== null) {
            $technician = Technician::where('status', 'active')->find($this->new_technician_id);
            if (!$technician) {
                $this->addError('new_technician_id', 'This technician is not active. Please pick another one.');

                return;
            }
        }

        [$client, $ticket] = \Illuminate\Support\Facades\DB::transaction(function () {
            $client = Client::create([
                'name'              => trim($this->nc_name),
                'contact'           => $this->nc_contact,
                'secondary_contact' => $this->nc_contact2 ?: null,
                'address'           => trim($this->nc_address),
                'isp_code'          => strtolower($this->nc_isp),
                'package'           => $this->nc_package ?: null,
                'username'          => $this->nc_username !== '' ? $this->nc_username : null,
                'status'            => Client::STATUS_PENDING,
                'comment'           => 'New connection, ticket opened ' . now()->format('d M Y'),
            ]);

            $ticket = Ticket::create([
                'client_id'   => $client->id,
                'kind'        => Ticket::KIND_NEW_CONNECTION,
                'description' => trim((string) $this->description),
                'priority'    => $this->priority,
                'status'      => 'pending',
                'opened_at'   => now(),
            ]);

            return [$client, $ticket];
        });

        $ticket->setRelation('client', $client);
        $ticket->log('New connection booked', trim($client->name . ', ' . $client->contact . ', ' . $client->address
            . ($client->package ? ', package ' . $client->package : '')
            . ', customer ID ' . ($client->hasCustomerId() ? $client->username : 'pending')));
        $this->linkChat($ticket);

        $problems = [];
        if ($technician) {
            $this->assignNow($ticket, $technician, $problems);
        } else {
            $this->smsClient($client, $this->notifier()->receivedSms($ticket), $problems);
        }
        if ($this->send_telegram) {
            $sent = $this->notifier()->telegramGroup($this->notifier()->groupText($ticket, $client));
            if ($sent === false) {
                $problems[] = 'the Telegram group message failed';
            } elseif ($sent === null) {
                $problems[] = 'the Telegram group is not configured';
            }
        }

        $share = $this->sharePayload($ticket);
        $this->resetForm();
        $this->ticketKind = 'support';
        $this->showCreateForm = false;
        $this->resetFilters();
        $this->highlight = $ticket->id;

        $this->toastResult("New connection #{$ticket->id} booked for {$client->name}"
            . ($technician ? " and assigned to {$technician->name}" : '')
            . ($client->hasCustomerId() ? '' : ' (customer ID pending)'), $problems);
        $this->dispatchBrowserEvent('ticket-created', $share);
    }

    /** Customer ID typed on a new-connection ticket card. */
    public function saveCustomerId($ticketId)
    {
        $ticket = $this->findTicket($ticketId);
        if (!$ticket || !$ticket->client) {
            return;
        }
        $client = $ticket->client;
        $id = trim((string) ($this->customerId[$ticketId] ?? ''));

        if ($id === '') {
            $this->toast('warning', 'Type the customer ID the ISP gave.');

            return;
        }
        $taken = Client::withTrashed()->where('isp_code', $client->isp_code)->where('username', $id)->where('id', '!=', $client->id)->first();
        if ($taken) {
            $merger = app(\App\Services\ClientMerger::class);
            if (!$taken->trashed() && $merger->canMerge($client, $taken)) {
                // same ID and same phone: the existing client is this person, move the new connection to it
                $owner = $merger->merge($client, $taken);
                $ticket->log('Merged with existing client', "Customer ID {$id} already belonged to {$owner->name} with the same phone, so this new connection was moved to that client.");
                unset($this->customerId[$ticketId]);
                $this->highlight = $ticket->id;
                $this->toast('success', "Customer ID {$id} already belonged to {$owner->name} (same phone). The new connection was merged into that client.");

                return;
            }

            $this->toast('warning', $taken->trashed()
                ? "Customer ID {$id} belongs to the deleted client {$taken->name}. Restore that client instead, or check the ID."
                : "Customer ID {$id} already belongs to {$taken->name}" . ($taken->contact ? " ({$taken->contact})" : '') . ', and the phone number is different, so it was not merged. Check the ID or the phone.');

            return;
        }

        $client->forceFill(['username' => $id])->save();
        $activated = $client->activateIfReady();
        $ticket->log('Customer ID added', "Customer ID {$id}" . ($activated ? '. Client is now Active.' : '.'));

        unset($this->customerId[$ticketId]);
        $this->highlight = $ticket->id;
        $this->toast('success', "Customer ID {$id} saved for {$client->name}." . ($activated ? ' The client is now Active.' : ''));
    }

    protected function defaultIsp(): string
    {
        return strtolower((string) config('app.isp_code', 'carnival'));
    }

    // ── Working on a ticket ───────────────────────────────────────────────────

    public function startReassign($ticketId)
    {
        $this->reassigning[$ticketId] = true;
    }

    public function cancelReassign($ticketId)
    {
        unset($this->reassigning[$ticketId], $this->assign[$ticketId]);
    }

    public function assignTechnician($ticketId)
    {
        $technicianId = $this->assign[$ticketId] ?? null;

        if (!$technicianId) {
            $this->toast('warning', 'Please select a technician first.');

            return;
        }

        $ticket = $this->findTicket($ticketId);
        if (!$ticket) {
            return;
        }
        if ($ticket->is_closed) {
            $this->toast('warning', "Ticket #{$ticket->id} is closed. Reopen it before assigning.");

            return;
        }

        $technician = Technician::where('status', 'active')->find($technicianId);
        if (!$technician) {
            $this->toast('error', 'That technician is not available. Please pick another one.');

            return;
        }

        if ($ticket->technician_id === $technician->id && in_array($ticket->status, Ticket::STATUS_GROUPS['progress'], true)) {
            $this->cancelReassign($ticketId);
            $this->toast('info', "Ticket #{$ticket->id} is already assigned to {$technician->name}.");

            return;
        }

        $problems = [];
        $this->assignNow($ticket, $technician, $problems);

        $this->cancelReassign($ticketId);
        $this->highlight = $ticket->id;
        $this->toastResult("Ticket #{$ticket->id} assigned to {$technician->name}", $problems);
    }

    public function closeTicket($ticketId, $note = '', $smsText = null)
    {
        $ticket = $this->findTicket($ticketId);
        if (!$ticket) {
            return;
        }
        if ($ticket->is_closed) {
            $this->toast('info', "Ticket #{$ticket->id} is already closed.");

            return;
        }

        // status, timeline, install activation and the client SMS (the dialog may send its own text)
        $result = app(\App\Services\TicketCloser::class)->close($ticket, (string) $note, $smsText, (bool) $this->send_sms);

        $this->highlight = $ticket->id;
        $this->toastResult("Ticket #{$ticket->id} closed" . $result['install_note'], $result['problems']);
    }

    public function reopenTicket($ticketId)
    {
        $ticket = $this->findTicket($ticketId);
        if (!$ticket) {
            return;
        }
        if (!$ticket->is_closed) {
            $this->toast('info', "Ticket #{$ticket->id} is not closed.");

            return;
        }

        $status = $ticket->technician_id ? 'in_progress' : 'pending';

        $ticket->forceFill([
            'status'      => $status,
            'closed_at'   => null,
            // the technician's clock starts again from now
            'assigned_at' => $ticket->technician_id ? now() : $ticket->assigned_at,
        ])->save();

        $ticket->log('Reopened', 'Ticket reopened (now ' . str_replace('_', ' ', $status) . ').');

        $this->highlight = $ticket->id;
        $this->toast('success', "Ticket #{$ticket->id} reopened.");
    }

    public function toggleTimeline($ticketId)
    {
        if (!empty($this->expanded[$ticketId])) {
            unset($this->expanded[$ticketId]);
        } else {
            $this->expanded[$ticketId] = true;
        }
    }

    public function addNote($ticketId)
    {
        $text = trim((string) ($this->notes[$ticketId] ?? ''));

        if ($text === '') {
            $this->toast('warning', 'Please write a note first.');

            return;
        }
        if (mb_strlen($text) > 1000) {
            $this->toast('warning', 'The note is too long (1000 characters at most).');

            return;
        }

        $ticket = Ticket::find($ticketId);
        if (!$ticket) {
            $this->toast('error', 'Ticket not found (it may have been deleted).');

            return;
        }

        $ticket->log('Comment Added', $text);

        unset($this->notes[$ticketId]);
        $this->expanded[$ticketId] = true;
        $this->toast('success', "Note added to ticket #{$ticket->id}.");
    }

    // ── Supplies (inventory) ──────────────────────────────────────────────────

    public function toggleSupplies($ticketId)
    {
        if (!empty($this->suppliesOpen[$ticketId])) {
            unset($this->suppliesOpen[$ticketId]);
        } else {
            $this->suppliesOpen[$ticketId] = true;
        }
    }

    public function useSupply($ticketId)
    {
        if (!static::inventoryReady()) {
            $this->toast('error', 'Inventory is not set up yet (the database update has not been run).');

            return;
        }

        $itemId = $this->supplyItem[$ticketId] ?? null;
        $qty = (float) str_replace(',', '.', (string) ($this->supplyQty[$ticketId] ?? ''));

        if (!$itemId) {
            $this->toast('warning', 'Pick the item that was used.');

            return;
        }
        if (!($qty > 0)) {
            $this->toast('warning', 'Type how much was used.');

            return;
        }

        $ticket = $this->findTicket($ticketId);
        $item = \App\Models\InventoryItem::find($itemId);
        if (!$ticket || !$item) {
            $this->toast('error', 'That ticket or item no longer exists.');

            return;
        }

        try {
            $move = app(\App\Services\InventoryService::class)->useOnTicket($ticket, $item, $qty);
        } catch (\Throwable $e) {
            $this->toast('warning', $e->getMessage());

            return;
        }

        $ticket->log('Supplies used', \App\Models\InventoryItem::qty($qty) . " {$item->unit} {$item->name}" . " (stock now {$item->fresh()->stockLabel()})");

        $this->supplyItem[$ticketId] = '';
        $this->supplyQty[$ticketId] = '';
        $fresh = $item->fresh();
        $this->toast($fresh->isLow() || $fresh->isOut() ? 'warning' : 'success',
            "Used " . \App\Models\InventoryItem::qty($qty) . " {$item->unit} {$item->name} on ticket #{$ticket->id}."
            . ($fresh->isOut() ? ' That was the last of it.' : ($fresh->isLow() ? " Only {$fresh->stockLabel()} left." : '')));
    }

    public function returnSupply($movementId)
    {
        $use = \App\Models\InventoryMovement::with('item')->find($movementId);
        if (!$use || $use->type !== 'used') {
            $this->toast('error', 'That entry was not found.');

            return;
        }

        try {
            app(\App\Services\InventoryService::class)->returnUse($use);
        } catch (\Throwable $e) {
            $this->toast('warning', $e->getMessage());

            return;
        }

        $name = optional($use->item)->name ?? 'item';
        $unit = optional($use->item)->unit ?? '';
        if ($ticket = Ticket::find($use->ticket_id)) {
            $ticket->log('Supplies returned', \App\Models\InventoryItem::qty(abs($use->quantity)) . " {$unit} {$name} put back in stock");
        }
        $this->toast('success', "{$name} put back in stock.");
    }

    /** The inventory tables exist (the migration may not have run on this database yet). */
    public static function inventoryReady(): bool
    {
        static $ready = null;

        return $ready ?? ($ready = \Illuminate\Support\Facades\Schema::hasTable('inventory_movements'));
    }

    public function deleteTicket($ticketId)
    {
        $ticket = Ticket::with('client')->find($ticketId);

        if (!$ticket) {
            $this->toast('error', 'Ticket not found (it may already be deleted).');

            return;
        }

        // The ticket's history is deleted with it, so the record of who deleted what goes to the log.
        Log::info('Ticket deleted from the ticket screen', [
            'ticket_id' => $ticket->id,
            'client'    => $ticket->client ? $ticket->client->name : null,
            'status'    => $ticket->status,
            'by'        => auth()->check() ? auth()->user()->name : 'Manager',
        ]);

        $ticket->delete();

        unset($this->expanded[$ticketId], $this->assign[$ticketId], $this->notes[$ticketId], $this->reassigning[$ticketId]);
        $this->toast('success', "Ticket #{$ticketId} deleted.");
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /** Assign + status + history + the messages. $problems collects what could not be delivered. */
    protected function assignNow(Ticket $ticket, Technician $technician, array &$problems): void
    {
        $previous = $ticket->technician;

        $ticket->forceFill([
            'technician_id' => $technician->id,
            'status'        => 'in_progress',
            'assigned_at'   => now(),
            'closed_at'     => null,
        ])->save();
        $ticket->setRelation('technician', $technician);

        $changed = $previous && $previous->id !== $technician->id;
        $note = "Technician assigned: {$technician->name}. ETA: {$ticket->eta_label}."
            . ($changed ? " (Previously: {$previous->name})" : '');
        $ticket->log($changed ? 'Reassigned' : 'Assigned', $note);

        app(TeamChat::class)->tellTechnician($ticket, auth()->user());

        $client = $ticket->client;

        if ($client) {
            $this->smsClient($client, $this->notifier()->assignedSms($ticket, $technician), $problems);
        }

        if ($this->send_telegram && $client) {
            $sent = $this->notifier()->telegramTechnician($technician, $this->notifier()->technicianText($ticket, $client));

            if ($sent === false) {
                $problems[] = "the Telegram message to {$technician->name} failed";
            } elseif ($sent === null) {
                $problems[] = "{$technician->name} has no Telegram ID, so call or WhatsApp them";
            }
        }
    }

    protected function smsClient(Client $client, string $message, array &$problems): void
    {
        if (!$this->send_sms) {
            return;
        }

        $sent = $this->notifier()->sms($client, $message);

        if ($sent === null) {
            $problems[] = 'the client has no phone number, so no SMS was sent';
        } elseif ($sent === false) {
            $problems[] = 'the SMS to the client failed';
        }
    }

    protected function findTicket($ticketId): ?Ticket
    {
        $ticket = Ticket::with(['client', 'technician', 'complainType'])->find($ticketId);

        if (!$ticket) {
            $this->toast('error', 'Ticket not found (it may have been deleted).');
        }

        return $ticket;
    }

    protected function notifier(): TicketNotifier
    {
        return app(TicketNotifier::class);
    }

    protected function toast(string $type, string $message): void
    {
        $this->dispatchBrowserEvent('tk-toast', ['type' => $type, 'message' => $message]);
    }

    /** Green toast when everything went through, amber one that lists what did not. */
    protected function toastResult(string $message, array $problems): void
    {
        if (!$problems) {
            $this->toast('success', $message . '.');

            return;
        }

        $this->toast('warning', $message . ', but ' . implode('; ', array_unique($problems)) . '.');
    }

    /** Everything the share popup / copy / WhatsApp / Telegram needs about a ticket. */
    protected function sharePayload(Ticket $ticket): array
    {
        $client = $ticket->client;
        $technician = $ticket->technician;

        return [
            'id'          => $ticket->id,
            'client'      => $client ? $client->name : '',
            'username'    => $client ? ($client->username ?: 'ID pending') : '',
            'contact'     => $client ? (string) $client->contact : '',
            'address'     => $client ? (string) $client->address : '',
            'type'        => $ticket->typeName(),
            'priority'    => ucfirst($ticket->priority),
            'status'      => ucfirst(str_replace('_', ' ', $ticket->status)),
            'description' => Str::limit((string) $ticket->description, 160),
            'technician'  => $technician ? $technician->name : '',
            'techPhone'   => $technician ? (string) ($technician->whatsapp_number ?: $technician->phone) : '',
        ];
    }

    // ── Queries ───────────────────────────────────────────────────────────────

    protected function ticketQuery()
    {
        $query = Ticket::query()->with(['client', 'technician', 'complainType'])->withCount('timeline');

        switch ($this->status) {
            case 'active':
                $query->active();
                break;
            case 'pending':
            case 'progress':
            case 'closed':
                $query->inGroup($this->status);
                break;
            case 'unassigned':
                $query->active()->whereNull('technician_id');
                break;
            case 'overdue':
                $query->overdue();
                break;
            // 'all': no restriction
        }

        if ($this->priorityFilter !== '') {
            $query->where('priority', $this->priorityFilter);
        }

        if ($this->technicianFilter === 'none') {
            $query->whereNull('technician_id');
        } elseif ($this->technicianFilter !== '') {
            $query->where('technician_id', (int) $this->technicianFilter);
        }

        if ($this->typeFilter === 'new') {
            $query->where('kind', Ticket::KIND_NEW_CONNECTION);
        } elseif ($this->typeFilter !== '') {
            $query->where('complain_type_id', (int) $this->typeFilter);
        }

        $term = trim($this->q);
        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';

            // tickets are displayed as "#12", so "#12" must find ticket 12 as well as plain "12"
            $number = ltrim($term, "# \t");

            $query->where(function ($w) use ($number, $like) {
                if ($number !== '' && ctype_digit($number)) {
                    $w->orWhere('tickets.id', (int) $number);
                }

                $w->orWhere('tickets.description', 'like', $like)
                    ->orWhereHas('client', function ($c) use ($like) {
                        $c->where(function ($x) use ($like) {
                            $x->where('name', 'like', $like)
                                ->orWhere('username', 'like', $like)
                                ->orWhere('contact', 'like', $like)
                                ->orWhere('secondary_contact', 'like', $like)
                                ->orWhere('address', 'like', $like);
                        });
                    });
            });
        }

        switch ($this->sort) {
            case 'oldest':
                $query->orderBy('tickets.created_at')->orderBy('tickets.id');
                break;
            case 'priority':
                // high first, and within a priority the one that has waited longest
                $query->orderByRaw("CASE tickets.priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
                    ->orderBy('tickets.created_at')
                    ->orderBy('tickets.id');
                break;
            default:
                $query->orderByDesc('tickets.created_at')->orderByDesc('tickets.id');
        }

        return $query;
    }

    /** Numbers on the status chips. */
    protected function counts(): array
    {
        $in = function (array $statuses) {
            return "'" . implode("','", $statuses) . "'";
        };
        $closed = $in(Ticket::STATUS_GROUPS['closed']);
        $progress = $in(Ticket::STATUS_GROUPS['progress']);

        $row = Ticket::query()->selectRaw(
            "COUNT(*) AS total,
             SUM(CASE WHEN status IN ({$closed}) THEN 0 ELSE 1 END) AS active,
             SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
             SUM(CASE WHEN status IN ({$progress}) THEN 1 ELSE 0 END) AS progress,
             SUM(CASE WHEN status IN ({$closed}) THEN 1 ELSE 0 END) AS closed,
             SUM(CASE WHEN status NOT IN ({$closed}) AND technician_id IS NULL THEN 1 ELSE 0 END) AS unassigned"
        )->first();

        return [
            'all'        => (int) $row->total,
            'active'     => (int) $row->active,
            'pending'    => (int) $row->pending,
            'progress'   => (int) $row->progress,
            'closed'     => (int) $row->closed,
            'unassigned' => (int) $row->unassigned,
            'overdue'    => Ticket::overdue()->count(),
        ];
    }

    public function render()
    {
        $this->normalizeFilters();

        $tickets = $this->ticketQuery()->paginate($this->perPage);
        $ticketIds = $tickets->getCollection()->pluck('id')->all();

        // Clients with 2+ tickets in the last 30 days: repeat problem, worth a closer look
        $repeat = $tickets->count()
            ? Ticket::whereIn('client_id', $tickets->getCollection()->pluck('client_id')->unique()->all())
                ->where('created_at', '>=', now()->subDays(30))
                ->groupBy('client_id')
                ->selectRaw('client_id, COUNT(*) AS c')
                ->pluck('c', 'client_id')
            : collect();

        // History is only loaded for the panels that are open
        $openPanels = array_keys(array_filter($this->expanded));
        $timelines = $openPanels
            ? TicketTimeline::whereIn('ticket_id', array_intersect($openPanels, $ticketIds))->orderByDesc('id')->get()->groupBy('ticket_id')
            : collect();

        // Supplies used on the tickets of this page (+ the items to pick from when a panel is open)
        $supplies = collect();
        $supplyItems = collect();
        if (static::inventoryReady() && $ticketIds) {
            $moves = \App\Models\InventoryMovement::with('item')->whereIn('ticket_id', $ticketIds)
                ->whereIn('type', ['used', 'returned'])->orderBy('id')->get();
            $returnedIds = $moves->where('type', 'returned')->pluck('reverses_id')->filter()->flip();
            $supplies = $moves->where('type', 'used')->map(function ($m) use ($returnedIds) {
                $m->was_returned = isset($returnedIds[$m->id]);

                return $m;
            })->groupBy('ticket_id');
            if (array_filter($this->suppliesOpen)) {
                $supplyItems = \App\Models\InventoryItem::active()->orderBy('category')->orderBy('name')->get();
            }
        }

        $technicians = Technician::withCount(['tickets as open_tickets' => function ($q) {
            $q->active();
        }])->orderBy('name')->get();

        // New-ticket form helpers
        $clientResults = collect();
        $clientOpenCounts = collect();
        $selected = null;
        $selectedOpenTickets = collect();
        $selectedTotal = 0;

        if ($this->showCreateForm) {
            if ($this->selectedClient) {
                $selected = Client::withTrashed()->find($this->selectedClient);

                if ($selected) {
                    $selectedOpenTickets = Ticket::where('client_id', $selected->id)->active()
                        ->with('complainType')->orderByDesc('id')->limit(5)->get();
                    $selectedTotal = Ticket::where('client_id', $selected->id)->count();
                }
            } elseif (mb_strlen(trim($this->clientSearch)) >= 2) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->clientSearch)) . '%';

                $clientResults = Client::query()
                    ->where(function ($q) use ($like) {
                        $q->where('name', 'like', $like)
                            ->orWhere('username', 'like', $like)
                            ->orWhere('contact', 'like', $like)
                            ->orWhere('secondary_contact', 'like', $like);
                    })
                    ->orderByRaw('closed_at IS NOT NULL')
                    ->orderBy('name')
                    ->limit(8)
                    ->get();

                $clientOpenCounts = $clientResults->isEmpty() ? collect() : Ticket::whereIn('client_id', $clientResults->pluck('id')->all())
                    ->active()->groupBy('client_id')->selectRaw('client_id, COUNT(*) AS c')->pluck('c', 'client_id');
            }
        }

        // New connection form: ISPs and that ISP's packages
        $ncIsps = [];
        $ncPackages = collect();
        if ($this->showCreateForm && $this->ticketKind === Ticket::KIND_NEW_CONNECTION) {
            $ncIsps = \App\Models\Isp::query()->orderBy('isp_name')->pluck('isp_name', 'isp_code')->all() ?: [$this->defaultIsp() => ucfirst($this->defaultIsp())];
            if (!$this->nc_isp || !isset($ncIsps[$this->nc_isp])) {
                $this->nc_isp = isset($ncIsps[$this->defaultIsp()]) ? $this->defaultIsp() : (string) array_key_first($ncIsps);
            }
            $ncPackages = \App\Models\Package::where('isp_code', $this->nc_isp)->orderBy('price')->get(['title', 'price']);
        }

        return view('livewire.ticket-manager', [
            'aiEnabled'           => app(TicketAi::class)->enabled(),
            'outages'             => app(OutageWatch::class)->current(),
            'chatMessage'         => $this->showCreateForm && $this->fromChat ? app(TeamChat::class)->messageForTicket(auth()->user(), $this->fromChat) : null,
            'repeatClients'       => app(RepeatComplaints::class)->current(),
            'repeatDays'          => app(NoticeSettings::class)->get('repeat_days'),
            'outageWindow'        => app(OutageWatch::class)->windowMinutes(),
            'ncIsps'              => $ncIsps,
            'ncPackages'          => $ncPackages,
            'tickets'             => $tickets,
            'counts'              => $this->counts(),
            'technicians'         => $technicians,
            'complainTypes'       => ComplainType::orderBy('name')->get(['id', 'name']),
            'repeat'              => $repeat,
            'timelines'           => $timelines,
            'supplies'            => $supplies,
            'supplyItems'         => $supplyItems,
            'inventoryReady'      => static::inventoryReady(),
            'shares'              => $tickets->getCollection()->mapWithKeys(function ($t) {
                return [$t->id => $this->sharePayload($t)];
            }),
            'clientResults'       => $clientResults,
            'clientOpenCounts'    => $clientOpenCounts,
            'selected'            => $selected,
            'selectedOpenTickets' => $selectedOpenTickets,
            'selectedTotal'       => $selectedTotal,
        ]);
    }
}

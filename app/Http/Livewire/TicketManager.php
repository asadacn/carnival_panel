<?php

namespace App\Http\Livewire;

use App\Models\Client;
use App\Models\ComplainType;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketTimeline;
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

    // ── Notifications: apply to every action on this screen ──
    public $send_sms = true;
    public $send_telegram = true;

    // ── Per-ticket inline state (all keyed by ticket id) ──
    public $assign = [];        // technician picked in the assign box
    public $reassigning = [];   // "Change technician" box is open
    public $notes = [];         // text typed in the note box
    public $expanded = [];      // history panel is open
    public $highlight = null;   // ticket that was just changed: flash it once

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
        $this->typeFilter = ctype_digit((string) $this->typeFilter) ? (string) $this->typeFilter : '';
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
        $this->reset(['clientSearch', 'selectedClient', 'complain_type_id', 'description', 'new_technician_id']);
        $this->priority = 'medium';
        $this->resetValidation();
    }

    public function submitTicket()
    {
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

        $share = $this->sharePayload($ticket);

        $this->resetForm();
        $this->showCreateForm = false;
        $this->resetFilters();   // so the new ticket is visible
        $this->highlight = $ticket->id;

        $this->toastResult(
            "Ticket #{$ticket->id} created" . ($technician ? " and assigned to {$technician->name}" : ''),
            $problems
        );
        $this->dispatchBrowserEvent('ticket-created', $share);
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

    public function closeTicket($ticketId, $note = '')
    {
        $ticket = $this->findTicket($ticketId);
        if (!$ticket) {
            return;
        }
        if ($ticket->is_closed) {
            $this->toast('info', "Ticket #{$ticket->id} is already closed.");

            return;
        }

        $previous = $ticket->status;
        $ticket->forceFill(['status' => 'closed', 'closed_at' => now()])->save();

        $note = trim((string) $note);
        $ticket->log('Closed', $note !== '' ? Str::limit($note, 500) : "Status changed from {$previous} to closed.");

        $problems = [];
        if ($ticket->client) {
            $this->smsClient($ticket->client, $this->notifier()->closedSms($ticket), $problems);
        }

        $this->highlight = $ticket->id;
        $this->toastResult("Ticket #{$ticket->id} closed", $problems);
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
            'username'    => $client ? $client->username : '',
            'contact'     => $client ? (string) $client->contact : '',
            'address'     => $client ? (string) $client->address : '',
            'type'        => $ticket->complainType ? $ticket->complainType->name : 'N/A',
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

        if ($this->typeFilter !== '') {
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
                                ->orWhere('secondary_contact', 'like', $like);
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

        return view('livewire.ticket-manager', [
            'tickets'             => $tickets,
            'counts'              => $this->counts(),
            'technicians'         => $technicians,
            'complainTypes'       => ComplainType::orderBy('name')->get(['id', 'name']),
            'repeat'              => $repeat,
            'timelines'           => $timelines,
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

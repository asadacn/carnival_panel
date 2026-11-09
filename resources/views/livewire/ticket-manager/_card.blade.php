{{-- One ticket. Needs: $ticket, $repeat, $timelines, $activeTechnicians, $shares, plus the component's public state --}}
@php
    $client = $ticket->client;
    $closed = $ticket->is_closed;
    $group = $closed ? 'closed' : ($ticket->status === 'pending' ? 'pending' : 'progress');
    $overdue = $ticket->overdue_minutes;
    $left = $ticket->minutes_left;
    $repeatCount = (int) ($repeat[$ticket->client_id] ?? 0);
    $waitMins = (int) $ticket->created_at->diffInMinutes(now());
    $waitClass = $group === 'pending' ? ($waitMins >= 120 ? 'text-danger fw-semibold' : ($waitMins >= 30 ? 'text-warning fw-semibold' : '')) : '';
    $priorityBadge = ['high' => 'bg-danger', 'medium' => 'bg-warning text-dark', 'low' => 'bg-secondary'][$ticket->priority] ?? 'bg-secondary';
    $statusLabel = ['pending' => 'Pending', 'open' => 'Open', 'assigned' => 'Assigned', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'][$ticket->status] ?? ucfirst($ticket->status);
    $technician = $ticket->technician;
    $showAssign = !$closed && (!$technician || !empty($reassigning[$ticket->id]));
    $historyOpen = !empty($expanded[$ticket->id]);
@endphp
<div class="tk-card s-{{ $group }} {{ $overdue ? 'overdue' : '' }} {{ (int) $highlight === $ticket->id ? 'tk-flash' : '' }}"
     wire:key="ticket-{{ $ticket->id }}" id="ticket-{{ $ticket->id }}"
     data-share="{{ json_encode($shares[$ticket->id] ?? [], JSON_UNESCAPED_UNICODE) }}">

    <div class="tk-head">
        <span class="tk-id">#{{ $ticket->id }}</span>
        <div class="tk-client">
            @if($client)
                <a href="{{ route('clients.show', $client->id) }}" class="tk-client-name" title="Open client profile">{{ $client->name }}</a>
                <span class="tk-muted">{{ $client->username }}</span>
                @if($client->deleted_at)<span class="badge bg-secondary">deleted client</span>@endif
            @else
                <span class="tk-muted">client removed</span>
            @endif
        </div>
        <div class="tk-badges">
            @if($repeatCount >= 2)
                <span class="badge bg-light text-danger border border-danger-subtle" title="This client opened {{ $repeatCount }} tickets in the last 30 days">
                    <i class="fas fa-redo me-1"></i>{{ $repeatCount }} in 30 days
                </span>
            @endif
            <span class="badge {{ $priorityBadge }}">{{ ucfirst($ticket->priority) }}</span>
            <span class="badge tk-st-{{ $group }}">{{ $statusLabel }}</span>
        </div>
    </div>

    <div class="tk-meta">
        @if($client && $client->contact)
            <a href="tel:{{ $client->contact }}" title="Call the client"><i class="fas fa-phone-alt"></i>{{ $client->contact }}</a>
        @endif
        @if($client && $client->address)
            <span title="{{ $client->address }}"><i class="fas fa-map-marker-alt"></i>{{ \Illuminate\Support\Str::limit($client->address, 42) }}</span>
        @endif
        <span class="tk-type"><i class="fas fa-tag me-1"></i>{{ optional($ticket->complainType)->name ?? 'N/A' }}</span>
        <span class="{{ $waitClass }}" title="{{ $ticket->created_at->format('d M Y, h:i A') }}"><i class="far fa-clock"></i>{{ $ticket->created_at->diffForHumans() }}</span>
    </div>

    @if(trim((string) $ticket->description) !== '')
        <div class="tk-desc" title="{{ $ticket->description }}">{{ $ticket->description }}</div>
    @endif

    <div class="tk-foot">
        <div class="tk-foot-left">
            @if($closed)
                <span class="tk-ok"><i class="fas fa-check-circle me-1"></i>Closed {{ optional($ticket->closed_at ?? $ticket->updated_at)->diffForHumans() }}@if($ticket->resolution_minutes !== null) · took {{ \App\Models\Ticket::humanMinutes($ticket->resolution_minutes) }}@endif</span>
                @if($technician)<span class="tk-muted">by {{ $technician->name }}</span>@endif
            @elseif($technician)
                <span class="tk-tech">
                    <i class="fas fa-user-cog text-primary me-1"></i><b>{{ $technician->name }}</b>
                    <a href="tel:{{ $technician->phone }}" title="Call the technician">{{ $technician->phone }}</a>
                </span>
                @if($overdue)
                    <span class="badge bg-danger" title="Promised within {{ $ticket->eta_label }}"><i class="fas fa-exclamation-triangle me-1"></i>Overdue {{ \App\Models\Ticket::humanMinutes($overdue) }}</span>
                @elseif($left !== null)
                    <span class="badge bg-light text-dark border" title="Promised within {{ $ticket->eta_label }}"><i class="far fa-clock me-1"></i>{{ \App\Models\Ticket::humanMinutes($left) }} left</span>
                @endif
                @unless($showAssign)
                    <button type="button" class="tk-link" wire:click="startReassign({{ $ticket->id }})">Change</button>
                @endunless
            @else
                <span class="tk-muted"><i class="fas fa-user-slash me-1"></i>Not assigned yet</span>
            @endif

            @if($showAssign)
                <div class="tk-assign">
                    <select wire:model="assign.{{ $ticket->id }}" class="form-select form-select-sm" aria-label="Technician for ticket {{ $ticket->id }}">
                        <option value="">Assign to…</option>
                        @foreach($activeTechnicians as $tech)
                            <option value="{{ $tech->id }}">{{ $tech->name }} — {{ $tech->open_tickets }} open</option>
                        @endforeach
                    </select>
                    <button type="button" class="btn btn-sm btn-primary" wire:click="assignTechnician({{ $ticket->id }})"
                            wire:loading.attr="disabled" wire:target="assignTechnician({{ $ticket->id }})">
                        <i class="fas fa-user-check me-1"></i>Assign
                    </button>
                    @if($technician)
                        <button type="button" class="tk-link" wire:click="cancelReassign({{ $ticket->id }})">Cancel</button>
                    @endif
                </div>
            @endif
        </div>

        <div class="tk-foot-right">
            @if($closed)
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="tkReopen({{ $ticket->id }})">
                    <i class="fas fa-undo me-1"></i>Reopen
                </button>
            @else
                <button type="button" class="btn btn-sm btn-success" onclick="tkClose({{ $ticket->id }})">
                    <i class="fas fa-check me-1"></i>Close
                </button>
            @endif

            <button type="button" class="btn btn-sm {{ $historyOpen ? 'btn-secondary' : 'btn-outline-secondary' }}" wire:click="toggleTimeline({{ $ticket->id }})"
                    title="History and notes">
                <i class="fas fa-history me-1"></i>History
                @if($ticket->timeline_count)<span class="badge bg-light text-dark border">{{ $ticket->timeline_count }}</span>@endif
            </button>

            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown" aria-expanded="false" title="More">
                    <i class="fas fa-ellipsis-v"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                    <li><button type="button" class="dropdown-item" onclick="tkShare({{ $ticket->id }})"><i class="fas fa-share-alt me-2 text-primary"></i>Share / copy details</button></li>
                    @if($technician && !$closed)
                        <li><button type="button" class="dropdown-item" onclick="tkWhatsAppTech({{ $ticket->id }})"><i class="fab fa-whatsapp me-2 text-success"></i>WhatsApp the technician</button></li>
                    @endif
                    @if($client)
                        <li><a class="dropdown-item" href="{{ route('clients.show', $client->id) }}"><i class="fas fa-user me-2 text-secondary"></i>Client profile</a></li>
                    @endif
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item text-danger" onclick="tkDelete({{ $ticket->id }})"><i class="fas fa-trash me-2"></i>Delete ticket</button></li>
                </ul>
            </div>
        </div>
    </div>

    @if($historyOpen)
        <div class="tk-history" wire:key="history-{{ $ticket->id }}">
            <div class="tk-note-form">
                <input type="text" class="form-control form-control-sm" maxlength="1000"
                       placeholder="Write a note… press Enter to save"
                       wire:model.defer="notes.{{ $ticket->id }}"
                       wire:keydown.enter="addNote({{ $ticket->id }})">
                <button type="button" class="btn btn-sm btn-success rounded-pill px-3" wire:click="addNote({{ $ticket->id }})"
                        wire:loading.attr="disabled" wire:target="addNote({{ $ticket->id }})">Add note</button>
            </div>

            @forelse($timelines[$ticket->id] ?? [] as $item)
                <div class="tk-line" wire:key="line-{{ $item->id }}">
                    <span class="tk-dot" title="{{ $item->performed_by ?? 'System' }}">{{ mb_strtoupper(mb_substr($item->performed_by ?? 'S', 0, 1)) }}</span>
                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between gap-2">
                            <span class="tk-what">{{ $item->action }}</span>
                            <span class="tk-muted text-nowrap" title="{{ $item->created_at->format('d M Y, h:i A') }}">{{ $item->created_at->diffForHumans() }}</span>
                        </div>
                        @if($item->note)<div class="tk-note">{{ $item->note }}</div>@endif
                        <div class="tk-muted">by {{ $item->performed_by ?? 'System' }}</div>
                    </div>
                </div>
            @empty
                <div class="tk-muted text-center py-2">No history yet.</div>
            @endforelse
        </div>
    @endif
</div>

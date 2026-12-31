<div class="tk-wrap">
    @include('livewire.ticket-manager._styles')

    @php
        $activeTechnicians = $technicians->where('status', 'active')->values();

        $chips = [
            'active'     => ['Active', $counts['active'], ''],
            'pending'    => ['Pending', $counts['pending'], ''],
            'progress'   => ['In progress', $counts['progress'], ''],
            'unassigned' => ['Unassigned', $counts['unassigned'], $counts['unassigned'] > 0 ? 'warn' : ''],
            'overdue'    => ['Overdue', $counts['overdue'], $counts['overdue'] > 0 ? 'danger' : ''],
            'closed'     => ['Closed', $counts['closed'], ''],
            'all'        => ['All', $counts['all'], ''],
        ];

        $hasFilters = $q !== '' || $status !== 'active' || $priorityFilter !== '' || $technicianFilter !== '' || $typeFilter !== '' || $sort !== 'newest';
    @endphp

    {{-- Title and the things you do most --}}
    <div class="tk-topbar cv-band">
        <div class="tk-title">
            <span class="tk-title-icon"><i class="fas fa-ticket-alt"></i></span>
            <div>
                <h4>Ticket Management</h4>
                <div class="tk-muted">Find, assign and close support tickets</div>
            </div>
        </div>

        <div class="tk-actions">
            <div class="tk-notify" title="Applies to every ticket action on this page: create, assign, close">
                <span><i class="fas fa-bell me-1"></i>Notify</span>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="tkSms" wire:model="send_sms">
                    <label for="tkSms">SMS</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="tkTg" wire:model="send_telegram">
                    <label for="tkTg">Telegram</label>
                </div>
            </div>
            <a href="{{ route('technicians') }}" class="btn btn-outline-secondary btn-sm rounded-pill"><i class="fas fa-user-cog me-1"></i>Technicians</a>
            <a href="{{ route('tickets.analytics') }}" class="btn btn-outline-primary btn-sm rounded-pill"><i class="fas fa-chart-pie me-1"></i>Analytics</a>
            <button type="button" wire:click="toggleCreateForm" class="btn btn-primary rounded-pill px-3 shadow-sm">
                <i class="fas fa-plus me-1"></i>New ticket
            </button>
        </div>
    </div>

    {{-- Same client again and again (App\Services\RepeatComplaints) --}}
    @if ($repeatClients->isNotEmpty())
        <details class="tk-again" wire:ignore.self>
            <summary><i class="fas fa-redo-alt"></i> <b>{{ $repeatClients->count() }} {{ $repeatClients->count() === 1 ? 'client keeps' : 'clients keep' }} complaining</b> <span>in the last {{ $repeatDays }} days: check the whole line, not only the last problem</span></summary>
            <ul>
                @foreach ($repeatClients as $r)
                    <li wire:key="again-{{ $r['client']->id }}">
                        <span class="tk-again-n">{{ $r['count'] }}×</span>
                        <div><a href="{{ route('clients.show', $r['client']->id) }}">{{ $r['client']->name }}</a> <small>{{ $r['client']->username }} · {{ $r['client']->address }}</small>
                            <small>{{ $r['tickets']->map(fn ($t) => $t->typeName() . ' (' . $t->created_at->format('d M') . ')')->implode(', ') }}</small></div>
                        <button type="button" wire:click="focusTicket({{ $r['tickets']->first()->id }})">#{{ $r['tickets']->first()->id }}</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    {{-- Likely line outage: several "no internet" tickets from one area (App\Services\OutageWatch) --}}
    @foreach($outages as $outage)
        <div class="tk-outage" role="alert" wire:key="outage-{{ md5($outage['key']) }}">
            <span class="tk-outage-ic"><i class="fas fa-broadcast-tower"></i></span>
            <div class="tk-outage-txt">
                <b>Possible line outage: {{ $outage['label'] }}</b>
                <span>{{ $outage['clients'] }} clients without internet in the last {{ $outageWindow }} minutes (first at {{ $outage['since']->format('h:i A') }}). {{ isset($outage['box']) ? 'They all hang on this box, so look there first.' : 'Check the line, OLT or splitter before visiting each client.' }}
                    @if(isset($outage['box']) && Gate::allows('clients.view'))<a href="{{ route('clients.map', ['box' => $outage['box']['id']]) }}">Show it on the map</a>@endif</span>
            </div>
            <div class="tk-outage-ids">
                @foreach($outage['tickets'] as $id)
                    <button type="button" wire:click="focusTicket({{ $id }})" title="Show ticket #{{ $id }}">#{{ $id }}</button>
                @endforeach
            </div>
        </div>
    @endforeach

    @if($showCreateForm)
        @include('livewire.ticket-manager._create-form')
    @endif

    {{-- Status chips: they show the numbers and filter the list --}}
    <div class="tk-chips">
        @foreach($chips as $key => [$label, $count, $tone])
            <button type="button" class="tk-chip {{ $tone }} {{ $status === $key ? 'active' : '' }}" wire:click="setStatus('{{ $key }}')" wire:key="chip-{{ $key }}">
                {{ $label }} <b>{{ $count }}</b>
            </button>
        @endforeach
    </div>

    {{-- Filters --}}
    <div class="tk-filters">
        <div class="tk-search">
            <i class="fas fa-search"></i>
            <input type="search" class="form-control" wire:model.debounce.400ms="q" aria-label="Search tickets"
                   placeholder="Search client name, phone, customer ID, ticket # or text…">
            @if($q !== '')
                <button type="button" class="tk-clear" wire:click="$set('q', '')" title="Clear the search"><i class="fas fa-times"></i></button>
            @endif
        </div>

        <select wire:model="priorityFilter" class="form-select form-select-sm" aria-label="Priority">
            <option value="">Any priority</option>
            <option value="high">High</option>
            <option value="medium">Medium</option>
            <option value="low">Low</option>
        </select>

        <select wire:model="technicianFilter" class="form-select form-select-sm" aria-label="Technician">
            <option value="">Any technician</option>
            <option value="none">Unassigned</option>
            @foreach($technicians as $tech)
                <option value="{{ $tech->id }}">{{ $tech->name }}{{ $tech->status !== 'active' ? ' (inactive)' : '' }} — {{ $tech->open_tickets }} open</option>
            @endforeach
        </select>

        <select wire:model="typeFilter" class="form-select form-select-sm" aria-label="Complain type">
            <option value="">Any type</option>
            <option value="new">New connection</option>
            @foreach($complainTypes as $type)
                <option value="{{ $type->id }}">{{ $type->name }}</option>
            @endforeach
        </select>

        <select wire:model="sort" class="form-select form-select-sm" aria-label="Sort">
            <option value="newest">Newest first</option>
            <option value="priority">Most urgent first</option>
            <option value="oldest">Oldest first</option>
        </select>

        <select wire:model="perPage" class="form-select form-select-sm" aria-label="Tickets per page">
            @foreach(\App\Http\Livewire\TicketManager::PER_PAGE as $n)
                <option value="{{ $n }}">{{ $n }} per page</option>
            @endforeach
        </select>

        @if($hasFilters)
            <button type="button" wire:click="resetFilters" class="btn btn-sm btn-link text-decoration-none">
                <i class="fas fa-times-circle me-1"></i>Clear filters
            </button>
        @endif

        <div class="form-check form-switch ms-auto mb-0" title="Reload the list every 30 seconds">
            <input class="form-check-input" type="checkbox" id="tkAuto" wire:model="autoRefresh">
            <label class="form-check-label small text-muted" for="tkAuto"><i class="fas fa-sync-alt me-1"></i>Auto-refresh</label>
        </div>
    </div>

    {{-- The list --}}
    <div @if($autoRefresh) wire:poll.30s @endif>
        @if($tickets->total() > 0)
            <div class="tk-count">
                Showing {{ $tickets->firstItem() }}–{{ $tickets->lastItem() }} of {{ $tickets->total() }} ticket{{ $tickets->total() > 1 ? 's' : '' }}
            </div>
        @endif

        @forelse($tickets as $ticket)
            @include('livewire.ticket-manager._card', ['ticket' => $ticket])
        @empty
            <div class="tk-empty">
                <i class="fas fa-inbox d-block"></i>
                @if($hasFilters)
                    <div class="fw-bold mb-1">No ticket matches these filters</div>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" wire:click="resetFilters">Clear filters</button>
                @else
                    <div class="fw-bold mb-1">No active tickets. Nice work! 🎉</div>
                    <button type="button" class="btn btn-sm btn-primary rounded-pill" wire:click="toggleCreateForm">Create a ticket</button>
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-3 d-flex justify-content-center">
        {{ $tickets->links() }}
    </div>

    @include('livewire.ticket-manager._scripts')
</div>

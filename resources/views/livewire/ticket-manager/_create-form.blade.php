{{-- New ticket form. Needs: $complainTypes, $activeTechnicians, $clientResults, $clientOpenCounts,
     $selected, $selectedOpenTickets, $selectedTotal --}}
<div class="tk-create" id="tkCreate" wire:key="tk-create-form">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h5><i class="fas fa-plus-circle text-primary me-2"></i>New ticket</h5>
            <div class="tk-muted">Find the client, say what the problem is, and (optionally) assign a technician right away.</div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" wire:click="resetForm" class="btn btn-sm btn-outline-secondary rounded-pill" title="Clear the form">
                <i class="fas fa-eraser me-1"></i>Clear
            </button>
            <button type="button" wire:click="toggleCreateForm" class="btn btn-sm btn-outline-danger rounded-pill" title="Close the form">
                <i class="fas fa-times me-1"></i>Close
            </button>
        </div>
    </div>

    @if ($chatMessage)
        <div class="tk-from-chat">
            <i class="fas fa-comment-dots"></i>
            <div><b>From team chat, {{ optional($chatMessage->user)->name ?: 'Removed user' }}</b>
                <span>{{ app(\App\Services\TeamChat::class)->preview($chatMessage) }}</span></div>
            <a href="{{ route('chat.index', ['c' => $chatMessage->conversation_id]) }}">Back to chat</a>
        </div>
    @endif

    {{-- what kind of ticket --}}
    <div class="tk-kind" role="radiogroup" aria-label="Ticket kind">
        <button type="button" class="{{ $ticketKind === 'support' ? 'on' : '' }}" wire:click="$set('ticketKind', 'support')"><i class="fas fa-headset me-1"></i>Complaint / support</button>
        <button type="button" class="{{ $ticketKind === 'new_connection' ? 'on' : '' }}" wire:click="$set('ticketKind', 'new_connection')"><i class="fas fa-plug me-1"></i>New connection</button>
    </div>

    @if($ticketKind === 'new_connection')
        @include('livewire.ticket-manager._new-connection')
    @else
    {{-- 1. client --}}
    <div class="row g-3 mb-3">
        <div class="col-lg-7 position-relative">
            <label class="form-label" for="tkClientSearch">ক্লায়েন্ট খুঁজুন (Client) <span class="text-danger">*</span></label>

            @if($selected)
                <div class="tk-picked">
                    <span class="tk-avatar" style="background:#16a34a;">{{ mb_strtoupper(mb_substr($selected->name, 0, 1)) }}</span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-bold">{{ $selected->name }} <span class="tk-muted fw-normal">({{ $selected->username }})</span></div>
                        <div class="tk-muted">
                            @if($selected->contact)<i class="fas fa-phone-alt me-1"></i>{{ $selected->contact }}@endif
                            @if($selected->address) &nbsp;·&nbsp; <i class="fas fa-map-marker-alt me-1"></i>{{ \Illuminate\Support\Str::limit($selected->address, 50) }}@endif
                            @if($selected->package) &nbsp;·&nbsp; {{ $selected->package }}@endif
                        </div>
                        @if($selected->closed_at)<span class="badge bg-warning text-dark mt-1">closed connection</span>@endif
                        @if($selected->deleted_at)<span class="badge bg-secondary mt-1">deleted client</span>@endif
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="clearClient">Change</button>
                </div>

                @if($selectedOpenTickets->isNotEmpty())
                    <div class="tk-dup">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        <b>This client already has {{ $selectedOpenTickets->count() }} open ticket{{ $selectedOpenTickets->count() > 1 ? 's' : '' }}:</b>
                        @foreach($selectedOpenTickets as $open)
                            <div class="mt-1">
                                <button type="button" wire:click="focusTicket({{ $open->id }})">#{{ $open->id }}</button>
                                — {{ optional($open->complainType)->name ?? 'N/A' }},
                                {{ ucfirst(str_replace('_', ' ', $open->status)) }},
                                {{ $open->created_at->diffForHumans() }}
                            </div>
                        @endforeach
                        <div class="mt-1 tk-muted">Open the existing ticket instead of making a duplicate, or continue if this is a different problem.</div>
                    </div>
                @elseif($selectedTotal > 0)
                    <div class="tk-muted mt-1">{{ $selectedTotal }} earlier ticket{{ $selectedTotal > 1 ? 's' : '' }}, none open.</div>
                @endif
            @else
                <div class="position-relative">
                    <input id="tkClientSearch" type="text" class="form-control rounded-pill" autocomplete="off"
                           wire:model.debounce.350ms="clientSearch"
                           placeholder="Type name, phone number or customer ID…">

                    @if($clientResults->isNotEmpty())
                        <div class="tk-results">
                            @foreach($clientResults as $found)
                                <button type="button" class="tk-result" wire:click="selectClient({{ $found->id }})" wire:key="found-{{ $found->id }}">
                                    <span class="tk-avatar">{{ mb_strtoupper(mb_substr($found->name, 0, 1)) }}</span>
                                    <span class="flex-grow-1">
                                        <span class="d-block fw-bold text-dark">{{ $found->name }}
                                            @if($found->closed_at)<span class="badge bg-warning text-dark ms-1">closed</span>@endif
                                        </span>
                                        <span class="d-block tk-muted">{{ $found->contact }} · ID {{ $found->username }}@if($found->address) · {{ \Illuminate\Support\Str::limit($found->address, 32) }}@endif</span>
                                    </span>
                                    @if(($clientOpenCounts[$found->id] ?? 0) > 0)
                                        <span class="badge bg-danger">{{ $clientOpenCounts[$found->id] }} open</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @elseif(mb_strlen(trim($clientSearch)) >= 2)
                        <div class="tk-results"><div class="p-3 tk-muted">No client found for “{{ $clientSearch }}”.</div></div>
                    @endif
                </div>
                @error('selectedClient') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            @endif
        </div>

        {{-- 2. problem --}}
        <div class="col-lg-5">
            <label class="form-label" for="tkType">অভিযোগের ধরন (Complain type) <span class="text-danger">*</span></label>
            {{-- Search box + list. Livewire leaves it alone; _scripts.blade.php keeps it in step with $complain_type_id --}}
            <div class="tk-combo" id="tkTypeBox" wire:ignore data-id="{{ $complain_type_id }}">
                <input id="tkType" type="text" class="form-control rounded-pill" autocomplete="off" spellcheck="false"
                       role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="tkTypeList"
                       placeholder="লিখে খুঁজুন বা নির্বাচন করুন…"
                       value="{{ optional($complainTypes->firstWhere('id', (int) $complain_type_id))->name }}">
                <i class="fas fa-chevron-down" aria-hidden="true"></i>
                <div class="tk-results tk-opts" id="tkTypeList" role="listbox" aria-label="Complain type" hidden>
                    @foreach($complainTypes as $type)
                        <div class="tk-opt" role="option" id="tkTypeOpt{{ $type->id }}" data-id="{{ $type->id }}" data-name="{{ $type->name }}">{{ $type->name }}</div>
                    @endforeach
                    <div class="p-3 tk-muted" data-none hidden></div>
                </div>
            </div>
            @error('complain_type_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <label class="form-label">Priority</label>
            <div class="tk-prio">
                @foreach(['low' => 'Low', 'medium' => 'Medium', 'high' => '🔥 High'] as $key => $label)
                    <button type="button" class="{{ $key }} {{ $priority === $key ? 'on' : '' }}" wire:click="$set('priority', '{{ $key }}')">{{ $label }}</button>
                @endforeach
            </div>
            @error('priority') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>

        <div class="col-lg-8">
            <label class="form-label" for="tkTech">Assign technician now <span class="tk-muted fw-normal">(optional — saves a step)</span></label>
            <select id="tkTech" wire:model="new_technician_id" class="form-select rounded-pill">
                <option value="">Leave unassigned for now</option>
                @foreach($activeTechnicians as $tech)
                    <option value="{{ $tech->id }}">{{ $tech->name }} — {{ $tech->open_tickets }} open</option>
                @endforeach
            </select>
            @error('new_technician_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
    </div>

    <div class="mb-3">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
            <label class="form-label mb-2" for="tkDescription">বিস্তারিত (Details) <span class="tk-muted fw-normal">(optional)</span></label>
            @if ($aiEnabled && $ticketKind !== 'new_connection')
                <button type="button" class="tk-ai-btn mb-2" wire:click="aiSuggest" wire:loading.attr="disabled" wire:target="aiSuggest"
                        title="AI reads the details and picks the complaint type and priority">
                    <span wire:loading.remove wire:target="aiSuggest"><i class="fas fa-magic"></i> AI: pick type &amp; priority</span>
                    <span wire:loading wire:target="aiSuggest"><i class="fas fa-spinner fa-spin"></i> AI is reading…</span>
                </button>
            @endif
        </div>
        <textarea id="tkDescription" wire:model.defer="description" rows="3" class="form-control" style="border-radius: 14px;"
                  placeholder="What did the client say? Since when? Any light / error on the router?"></textarea>
        @error('description') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        @if ($aiSuggestion && $ticketKind !== 'new_connection')
            <div class="tk-ai-pick" role="status">
                <i class="fas fa-magic"></i>
                <span>
                    AI picked <b>{{ $aiSuggestion['type'] ?? 'no matching type' }}</b>,
                    <b class="tk-ai-prio is-{{ $aiSuggestion['priority'] }}">{{ ucfirst($aiSuggestion['priority']) }}</b> priority.
                    @if ($aiSuggestion['reason'])<span class="tk-muted">{{ $aiSuggestion['reason'] }}</span>@endif
                </span>
                <small class="tk-muted ms-auto">Check it, you can change both above.</small>
            </div>
        @endif
    </div>

    <div class="d-flex flex-wrap align-items-center gap-3">
        <button type="button" wire:click="submitTicket" wire:loading.attr="disabled" wire:target="submitTicket" class="btn btn-primary btn-lg rounded-pill px-4 shadow-sm">
            <span wire:loading.remove wire:target="submitTicket"><i class="fas fa-paper-plane me-2"></i>{{ $ticketKind === 'new_connection' ? ($new_technician_id ? 'Book & assign install' : 'Book new connection') : ($new_technician_id ? 'Create & assign' : 'Create ticket') }}</span>
            <span wire:loading wire:target="submitTicket"><i class="fas fa-spinner fa-spin me-2"></i>Creating…</span>
        </button>
        <div class="tk-muted">
            Will send:
            <b>{{ $send_sms ? 'client SMS' : 'no SMS' }}</b> ·
            <b>{{ $send_telegram ? 'Telegram' : 'no Telegram' }}</b>
            <span class="d-block">(switch these on or off at the top of the page)</span>
        </div>
    </div>
</div>

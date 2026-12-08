{{-- Right column of the client page: devices on the router, "Reset connection", line details. --}}
@php
    $c = $hotspotClient;
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $devs = $c->devices;
    $canReset = $devs->isNotEmpty() || $c->ip_address;
    $resetPending = $resetState && !$resetState['sent_at'] && $resetState['requested_at']->greaterThan(now()->subDay());
@endphp

<div class="hc-card mb-4" id="devices">
    <div class="hc-card-head">
        <h5><i class="fas fa-tv"></i> Devices</h5>
        <a href="{{ route('mikrotik.index') }}" class="small">Auto block <i class="fas fa-arrow-right"></i></a>
    </div>

    @forelse($devs as $d)
        @php $l = $leases[$d->mac] ?? null; $t = $usageTotals[$d->mac] ?? []; $online = $l && ($l['status'] ?? '') === 'bound'; @endphp
        <div class="hc-dev">
            <span class="hc-dot {{ $online ? 'on' : '' }}" title="{{ $online ? 'Connected at the last router sync' : 'Not connected at the last router sync' }}"></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold text-truncate">{{ $d->label ?: ($l['host'] ?? '') ?: 'Device' }}</div>
                <div class="hc-mono">{{ $d->mac }}@if($l && $l['ip']) · {{ $l['ip'] }}@endif</div>
            </div>
            <div class="text-end small text-nowrap">
                <div><b>{{ $human(($t['today'][0] ?? 0) + ($t['today'][1] ?? 0)) }}</b> <span class="text-muted">today</span></div>
                <div class="text-muted">{{ $human(($t['month'][0] ?? 0) + ($t['month'][1] ?? 0)) }} month</div>
            </div>
        </div>
    @empty
        @if(!$c->ip_address)
            <div class="hc-empty">
                No device is linked yet, so the router cannot block, slow or count this client.
                <a href="{{ route('mikrotik.index') }}">Link it on the Auto block page</a> or type its MAC on the <a href="{{ route('hotspotClients.edit', $c->id) }}">Edit page</a>.
            </div>
        @endif
    @endforelse
    @if($c->ip_address)
        <div class="hc-dev">
            <span class="hc-dot"></span>
            <div class="flex-grow-1"><div class="fw-bold">Fixed IP</div><div class="hc-mono">{{ $c->ip_address }}</div></div>
        </div>
    @endif

    {{-- Reset connection: slow or stuck TV / camera --}}
    @if($canReset)
        <div class="hc-reset">
            <div class="d-flex align-items-start gap-3">
                <div class="hc-reset-icon"><i class="fas fa-sync-alt"></i></div>
                <div class="flex-grow-1">
                    <div class="fw-bold">Slow or stuck?</div>
                    <div class="small text-muted">Reset closes every open connection of this client's devices. The TV or camera reconnects by itself in a few seconds, fresh.</div>
                </div>
            </div>

            @if(!$resetReady)
                <div class="hc-note hc-note-warn">The router runs an old script. Paste the install command from the <a href="{{ route('mikrotik.index') }}">Auto block page</a> into the router once to turn this on.</div>
            @elseif($resetPending)
                <div class="hc-note"><i class="fas fa-clock me-1"></i> Asked {{ $resetState['requested_at']->diffForHumans() }}@if($resetState['by']) by {{ $resetState['by'] }}@endif. Waiting for the router's next sync (every {{ $syncMinutes }} min).</div>
            @else
                @if($resetState && $resetState['sent_at'])
                    <div class="hc-note hc-note-ok"><i class="fas fa-check me-1"></i> Last reset done {{ $resetState['sent_at']->diffForHumans() }}@if($resetState['by']) (asked by {{ $resetState['by'] }})@endif.</div>
                @endif
                <form method="POST" action="{{ route('hotspotClients.resetConnection', $c->id) }}" class="mt-2"
                      onsubmit="return confirm('Reset the connection of {{ addslashes($c->name) }}?\n\nAt the next router sync (within {{ $syncMinutes }} min) every open connection of its devices is closed. A TV or camera loses the picture for a few seconds, then reconnects.');">
                    @csrf
                    <button type="submit" class="hc-btn hc-btn-dark w-100 justify-content-center"><i class="fas fa-sync-alt"></i> Reset connection</button>
                </form>
            @endif
        </div>
    @endif
</div>

<div class="hc-card mb-4">
    <div class="hc-card-head"><h5><i class="fas fa-network-wired"></i> Line</h5></div>
    <div class="hc-row"><span>ONU MAC</span><b class="hc-mono">{{ $c->onu_mac ?: '—' }}</b></div>
    <div class="hc-row"><span>ONU owner</span><b>{{ $c->onu_owner ?: '—' }}</b></div>
    <div class="hc-row"><span>Cable</span><b>{{ $c->cable ? $c->cable . ' m' : '—' }}@if($c->cable_owner) <span class="text-muted fw-normal">· {{ $c->cable_owner }}</span>@endif</b></div>
    <div class="hc-row"><span>Internet mode</span><b>{{ \App\Models\HotspotClient::ACCESS_OPTIONS[$c->internet_access ?: 'auto'] ?? '—' }}</b></div>
    <div class="hc-row"><span>Last changed</span><b>{{ $c->updated_at->diffForHumans() }}</b></div>
</div>

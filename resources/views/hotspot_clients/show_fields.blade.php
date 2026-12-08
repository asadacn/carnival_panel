{{-- Hotspot client: header with actions, then four key numbers. --}}
@php
    $c = $hotspotClient;
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $expired = $c->status === 'active' && $c->isExpired();
    $state = $c->status !== 'active' ? ['Inactive', 'muted', 'fa-minus-circle'] : ($expired ? ['Expired', 'bad', 'fa-exclamation-circle'] : ['Active', 'ok', 'fa-check-circle']);
    $hasDevice = count($c->deviceMacs()) || $c->ip_address;
    $access = $c->internet_access ?: 'auto';

    $daysLeft = $c->expires_at ? (int) now()->startOfDay()->diffInDays($c->expires_at->copy()->startOfDay(), false) : null;
    $total = (int) ($c->package_days ?: 30);
    $pct = $daysLeft === null ? 0 : max(0, min(100, round($daysLeft * 100 / max(1, $total))));

    $monthTotal = 0;
    foreach ($usageTotals as $t) { $monthTotal += ($t['month'][0] ?? 0) + ($t['month'][1] ?? 0); }
    $capBytes = $c->data_cap_gb ? $c->data_cap_gb * 1073741824 : 0;
    $capPct = $capBytes ? min(100, round($monthUsed * 100 / $capBytes)) : 0;

    $showRenew = !$c->activated_at || $c->isExpired() || ($c->expires_at && $c->expires_at->copy()->subDay()->isPast());
    $canPayLater = (!$c->expires_at || $c->expires_at->lte(now()->addDay())) && $access === 'auto' && !$c->onExtension();
@endphp

<div class="hc-hero">
    <a href="{{ route('hotspotClients.index') }}" class="hc-back"><i class="fas fa-arrow-left me-1"></i> Hotspot clients</a>
    <div class="hc-hero-main">
        <div class="hc-id">
            <div class="hc-avatar">{{ mb_strtoupper(mb_substr($c->name, 0, 2)) }}</div>
            <div class="min-w-0">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <h1 class="hc-name">{{ $c->name }}</h1>
                    <span class="hc-pill hc-pill-{{ $state[1] }}"><i class="fas {{ $state[2] }}"></i> {{ $state[0] }}</span>
                    @if($c->onExtension())
                        <span class="hc-pill hc-pill-warn"><i class="fas fa-hourglass-half"></i> Pay later till {{ $c->grace_until->format('d M, h:i A') }}</span>
                    @endif
                </div>
                <div class="hc-meta">
                    @if($c->contact)<a href="tel:{{ $c->contact }}"><i class="fas fa-phone-alt"></i> {{ $c->contact }}</a>@endif
                    @if($c->adrress)<span><i class="fas fa-map-marker-alt"></i> {{ $c->adrress }}</span>@endif
                    <span><i class="fas fa-calendar-plus"></i> Client since {{ $c->created_at->format('d M Y') }}</span>
                </div>
            </div>
        </div>

        <div class="hc-actions">
            <button type="button" class="hc-btn hc-btn-primary js-hs-renew {{ $showRenew ? 'hc-btn-glow' : '' }}" data-id="{{ $c->id }}" data-name="{{ $c->name }}" data-fee="{{ $c->effectiveFee() ?? '' }}" data-expires="{{ $c->expires_at ? $c->expires_at->format('Y-m-d') : '' }}" data-action="{{ route('hotspotClients.activate', $c->id) }}">
                <i class="fas fa-bolt"></i> Renew
            </button>
            @if($canPayLater)
                <button type="button" class="hc-btn js-hs-extend" data-name="{{ $c->name }}" data-action="{{ route('hotspotClients.extend', $c->id) }}" data-recent="{{ $c->extensions_recent_count ?? 0 }}">
                    <i class="fas fa-hourglass-half"></i> Pay later
                </button>
            @endif
            <a href="{{ route('hotspotClients.edit', $c->id) }}" class="hc-btn"><i class="fas fa-pen"></i> Edit</a>
            <details class="hc-more">
                <summary class="hc-btn" title="More"><i class="fas fa-ellipsis-h"></i></summary>
                <div class="hc-menu">
                    @if($c->status == 'active')
                        <form method="POST" action="{{ route('hotspotClients.sendSms', $c->id) }}" onsubmit="return confirm('Send the renewal reminder SMS to {{ $c->contact }} now?');">
                            @csrf
                            <button type="submit"><i class="fas fa-sms"></i> Send reminder SMS</button>
                        </form>
                    @endif
                    <button type="button" onclick="openShowExpiryModal('{{ $c->expires_at ? $c->expires_at->format('Y-m-d') : '' }}', '{{ $c->status }}')"><i class="fas fa-calendar-alt"></i> Change expiry date</button>
                    <form method="POST" action="{{ route('hotspotClients.destroy', $c->id) }}" onsubmit="return confirm('Delete {{ addslashes($c->name) }}? This cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-danger"><i class="fas fa-trash"></i> Delete client</button>
                    </form>
                </div>
            </details>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    {{-- package --}}
    <div class="col-6 col-xl-3">
        <div class="hc-kpi {{ $daysLeft !== null && $daysLeft < 0 ? 'hc-kpi-bad' : ($daysLeft !== null && $daysLeft <= 3 ? 'hc-kpi-warn' : '') }}">
            <span class="hc-kpi-label"><i class="fas fa-calendar-check"></i> Package</span>
            @if($daysLeft === null)
                <b>No package</b>
                <small>Press Renew to start one</small>
            @elseif($daysLeft < 0)
                <b>Expired</b>
                <small>{{ abs($daysLeft) }} day{{ abs($daysLeft) == 1 ? '' : 's' }} ago · {{ $c->expires_at->format('d M Y') }}</small>
            @else
                <b>{{ $daysLeft === 0 ? 'Ends today' : $daysLeft . ' day' . ($daysLeft == 1 ? '' : 's') . ' left' }}</b>
                <small>Expires {{ $c->expires_at->format('d M Y') }}@if($c->activated_at) · from {{ $c->activated_at->format('d M') }}@endif</small>
            @endif
            <div class="hc-bar"><i style="width: {{ $pct }}%"></i></div>
        </div>
    </div>
    {{-- internet --}}
    <div class="col-6 col-xl-3">
        <div class="hc-kpi {{ !$hasDevice ? 'hc-kpi-warn' : (!$internetOn ? 'hc-kpi-bad' : 'hc-kpi-ok') }}">
            <span class="hc-kpi-label"><i class="fas fa-wifi"></i> Internet</span>
            @if(!$hasDevice)
                <b>Not controlled</b>
                <small><a href="{{ route('hotspotClients.edit', $c->id) }}">Add a device</a> so the router can block it</small>
            @else
                <b class="{{ $internetOn ? 'text-success' : 'text-danger' }}">{{ $internetOn ? 'On' : 'Blocked' }}</b>
                <small>{{ \App\Models\HotspotClient::ACCESS_OPTIONS[$access] ?? $access }}@if(!$blockOn) · blocking is off @endif</small>
            @endif
            <small class="hc-kpi-foot">Router sync: {{ $lastSyncAt ? $lastSyncAt->diffForHumans() : 'never' }}</small>
        </div>
    </div>
    {{-- speed and fee --}}
    <div class="col-6 col-xl-3">
        <div class="hc-kpi">
            <span class="hc-kpi-label"><i class="fas fa-tachometer-alt"></i> Speed &amp; fee</span>
            <b>{{ $c->speedLabel() }}</b>
            <small>
                @if($c->monthly_fee !== null) ৳{{ number_format((float) $c->monthly_fee) }} / month
                @elseif($c->effectiveFee()) ৳{{ number_format((float) $c->effectiveFee()) }} / month (package price)
                @else <a href="{{ route('hotspotClients.edit', $c->id) }}">Set a monthly fee</a>
                @endif
            </small>
            <small class="hc-kpi-foot">Paid in total: ৳{{ number_format($paymentsTotal) }}</small>
        </div>
    </div>
    {{-- data this month --}}
    <div class="col-6 col-xl-3">
        <div class="hc-kpi {{ $overCap ? 'hc-kpi-bad' : '' }}">
            <span class="hc-kpi-label"><i class="fas fa-database"></i> Data this month</span>
            <b>{{ $human($monthTotal) }}</b>
            @if($capBytes)
                <small class="{{ $overCap ? 'text-danger fw-bold' : '' }}">{{ $overCap ? 'Limit used: slowed to ' . $capSpeed . ' Mbps' : $capPct . '% of ' . $c->data_cap_gb . ' GB limit' }}</small>
                <div class="hc-bar"><i style="width: {{ $capPct }}%" class="{{ $overCap ? 'bad' : ($capPct >= 80 ? 'warn' : '') }}"></i></div>
            @else
                <small>No data limit</small>
            @endif
        </div>
    </div>
</div>

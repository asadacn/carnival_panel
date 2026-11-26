@extends('layouts.app')
@section('title')
    Hotspot
@endsection
@section('content')
@php
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $taka = fn ($v) => '৳' . number_format((float) $v);
    $expiring = $groups['expiring'];
    $expired = $groups['expired'];
    $payLater = $groups['payLater'];
    $onlinePct = $total ? round($online * 100 / $total) : 0;
    $monthDelta = $lastMonthSame > 0 ? round(($month['total'] - $lastMonthSame) * 100 / $lastMonthSame) : null;
    $firstTab = $expired->count() ? 'expired' : ($expiring->count() ? 'expiring' : ($payLater->count() ? 'paylater' : 'expired'));
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<section class="section hb-page">
    {{-- Hero --}}
    <div class="hb-hero hb-in">
        <div class="hb-hero-text">
            <div class="hb-hero-date">{{ now()->format('l, d M Y') }}</div>
            <h1 class="hb-hero-title">{{ $greeting }}{{ auth()->user() ? ', ' . \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() : '' }} 👋</h1>
            <p class="hb-hero-sub">
                @if($expired->count() || $expiring->count())
                    @php
                        $parts = [];
                        if ($expired->count()) {
                            $parts[] = '<b>' . $expired->count() . '</b> client' . ($expired->count() > 1 ? 's are' : ' is') . ' waiting for renewal';
                        }
                        if ($expiring->count()) {
                            $parts[] = '<b>' . $expiring->count() . '</b> expire' . ($expiring->count() > 1 ? '' : 's') . ' in the next ' . \App\Services\HotspotHubService::SOON_DAYS . ' days';
                        }
                    @endphp
                    {!! implode(' and ', $parts) !!}.
                @else
                    Every client is paid up. Nothing needs you right now.
                @endif
            </p>
        </div>
        <div class="hb-hero-actions">
            <form action="{{ route('hotspotClients.index') }}" method="GET" class="hb-search" role="search">
                <i class="fas fa-search"></i>
                <input type="search" name="search" placeholder="Find a client: name, phone, MAC..." aria-label="Find a client" autocomplete="off">
            </form>
            <a href="{{ route('hotspotClients.create') }}" class="btn hb-btn-white"><i class="fas fa-plus me-1"></i> Add client</a>
        </div>
    </div>

    {{-- KPIs --}}
    <div class="hb-kpis">
        <a href="{{ route('hotspotClients.index') }}" class="hb-kpi hb-in" style="--d:1">
            <span class="hb-kpi-icon hb-tone-indigo"><i class="fas fa-wifi"></i></span>
            <span class="hb-kpi-label">Online now</span>
            <span class="hb-kpi-value"><span class="hb-count" data-to="{{ $online }}">{{ $online }}</span><small> / {{ $total }}</small></span>
            <span class="hb-bar"><span style="width: {{ $onlinePct }}%"></span></span>
        </a>
        <a href="#hbAttention" class="hb-kpi hb-in js-hb-jump" data-tab="expiring" style="--d:2">
            <span class="hb-kpi-icon hb-tone-amber"><i class="fas fa-hourglass-half"></i></span>
            <span class="hb-kpi-label">Expiring in {{ \App\Services\HotspotHubService::SOON_DAYS }} days</span>
            <span class="hb-kpi-value"><span class="hb-count" data-to="{{ $expiring->count() }}">{{ $expiring->count() }}</span></span>
            <span class="hb-kpi-foot">{{ $expiring->count() ? 'remind them now' : 'none soon' }}</span>
        </a>
        <a href="#hbAttention" class="hb-kpi hb-in js-hb-jump" data-tab="expired" style="--d:3">
            <span class="hb-kpi-icon hb-tone-red"><i class="fas fa-ban"></i></span>
            <span class="hb-kpi-label">To renew</span>
            <span class="hb-kpi-value"><span class="hb-count" data-to="{{ $expired->count() }}">{{ $expired->count() }}</span></span>
            <span class="hb-kpi-foot">{{ $payLater->count() ? $payLater->count() . ' on pay later' : 'internet off' }}</span>
        </a>
        <a href="{{ route('hotspotPayments.index', ['from' => now()->toDateString(), 'to' => now()->toDateString()]) }}" class="hb-kpi hb-in" style="--d:4">
            <span class="hb-kpi-icon hb-tone-green"><i class="fas fa-hand-holding-usd"></i></span>
            <span class="hb-kpi-label">Collected today</span>
            <span class="hb-kpi-value">৳<span class="hb-count" data-to="{{ (int) $today['total'] }}">{{ number_format($today['total']) }}</span></span>
            <span class="hb-kpi-foot">{{ $today['count'] }} renewal{{ $today['count'] == 1 ? '' : 's' }}</span>
        </a>
        <a href="{{ route('hotspotPayments.index') }}" class="hb-kpi hb-in" style="--d:5">
            <span class="hb-kpi-icon hb-tone-teal"><i class="fas fa-chart-line"></i></span>
            <span class="hb-kpi-label">This month</span>
            <span class="hb-kpi-value">৳<span class="hb-count" data-to="{{ (int) $month['total'] }}">{{ number_format($month['total']) }}</span></span>
            <span class="hb-kpi-foot">
                @if($monthDelta !== null)
                    <span class="{{ $monthDelta >= 0 ? 'text-success' : 'text-danger' }}"><i class="fas fa-arrow-{{ $monthDelta >= 0 ? 'up' : 'down' }}"></i> {{ abs($monthDelta) }}%</span> vs last month so far
                @else
                    {{ $month['count'] }} renewal{{ $month['count'] == 1 ? '' : 's' }}
                @endif
            </span>
        </a>
        <a href="{{ route('mikrotik.index') }}" class="hb-kpi hb-in" style="--d:6">
            <span class="hb-kpi-icon hb-tone-sky"><i class="fas fa-database"></i></span>
            <span class="hb-kpi-label">Data this month</span>
            <span class="hb-kpi-value hb-kpi-value-sm">{{ $human($monthUsage) }}</span>
            <span class="hb-kpi-foot">all linked devices</span>
        </a>
    </div>

    <div class="row g-4">
        {{-- Needs attention --}}
        <div class="col-xl-8">
            <div class="hb-card hb-in" id="hbAttention" style="--d:7">
                <div class="hb-card-head">
                    <div>
                        <h2 class="hb-card-title">Needs attention</h2>
                        <div class="hb-card-sub">Renew in one click. Internet comes back on at the router's next check.</div>
                    </div>
                    <div class="hb-seg" role="tablist">
                        <button type="button" class="hb-seg-btn" data-tab="expired" role="tab">To renew <span class="hb-pill hb-pill-red">{{ $expired->count() }}</span></button>
                        <button type="button" class="hb-seg-btn" data-tab="expiring" role="tab">Expiring <span class="hb-pill hb-pill-amber">{{ $expiring->count() }}</span></button>
                        <button type="button" class="hb-seg-btn" data-tab="paylater" role="tab">Pay later <span class="hb-pill hb-pill-blue">{{ $payLater->count() }}</span></button>
                    </div>
                </div>

                @foreach(['expired' => $expired, 'expiring' => $expiring, 'paylater' => $payLater] as $key => $list)
                    <div class="hb-list" data-panel="{{ $key }}" @if($key !== $firstTab) hidden @endif>
                        @forelse($list->take(12) as $c)
                            @php
                                $auto = ($c->internet_access ?: 'auto') === 'auto';
                                $initials = collect(preg_split('/\s+/', trim($c->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                            @endphp
                            <div class="hb-row">
                                <span class="hb-avatar hb-avatar-{{ $key }}">{{ $initials ?: '?' }}</span>
                                <div class="hb-row-main">
                                    <a href="{{ route('hotspotClients.show', $c->id) }}" class="hb-row-name">{{ $c->name }}</a>
                                    <div class="hb-row-meta">
                                        @if($c->contact)<a href="tel:{{ $c->contact }}" class="hb-tel"><i class="fas fa-phone-alt"></i> {{ $c->contact }}</a> · @endif
                                        {{ $c->speedLabel() }}@if($c->effectiveFee()) · {{ $taka($c->effectiveFee()) }}/mo @endif
                                    </div>
                                </div>
                                <span class="hb-when hb-when-{{ $key }}">
                                    @if($key === 'paylater')
                                        until {{ $c->grace_until->format('d M, h:i A') }}
                                    @elseif(!$c->expires_at)
                                        no package yet
                                    @elseif($c->expires_at->isPast())
                                        {{ $key === 'expiring' ? 'grace, ended' : 'ended' }} {{ $c->expires_at->diffForHumans(['parts' => 1]) }}
                                    @else
                                        ends {{ $c->expires_at->diffForHumans(['parts' => 1]) }}
                                    @endif
                                </span>
                                <div class="hb-row-actions">
                                    @if($key === 'expired' && $auto)
                                        <button type="button" class="btn btn-sm hb-btn-ghost js-hs-extend" title="Keep online a few days without payment"
                                                data-name="{{ $c->name }}" data-action="{{ route('hotspotClients.extend', $c->id) }}" data-recent="{{ $c->extensions_recent_count ?? 0 }}"><i class="fas fa-hourglass-half"></i><span class="d-none d-md-inline"> Pay later</span></button>
                                    @endif
                                    <button type="button" class="btn btn-sm hb-btn-renew js-hs-renew" data-id="{{ $c->id }}" data-name="{{ $c->name }}"
                                            data-fee="{{ $c->effectiveFee() ?? '' }}" data-expires="{{ $c->expires_at ? $c->expires_at->format('Y-m-d') : '' }}"
                                            data-action="{{ route('hotspotClients.activate', $c->id) }}"><i class="fas fa-bolt"></i> Renew</button>
                                </div>
                            </div>
                        @empty
                            <div class="hb-empty">
                                <i class="fas fa-check-circle"></i>
                                <div>
                                    @if($key === 'expired') Nobody is waiting for a renewal.
                                    @elseif($key === 'expiring') No package ends in the next {{ \App\Services\HotspotHubService::SOON_DAYS }} days.
                                    @else Nobody is on pay later.
                                    @endif
                                </div>
                            </div>
                        @endforelse
                        @if($list->count() > 12)
                            <a href="{{ route('hotspotClients.index') }}" class="hb-more">{{ $list->count() - 12 }} more in Clients <i class="fas fa-arrow-right"></i></a>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Router + recent money --}}
        <div class="col-xl-4">
            <div class="hb-card hb-in mb-4" style="--d:8">
                <div class="hb-card-head">
                    <div>
                        <h2 class="hb-card-title">Router</h2>
                        <div class="hb-card-sub">
                            @if($router['lastSyncAt'])
                                checked in {{ $router['lastSyncAt']->diffForHumans() }}
                            @else
                                not connected yet
                            @endif
                        </div>
                    </div>
                    @if($router['online'])
                        <span class="hb-status hb-status-ok"><span></span> Online</span>
                    @elseif($router['lastSyncAt'])
                        <span class="hb-status hb-status-bad"><span></span> Silent</span>
                    @else
                        <span class="hb-status"><span></span> Not set up</span>
                    @endif
                </div>

                @if($router['apiConfigured'])
                    <div class="hb-live" id="hbLive" data-url="{{ route('mikrotik.dashboard.data') }}">
                        <div class="hb-live-item"><span>Download</span><b id="hbRx">…</b></div>
                        <div class="hb-live-item"><span>Upload</span><b id="hbTx">…</b></div>
                        <div class="hb-live-item"><span>CPU</span><b id="hbCpu">…</b></div>
                        <div class="hb-live-item"><span>Temp</span><b id="hbTemp">…</b></div>
                    </div>
                    <div class="hb-live-note" id="hbLiveNote">Reading the router…</div>
                @endif

                <ul class="hb-checks">
                    <li class="{{ $router['enabled'] ? 'is-ok' : 'is-bad' }}">
                        <i class="fas {{ $router['enabled'] ? 'fa-check' : 'fa-pause' }}"></i>
                        {{ $router['enabled'] ? 'Expired clients are blocked automatically' : 'Auto block is switched OFF' }}
                    </li>
                    <li class="{{ $router['unknown'] ? 'is-bad' : 'is-ok' }}">
                        <i class="fas {{ $router['unknown'] ? 'fa-user-lock' : ($router['blockUnknown'] ? 'fa-check' : 'fa-door-open') }}"></i>
                        @if($router['unknown'])
                            <a href="{{ route('mikrotik.index') }}#mkNewDevices">{{ $router['unknown'] }} new device{{ $router['unknown'] > 1 ? 's' : '' }} waiting</a>
                        @elseif($router['blockUnknown'])
                            New devices need a client or Allow
                        @else
                            New devices get free internet
                        @endif
                    </li>
                    <li class="{{ $router['backupOk'] && $router['backupOk']->greaterThan(now()->subDays(2)) ? 'is-ok' : 'is-bad' }}">
                        <i class="fas fa-save"></i>
                        @if($router['backupOk'])
                            Config backed up {{ $router['backupOk']->diffForHumans() }}
                        @else
                            <a href="{{ route('mikrotik.dashboard') }}#backups">No config backup yet</a>
                        @endif
                    </li>
                </ul>
                <a href="{{ route('mikrotik.dashboard') }}" class="hb-card-link">Open router dashboard <i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="hb-card hb-in" style="--d:9">
                <div class="hb-card-head">
                    <div>
                        <h2 class="hb-card-title">Latest collections</h2>
                        <div class="hb-card-sub">{{ $month['count'] }} this month · {{ $taka($month['total']) }}</div>
                    </div>
                </div>
                @forelse($recent as $p)
                    <div class="hb-pay">
                        <span class="hb-pay-icon"><i class="fas fa-receipt"></i></span>
                        <div class="hb-pay-main">
                            <div class="hb-pay-name">{{ $p->client ? $p->client->name : 'Deleted client' }}</div>
                            <div class="hb-pay-meta">{{ $p->paid_at ? $p->paid_at->diffForHumans() : '' }} · {{ \App\Models\HotspotPayment::METHODS[$p->payment_method] ?? $p->payment_method }}</div>
                        </div>
                        <b class="hb-pay-amount">{{ $taka($p->amount) }}</b>
                    </div>
                @empty
                    <div class="hb-empty"><i class="fas fa-receipt"></i><div>No renewal payments yet.</div></div>
                @endforelse
                <a href="{{ route('hotspotPayments.index') }}" class="hb-card-link">All collections <i class="fas fa-arrow-right"></i></a>
            </div>
        </div>
    </div>

    {{-- Everything hotspot --}}
    <h2 class="hb-section-title hb-in" style="--d:10">Everything hotspot</h2>
    <div class="hb-tiles">
        @foreach([
            ['hotspotClients.index',  'fa-tv',              'indigo', 'Clients',            $total . ' clients · edit, renew, usage'],
            ['hotspotClients.create', 'fa-user-plus',       'green',  'Add client',         'New TV / CCTV connection'],
            ['hotspotPayments.index', 'fa-coins',           'teal',   'Collections',        'Every renewal and its money'],
            ['mikrotik.dashboard',    'fa-server',          'sky',    'Router dashboard',   'Live speed, health, backups'],
            ['mikrotik.index',        'fa-shield-alt',      'amber',  'Auto block & devices', 'Link devices, speed, new devices'],
            ['hotspotZones.index',    'fa-broadcast-tower', 'red',    'Zones',              $zones . ' hotspot zones'],
        ] as $i => [$route, $icon, $tone, $title, $sub])
            <a href="{{ route($route) }}" class="hb-tile hb-in" style="--d:{{ 11 + $i }}">
                <span class="hb-kpi-icon hb-tone-{{ $tone }}"><i class="fas {{ $icon }}"></i></span>
                <span class="hb-tile-text"><b>{{ $title }}</b><small>{{ $sub }}</small></span>
                <i class="fas fa-chevron-right hb-tile-arrow"></i>
            </a>
        @endforeach
    </div>
</section>

@include('hotspot_clients.partials.renew_modal')
@include('hotspot_clients.partials.extend_modal')

<style>
    .hb-page { --hb-ink:#0f172a; --hb-muted:#64748b; --hb-line:#eef1f6; --hb-ease:cubic-bezier(.22,1,.36,1); }
    .hb-in { animation: hbIn .55s var(--hb-ease) both; animation-delay: calc(var(--d, 0) * 45ms); }
    @keyframes hbIn { from { opacity:0; transform: translateY(12px); } to { opacity:1; transform:none; } }
    @media (prefers-reduced-motion: reduce) { .hb-in { animation: none; } }

    /* hero */
    .hb-hero {
        position: relative; overflow: hidden; border-radius: 22px; padding: 1.8rem 2rem; margin-bottom: 1.4rem;
        background: radial-gradient(420px 240px at 0% 0%, rgba(229,38,123,.42), transparent 70%), radial-gradient(380px 220px at 85% 150%, rgba(247,147,30,.32), transparent 70%), #13224F;
        color: #fff; display: flex; justify-content: space-between; align-items: flex-end; gap: 1.5rem; flex-wrap: wrap;
        box-shadow: 0 20px 44px -28px rgba(15,27,61,.8);
    }
    .hb-hero::after { content:''; position:absolute; right:-60px; bottom:-90px; width:260px; height:260px; border-radius:50%; background:rgba(255,255,255,.08); }
    .hb-hero-date { font-size:.8rem; text-transform:uppercase; letter-spacing:.08em; opacity:.75; font-weight:700; }
    .hb-hero-title { font-size:1.75rem; font-weight:800; margin:.25rem 0 .35rem; color:#fff; }
    .hb-hero-sub { margin:0; opacity:.92; max-width:560px; font-size:.97rem; }
    .hb-hero-sub b { font-weight:800; }
    .hb-hero-actions { position:relative; z-index:1; display:flex; gap:.6rem; flex-wrap:wrap; align-items:center; }
    .hb-search { position:relative; }
    .hb-search i { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem; }
    .hb-search input {
        width: 300px; max-width: 70vw; border:0; border-radius:12px; padding:.7rem 1rem .7rem 2.4rem; font-size:.9rem;
        background:rgba(255,255,255,.96); color:var(--hb-ink); box-shadow:0 6px 18px rgba(15,23,42,.15); outline:none; transition: box-shadow .2s, width .3s var(--hb-ease);
    }
    .hb-search input:focus { box-shadow:0 0 0 4px rgba(255,255,255,.35), 0 6px 18px rgba(15,23,42,.15); }
    .hb-btn-white { background:#fff; color:#A3125A; font-weight:700; border-radius:12px; padding:.65rem 1.1rem; box-shadow:0 6px 18px rgba(15,23,42,.15); transition: transform .2s var(--hb-ease); }
    .hb-btn-white:hover { color:#A3125A; transform: translateY(-1px); }

    /* KPIs */
    .hb-kpis { display:grid; grid-template-columns: repeat(6, minmax(0,1fr)); gap: 1rem; margin-bottom: 1.4rem; }
    @media (max-width: 1399px) { .hb-kpis { grid-template-columns: repeat(3, minmax(0,1fr)); } }
    @media (max-width: 767px) { .hb-kpis { grid-template-columns: repeat(2, minmax(0,1fr)); } }
    .hb-kpi {
        background:#fff; border:1px solid var(--hb-line); border-radius:18px; padding:1rem 1.1rem; display:flex; flex-direction:column; gap:.15rem;
        text-decoration:none !important; color:var(--hb-ink); box-shadow:0 1px 2px rgba(15,23,42,.04);
        transition: transform .25s var(--hb-ease), box-shadow .25s var(--hb-ease), border-color .25s;
    }
    .hb-kpi:hover { transform: translateY(-3px); box-shadow:0 14px 30px rgba(15,23,42,.08); border-color:#FDECF4; color:var(--hb-ink); }
    .hb-kpi-icon { width:38px; height:38px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; font-size:.95rem; margin-bottom:.45rem; flex:none; }
    .hb-tone-indigo { background:#FEF4F9; color:#C21766; } .hb-tone-amber { background:#fef3c7; color:#b45309; }
    .hb-tone-red { background:#fee2e2; color:#dc2626; } .hb-tone-green { background:#dcfce7; color:#15803d; }
    .hb-tone-teal { background:#ccfbf1; color:#0f766e; } .hb-tone-sky { background:#e0f2fe; color:#0369a1; }
    .hb-kpi-label { font-size:.78rem; font-weight:700; color:var(--hb-muted); }
    .hb-kpi-value { font-size:1.65rem; font-weight:800; line-height:1.15; letter-spacing:-.01em; font-variant-numeric: tabular-nums; }
    .hb-kpi-value small { font-size:.95rem; color:#94a3b8; font-weight:700; }
    .hb-kpi-value-sm { font-size:1.35rem; }
    .hb-kpi-foot { font-size:.75rem; color:var(--hb-muted); }
    .hb-bar { display:block; height:5px; border-radius:5px; background:#FEF4F9; margin-top:.4rem; overflow:hidden; }
    .hb-bar span { display:block; height:100%; border-radius:5px; background:linear-gradient(90deg,#E5267B,#22d3ee); animation: hbGrow 1s var(--hb-ease) .3s both; transform-origin:left; }
    @keyframes hbGrow { from { transform: scaleX(0); } }

    /* cards */
    .hb-card { background:#fff; border:1px solid var(--hb-line); border-radius:20px; padding:1.25rem 1.35rem; box-shadow:0 1px 2px rgba(15,23,42,.04); }
    .hb-card-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; margin-bottom:.9rem; }
    .hb-card-title { font-size:1.05rem; font-weight:800; color:var(--hb-ink); margin:0; }
    .hb-card-sub { font-size:.8rem; color:var(--hb-muted); margin-top:.15rem; }
    .hb-card-link { display:inline-flex; align-items:center; gap:.4rem; margin-top:.9rem; font-weight:700; font-size:.85rem; color:#C21766; text-decoration:none !important; }
    .hb-card-link i { transition: transform .2s var(--hb-ease); }
    .hb-card-link:hover i { transform: translateX(3px); }

    /* segmented control */
    .hb-seg { display:inline-flex; background:#f1f5f9; border-radius:12px; padding:3px; gap:2px; }
    .hb-seg-btn { border:0; background:transparent; border-radius:10px; padding:.42rem .8rem; font-size:.82rem; font-weight:700; color:#475569; display:inline-flex; align-items:center; gap:.4rem; transition: background .2s, color .2s, box-shadow .2s; }
    .hb-seg-btn:hover { color:var(--hb-ink); }
    .hb-seg-btn.is-active { background:#fff; color:var(--hb-ink); box-shadow:0 2px 8px rgba(15,23,42,.08); }
    .hb-pill { min-width:20px; height:20px; padding:0 6px; border-radius:999px; font-size:.7rem; display:inline-flex; align-items:center; justify-content:center; }
    .hb-pill-red { background:#fee2e2; color:#b91c1c; } .hb-pill-amber { background:#fef3c7; color:#92400e; } .hb-pill-blue { background:#FDECF4; color:#A3125A; }

    /* attention rows */
    .hb-list[hidden] { display:none; }
    .hb-list { animation: hbFade .3s ease both; }
    @keyframes hbFade { from { opacity:0; transform: translateY(4px); } to { opacity:1; transform:none; } }
    .hb-row { display:flex; align-items:center; gap:.85rem; padding:.7rem .4rem; border-radius:14px; transition: background .2s; }
    .hb-row + .hb-row { border-top:1px solid #f4f6fa; }
    .hb-row:hover { background:#f8fafc; }
    .hb-avatar { width:40px; height:40px; border-radius:13px; display:inline-flex; align-items:center; justify-content:center; font-weight:800; font-size:.85rem; flex:none; }
    .hb-avatar-expired { background:#fee2e2; color:#b91c1c; } .hb-avatar-expiring { background:#fef3c7; color:#92400e; } .hb-avatar-paylater { background:#FDECF4; color:#A3125A; }
    .hb-row-main { min-width:0; flex:1; }
    .hb-row-name { font-weight:700; color:var(--hb-ink); text-decoration:none !important; display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hb-row-name:hover { color:#C21766; }
    .hb-row-meta { font-size:.78rem; color:var(--hb-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hb-tel { color:var(--hb-muted); text-decoration:none !important; } .hb-tel:hover { color:#C21766; }
    .hb-tel i { font-size:.7rem; }
    .hb-when { font-size:.76rem; font-weight:700; padding:.25rem .6rem; border-radius:999px; white-space:nowrap; }
    .hb-when-expired { background:#fef2f2; color:#b91c1c; } .hb-when-expiring { background:#fffbeb; color:#92400e; } .hb-when-paylater { background:#FEF4F9; color:#A3125A; }
    .hb-row-actions { display:flex; gap:.4rem; flex:none; }
    .hb-btn-renew { background:linear-gradient(135deg,#16a34a,#22c55e); color:#fff; border:0; border-radius:10px; font-weight:700; padding:.4rem .8rem; box-shadow:0 4px 12px rgba(34,197,94,.25); transition: transform .2s var(--hb-ease), box-shadow .2s; }
    .hb-btn-renew:hover { color:#fff; transform: translateY(-1px); box-shadow:0 8px 18px rgba(34,197,94,.32); }
    .hb-btn-ghost { background:#fff; border:1px solid #e2e8f0; color:#92400e; border-radius:10px; font-weight:700; padding:.4rem .7rem; }
    .hb-btn-ghost:hover { background:#fffbeb; border-color:#fcd34d; color:#92400e; }
    @media (max-width: 575px) { .hb-when { display:none; } }
    .hb-empty { display:flex; align-items:center; gap:.75rem; padding:1.6rem .5rem; color:var(--hb-muted); }
    .hb-empty i { font-size:1.6rem; color:#86efac; }
    .hb-more { display:block; text-align:center; padding:.7rem; margin-top:.3rem; font-weight:700; font-size:.85rem; color:#C21766; border-radius:12px; background:#f8fafc; text-decoration:none !important; }

    /* router */
    .hb-status { display:inline-flex; align-items:center; gap:.4rem; font-size:.78rem; font-weight:800; padding:.3rem .7rem; border-radius:999px; background:#f1f5f9; color:#475569; }
    .hb-status span { width:8px; height:8px; border-radius:50%; background:#94a3b8; }
    .hb-status-ok { background:#ecfdf5; color:#047857; } .hb-status-ok span { background:#10b981; animation: hbPulse 2s infinite; }
    .hb-status-bad { background:#fef2f2; color:#b91c1c; } .hb-status-bad span { background:#ef4444; }
    @keyframes hbPulse { 0% { box-shadow:0 0 0 0 rgba(16,185,129,.5); } 70% { box-shadow:0 0 0 8px rgba(16,185,129,0); } 100% { box-shadow:0 0 0 0 rgba(16,185,129,0); } }
    .hb-live { display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap:.5rem; }
    .hb-live-item { background:#f8fafc; border-radius:12px; padding:.55rem .75rem; display:flex; justify-content:space-between; align-items:baseline; gap:.5rem; min-width:0; }
    .hb-live-item b { white-space:nowrap; }
    .hb-live-item span { display:block; font-size:.68rem; font-weight:700; color:var(--hb-muted); text-transform:uppercase; letter-spacing:.04em; }
    .hb-live-item b { font-size:.92rem; color:var(--hb-ink); font-variant-numeric: tabular-nums; transition: color .3s; }
    .hb-live-note { font-size:.72rem; color:#94a3b8; margin:.4rem 0 0; min-height:1em; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hb-checks { list-style:none; padding:0; margin:.9rem 0 0; display:flex; flex-direction:column; gap:.45rem; }
    .hb-checks li { display:flex; align-items:center; gap:.6rem; font-size:.84rem; color:#334155; }
    .hb-checks li i { width:24px; height:24px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; font-size:.72rem; flex:none; }
    .hb-checks li.is-ok i { background:#dcfce7; color:#15803d; } .hb-checks li.is-bad i { background:#fee2e2; color:#dc2626; }
    .hb-checks a { color:#b91c1c; font-weight:700; }

    /* payments */
    .hb-pay { display:flex; align-items:center; gap:.75rem; padding:.55rem 0; }
    .hb-pay + .hb-pay { border-top:1px solid #f4f6fa; }
    .hb-pay-icon { width:34px; height:34px; border-radius:11px; background:#ecfdf5; color:#059669; display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; flex:none; }
    .hb-pay-main { flex:1; min-width:0; }
    .hb-pay-name { font-weight:700; font-size:.88rem; color:var(--hb-ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hb-pay-meta { font-size:.74rem; color:var(--hb-muted); }
    .hb-pay-amount { color:#047857; font-variant-numeric: tabular-nums; }

    /* tiles */
    .hb-section-title { font-size:1.05rem; font-weight:800; color:var(--hb-ink); margin:1.8rem 0 .9rem; }
    .hb-tiles { display:grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap:1rem; }
    @media (max-width: 991px) { .hb-tiles { grid-template-columns: repeat(2, minmax(0,1fr)); } }
    @media (max-width: 575px) { .hb-tiles { grid-template-columns: 1fr; } }
    .hb-tile {
        display:flex; align-items:center; gap:.9rem; background:#fff; border:1px solid var(--hb-line); border-radius:18px; padding:1rem 1.1rem;
        text-decoration:none !important; color:var(--hb-ink); transition: transform .25s var(--hb-ease), box-shadow .25s var(--hb-ease), border-color .25s;
    }
    .hb-tile .hb-kpi-icon { margin:0; width:44px; height:44px; font-size:1.05rem; }
    .hb-tile-text { display:flex; flex-direction:column; flex:1; min-width:0; }
    .hb-tile-text small { color:var(--hb-muted); font-size:.78rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hb-tile-arrow { color:#cbd5e1; font-size:.8rem; transition: transform .25s var(--hb-ease), color .25s; }
    .hb-tile:hover { transform: translateY(-3px); box-shadow:0 14px 30px rgba(15,23,42,.08); border-color:#FDECF4; color:var(--hb-ink); }
    .hb-tile:hover .hb-tile-arrow { transform: translateX(3px); color:#E5267B; }

    @media (max-width: 767px) {
        .hb-hero { padding:1.4rem; border-radius:18px; }
        .hb-hero-title { font-size:1.35rem; }
        .hb-search input { width: 100%; max-width: none; }
        .hb-hero-actions, .hb-search { width:100%; }
    }
</style>
@endsection

@push('scripts')
<script>
    (function () {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // numbers count up once
        if (!reduce) {
            document.querySelectorAll('.hb-count').forEach(function (el) {
                var to = parseInt(el.getAttribute('data-to'), 10) || 0;
                if (to < 2) { return; }
                var start = null, dur = 900;
                function step(t) {
                    if (!start) { start = t; }
                    var p = Math.min(1, (t - start) / dur), eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(to * eased).toLocaleString('en-US');
                    if (p < 1) { requestAnimationFrame(step); }
                }
                el.textContent = '0';
                requestAnimationFrame(step);
            });
        }

        // "Needs attention" tabs
        var buttons = document.querySelectorAll('.hb-seg-btn');
        function show(tab) {
            buttons.forEach(function (b) {
                var on = b.getAttribute('data-tab') === tab;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('.hb-list').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== tab; });
        }
        buttons.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-tab')); }); });
        show(@json($firstTab));
        document.querySelectorAll('.js-hb-jump').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                show(a.getAttribute('data-tab'));
                document.getElementById('hbAttention').scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
            });
        });

        // live router numbers (only while the page is visible)
        var live = document.getElementById('hbLive');
        if (!live) { return; }
        var url = live.getAttribute('data-url');
        function bps(v) {
            if (v === null || v === undefined) { return '—'; }
            if (v >= 1e9) { return (v / 1e9).toFixed(2) + ' Gbps'; }
            if (v >= 1e6) { return (v / 1e6).toFixed(1) + ' Mbps'; }
            if (v >= 1e3) { return Math.round(v / 1e3) + ' kbps'; }
            return v + ' bps';
        }
        function set(id, text) { var el = document.getElementById(id); if (el && el.textContent !== text) { el.textContent = text; } }
        function load() {
            if (document.hidden) { return; }
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.ok) { set('hbLiveNote', d.error || 'Router API not reachable.'); return; }
                    var r = d.router || {}, up = (r.uplinks || [])[0] || {};
                    set('hbRx', bps(up.rx_bps)); set('hbTx', bps(up.tx_bps));
                    set('hbCpu', r.cpu_load !== undefined && r.cpu_load !== null ? r.cpu_load + '%' : '—');
                    set('hbTemp', r.temperature ? r.temperature + '°C' : '—');
                    set('hbLiveNote', (up.name ? up.name + ' ' + (up.status || '') + ' · ' : '') + 'live, updates every 10 s');
                })
                .catch(function () { set('hbLiveNote', 'Router API not reachable.'); });
        }
        load();
        setInterval(load, 10000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { load(); } });
    })();
</script>
@endpush

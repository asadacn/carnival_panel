@extends('layouts.app')

@section('title', __('messages.dashboard_title'))

@section('content')
@php
    $now = now('Asia/Dhaka');
    $hour = (int) $now->format('G');
    $greet = $hour < 12 ? ['Good morning', 'শুভ সকাল'] : ($hour < 17 ? ['Good afternoon', 'শুভ অপরাহ্ন'] : ['Good evening', 'শুভ সন্ধ্যা']);
    $me = auth()->user();
    $firstName = $me ? \Illuminate\Support\Str::of($me->name)->trim()->explode(' ')->first() : '';
    $roleLabel = $me ? \App\Support\Roles::label($me->role ?? null) : '';
    $canMoney = Gate::allows('reports.view');
    $revenue = $clients_by_package->sum('total_amount');
    $attention = $expired_today->count() + $expiredPostpaidClients->count();
    $thisMonthExpired = $monthlyExpiresChartData['current'][$now->month - 1] ?? 0;

    $kpis = [
        ['label' => 'Total clients',      'value' => $clients->count(),            'icon' => 'users',          'tone' => 'navy',   'href' => route('clients.index'), 'sub' => 'all connections'],
        ['label' => 'Active clients',     'value' => $Active_clients,              'icon' => 'user-check',     'tone' => 'green',  'href' => route('clients.index'), 'sub' => $clients->count() ? round($Active_clients / max(1, $clients->count()) * 100) . '% of all' : '—'],
        ['label' => 'Expiring tomorrow',  'value' => $expiring_soon->count(),      'icon' => 'alarm-clock',    'tone' => 'orange', 'modal' => 'tomorrow', 'sub' => 'call them today'],
        ['label' => 'Expired today',      'value' => $expired_today->count(),      'icon' => 'calendar-x',     'tone' => 'coral',  'modal' => 'today', 'sub' => 'need renewal'],
        ['label' => 'Expired this month', 'value' => $expired_this_month->count(), 'icon' => 'calendar-days',  'tone' => 'brand',  'modal' => 'monthly', 'sub' => $now->format('F')],
    ];
    $tones = [
        'brand'  => ['#E5267B', 'rgba(229,38,123,.10)'],
        'navy'   => ['#13224F', 'rgba(19,34,79,.08)'],
        'green'  => ['#16A36A', 'rgba(34,181,115,.12)'],
        'orange' => ['#E07B0B', 'rgba(247,147,30,.13)'],
        'coral'  => ['#E0483F', 'rgba(242,92,84,.12)'],
        'sky'    => ['#1E6FD9', 'rgba(30,111,217,.10)'],
    ];
@endphp

<section class="section cv-dash">
    @if (Gate::allows('users.manage') && app(\App\Services\DatabaseBackups::class)->late())
        <a href="{{ route('db-backups.index') }}" class="d-block text-decoration-none mb-3" style="background:#FFF4E5;color:#8A4A00;border:1px solid #FFD9A8;border-radius:14px;padding:12px 16px;font-weight:600"><i class="fas fa-database me-2"></i>No good database backup in the last two days. Open Database backup.</a>
    @endif

    {{-- ── HERO ─────────────────────────────────────────────────────────── --}}
    <div class="cv-hero">
        <span class="cv-splash" style="width:340px;height:340px;background:#E5267B;left:-120px;top:-160px"></span>
        <span class="cv-splash" style="width:300px;height:300px;background:#F7931E;right:18%;bottom:-200px"></span>
        <div class="cv-hero-copy">
            <span class="cv-eyebrow"><i></i>{{ $now->format('l, d F Y') }}</span>
            <h1>{{ $greet[0] }}{{ $firstName ? ', ' . $firstName : '' }}</h1>
            <p class="cv-hero-bn">{{ $greet[1] }} · কার্নিভাল ইন্টারনেট</p>
            <p class="cv-hero-sum">
                <b>{{ number_format($Active_clients) }}</b> active clients.
                @if ($attention > 0)
                    <b class="cv-hot">{{ $attention }}</b> {{ \Illuminate\Support\Str::plural('client', $attention) }} need attention today.
                @else
                    Nothing expired today.
                @endif
                @if ($roleLabel)<span class="cv-role">{{ $roleLabel }}</span>@endif
            </p>
            <div class="cv-actions">
                @can('clients.manage')
                    <a href="{{ route('clients.create') }}" class="cv-act is-primary"><i data-lucide="user-plus"></i>New client</a>
                @endcan
                @can('billing.collect')
                    <a href="{{ route('due-bills.index') }}" class="cv-act"><i data-lucide="hand-coins"></i>Collect bills</a>
                @endcan
                @can('tickets.handle')
                    <a href="{{ route('tickets.live') }}" class="cv-act"><i data-lucide="ticket"></i>Tickets</a>
                @endcan
                @can('sms.bulk')
                    <a href="{{ route('create_bulk_sms') }}" class="cv-act"><i data-lucide="send"></i>Bulk SMS</a>
                @endcan
                <a href="{{ route('dashboard', ['refresh' => 1]) }}" class="cv-act is-ghost" title="Data is cached for 10 minutes"><i data-lucide="refresh-cw"></i>Refresh</a>
            </div>
        </div>
        <div class="cv-hero-art" aria-hidden="true">
            @include('partials.carnival-town-art')
        </div>
    </div>

    {{-- ── KPI CARDS ────────────────────────────────────────────────────── --}}
    <div class="cv-kpis">
        @foreach ($kpis as $k)
            @php [$c, $bg] = $tones[$k['tone']]; @endphp
            @if (!empty($k['modal']))
                <a href="#clientExpiryModal" class="cv-kpi dashboard-kpi-trigger" data-bs-toggle="modal" data-expiry-group="{{ $k['modal'] }}" style="--c:{{ $c }};--bg:{{ $bg }}">
            @else
                <a href="{{ $k['href'] }}" class="cv-kpi" style="--c:{{ $c }};--bg:{{ $bg }}">
            @endif
                <span class="cv-kpi-ic"><i data-lucide="{{ $k['icon'] }}"></i></span>
                <span class="cv-kpi-label">{{ $k['label'] }}</span>
                <span class="cv-kpi-val" data-count="{{ (int) $k['value'] }}">{{ number_format($k['value']) }}</span>
                <span class="cv-kpi-sub">{{ $k['sub'] }}</span>
                <i data-lucide="arrow-up-right" class="cv-kpi-go"></i>
            </a>
        @endforeach
        @can('sms.send')
            <a href="{{ route('sms_log') }}" class="cv-kpi" style="--c:{{ $tones['sky'][0] }};--bg:{{ $tones['sky'][1] }}">
                <span class="cv-kpi-ic"><i data-lucide="message-circle"></i></span>
                <span class="cv-kpi-label">SMS balance</span>
                <span class="cv-kpi-val is-text">{{ sms_balance() }} ৳</span>
                <span class="cv-kpi-sub">{{ number_format($smsTodaySent ?? 0) }} sent today</span>
                <i data-lucide="arrow-up-right" class="cv-kpi-go"></i>
            </a>
        @endcan
    </div>

    {{-- ── ASK AI (business numbers only, see App\Services\AiInsights) ─── --}}
    @if (Gate::allows('reports.view') && app(\App\Services\AiClient::class)->enabled())
        <div class="cv-card cv-ask" id="cvAsk" data-url="{{ route('dashboard.ask') }}">
            <div class="cv-ask-h">
                <span class="cv-ask-ic"><i data-lucide="sparkles"></i></span>
                <div>
                    <h2>Ask AI about the business</h2>
                    <p>Bangla, Banglish or English. It reads this month's and last month's totals, never client details.</p>
                </div>
            </div>
            <form class="cv-ask-form" id="cvAskForm">
                <input type="text" id="cvAskQ" maxlength="500" autocomplete="off" placeholder="e.g. ei mashe collection koto? gotomasher cheye kom na beshi?" aria-label="Your question">
                <button type="submit" id="cvAskBtn"><i data-lucide="send"></i><span>Ask</span></button>
            </form>
            <div class="cv-ask-chips" id="cvAskChips">
                @foreach (['এই মাসে কত টাকা কালেকশন হয়েছে?', 'Kon ISP te beshi client expire hocche?', 'How many tickets are open and who closed most?', 'Bakey kotojon client er 3 mash er beshi?'] as $q)
                    <button type="button" class="cv-ask-chip">{{ $q }}</button>
                @endforeach
            </div>
            <div class="cv-ask-out" id="cvAskOut" hidden aria-live="polite"></div>
        </div>
    @endif

    {{-- ── ANALYTICS ────────────────────────────────────────────────────── --}}
    <div class="cv-grid">
        <div class="cv-card {{ Gate::allows('sms.send') ? 'cv-span-2' : 'cv-span-3' }}">
            <div class="cv-card-h">
                <div>
                    <h2><i data-lucide="bar-chart-3"></i>Clients by package</h2>
                    <p>Active clients on each package{{ $canMoney ? ', with the monthly value of each package' : '' }}.</p>
                </div>
                <div class="cv-pills">
                    <span class="cv-pill"><i style="background:#E5267B"></i>{{ number_format($Active_clients) }} active</span>
                    @if ($canMoney)
                        <span class="cv-pill"><i style="background:#F7931E"></i>{{ takaFormat($revenue) }} ৳ / month</span>
                    @endif
                </div>
            </div>
            <div class="cv-tabs" role="tablist">
                <button class="cv-tab active" data-bs-toggle="pill" data-bs-target="#at-chart" id="chart-tab" type="button" role="tab"><i data-lucide="bar-chart-2"></i>Chart</button>
                <button class="cv-tab" data-bs-toggle="pill" data-bs-target="#at-table" id="table-tab" type="button" role="tab"><i data-lucide="table"></i>Table</button>
                @if ($canMoney)
                    <button class="cv-tab" data-bs-toggle="pill" data-bs-target="#at-commission" id="commission-tab" type="button" role="tab"><i data-lucide="lock"></i>Commission</button>
                @endif
            </div>
            <div class="tab-content cv-card-b">
                <div class="tab-pane fade show active" id="at-chart" role="tabpanel">
                    @if ($clients_by_package->isEmpty())
                        <div class="cv-empty"><i data-lucide="package-open"></i><b>No active clients on a package yet.</b></div>
                    @else
                        <div class="cv-chart" style="height:320px"><canvas id="clientsChart"></canvas></div>
                    @endif
                </div>
                <div class="tab-pane fade" id="at-table" role="tabpanel">
                    <div class="cv-table-wrap">
                        <table class="cv-table">
                            <thead><tr><th>Package</th><th class="r">Clients</th>@if ($canMoney)<th class="r">Monthly value</th>@endif</tr></thead>
                            <tbody>
                                @foreach ($clients_by_package as $pkg)
                                    <tr>
                                        <td><span class="cv-pkg">{{ $pkg->package }}</span></td>
                                        <td class="r num">{{ number_format($pkg->total_clients) }}</td>
                                        @if ($canMoney)<td class="r num strong">{{ takaFormat($pkg->total_amount) }} ৳</td>@endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td>Total</td><td class="r num">{{ number_format($Active_clients) }}</td>@if ($canMoney)<td class="r num">{{ takaFormat($revenue) }} ৳</td>@endif</tr></tfoot>
                        </table>
                    </div>
                </div>
                @if ($canMoney)
                    <div class="tab-pane fade" id="at-commission" role="tabpanel">
                        <div id="unlock-area" class="cv-lock">
                            <span class="cv-lock-ic"><i data-lucide="lock-keyhole"></i></span>
                            <b>Commission is password protected</b>
                            <p>Enter your account password to see commission by ISP.</p>
                            <button class="cv-btn is-primary" type="button" data-bs-toggle="modal" data-bs-target="#passwordModal"><i data-lucide="key-round"></i>Unlock commission</button>
                        </div>
                        <div id="protected-commission-chart" hidden>
                            <div class="cv-comm">
                                <div class="cv-chart" style="height:260px"><canvas id="commissionPieChart"></canvas></div>
                                <div class="cv-comm-box">
                                    <span class="cv-mini-label">Total monthly revenue (gross)</span>
                                    <div class="cv-big num">{{ takaFormat($total) }} ৳</div>
                                    <div id="commission-details"></div>
                                    <div id="commission-isp-table"></div>
                                </div>
                            </div>
                            <div class="cv-sub-h">Revenue and commission by ISP</div>
                            <div class="cv-chart" style="height:260px"><canvas id="ispRevenueComparisonChart"></canvas></div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @can('sms.send')
        <div class="cv-card">
            <div class="cv-card-h">
                <div>
                    <h2><i data-lucide="message-square-text"></i>SMS this month</h2>
                    <p>Daily sent and failed messages, {{ $now->format('F Y') }}.</p>
                </div>
                @can('sms.send')<a href="{{ route('sms_log') }}" class="cv-link">Logs <i data-lucide="arrow-right"></i></a>@endcan
            </div>
            <div class="cv-minis">
                <div><span class="cv-mini-label">Today</span><b class="num">{{ number_format($smsTodaySent ?? 0) }}</b></div>
                <div><span class="cv-mini-label">This month</span><b class="num">{{ number_format($smsMonthSent ?? 0) }}</b></div>
                <div><span class="cv-mini-label">Delivered</span><b class="num {{ ($smsDeliveryRate ?? 100) < 90 ? 'is-bad' : 'is-good' }}">{{ $smsDeliveryRate ?? 100 }}%</b></div>
            </div>
            <div class="cv-card-b"><div class="cv-chart" style="height:230px"><canvas id="smsTrendsChart"></canvas></div></div>
        </div>
        @endcan

        <div class="cv-card cv-span-3">
            <div class="cv-card-h">
                <div>
                    <h2><i data-lucide="trending-down"></i>Expired clients by month</h2>
                    <p>{{ $now->year }} compared with {{ $now->year - 1 }}.</p>
                </div>
                <div class="cv-pills">
                    <span class="cv-pill"><i style="background:#E5267B"></i>{{ $now->year }}: {{ number_format(array_sum($monthlyExpiresChartData['current'] ?? [])) }}</span>
                    <span class="cv-pill"><i style="background:#B7BED6"></i>{{ $now->year - 1 }}: {{ number_format(array_sum($monthlyExpiresChartData['previous'] ?? [])) }}</span>
                    <span class="cv-pill is-strong">This month: {{ number_format($thisMonthExpired) }}</span>
                </div>
            </div>
            <div class="cv-card-b"><div class="cv-chart" style="height:280px"><canvas id="expiredClientsChart"></canvas></div></div>
        </div>
    </div>

    {{-- ── NEEDS ATTENTION ──────────────────────────────────────────────── --}}
    <div class="cv-section-h" id="todaysExpiredClients">
        <h2>Needs attention</h2>
        <span>Clients to call, renew or collect from</span>
    </div>

    @php
        $lists = [
            ['title' => 'Expired today', 'tag' => 'Wired', 'icon' => 'calendar-x', 'tone' => 'coral', 'rows' => $expired_today, 'kind' => 'wired',
             'empty' => 'No wired client expired today.'],
            ['title' => 'Expired hotspot clients', 'tag' => 'Hotspot', 'icon' => 'wifi-off', 'tone' => 'orange', 'rows' => $expiredHotspotClients, 'kind' => 'hotspot',
             'empty' => 'Every hotspot account is active.'],
            ['title' => 'Postpaid expiring', 'tag' => 'Today / tomorrow', 'icon' => 'credit-card', 'tone' => 'brand', 'rows' => $expiredPostpaidClients, 'kind' => 'postpaid',
             'empty' => 'No postpaid client expires today or tomorrow.'],
            ['title' => 'Free ONU to collect', 'tag' => 'Expired', 'icon' => 'router', 'tone' => 'navy', 'rows' => $freeOnuExpiredClients, 'kind' => 'onu',
             'empty' => 'No free ONU is waiting to be collected.'],
        ];
        // hotspot accounts only for roles that work with hotspot
        if (!Gate::allows('hotspot.use')) {
            $lists = array_values(array_filter($lists, fn ($l) => $l['kind'] !== 'hotspot'));
        }
    @endphp
    <div class="cv-lists">
        @foreach ($lists as $l)
            @php [$c, $bg] = $tones[$l['tone']]; $n = $l['rows']->count(); @endphp
            <div class="cv-card cv-list" style="--c:{{ $c }};--bg:{{ $bg }}">
                <div class="cv-card-h">
                    <div class="cv-list-t">
                        <span class="cv-list-ic"><i data-lucide="{{ $l['icon'] }}"></i></span>
                        <div>
                            <h2>{{ $l['title'] }}</h2>
                            <p>{{ $l['tag'] }}</p>
                        </div>
                    </div>
                    <span class="cv-count {{ $n ? '' : 'is-zero' }}">{{ $n }}</span>
                </div>
                @if ($n)
                    <div class="cv-rows">
                        @foreach ($l['rows'] as $client)
                            @php
                                $phone = $client->contact ?? null;
                                if ($l['kind'] === 'hotspot') {
                                    $when = $client->expires_at ? \Carbon\Carbon::parse($client->expires_at) : null;
                                } else {
                                    $when = $client->expiration ? \Carbon\Carbon::parse($client->expiration) : null;
                                }
                                $initial = mb_strtoupper(mb_substr(trim((string) $client->name) ?: '?', 0, 1));
                            @endphp
                            <div class="cv-row">
                                <span class="cv-av">{{ $initial }}</span>
                                <div class="cv-row-main">
                                    @if ($l['kind'] === 'hotspot')
                                        <b>{{ $client->name }}</b>
                                    @else
                                        <a href="{{ route('clients.show', $client->id) }}"><b>{{ $client->name }}</b></a>
                                    @endif
                                    <small>
                                        @if ($l['kind'] !== 'hotspot' && $client->username)
                                            @if ($client->isp_panel_url ?? null)
                                                <a href="{{ $client->isp_panel_url }}" target="_blank" rel="noopener" class="cv-id">{{ $client->username }}</a>
                                            @else
                                                <span class="cv-id">{{ $client->username }}</span>
                                            @endif
                                        @endif
                                        @if ($l['kind'] === 'wired' && $client->package)· {{ $client->package }}@endif
                                        @if ($l['kind'] === 'postpaid' && $client->address)· {{ \Illuminate\Support\Str::limit($client->address, 28) }}@endif
                                        @if ($l['kind'] === 'onu')· ONU {{ $client->onu_serial ?: 'N/A' }}@endif
                                    </small>
                                </div>
                                <span class="cv-when" title="{{ $when ? $when->format('d M Y') : '' }}">{{ $when ? $when->format('d M') : '—' }}</span>
                                @if ($phone)
                                    <a href="tel:{{ $phone }}" class="cv-call" title="Call {{ $phone }}"><i data-lucide="phone"></i></a>
                                @else
                                    <span class="cv-call is-off" title="No phone number"><i data-lucide="phone-off"></i></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="cv-empty is-ok"><i data-lucide="check-circle-2"></i><b>{{ $l['empty'] }}</b></div>
                @endif
            </div>
        @endforeach
    </div>

    <p class="cv-foot">Figures are cached for 10 minutes{{ $lastUpdated ? ' · last client change ' . $lastUpdated : '' }}.</p>
</section>

{{-- ── CLIENT EXPIRY MODAL ──────────────────────────────────────────────── --}}
<div class="modal fade" id="clientExpiryModal" tabindex="-1" aria-labelledby="clientExpiryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content cv-modal">
            <div class="cv-modal-h">
                <div>
                    <h5 class="modal-title" id="clientExpiryModalLabel">Clients</h5>
                    <p id="clientExpiryModalSubtitle">Review the selected client list.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                @php
                    $expiryGroups = [
                        'tomorrow' => ['clients' => $expiring_soon, 'color' => '#E07B0B'],
                        'today' => ['clients' => $expired_today, 'color' => '#E0483F'],
                        'monthly' => ['clients' => $expired_this_month, 'color' => '#E5267B'],
                    ];
                @endphp
                @foreach ($expiryGroups as $group => $expiry)
                    <div class="dashboard-expiry-panel" data-expiry-panel="{{ $group }}" hidden>
                        @if ($expiry['clients']->count())
                            <div class="cv-table-wrap">
                                <table class="cv-table">
                                    <thead><tr><th>Name</th><th>Client ID</th><th>Contact</th><th>Address</th><th>Package</th><th>Expiry</th></tr></thead>
                                    <tbody>
                                        @foreach ($expiry['clients'] as $client)
                                            <tr>
                                                <td><a href="{{ route('clients.show', $client->id) }}" class="strong">{{ $client->name }}</a></td>
                                                <td><span class="cv-id">{{ $client->username }}</span></td>
                                                <td>@if ($client->contact)<a href="tel:{{ $client->contact }}">{{ $client->contact }}</a>@else — @endif</td>
                                                <td class="muted" style="min-width:160px">{{ $client->address ?: '—' }}</td>
                                                <td><span class="cv-pkg">{{ $client->package ?: '—' }}</span></td>
                                                <td class="strong" style="color:{{ $expiry['color'] }};white-space:nowrap">{{ $client->expiration ? \Carbon\Carbon::parse($client->expiration)->format('d M Y') : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="cv-empty is-ok"><i data-lucide="check-circle-2"></i><b>No clients in this list.</b></div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

@if ($canMoney)
{{-- ── PASSWORD MODAL ───────────────────────────────────────────────────── --}}
<div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content cv-modal">
            <div class="cv-modal-h is-dark">
                <div>
                    <h5 class="modal-title" id="passwordModalLabel">Unlock commission</h5>
                    <p>Enter your account password.</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form class="cv-modal-b" id="unlockForm" autocomplete="off">
                <input type="password" class="cv-input" id="accessPassword" placeholder="Your password" autocomplete="current-password" required>
                <div id="passwordError" class="cv-err" hidden></div>
                <div class="cv-modal-f">
                    <button type="button" class="cv-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cv-btn is-primary" id="checkPasswordBtn"><i data-lucide="unlock"></i>Unlock</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<style>
/* Dashboard in the Carnival landing-page style. Everything is scoped under .cv-dash / .cv-modal. */
.cv-dash, .cv-modal {
    --ink:#0F1B3D; --navy:#13224F; --muted:#5A6482; --line:#E6E8F1; --soft:#F6F7FB;
    --brand:#E5267B; --brand-d:#C21766; --orange:#F7931E; --yellow:#FFC93C; --sky:#1E6FD9; --green:#16A36A; --coral:#E0483F;
    --f-display:"Outfit","Segoe UI",system-ui,sans-serif;
    --f-body:"Plus Jakarta Sans","Segoe UI",system-ui,sans-serif;
    font-family:var(--f-body); color:var(--ink);
}
.cv-dash{display:grid;gap:22px;padding-bottom:28px}
.cv-dash h1,.cv-dash h2,.cv-modal h5{font-family:var(--f-display);letter-spacing:-.01em;color:var(--ink);margin:0}
.cv-dash .num{font-variant-numeric:tabular-nums}
.cv-dash [data-lucide]{width:18px;height:18px;flex:0 0 auto}
@media (prefers-reduced-motion:reduce){.cv-dash *,.cv-modal *{animation:none!important;transition:none!important}}

/* hero */
.cv-hero{position:relative;overflow:hidden;background:var(--navy);border-radius:22px;padding:30px 32px;display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:24px;align-items:center;color:#fff;animation:cvUp .6s cubic-bezier(.2,.7,.2,1) both}
.cv-splash{position:absolute;border-radius:50%;filter:blur(70px);opacity:.38;pointer-events:none}
.cv-hero-copy{position:relative;display:grid;gap:10px;min-width:0}
.cv-eyebrow{display:inline-flex;align-items:center;gap:10px;font-weight:700;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--yellow)}
.cv-eyebrow i{width:7px;height:7px;border-radius:50%;background:#FF5FA2;box-shadow:11px 0 0 var(--orange),22px 0 0 var(--yellow);margin-right:22px}
.cv-dash .cv-hero h1{color:#fff;font-size:clamp(26px,2.6vw,36px);font-weight:800}
.cv-hero-bn{font-family:"Hind Siliguri",sans-serif;font-weight:600;color:#FF8CC0;margin:0}
.cv-hero-sum{color:#C9D0E8;margin:0;font-size:15px;display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.cv-hero-sum b{color:#fff}
.cv-hero-sum .cv-hot{color:#FFC93C}
.cv-role{margin-left:6px;font-size:11.5px;font-weight:700;letter-spacing:.04em;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);border-radius:999px;padding:3px 10px;color:#fff}
.cv-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.cv-act{display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 15px;border-radius:12px;font-weight:700;font-size:14px;text-decoration:none!important;color:#fff!important;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);transition:background .25s,transform .3s cubic-bezier(.2,.7,.2,1)}
.cv-act:hover{background:rgba(255,255,255,.18);transform:translateY(-2px)}
.cv-act.is-primary{background:var(--brand);border-color:var(--brand);box-shadow:0 12px 24px -12px rgba(229,38,123,.9)}
.cv-act.is-primary:hover{background:var(--brand-d)}
.cv-act.is-ghost{background:transparent}
.cv-act [data-lucide]{width:16px;height:16px}
.cv-hero-art{position:relative;background:#fff;border-radius:18px;padding:8px;box-shadow:0 24px 48px -24px rgba(0,0,0,.7);transform:rotate(1.2deg)}
.cv-hero-art svg{display:block;width:100%;height:auto;overflow:visible}
@media (max-width:1100px){.cv-hero{grid-template-columns:1fr}.cv-hero-art{display:none}}
@media (max-width:600px){.cv-hero{padding:24px 20px}}

/* illustration motion (shared partial) */
.cv-hero-art .flow{stroke-dasharray:6 10;animation:cvFlow 1.2s linear infinite}
.cv-hero-art .wave{transform-origin:center;transform-box:fill-box;animation:cvWave 2.4s ease-out infinite;opacity:0}
.cv-hero-art .wave.w2{animation-delay:.8s}.cv-hero-art .wave.w3{animation-delay:1.6s}
.cv-hero-art .win{animation:cvBlink 4s ease-in-out infinite}
.cv-hero-art .win.d2{animation-delay:1.3s}.cv-hero-art .win.d3{animation-delay:2.4s}
.cv-hero-art .l-bn{display:none}
@keyframes cvFlow{to{stroke-dashoffset:-32}}
@keyframes cvWave{0%{opacity:0;transform:scale(.6)}30%{opacity:1}100%{opacity:0;transform:scale(1.25)}}
@keyframes cvBlink{50%{opacity:.55}}
@keyframes cvUp{from{opacity:.001;transform:translateY(14px)}to{opacity:1;transform:none}}

/* KPIs */
.cv-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:14px}
@media (max-width:1400px){.cv-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:640px){.cv-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
.cv-kpi{position:relative;display:grid;gap:4px;background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 16px 14px;text-decoration:none!important;color:var(--ink)!important;transition:transform .35s cubic-bezier(.2,.7,.2,1),box-shadow .35s,border-color .35s;animation:cvUp .6s cubic-bezier(.2,.7,.2,1) both}
.cv-kpi:nth-child(2){animation-delay:.04s}.cv-kpi:nth-child(3){animation-delay:.08s}.cv-kpi:nth-child(4){animation-delay:.12s}.cv-kpi:nth-child(5){animation-delay:.16s}.cv-kpi:nth-child(6){animation-delay:.2s}
.cv-kpi:hover{transform:translateY(-4px);border-color:transparent;box-shadow:0 18px 36px -20px rgba(15,27,61,.35)}
.cv-kpi:focus-visible{outline:3px solid var(--c);outline-offset:2px}
.cv-kpi-ic{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--bg);color:var(--c);margin-bottom:6px;transition:background .3s,color .3s}
.cv-kpi:hover .cv-kpi-ic{background:var(--c);color:#fff}
.cv-kpi-label{font-size:12.5px;font-weight:700;color:var(--muted)}
.cv-kpi-val{font:800 30px/1.05 var(--f-display);letter-spacing:-.02em;color:var(--ink);font-variant-numeric:tabular-nums}
.cv-kpi-val.is-text{font-size:22px;line-height:1.35}
.cv-kpi-sub{font-size:12px;color:#8A92AD}
.cv-kpi-go{position:absolute;right:14px;top:16px;color:#B7BED6;transition:color .3s,transform .3s}
.cv-kpi:hover .cv-kpi-go{color:var(--c);transform:translate(2px,-2px)}

/* cards */
.cv-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.cv-span-2{grid-column:span 2}.cv-span-3{grid-column:1 / -1}
@media (max-width:1200px){.cv-grid{grid-template-columns:1fr}.cv-span-2,.cv-span-3{grid-column:auto}}
.cv-card{background:#fff;border:1px solid var(--line);border-radius:20px;display:flex;flex-direction:column;min-width:0;overflow:hidden}
.cv-card-h{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px;padding:18px 20px 12px}
.cv-card-h h2{font-size:17px;font-weight:700;display:flex;align-items:center;gap:8px}
.cv-card-h h2 [data-lucide]{color:var(--brand)}
.cv-card-h p{margin:3px 0 0;color:var(--muted);font-size:13px}
.cv-card-b{padding:8px 20px 18px;flex:1}
.cv-chart{position:relative}
.cv-pills{display:flex;flex-wrap:wrap;gap:6px}
.cv-pill{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;font-weight:700;background:var(--soft);border:1px solid var(--line);border-radius:999px;padding:5px 11px;color:var(--ink)}
.cv-pill i{width:8px;height:8px;border-radius:50%}
.cv-pill.is-strong{background:#FDECF4;border-color:#F8C6DD;color:var(--brand-d)}
.cv-link{display:inline-flex;align-items:center;gap:6px;font-weight:700;font-size:13px;color:var(--sky)!important;text-decoration:none!important}
.cv-link [data-lucide]{width:15px;height:15px;transition:transform .25s}
.cv-link:hover [data-lucide]{transform:translateX(3px)}
.cv-tabs{display:flex;gap:4px;padding:0 20px 4px;border-bottom:1px solid var(--line)}
.cv-tab{display:inline-flex;align-items:center;gap:7px;border:0;background:none;padding:10px 12px;font:700 13.5px var(--f-body);color:var(--muted);border-bottom:2px solid transparent;margin-bottom:-5px;cursor:pointer;transition:color .2s,border-color .2s}
.cv-tab [data-lucide]{width:15px;height:15px}
.cv-tab:hover{color:var(--ink)}
.cv-tab.active{color:var(--brand);border-bottom-color:var(--brand)}
.cv-minis{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:0 20px}
.cv-minis div{background:var(--soft);border-radius:12px;padding:10px 12px;display:grid;gap:2px}
.cv-mini-label{font-size:11.5px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.05em}
.cv-minis b{font:800 20px/1.1 var(--f-display)}
.cv-minis b.is-good{color:var(--green)}.cv-minis b.is-bad{color:var(--coral)}

/* tables */
.cv-table-wrap{overflow:auto;max-height:min(60vh,520px)}
.cv-table{width:100%;border-collapse:separate;border-spacing:0;font-size:14px}
.cv-table th{position:sticky;top:0;background:var(--soft);font-size:11.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);padding:10px 14px;text-align:left;border-bottom:1px solid var(--line);z-index:1}
.cv-table td{padding:11px 14px;border-bottom:1px solid #F0F2F8;vertical-align:middle;color:var(--ink)}
.cv-table tbody tr{transition:background .2s}
.cv-table tbody tr:hover{background:#FBFBFE}
.cv-table tfoot td{font-weight:800;background:var(--soft);border-bottom:0}
.cv-table .r{text-align:right}
.cv-table .strong{font-weight:700;color:var(--ink)}
.cv-table .muted{color:var(--muted)}
.cv-table a{color:var(--ink);text-decoration:none}
.cv-table a:hover{color:var(--brand)}
.cv-pkg{display:inline-block;font-size:12.5px;font-weight:700;background:#FDECF4;color:var(--brand-d);border-radius:8px;padding:3px 9px}
.cv-id{font-family:"SFMono-Regular",Consolas,monospace;font-size:12.5px;font-weight:700;color:var(--sky);text-decoration:none}
a.cv-id:hover{text-decoration:underline}

/* commission */
.cv-lock{display:grid;justify-items:center;text-align:center;gap:8px;padding:40px 16px}
.cv-lock-ic{width:58px;height:58px;border-radius:18px;display:grid;place-items:center;background:linear-gradient(135deg,var(--brand),var(--orange));color:#fff;box-shadow:0 14px 28px -14px rgba(229,38,123,.9);margin-bottom:6px}
.cv-lock-ic [data-lucide]{width:26px;height:26px}
.cv-lock p{color:var(--muted);margin:0 0 8px}
.cv-comm{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);gap:20px;align-items:center}
@media (max-width:800px){.cv-comm{grid-template-columns:1fr}}
.cv-comm-box{background:var(--soft);border-radius:16px;padding:20px;display:grid;gap:10px}
.cv-big{font:800 32px/1.1 var(--f-display);color:var(--ink)}
.cv-sub-h{font:700 15px var(--f-display);margin:22px 0 8px;color:var(--ink)}
.cv-split{display:flex;justify-content:space-between;align-items:center;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;font-weight:700}
.cv-split.is-c{color:var(--green)}.cv-split.is-r{color:var(--navy)}

/* buttons */
.cv-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:42px;padding:0 18px;border-radius:12px;border:1.5px solid var(--line);background:#fff;color:var(--ink);font:700 14px var(--f-body);cursor:pointer;transition:all .25s}
.cv-btn:hover{border-color:#B7BED6}
.cv-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 12px 24px -12px rgba(229,38,123,.9)}
.cv-btn.is-primary:hover{background:var(--brand-d);border-color:var(--brand-d)}
.cv-btn [data-lucide]{width:16px;height:16px}

/* attention lists */
.cv-section-h{display:flex;flex-wrap:wrap;align-items:baseline;gap:12px;margin-top:6px}
.cv-section-h h2{font-size:22px;font-weight:800}
.cv-section-h span{color:var(--muted);font-size:14px}
.cv-lists{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
@media (max-width:1000px){.cv-lists{grid-template-columns:1fr}}
.cv-list .cv-card-h{align-items:center;border-bottom:1px solid var(--line);padding-bottom:14px}
.cv-list-t{display:flex;gap:12px;align-items:center}
.cv-list-ic{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:var(--bg);color:var(--c)}
.cv-list .cv-card-h p{margin:0}
.cv-count{min-width:36px;height:36px;padding:0 10px;border-radius:12px;display:grid;place-items:center;background:var(--c);color:#fff;font:800 16px var(--f-display)}
.cv-count.is-zero{background:var(--soft);color:#8A92AD}
.cv-rows{max-height:340px;overflow-y:auto;padding:6px 8px 8px}
.cv-row{display:grid;grid-template-columns:36px minmax(0,1fr) auto 36px;gap:12px;align-items:center;padding:9px 10px;border-radius:12px;transition:background .2s}
.cv-row:hover{background:var(--soft)}
.cv-av{width:36px;height:36px;border-radius:11px;display:grid;place-items:center;background:var(--bg);color:var(--c);font:800 15px var(--f-display)}
.cv-row-main{min-width:0;display:grid}
.cv-row-main b{font-weight:700;font-size:14.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--ink)}
.cv-row-main a{text-decoration:none;min-width:0}
.cv-row-main a:hover b{color:var(--brand)}
.cv-row-main small{color:var(--muted);font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cv-when{font-weight:800;font-size:13px;color:var(--c);white-space:nowrap}
.cv-call{width:36px;height:36px;border-radius:11px;display:grid;place-items:center;background:#E8F7EF;color:var(--green);transition:background .25s,color .25s,transform .25s}
.cv-call:hover{background:var(--green);color:#fff;transform:scale(1.06)}
.cv-call.is-off{background:var(--soft);color:#B7BED6}
.cv-call [data-lucide]{width:16px;height:16px}
.cv-empty{display:grid;justify-items:center;gap:8px;text-align:center;padding:36px 16px;color:var(--muted)}
.cv-empty [data-lucide]{width:34px;height:34px;color:#B7BED6}
.cv-empty.is-ok [data-lucide]{color:var(--green)}
.cv-empty b{color:var(--ink);font-weight:700}
.cv-foot{color:#8A92AD;font-size:12.5px;margin:0;text-align:center}

/* modals */
.cv-modal{border:0;border-radius:20px;overflow:hidden;box-shadow:0 30px 80px -24px rgba(15,27,61,.5)}
.cv-modal-h{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:18px 22px;border-bottom:1px solid var(--line)}
.cv-modal-h h5{font-size:18px;font-weight:800}
.cv-modal-h p{margin:2px 0 0;color:var(--muted);font-size:13.5px}
.cv-modal-h.is-dark{background:var(--navy);border-bottom:0}
.cv-modal-h.is-dark h5{color:#fff}.cv-modal-h.is-dark p{color:#B9C1DC}
.cv-modal-b{padding:20px 22px;display:grid;gap:12px}
.cv-modal-f{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}
.cv-input{height:46px;border:1.5px solid var(--line);border-radius:12px;padding:0 14px;font:500 15px var(--f-body);width:100%;background:var(--soft);transition:border-color .2s,box-shadow .2s,background .2s}
.cv-input:focus{outline:none;border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
.cv-err{color:var(--coral);font-size:13px;font-weight:600}
.cv-modal .cv-table-wrap{max-height:none}

/* Ask AI */
.cv-ask{margin-bottom:18px;padding:18px 20px;gap:12px;overflow:visible;background:linear-gradient(135deg,#fff 0%,#fff 60%,rgba(122,77,224,.05) 100%);border-color:rgba(122,77,224,.22)}
.cv-ask-h{display:flex;gap:12px;align-items:center}
.cv-ask-ic{width:42px;height:42px;flex:none;border-radius:13px;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#7A4DE0,#E5267B);box-shadow:0 10px 22px -12px rgba(229,38,123,.9)}
.cv-ask-h h2{font-size:17px;font-weight:700;margin:0}
.cv-ask-h p{margin:2px 0 0;color:var(--muted);font-size:13px}
.cv-ask-form{display:flex;gap:8px}
.cv-ask-form input{flex:1;min-width:0;height:48px;border:1.5px solid var(--line);border-radius:14px;padding:0 16px;font:500 15px var(--f-body);background:var(--soft);transition:border-color .2s,box-shadow .2s,background .2s}
.cv-ask-form input:focus{outline:none;border-color:#7A4DE0;background:#fff;box-shadow:0 0 0 4px rgba(122,77,224,.12)}
.cv-ask-form button{height:48px;padding:0 20px;border:0;border-radius:14px;color:#fff;font-weight:700;display:inline-flex;align-items:center;gap:8px;background:linear-gradient(90deg,#7A4DE0,#E5267B);box-shadow:0 12px 24px -14px rgba(229,38,123,.95)}
.cv-ask-form button[disabled]{opacity:.7}
.cv-ask-form button svg{width:16px;height:16px}
.cv-ask-chips{display:flex;flex-wrap:wrap;gap:6px}
.cv-ask-chip{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;color:var(--muted);transition:border-color .2s,color .2s}
.cv-ask-chip:hover{border-color:#7A4DE0;color:#7A4DE0}
.cv-ask-out{border-radius:14px;background:var(--soft);border:1px solid var(--line);padding:14px 16px;font-size:14.5px;line-height:1.6;white-space:pre-line;animation:cvAskIn .35s ease both}
.cv-ask-out .cv-ask-q{display:block;font-size:12.5px;font-weight:700;color:var(--muted);margin-bottom:6px;white-space:normal}
.cv-ask-out.is-bad{background:#FFF4E5;border-color:#FFD9A8;color:#9A5300}
.cv-ask-out .cv-ask-dots{display:inline-flex;gap:4px}
.cv-ask-out .cv-ask-dots i{width:7px;height:7px;border-radius:50%;background:#7A4DE0;animation:cvAskDot 1s infinite ease-in-out}
.cv-ask-out .cv-ask-dots i:nth-child(2){animation-delay:.15s}.cv-ask-out .cv-ask-dots i:nth-child(3){animation-delay:.3s}
@keyframes cvAskIn{from{opacity:.001;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes cvAskDot{0%,80%,100%{opacity:.25;transform:scale(.8)}40%{opacity:1;transform:none}}
@media (max-width:640px){.cv-ask-form button span{display:none}}
</style>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="https://unpkg.com/lucide@0.460.0/dist/umd/lucide.min.js"></script>
<script>
// Ask AI box: question -> /dashboard/ask -> short answer + follow-up chips
(function () {
    var box = document.getElementById('cvAsk');
    if (!box) { return; }
    var form = document.getElementById('cvAskForm'), input = document.getElementById('cvAskQ');
    var btn = document.getElementById('cvAskBtn'), out = document.getElementById('cvAskOut'), chips = document.getElementById('cvAskChips');
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function setChips(list) {
        chips.innerHTML = '';
        list.forEach(function (q) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'cv-ask-chip'; b.textContent = q;
            chips.appendChild(b);
        });
    }
    chips.addEventListener('click', function (e) {
        var b = e.target.closest('.cv-ask-chip');
        if (b) { input.value = b.textContent; ask(); }
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); ask(); });

    function ask() {
        var q = input.value.trim();
        if (q.length < 3 || btn.disabled) { input.focus(); return; }
        btn.disabled = true;
        out.hidden = false;
        out.className = 'cv-ask-out';
        out.innerHTML = '<span class="cv-ask-q">' + esc(q) + '</span><span class="cv-ask-dots"><i></i><i></i><i></i></span>';
        fetch(box.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ question: q })
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok || !res.j.ok) { throw new Error(res.j.message || (res.j.errors && Object.values(res.j.errors)[0][0]) || 'failed'); }
            out.innerHTML = '<span class="cv-ask-q">' + esc(q) + '</span>' + esc(res.j.answer);
            if (res.j.follow_ups && res.j.follow_ups.length) { setChips(res.j.follow_ups); }
        }).catch(function (e) {
            out.className = 'cv-ask-out is-bad';
            out.textContent = e.message && e.message !== 'failed' ? e.message : 'AI could not answer right now.';
        }).finally(function () { btn.disabled = false; });
    }
})();

(function () {
    if (window.lucide) lucide.createIcons();

    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var C = { brand:'#E5267B', brandSoft:'rgba(229,38,123,.14)', orange:'#F7931E', navy:'#13224F', sky:'#1E6FD9', green:'#16A36A', coral:'#E0483F', grey:'#B7BED6', muted:'#8A92AD', grid:'rgba(19,34,79,.06)' };
    if (window.Chart) {
        Chart.defaults.font.family = '"Plus Jakarta Sans","Segoe UI",system-ui,sans-serif';
        Chart.defaults.color = C.muted;
        Chart.defaults.animation.duration = reduce ? 0 : 900;
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.pointStyle = 'circle';
        Chart.defaults.plugins.legend.labels.boxWidth = 8;
        Chart.defaults.plugins.legend.labels.font = { size: 12, weight: '600' };
        Object.assign(Chart.defaults.plugins.tooltip, { backgroundColor: 'rgba(15,27,61,.94)', padding: 12, cornerRadius: 12, boxPadding: 5, titleFont: { size: 13, weight: '700' } });
    }
    var taka = function (v) { return '৳ ' + Number(v || 0).toLocaleString(); };

    // KPI numbers count up from zero (the real number is already in the HTML)
    if (!reduce) {
        document.querySelectorAll('.cv-kpi-val[data-count]').forEach(function (el) {
            var end = parseInt(el.dataset.count, 10) || 0;
            if (end < 2) return;
            var t0 = null, dur = 900;
            function step(t) {
                if (!t0) t0 = t;
                var p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3);
                el.textContent = Math.round(end * e).toLocaleString();
                if (p < 1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        });
    }

    // Expiry lists in one modal
    var expiryModal = document.getElementById('clientExpiryModal');
    if (expiryModal) {
        var copy = {
            tomorrow: ['Expiring tomorrow', 'Their connection ends tomorrow. A reminder call today helps.'],
            today: ['Expired today', 'Their connection ended today.'],
            monthly: ['Expired this month', 'Clients whose connection ended this month.']
        };
        expiryModal.addEventListener('show.bs.modal', function (ev) {
            var group = (ev.relatedTarget && ev.relatedTarget.dataset.expiryGroup) || 'today';
            var c = copy[group] || copy.today;
            document.getElementById('clientExpiryModalLabel').textContent = c[0];
            document.getElementById('clientExpiryModalSubtitle').textContent = c[1];
            expiryModal.querySelectorAll('[data-expiry-panel]').forEach(function (p) { p.hidden = p.dataset.expiryPanel !== group; });
        });
    }

    // 1. Clients by package
    var clientsEl = document.getElementById('clientsChart');
    if (clientsEl && window.Chart) {
        var ctx = clientsEl.getContext('2d');
        var bar = ctx.createLinearGradient(0, 0, 0, 320);
        bar.addColorStop(0, 'rgba(229,38,123,.95)');
        bar.addColorStop(1, 'rgba(229,38,123,.35)');
        var area = ctx.createLinearGradient(0, 0, 0, 320);
        area.addColorStop(0, 'rgba(247,147,30,.22)');
        area.addColorStop(1, 'rgba(247,147,30,0)');
        var showMoney = @json($canMoney);
        var datasets = [{
            label: 'Active clients', data: @json($clients_by_package->pluck('total_clients')),
            backgroundColor: bar, hoverBackgroundColor: C.brand, borderRadius: 10, borderSkipped: false, maxBarThickness: 46, order: 2
        }];
        if (showMoney) {
            datasets.push({
                label: 'Monthly value (৳)', data: @json($clients_by_package->pluck('total_amount')),
                type: 'line', yAxisID: 'y1', order: 1, fill: true, tension: .4,
                borderColor: C.orange, backgroundColor: area, borderWidth: 2.5,
                pointBackgroundColor: C.orange, pointBorderColor: '#fff', pointBorderWidth: 2, pointRadius: 4, pointHoverRadius: 7
            });
        }
        var scales = {
            y: { beginAtZero: true, border: { display: false }, grid: { color: C.grid }, ticks: { precision: 0 } },
            x: { grid: { display: false }, border: { display: false }, ticks: { font: { weight: '600' }, color: '#5A6482', maxRotation: 30 } }
        };
        if (showMoney) {
            scales.y1 = { beginAtZero: true, position: 'right', border: { display: false }, grid: { drawOnChartArea: false }, ticks: { color: C.orange, callback: taka } };
        }
        var clientsChart = new Chart(ctx, {
            type: 'bar',
            data: { labels: @json($clients_by_package->pluck('package')), datasets: datasets },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: scales,
                plugins: { legend: { position: 'top', align: 'end' }, tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + (c.dataset.yAxisID === 'y1' ? taka(c.raw) : Number(c.raw).toLocaleString()); } } } }
            }
        });
        document.getElementById('chart-tab')?.addEventListener('shown.bs.tab', function () { clientsChart.resize(); });
    }

    // 2. Expired clients by month
    var expEl = document.getElementById('expiredClientsChart');
    if (expEl && window.Chart) {
        var ectx = expEl.getContext('2d');
        var cur = ectx.createLinearGradient(0, 0, 0, 280);
        cur.addColorStop(0, 'rgba(229,38,123,.9)');
        cur.addColorStop(1, 'rgba(247,147,30,.55)');
        var thisMonth = new Date().getMonth();
        new Chart(ectx, {
            type: 'bar',
            data: {
                labels: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
                datasets: [
                    { label: '{{ $now->year }}', data: @json($monthlyExpiresChartData['current']), backgroundColor: cur, borderRadius: 8, borderSkipped: false, maxBarThickness: 26 },
                    { label: '{{ $now->year - 1 }}', data: @json($monthlyExpiresChartData['previous']), backgroundColor: 'rgba(183,190,214,.55)', hoverBackgroundColor: C.grey, borderRadius: 8, borderSkipped: false, maxBarThickness: 26 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'top', align: 'end' }, tooltip: { callbacks: { title: function (i) { return i[0].label + ' · expired clients'; }, label: function (c) { return ' ' + c.dataset.label + ': ' + c.raw; } } } },
                scales: {
                    y: { beginAtZero: true, border: { display: false }, grid: { color: C.grid }, ticks: { precision: 0 } },
                    x: { grid: { display: false }, border: { display: false }, ticks: { font: function (c) { return { weight: c.index === thisMonth ? '800' : '600' }; }, color: function (c) { return c.index === thisMonth ? C.brand : '#5A6482'; } } }
                }
            }
        });
    }

    // 3. SMS this month
    var smsEl = document.getElementById('smsTrendsChart');
    if (smsEl && window.Chart) {
        var sctx = smsEl.getContext('2d');
        var sg = sctx.createLinearGradient(0, 0, 0, 230);
        sg.addColorStop(0, 'rgba(30,111,217,.25)');
        sg.addColorStop(1, 'rgba(30,111,217,0)');
        new Chart(sctx, {
            type: 'line',
            data: {
                labels: @json($smsChartData['labels'] ?? []),
                datasets: [
                    { label: 'Sent', data: @json($smsChartData['sent'] ?? []), borderColor: C.sky, backgroundColor: sg, fill: true, tension: .4, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 6, pointBackgroundColor: C.sky, pointBorderColor: '#fff', pointBorderWidth: 2 },
                    { label: 'Failed', data: @json($smsChartData['failed'] ?? []), borderColor: C.coral, backgroundColor: 'transparent', tension: .4, borderWidth: 2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 5, pointBackgroundColor: C.coral }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'top', align: 'end' } },
                scales: {
                    y: { beginAtZero: true, border: { display: false }, grid: { color: C.grid }, ticks: { precision: 0 } },
                    x: { grid: { display: false }, border: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 8, maxRotation: 0 } }
                }
            }
        });
    }

    @if ($canMoney)
    // Commission: only after the password check
    var totalRevenue = @json($total ?? 0);
    var selectedIspCode = @json($selectedIspCode ?? '');
    var revenueByIsp = @json($revenue_by_isp ?? []);

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function money(v) { return '৳ ' + Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }); }

    function showCommission(data) {
        var pct = Number(data.commissionPercentage ?? 40), rest = 100 - pct;
        var el = document.getElementById('commissionPieChart');
        if (el._chart) el._chart.destroy();
        el._chart = new Chart(el.getContext('2d'), {
            type: 'doughnut',
            data: { labels: [pct + '% commission', rest + '% remaining'], datasets: [{ data: [data.commissionAmount, data.remainingAmount], backgroundColor: [C.green, C.brand], borderColor: '#fff', borderWidth: 4, hoverOffset: 8 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: function (c) { return ' ' + c.label + ': ' + money(c.parsed); } } } } }
        });
        document.getElementById('commission-details').innerHTML =
            '<div class="cv-split is-c"><span>' + pct + '% commission</span><span>' + money(data.commissionAmount) + '</span></div>' +
            '<div class="cv-split is-r"><span>' + rest + '% remaining</span><span>' + money(data.remainingAmount) + '</span></div>';
        if (revenueByIsp.length) {
            var rows = revenueByIsp.map(function (r) {
                return '<tr><td>' + esc(r.isp_name || r.isp_code) + '</td><td class="r num">' + money(r.total_amount) + '</td><td class="r num strong">' + money(r.commission_amount) + '</td></tr>';
            }).join('');
            document.getElementById('commission-isp-table').innerHTML =
                '<div class="cv-table-wrap"><table class="cv-table"><thead><tr><th>ISP</th><th class="r">Revenue</th><th class="r">Commission</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
            var bEl = document.getElementById('ispRevenueComparisonChart');
            if (bEl._chart) bEl._chart.destroy();
            bEl._chart = new Chart(bEl.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: revenueByIsp.map(function (r) { return r.isp_name || r.isp_code || 'ISP'; }),
                    datasets: [
                        { label: 'Revenue', data: revenueByIsp.map(function (r) { return Number(r.total_amount || 0); }), backgroundColor: C.navy, borderRadius: 8, maxBarThickness: 34 },
                        { label: 'Commission', data: revenueByIsp.map(function (r) { return Number(r.commission_amount || 0); }), backgroundColor: C.green, borderRadius: 8, maxBarThickness: 34 }
                    ]
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top', align: 'end' }, tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + money(c.parsed.y); } } } },
                    scales: { y: { beginAtZero: true, border: { display: false }, grid: { color: C.grid }, ticks: { callback: taka } }, x: { grid: { display: false }, border: { display: false } } } }
            });
        }
        if (window.lucide) lucide.createIcons();
    }

    var pwModal = document.getElementById('passwordModal');
    pwModal?.addEventListener('shown.bs.modal', function () { document.getElementById('accessPassword').focus(); });
    document.getElementById('unlockForm')?.addEventListener('submit', function (e) {
        e.preventDefault();
        var input = document.getElementById('accessPassword'), err = document.getElementById('passwordError'), btn = document.getElementById('checkPasswordBtn');
        err.hidden = true;
        if (!input.value) { err.textContent = 'Type your password first.'; err.hidden = false; return; }
        btn.disabled = true;
        fetch('/api/check-master-password', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
            body: JSON.stringify({ password: input.value, totalRevenue: totalRevenue, isp_code: selectedIspCode })
        })
        .then(function (r) { return r.json().catch(function () { return { success: false, message: r.status === 429 ? 'Too many tries. Wait a minute and try again.' : 'Could not check the password.' }; }); })
        .then(function (data) {
            if (data.success) {
                bootstrap.Modal.getInstance(pwModal)?.hide();
                input.value = '';
                document.getElementById('unlock-area').hidden = true;
                document.getElementById('protected-commission-chart').hidden = false;
                showCommission(data);
            } else {
                err.textContent = data.message || 'That password is not correct.';
                err.hidden = false;
                input.select();
            }
        })
        .catch(function () { err.textContent = 'Could not reach the server. Check the connection and try again.'; err.hidden = false; })
        .finally(function () { btn.disabled = false; });
    });
    @endif
})();
</script>
@endsection

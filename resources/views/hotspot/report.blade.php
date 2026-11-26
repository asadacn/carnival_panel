@extends('layouts.app')
@section('title')
    Hotspot Report
@endsection
@section('content')
@php
    $taka = fn ($v) => '৳' . number_format((float) $v);
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $maxTrend = max(1, max(array_column($trend, 'total')));
    $delta = $prev && $prev['total'] > 0 ? round(($total - $prev['total']) * 100 / $prev['total']) : null;
    $days = $from->daysInMonth;
    $maxDay = max(1, $daily ? max($daily) : 1);
    $isCurrent = $from->isSameMonth(now());
@endphp
<section class="section hr-page">
    <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 cv-band">
        <h1 class="page-title-heading"><span class="page-title-icon"><i class="fas fa-chart-bar"></i></span> Hotspot Report</h1>
        <div class="d-flex gap-2 align-items-center">
            <form method="GET" action="{{ route('hotspot.report') }}" class="m-0">
                <select name="month" class="form-select" onchange="this.form.submit()" aria-label="Month">
                    @foreach($months as $m)
                        <option value="{{ $m->format('Y-m') }}" {{ $m->isSameMonth($from) ? 'selected' : '' }}>{{ $m->format('F Y') }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('hotspot.report.csv', ['month' => $from->format('Y-m')]) }}" class="btn btn-light border shadow-sm text-nowrap"><i class="fas fa-file-csv me-1 text-success"></i> Excel (CSV)</a>
        </div>
    </div>

    <div class="hr-kpis">
        <div class="hr-kpi hr-kpi-main">
            <span>Collected in {{ $from->format('F') }}{{ $isCurrent ? ' so far' : '' }}</span>
            <b>{{ $taka($total) }}</b>
            <small>{{ $count }} renewal{{ $count == 1 ? '' : 's' }} from {{ $renewedClients }} client{{ $renewedClients == 1 ? '' : 's' }}
                @if($delta !== null) · <span class="{{ $delta >= 0 ? 'hr-up' : 'hr-down' }}"><i class="fas fa-arrow-{{ $delta >= 0 ? 'up' : 'down' }}"></i> {{ abs($delta) }}%</span> vs {{ $prev['month']->format('F') }}@endif
            </small>
        </div>
        <div class="hr-kpi"><span>New clients</span><b>{{ $newClients->count() }}</b><small>joined this month</small></div>
        <div class="hr-kpi"><span>To win back</span><b class="{{ $lapsed->count() ? 'text-danger' : '' }}">{{ $lapsed->count() }}</b><small>ended this month, not renewed</small></div>
        <div class="hr-kpi"><span>Online now</span><b>{{ $activeNow }}</b><small>{{ $extensions }} pay-later given this month</small></div>
        <div class="hr-kpi"><span>Data used</span><b>{{ $human($usageTotal) }}</b><small>all linked devices</small></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="hr-card">
                <div class="hr-card-head"><h2>Last 12 months</h2><small>collections per month</small></div>
                <div class="hr-trend">
                    @foreach($trend as $i => $t)
                        @php $h = $t['total'] > 0 ? max(4, round($t['total'] * 100 / $maxTrend)) : 0; $sel = $t['month']->isSameMonth($from); @endphp
                        <a href="{{ route('hotspot.report', ['month' => $t['month']->format('Y-m')]) }}" class="hr-bar {{ $sel ? 'is-sel' : '' }}" title="{{ $t['month']->format('F Y') }}: {{ $taka($t['total']) }} · {{ $t['count'] }} renewals">
                            <span class="hr-bar-val">{{ $t['total'] >= 1000 ? round($t['total'] / 1000, 1) . 'k' : ($t['total'] ? (int) $t['total'] : '') }}</span>
                            <span class="hr-bar-fill" style="--h: {{ $h }}%; --i: {{ $i }}"></span>
                            <span class="hr-bar-lbl">{{ $t['month']->format('M') }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="hr-card mt-4">
                <div class="hr-card-head"><h2>Day by day</h2><small>{{ $from->format('F Y') }}</small></div>
                <div class="hr-days">
                    @for($d = 1; $d <= $days; $d++)
                        @php $date = $from->copy()->day($d); $v = $daily[$date->toDateString()] ?? 0; @endphp
                        <span class="hr-day {{ $date->isFuture() ? 'is-future' : '' }}" title="{{ $date->format('d M') }}: {{ $taka($v) }}">
                            <span style="--h: {{ $v ? max(6, round($v * 100 / $maxDay)) : 0 }}%"></span>
                        </span>
                    @endfor
                </div>
                <div class="hr-days-axis"><span>1</span><span>{{ (int) ceil($days / 2) }}</span><span>{{ $days }}</span></div>
            </div>

            <div class="row g-4 mt-0">
                <div class="col-md-6">
                    <div class="hr-card h-100">
                        <div class="hr-card-head"><h2>To win back</h2><small>{{ $lapsed->count() }}</small></div>
                        @forelse($lapsed->take(10) as $c)
                            <div class="hr-row">
                                <a href="{{ route('hotspotClients.show', $c->id) }}">{{ $c->name }}</a>
                                <span class="text-muted small">ended {{ $c->expires_at->format('d M') }}</span>
                            </div>
                        @empty
                            <div class="hr-empty"><i class="fas fa-check-circle"></i> Everyone renewed.</div>
                        @endforelse
                        @if($lapsed->count() > 10)<div class="small text-muted mt-2">+{{ $lapsed->count() - 10 }} more</div>@endif
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="hr-card h-100">
                        <div class="hr-card-head"><h2>New clients</h2><small>{{ $newClients->count() }}</small></div>
                        @forelse($newClients->take(10) as $c)
                            <div class="hr-row">
                                <a href="{{ route('hotspotClients.show', $c->id) }}">{{ $c->name }}</a>
                                <span class="text-muted small">{{ $c->created_at->format('d M') }} · {{ $c->speedLabel() }}</span>
                            </div>
                        @empty
                            <div class="hr-empty"><i class="fas fa-user-plus"></i> No new client this month.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="hr-card">
                <div class="hr-card-head"><h2>By payment method</h2></div>
                @foreach(\App\Models\HotspotPayment::METHODS as $key => $label)
                    @continue(!isset($byMethod[$key]))
                    @php $share = $total > 0 ? round($byMethod[$key]['total'] * 100 / $total) : 0; @endphp
                    <div class="hr-method">
                        <div class="d-flex justify-content-between"><b>{{ $label }}</b><span>{{ $taka($byMethod[$key]['total']) }} <small class="text-muted">· {{ $byMethod[$key]['count'] }}</small></span></div>
                        <div class="hr-meter"><span style="width: {{ $share }}%"></span></div>
                    </div>
                @endforeach
                @if(!$byMethod)<div class="hr-empty"><i class="fas fa-receipt"></i> No payments this month.</div>@endif
            </div>

            <div class="hr-card mt-4">
                <div class="hr-card-head"><h2>Top payers</h2></div>
                @forelse($topPayers as $p)
                    <div class="hr-row">
                        <span>{{ $p->client ? $p->client->name : 'Deleted client' }}</span>
                        <b>{{ $taka($p->t) }}</b>
                    </div>
                @empty
                    <div class="hr-empty"><i class="fas fa-receipt"></i> No payments this month.</div>
                @endforelse
            </div>

            <div class="hr-card mt-4">
                <div class="hr-card-head"><h2>Top data users</h2><small>{{ $from->format('F') }}</small></div>
                @forelse($topUsers as $u)
                    <div class="hr-row">
                        @php $cl = $names[$u->hotspot_client_id] ?? null; @endphp
                        @if($cl && !$cl->trashed())<a href="{{ route('hotspotClients.show', $cl->id) }}#usage">{{ $cl->name }}</a>@else<span>{{ $cl ? $cl->name : 'Unknown' }}</span>@endif
                        <b>{{ $human($u->b) }}</b>
                    </div>
                @empty
                    <div class="hr-empty"><i class="fas fa-database"></i> No data counted this month.</div>
                @endforelse
            </div>
        </div>
    </div>
</section>

<style>
    .hr-page { --ink:#0f172a; --muted:#64748b; --line:#eef1f6; }
    .hr-kpis { display:grid; grid-template-columns: 2fr repeat(4, minmax(0,1fr)); gap:1rem; margin-bottom:1.4rem; }
    @media (max-width: 1199px) { .hr-kpis { grid-template-columns: repeat(2, minmax(0,1fr)); } .hr-kpi-main { grid-column: 1 / -1; } }
    .hr-kpi { background:#fff; border:1px solid var(--line); border-radius:18px; padding:1rem 1.15rem; display:flex; flex-direction:column; }
    .hr-kpi span { font-size:.78rem; font-weight:700; color:var(--muted); }
    .hr-kpi b { font-size:1.55rem; font-weight:800; color:var(--ink); font-variant-numeric: tabular-nums; }
    .hr-kpi small { color:var(--muted); font-size:.76rem; }
    .hr-kpi-main { background:linear-gradient(135deg,#A3125A,#E5267B 60%,#22d3ee); border:0; color:#fff; box-shadow:0 14px 32px rgba(194, 23, 102,.22); }
    .hr-kpi-main span, .hr-kpi-main small { color:rgba(255,255,255,.85); }
    .hr-kpi-main b { color:#fff; font-size:2rem; }
    .hr-up { color:#bbf7d0; font-weight:700; } .hr-down { color:#fecaca; font-weight:700; }
    .hr-card { background:#fff; border:1px solid var(--line); border-radius:20px; padding:1.2rem 1.3rem; }
    .hr-card-head { display:flex; justify-content:space-between; align-items:baseline; margin-bottom:.8rem; }
    .hr-card-head h2 { font-size:1rem; font-weight:800; color:var(--ink); margin:0; }
    .hr-card-head small { color:var(--muted); }
    .hr-trend { display:grid; grid-template-columns: repeat(12, minmax(0,1fr)); gap:.5rem; height:210px; align-items:end; }
    .hr-bar { display:flex; flex-direction:column; align-items:center; justify-content:flex-end; height:100%; text-decoration:none !important; gap:.3rem; }
    .hr-bar-fill { width:100%; max-width:42px; height:var(--h); min-height:2px; border-radius:10px 10px 4px 4px; background:#F8C6DD; transform-origin:bottom;
        animation: hrGrow .7s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i) * 40ms); transition: background .2s; }
    .hr-bar:hover .hr-bar-fill { background:#EE6FA9; }
    .hr-bar.is-sel .hr-bar-fill { background:linear-gradient(180deg,#E5267B,#A3125A); box-shadow:0 8px 18px rgba(194, 23, 102,.3); }
    .hr-bar-val { font-size:.68rem; font-weight:700; color:var(--muted); }
    .hr-bar.is-sel .hr-bar-val { color:#A3125A; }
    .hr-bar-lbl { font-size:.72rem; color:var(--muted); font-weight:600; }
    @keyframes hrGrow { from { transform: scaleY(0); } }
    .hr-days { display:flex; gap:3px; height:110px; align-items:end; }
    .hr-day { flex:1; height:100%; display:flex; align-items:flex-end; border-radius:4px; background:#f8fafc; }
    .hr-day span { display:block; width:100%; height:var(--h); background:#34d399; border-radius:4px; transition: background .2s; }
    .hr-day:hover span { background:#059669; }
    .hr-day.is-future { opacity:.4; }
    .hr-days-axis { display:flex; justify-content:space-between; font-size:.7rem; color:var(--muted); margin-top:.3rem; }
    .hr-row { display:flex; justify-content:space-between; gap:.75rem; padding:.45rem 0; border-bottom:1px solid #f4f6fa; font-size:.88rem; }
    .hr-row:last-child { border-bottom:0; }
    .hr-row a { font-weight:700; color:var(--ink); text-decoration:none; } .hr-row a:hover { color:#C21766; }
    .hr-method { margin-bottom:.8rem; font-size:.88rem; }
    .hr-meter { height:8px; border-radius:8px; background:#f1f5f9; margin-top:.3rem; overflow:hidden; }
    .hr-meter span { display:block; height:100%; border-radius:8px; background:linear-gradient(90deg,#E5267B,#22d3ee); animation: hrWide .8s cubic-bezier(.22,1,.36,1) both; transform-origin:left; }
    @keyframes hrWide { from { transform: scaleX(0); } }
    .hr-empty { color:var(--muted); font-size:.88rem; padding:.5rem 0; } .hr-empty i { color:#86efac; margin-right:.3rem; }
    @media (prefers-reduced-motion: reduce) { .hr-bar-fill, .hr-meter span { animation:none; } }
</style>
@endsection

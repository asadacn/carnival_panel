@extends('layouts.app')

@section('title', 'Churn tracker')

@section('content')
@php
    $money = fn ($v) => '৳' . number_format((float) $v, 0);
    $maxLeft = max(1, collect($trend)->max(fn ($m) => max($m['left'], $m['new'])));
    $groups = [
        'lapsed'  => ['Lapsed', 'fa-user-clock', "Expired less than {$lostAfter} days ago. A call now usually brings them back.", '#E07B0B'],
        'at_risk' => ['At risk', 'fa-hourglass-half', "Active, but the line runs out within {$riskDays} days.", '#1E6FD9'],
        'lost'    => ['Lost', 'fa-user-times', "Expired {$lostAfter}+ days ago and never renewed.", '#E0483F'],
    ];
    $waLink = function ($num) {
        $k = \App\Services\ClientMerger::phoneKey($num);
        return $k ? 'https://wa.me/880' . $k : null;
    };
@endphp
<div class="ch-page">

    <x-cv-hero title="Churn tracker" bn="গ্রাহক হারানো" icon="fa-user-minus"
        subtitle="Who stopped renewing, who is about to, and where you lose the most. Call the lapsed ones first."
        :chips="[
            ['icon' => 'fa-user-check', 'text' => number_format($summary['active']) . ' active', 'tone' => 'green'],
            ['icon' => 'fa-user-plus', 'text' => $summary['new_this_month'] . ' new this month', 'tone' => 'sky'],
            ['icon' => 'fa-user-slash', 'text' => $summary['closed_this_month'] . ' closed this month', 'tone' => 'red'],
        ]">
        <a href="{{ route('clients.closed') }}" class="cv-hbtn"><i class="fas fa-user-slash"></i> Closed list</a>
        @can('billing.collect')
            <a href="{{ route('due-bills.index') }}" class="cv-hbtn"><i class="fas fa-file-invoice-dollar"></i> Due bills</a>
        @endcan
    </x-cv-hero>

    <div class="ch-kpis">
        @foreach ($groups as $key => [$label, $icon, $hint, $color])
            <a href="{{ route('reports.churn', array_filter(['group' => $key, 'isp' => $isp])) }}#list" class="ch-kpi {{ $group === $key ? 'is-on' : '' }}" style="--c:{{ $color }}">
                <span class="ch-kpi-ic"><i class="fas {{ $icon }}"></i></span>
                <span class="ch-kpi-l">{{ $label }}</span>
                <b>{{ number_format($summary[$key]) }}</b>
                <small>{{ $hint }}</small>
            </a>
        @endforeach
        <div class="ch-kpi is-static" style="--c:#13224F">
            <span class="ch-kpi-ic"><i class="fas fa-user-slash"></i></span>
            <span class="ch-kpi-l">Closed list</span>
            <b>{{ number_format($summary['closed_total']) }}</b>
            <small>{{ $summary['closed_this_month'] }} added this month.</small>
        </div>
    </div>

    <div class="ch-grid">
        <section class="ch-card">
            <div class="ch-card-h">
                <h2><i class="fas fa-chart-bar"></i> Last 6 months</h2>
                <p>New clients against clients who left (closed, or expired that month and still not renewed).</p>
            </div>
            <div class="ch-trend">
                @foreach ($trend as $m)
                    <div class="ch-month">
                        <div class="ch-bars" title="{{ $m['label'] }}: {{ $m['new'] }} new, {{ $m['closed'] }} closed, {{ $m['expired'] }} expired">
                            <span class="is-new" style="height:{{ round($m['new'] / $maxLeft * 100) }}%"><em>{{ $m['new'] }}</em></span>
                            <span class="is-left" style="height:{{ round($m['left'] / $maxLeft * 100) }}%"><em>{{ $m['left'] }}</em></span>
                        </div>
                        <b>{{ $m['label'] }}</b>
                        <small class="{{ $m['net'] < 0 ? 'is-bad' : 'is-good' }}">net {{ $m['net'] > 0 ? '+' : '' }}{{ $m['net'] }}</small>
                        @if ($m['rate'] !== null)<small class="ch-rate">{{ $m['rate'] }}% left</small>@endif
                    </div>
                @endforeach
            </div>
            <div class="ch-legend"><span><i class="is-new"></i> New</span><span><i class="is-left"></i> Left (closed + expired)</span></div>
        </section>

        <section class="ch-card">
            <div class="ch-card-h">
                <h2><i class="fas fa-network-wired"></i> By ISP</h2>
                <p>Share = lapsed + lost out of everyone on that ISP.</p>
            </div>
            <table class="ch-table">
                <thead><tr><th>ISP</th><th>Active</th><th>Lapsed</th><th>Lost</th><th>Closed / mo</th><th>Share</th></tr></thead>
                <tbody>
                    @forelse ($byIsp as $r)
                        <tr>
                            <td><a href="{{ route('reports.churn', ['group' => $group, 'isp' => $r['isp']]) }}#list" class="ch-isp">{{ ucfirst($r['isp']) }}</a></td>
                            <td>{{ number_format($r['active']) }}</td>
                            <td class="is-warn">{{ $r['lapsed'] }}</td>
                            <td class="is-bad">{{ $r['lost'] }}</td>
                            <td>{{ $r['closed_month'] }}</td>
                            <td><span class="ch-share"><i style="width:{{ min(100, $r['share']) }}%"></i></span> {{ $r['share'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="ch-muted">No clients yet.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if (count($byPackage))
                <h3 class="ch-sub">Packages with the most expired clients</h3>
                <div class="ch-pkgs">
                    @foreach ($byPackage as $p)
                        <span class="ch-pkg"><b>{{ $p['package'] }}</b> {{ $p['expired'] }} expired · {{ $p['active'] }} active</span>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <section class="ch-card" id="list">
        <div class="ch-list-h">
            <div class="ch-tabs" role="tablist">
                @foreach ($groups as $key => [$label, $icon])
                    <a href="{{ route('reports.churn', array_filter(['group' => $key, 'isp' => $isp])) }}#list" class="{{ $group === $key ? 'is-on' : '' }}"><i class="fas {{ $icon }}"></i> {{ $label }} <span>{{ $summary[$key] }}</span></a>
                @endforeach
            </div>
            <div class="ch-isps">
                <a href="{{ route('reports.churn', ['group' => $group]) }}#list" class="{{ !$isp ? 'is-on' : '' }}">All ISPs</a>
                @foreach ($isps as $i)
                    <a href="{{ route('reports.churn', ['group' => $group, 'isp' => $i]) }}#list" class="{{ $isp === $i ? 'is-on' : '' }}">{{ ucfirst($i) }}</a>
                @endforeach
            </div>
        </div>
        <p class="ch-hint"><i class="fas fa-info-circle"></i> {{ $groups[$group][2] }} {{ $list->total() }} {{ \Illuminate\Support\Str::plural('client', $list->total()) }}.</p>

        @if ($list->isEmpty())
            <div class="ch-empty"><span><i class="fas fa-smile"></i></span><b>Nobody here</b><p>No {{ strtolower($groups[$group][0]) }} clients{{ $isp ? ' on ' . ucfirst($isp) : '' }} right now.</p></div>
        @else
            <div class="ch-rows">
                @foreach ($list as $c)
                    @php
                        $days = \App\Services\ChurnReport::daysAgo($c->expiration);
                        $wa = $waLink($c->contact);
                        $due = (float) ($c->due_total ?? 0);
                    @endphp
                    <article class="ch-row">
                        <div class="ch-who">
                            <a href="{{ route('clients.show', $c->id) }}" class="ch-name">{{ $c->name }}</a>
                            <small>{{ $c->username ?: 'no ID' }} · {{ ucfirst($c->isp_code) }} · {{ $c->package ?: 'no package' }}</small>
                        </div>
                        <div class="ch-when">
                            @if ($c->expiration)
                                @if ($days >= 0)
                                    <b class="{{ $days >= $lostAfter ? 'is-bad' : 'is-warn' }}">{{ $days === 0 ? 'Expired today' : "Expired {$days} " . \Illuminate\Support\Str::plural('day', $days) . ' ago' }}</b>
                                @else
                                    <b class="is-info">Expires in {{ -$days }} {{ \Illuminate\Support\Str::plural('day', -$days) }}</b>
                                @endif
                                <small>{{ \Carbon\Carbon::parse($c->expiration)->format('d M Y') }}</small>
                            @else
                                <b class="ch-muted">No expiry date</b>
                            @endif
                        </div>
                        <div class="ch-money">
                            @if ($due > 0)<b class="is-bad">{{ $money($due) }} due</b>@else<b class="ch-muted">No due</b>@endif
                            <small>{{ $c->last_paid_at ? 'Last paid ' . \Carbon\Carbon::parse($c->last_paid_at)->format('d M Y') : 'Never paid here' }}</small>
                        </div>
                        <div class="ch-acts">
                            @if ($c->contact)
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', $c->contact) }}" class="ch-btn" title="Call {{ $c->contact }}"><i class="fas fa-phone-alt"></i></a>
                            @endif
                            @if ($wa)
                                <a href="{{ $wa }}" target="_blank" rel="noopener" class="ch-btn is-wa" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                            @endif
                            @can('billing.collect')
                                <a href="{{ route('due-bill-payments.create', ['client_id' => $c->id]) }}" class="ch-btn is-pay" title="Collect a payment"><i class="fas fa-money-bill-wave"></i> Pay</a>
                            @endcan
                            <a href="{{ route('clients.show', $c->id) }}" class="ch-btn" title="Open profile"><i class="fas fa-arrow-right"></i></a>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="ch-pages">{{ $list->fragment('list')->links() }}</div>
        @endif
    </section>
</div>

<style>
    .ch-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#6B7591;--line:#E6E9F2;--soft:#F5F7FC;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .ch-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:16px}
    .ch-kpi{background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 18px;display:grid;grid-template-columns:auto 1fr;column-gap:12px;align-items:center;text-decoration:none!important;color:var(--ink)!important;box-shadow:0 10px 26px -22px rgba(19,34,79,.5);transition:transform .25s cubic-bezier(.2,.7,.2,1),border-color .2s,box-shadow .2s}
    a.ch-kpi:hover{transform:translateY(-3px);border-color:#D5DAEA}
    .ch-kpi.is-on{border-color:var(--c);box-shadow:0 0 0 3px color-mix(in srgb,var(--c) 18%,transparent)}
    .ch-kpi-ic{grid-row:span 2;width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 13%,#fff);color:var(--c);font-size:16px}
    .ch-kpi-l{font-size:12.5px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
    .ch-kpi b{font-family:"Outfit",sans-serif;font-size:26px;font-weight:800;color:var(--c);line-height:1.1}
    .ch-kpi small{grid-column:1/-1;color:var(--muted);font-size:12px;margin-top:6px;line-height:1.35}

    .ch-grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:16px;margin-bottom:16px}
    .ch-card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:0 14px 34px -28px rgba(19,34,79,.55)}
    .ch-card-h h2{font-family:"Outfit",sans-serif;font-size:17px;font-weight:700;margin:0;display:flex;gap:9px;align-items:center}
    .ch-card-h h2 i{color:var(--brand);font-size:14px}
    .ch-card-h p{color:var(--muted);font-size:12.5px;margin:4px 0 14px}

    .ch-trend{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;align-items:end}
    .ch-month{display:grid;justify-items:center;gap:3px;text-align:center}
    .ch-bars{height:150px;width:100%;display:flex;gap:4px;justify-content:center;align-items:flex-end;border-bottom:1px solid var(--line)}
    .ch-bars span{position:relative;width:34%;max-width:24px;min-height:3px;border-radius:7px 7px 2px 2px;transition:height .6s cubic-bezier(.2,.7,.2,1)}
    .ch-bars span em{position:absolute;top:-17px;left:50%;transform:translateX(-50%);font-style:normal;font-size:10.5px;font-weight:700;color:var(--muted)}
    .ch-bars .is-new{background:linear-gradient(180deg,#22B573,#16A36A)}
    .ch-bars .is-left{background:linear-gradient(180deg,#F7931E,#E0483F)}
    .ch-month b{font-size:12px;margin-top:4px}
    .ch-month small{font-size:11px;font-weight:700}
    .ch-rate{color:var(--muted)}
    .is-good{color:#16A36A}.is-bad{color:#E0483F}.is-warn{color:#E07B0B}.is-info{color:#1E6FD9}
    .ch-legend{display:flex;gap:16px;margin-top:12px;font-size:12px;color:var(--muted);font-weight:600}
    .ch-legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px;vertical-align:-1px}
    .ch-legend .is-new{background:#16A36A}.ch-legend .is-left{background:#E0483F}

    .ch-table{width:100%;border-collapse:collapse;font-size:13.5px}
    .ch-table th{font-size:11.5px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);font-weight:700;padding:8px 6px;border-bottom:1px solid var(--line);text-align:left}
    .ch-table td{padding:9px 6px;border-bottom:1px dashed var(--line);font-weight:600}
    .ch-isp{color:var(--navy)!important;font-weight:700}
    .ch-share{display:inline-block;width:60px;height:6px;border-radius:999px;background:#EEF0F5;overflow:hidden;vertical-align:middle;margin-right:4px}
    .ch-share i{display:block;height:100%;background:linear-gradient(90deg,#F7931E,#E0483F)}
    .ch-sub{font-size:13px;font-weight:700;color:var(--muted);margin:16px 0 8px}
    .ch-pkgs{display:flex;flex-wrap:wrap;gap:6px}
    .ch-pkg{font-size:12.5px;padding:5px 10px;border-radius:9px;background:var(--soft);border:1px solid var(--line);color:var(--muted)}
    .ch-pkg b{color:var(--ink)}

    .ch-list-h{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center}
    .ch-tabs,.ch-isps{display:inline-flex;flex-wrap:wrap;background:var(--soft);border:1px solid var(--line);border-radius:12px;padding:3px;gap:2px}
    .ch-tabs a,.ch-isps a{border-radius:9px;padding:7px 12px;font-size:13px;font-weight:700;color:var(--muted)!important;text-decoration:none!important;display:inline-flex;gap:7px;align-items:center}
    .ch-tabs a span{font-size:11px;background:rgba(19,34,79,.08);border-radius:999px;padding:1px 7px}
    .ch-tabs a.is-on,.ch-isps a.is-on{background:#fff;color:var(--navy)!important;box-shadow:0 4px 12px -6px rgba(19,34,79,.45)}
    .ch-hint{color:var(--muted);font-size:13px;margin:12px 0}
    .ch-hint i{color:var(--brand)}

    .ch-rows{display:grid;gap:8px}
    .ch-row{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr) minmax(0,1fr) auto;gap:12px;align-items:center;padding:12px 14px;border:1px solid var(--line);border-radius:14px;transition:border-color .2s,box-shadow .2s}
    .ch-row:hover{border-color:#D5DAEA;box-shadow:0 12px 24px -22px rgba(19,34,79,.6)}
    .ch-who,.ch-when,.ch-money{display:grid;gap:2px;min-width:0}
    .ch-name{font-weight:700;color:var(--ink)!important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-row small{color:var(--muted);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-when b,.ch-money b{font-size:13.5px}
    .ch-muted{color:var(--muted)!important;font-weight:600}
    .ch-acts{display:flex;gap:6px;justify-content:flex-end}
    .ch-btn{height:36px;min-width:36px;padding:0 10px;border-radius:10px;border:1px solid var(--line);background:#fff;display:inline-flex;align-items:center;justify-content:center;gap:6px;color:var(--navy)!important;font-weight:700;font-size:13px;text-decoration:none!important;transition:background .2s}
    .ch-btn:hover{background:var(--soft)}
    .ch-btn.is-wa{color:#1FA855!important}
    .ch-btn.is-pay{color:#047857!important;background:#ECFDF5;border-color:#A7F3D0}
    .ch-empty{display:grid;justify-items:center;text-align:center;gap:6px;padding:36px 10px}
    .ch-empty > span{width:56px;height:56px;border-radius:18px;display:grid;place-items:center;background:rgba(22,163,106,.1);color:#16A36A;font-size:22px}
    .ch-empty p{color:var(--muted);margin:0}
    .ch-pages{margin-top:14px}

    @media (max-width:1100px){.ch-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.ch-grid{grid-template-columns:minmax(0,1fr)}}
    @media (max-width:720px){.ch-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.ch-acts{grid-column:1/-1;justify-content:flex-start}.ch-trend{gap:4px}}
    @media (max-width:520px){.ch-kpis{grid-template-columns:minmax(0,1fr)}}
</style>
@endsection

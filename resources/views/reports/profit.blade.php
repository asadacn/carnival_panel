@extends('layouts.app')

@section('title', 'Profit and loss')

@section('content')
@php
    $tk = fn ($v) => ($v < 0 ? '−' : '') . '৳' . bdtFormat(abs(round((float) $v)), 0);
    $link = fn ($d) => route('reports.profit', ['month' => $d->format('Y-m')]);
    $costNames = collect($cur['costs'])->keys()->merge(array_keys($before['costs']))->unique();
@endphp
<div class="pl-page">
    <x-cv-hero title="Profit and loss" bn="লাভ-ক্ষতি" icon="fa-balance-scale"
        subtitle="What the office earned and spent each month, by the money that really came in and went out." />

    <form method="GET" action="{{ route('reports.profit') }}" class="pl-month">
        <a href="{{ $link($month->copy()->subMonth()) }}" aria-label="Month before"><i class="fas fa-chevron-left"></i></a>
        <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ $now->format('Y-m') }}" aria-label="Month" onchange="if(this.value)this.form.submit()">
        @if ($month->lt($now))<a href="{{ $link($month->copy()->addMonth()) }}" aria-label="Month after"><i class="fas fa-chevron-right"></i></a>@endif
    </form>

    <div class="pl-card pl-head {{ $cur['profit'] < 0 ? 'is-loss' : '' }}">
        <p>{{ $cur['profit'] < 0 ? 'Loss' : 'Profit' }} in {{ $month->format('F Y') }}{{ $isNow ? ', so far' : '' }}</p>
        <strong>{{ $tk(abs($cur['profit'])) }}</strong>
        <p>{{ $tk($cur['income']) }} income, {{ $tk($cur['cost']) }} costs. {{ $before['month']->format('F') }}: {{ $before['profit'] < 0 ? 'loss' : 'profit' }} {{ $tk(abs($before['profit'])) }}.</p>
    </div>

    <div class="pl-grid">
        <div class="pl-card">
            <h2>Income</h2>
            <div class="pl-lines">
                <div class="is-names"><span></span><span>{{ $month->format('M') }}</span><span>{{ $before['month']->format('M') }}</span></div>
                <div class="is-soft"><span>Bills paid by clients</span><span>{{ $tk($cur['collected']) }}</span><span>{{ $tk($before['collected']) }}</span></div>
                <div class="is-soft"><span>The ISPs' part</span><span>{{ $tk(-$cur['isp_part']) }}</span><span>{{ $tk(-$before['isp_part']) }}</span></div>
                <div><span>Our part of the bills</span><span>{{ $tk($cur['own_bills']) }}</span><span>{{ $tk($before['own_bills']) }}</span></div>
                <div><span>Hotspot renewals</span><span>{{ $tk($cur['hotspot']) }}</span><span>{{ $tk($before['hotspot']) }}</span></div>
                @if ($cur['deposits'] || $before['deposits'])<div><span>Deposits kept</span><span>{{ $tk($cur['deposits']) }}</span><span>{{ $tk($before['deposits']) }}</span></div>@endif
                <div class="is-total"><span>Total income</span><span>{{ $tk($cur['income']) }}</span><span>{{ $tk($before['income']) }}</span></div>
            </div>
            @if ($cur['isps'])
                <h3>By ISP</h3>
                @foreach ($cur['isps'] as $isp)
                    <p class="pl-isp"><span>{{ $isp['name'] }}</span><span>{{ rtrim(rtrim(number_format($isp['share'], 2), '0'), '.') }}% of {{ $tk($isp['collected']) }} = <b>{{ $tk($isp['own']) }}</b></span></p>
                @endforeach
            @endif
        </div>

        <div class="pl-card">
            <h2>Costs</h2>
            <div class="pl-lines">
                <div class="is-names"><span></span><span>{{ $month->format('M') }}</span><span>{{ $before['month']->format('M') }}</span></div>
                @forelse ($costNames as $c)
                    <div><span>{{ $categories[$c] ?? ucfirst(str_replace('_', ' ', $c)) }}</span><span>{{ $tk($cur['costs'][$c] ?? 0) }}</span><span>{{ $tk($before['costs'][$c] ?? 0) }}</span></div>
                @empty
                    <div><span>No expenses entered</span><span></span><span></span></div>
                @endforelse
                <div class="is-total"><span>Total costs</span><span>{{ $tk($cur['cost']) }}</span><span>{{ $tk($before['cost']) }}</span></div>
            </div>
            <p class="pl-muted">Taken from Daily Expenses, salaries included. Do not enter the money paid to an ISP there: its part is already taken off above.</p>
        </div>
    </div>

    <div class="pl-card">
        <h2>Not counted in the result</h2>
        <p class="pl-isp"><span>Our part of {{ $month->format('F') }} bills not paid yet</span><b>{{ $tk($aside['unpaid']) }}</b></p>
        <p class="pl-isp"><span>Investments entered</span><b>{{ $tk($aside['investments']) }}</b></p>
        <p class="pl-isp"><span>Stock added in Inventory</span><b>{{ $tk($aside['stock']) }}</b></p>
        <p class="pl-muted">Things bought count as a cost only when they are entered in Daily Expenses.</p>
    </div>

    <div class="pl-card">
        <h2>12 months</h2>
        <table class="pl-table">
            <thead><tr><th>Month</th><th>Bills paid</th><th>Income</th><th>Costs</th><th>Result</th></tr></thead>
            <tbody>
                @foreach ($months as $r)
                    <tr>
                        <td><a href="{{ $link($r['month']) }}">{{ $r['month']->format('M Y') }}</a></td>
                        <td>{{ $tk($r['collected']) }}</td><td>{{ $tk($r['income']) }}</td>
                        <td>@if ($r['cost'] > 0){{ $tk($r['cost']) }}@else<span class="pl-muted">none entered</span>@endif</td>
                        <td class="{{ $r['profit'] < 0 ? 'is-minus' : 'is-plus' }}">{{ $tk($r['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="pl-muted">Every month uses today's commission percentages from ISP Settings. A month without entered expenses looks better than it was.</p>
    </div>
</div>

<style>
    .pl-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .pl-page h2{font-size:17px;font-weight:800;color:var(--navy);margin:0 0 8px}.pl-page h3{font-size:14px;font-weight:700;margin:16px 0 4px}
    .pl-muted{color:var(--muted);margin:10px 0 0}
    .pl-month{display:flex;gap:8px;margin:0 0 14px}
    .pl-month a,.pl-month input{min-height:44px;border:1px solid #C9CFDF;border-radius:10px;background:#fff;color:var(--navy)}
    .pl-month a{text-decoration:none!important;width:44px;display:grid;place-items:center}.pl-month input{padding:0 12px;font-size:16px;font-weight:600;min-width:0}
    .pl-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px;margin-bottom:14px;min-width:0;overflow-wrap:anywhere}
    .pl-head p{margin:0;font-weight:600}.pl-head strong{display:block;font-size:34px;line-height:1.25;font-weight:800;color:#0E7A4D}.pl-head.is-loss strong{color:#C9362D}
    .pl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:0 14px;align-items:start}
    .pl-lines > div{display:grid;grid-template-columns:minmax(0,1fr) 88px 88px;gap:8px;padding:8px 0;border-bottom:1px solid var(--line)}
    .pl-lines span + span{text-align:right;font-weight:700;font-variant-numeric:tabular-nums}.pl-lines span:nth-child(3){color:var(--muted);font-weight:500}
    .pl-lines .is-names span{color:var(--muted);font-weight:600}.pl-lines .is-soft span{color:var(--muted);font-weight:500}
    .pl-lines .is-total{border-bottom:0;font-weight:800;color:var(--navy)}
    .pl-isp{display:flex;justify-content:space-between;gap:12px;margin:0;padding:6px 0}.pl-isp > :last-child{text-align:right;flex:none;max-width:65%}
    .pl-table{width:100%;font-variant-numeric:tabular-nums}.pl-table th,.pl-table td{padding:9px 8px;border-bottom:1px solid var(--line)}
    .pl-table th:not(:first-child),.pl-table td:not(:first-child){text-align:right}.pl-table a{color:var(--navy);font-weight:700}
    .pl-table .is-minus{color:#C9362D;font-weight:700}.pl-table .is-plus{color:#0E7A4D;font-weight:700}
</style>
@endsection

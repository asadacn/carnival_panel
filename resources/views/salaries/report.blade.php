@extends('layouts.app')

@section('title')
    Salary report · {{ $periodLabel }}
@endsection

@section('css')
    @include('employees.partials.styles')
    <style>
        .hr-print-head { display:none; }
        @media print {
            #sidebar-wrapper, .main-navbar, .navbar-bg, .main-footer, .db-head-actions, .hr-noprint { display:none !important; }
            .main-content { padding:0 !important; margin:0 !important; width:100% !important; }
            .db-page { padding:0 !important; }
            .hr-card, .db-kpi { break-inside:avoid; box-shadow:none !important; }
            .hr-print-head { display:block; margin-bottom:8px; }
            .db-kpis { grid-template-columns:repeat(4, 1fr) !important; }
            body { background:#fff !important; }
        }
    </style>
@endsection

@section('content')
@php $m = function ($v) { return number_format((float) $v, 2); }; @endphp
<div class="container-fluid py-4 db-page">
    <div class="hr-print-head"><strong>{{ isp_name() }}</strong> · printed {{ now('Asia/Dhaka')->format('d M Y, h:i A') }}</div>
    <div class="db-head">
        <div>
            <h1><i class="fas fa-chart-bar"></i> Salary report · {{ $periodLabel }}</h1>
            <p>Payroll, paid and due per employee, plus the year at a glance.</p>
        </div>
        <div class="db-head-actions">
            <div class="hr-month hr-noprint">
                <a href="{{ route('salaries.report', ['period' => $prev]) }}" aria-label="Previous month"><i class="fas fa-chevron-left"></i></a>
                <form method="GET" action="{{ route('salaries.report') }}" data-hr-filters class="m-0">
                    <label for="rp-period" class="visually-hidden">Month</label>
                    <input type="month" id="rp-period" name="period" value="{{ $period }}">
                </form>
                <a href="{{ route('salaries.report', ['period' => $next]) }}" aria-label="Next month"><i class="fas fa-chevron-right"></i></a>
            </div>
            <a href="{{ route('salaries.index', ['period' => $period]) }}" class="db-hbtn"><i class="fas fa-money-check-alt"></i> Sheet</a>
            <a href="{{ route('salaries.export', ['period' => $period]) }}" class="db-hbtn"><i class="fas fa-file-csv"></i> CSV (month)</a>
            <a href="{{ route('salaries.export', ['year' => $year]) }}" class="db-hbtn"><i class="fas fa-file-csv"></i> CSV ({{ $year }})</a>
            <button type="button" class="db-hbtn is-primary" onclick="window.print()"><i class="fas fa-print"></i> Print</button>
        </div>
    </div>

    <div class="db-kpis">
        <div class="db-kpi" style="--db-kpi:#E5267B;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-wallet"></i> Total payroll (net)</span>
            <span class="db-kpi-value">৳{{ $m($summary['net']) }}</span>
            <span class="db-kpi-sub">Gross ৳{{ $m($summary['gross']) }} · {{ $summary['employees'] }} staff</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#059669;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-check-circle"></i> Paid</span>
            <span class="db-kpi-value">৳{{ $m($summary['paid']) }}</span>
            <span class="db-kpi-bar" aria-hidden="true"><span style="width:{{ $summary['rate'] }}%"></span></span>
            <span class="db-kpi-sub">{{ $summary['rate'] }}% · {{ $summary['paid_count'] }} fully paid</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#dc2626;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-exclamation-circle"></i> Due</span>
            <span class="db-kpi-value">৳{{ $m($summary['due']) }}</span>
            <span class="db-kpi-sub">{{ $summary['unpaid_count'] }} unpaid · {{ $summary['partial_count'] }} partly</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#b45309;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-cut"></i> Bonus / cuts</span>
            <span class="db-kpi-value">+{{ $m($summary['bonus']) }}</span>
            <span class="db-kpi-sub">−{{ $m($summary['deduction']) }} deduction · −{{ $m($summary['advance']) }} advance</span>
        </div>
    </div>

    <div class="hr-card">
        <h2><i class="fas fa-users"></i> Per employee</h2>
        @if($slips->isEmpty())
            <div class="db-empty py-4"><i class="fas fa-calendar"></i><strong>No salary for {{ $periodLabel }}</strong>
                <a href="{{ route('salaries.index', ['period' => $period]) }}" class="hr-noprint">Open the salary sheet to make it.</a></div>
        @else
            <div class="hr-mini-wrap">
            <table class="hr-mini">
                <thead><tr><th>Employee</th><th>Designation</th><th class="n">Basic</th><th class="n">Bonus</th><th class="n">Deduction</th><th class="n">Advance cut</th>
                    <th class="n">Net</th><th class="n">Paid</th><th class="n">Due</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($slips as $s)
                    <tr>
                        <td class="fw-semibold">{{ optional($s->employee)->name }}</td>
                        <td>{{ optional($s->employee)->designation }}</td>
                        <td class="n">{{ $m($s->basic_salary) }}</td>
                        <td class="n">{{ $m($s->bonus) }}</td>
                        <td class="n">{{ $m($s->deduction) }}</td>
                        <td class="n">{{ $m($s->advance_deduction) }}</td>
                        <td class="n fw-bold">{{ $m($s->net_salary) }}</td>
                        <td class="n">{{ $m($s->paid_amount) }}</td>
                        <td class="n {{ $s->due > 0 ? 'text-danger fw-bold' : '' }}">{{ $m($s->due) }}</td>
                        <td><span class="db-pill is-{{ $s->status }}">{{ $s->status_label }}</span></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="2">Total ({{ $slips->count() }})</td>
                        <td class="n">{{ $m($summary['basic']) }}</td><td class="n">{{ $m($summary['bonus']) }}</td>
                        <td class="n">{{ $m($summary['deduction']) }}</td><td class="n">{{ $m($summary['advance']) }}</td>
                        <td class="n">{{ $m($summary['net']) }}</td><td class="n">{{ $m($summary['paid']) }}</td>
                        <td class="n">{{ $m($summary['due']) }}</td><td></td></tr>
                </tfoot>
            </table>
            </div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="hr-card h-100">
                <h2><i class="fas fa-credit-card"></i> Paid by method</h2>
                @if(empty($methods))
                    <p class="hr-sub mb-0">Nothing paid for {{ $periodLabel }} yet.</p>
                @else
                    <table class="hr-mini">
                        <thead><tr><th>Method</th><th class="n">Payments</th><th class="n">Amount</th></tr></thead>
                        <tbody>@foreach($methods as $r)<tr><td>{{ $r['label'] }}</td><td class="n">{{ $r['payments'] }}</td><td class="n fw-semibold">{{ $m($r['total']) }}</td></tr>@endforeach</tbody>
                    </table>
                @endif
                <p class="hr-sub mt-3 mb-0"><i class="fas fa-book me-1"></i>Every payment and advance is also in
                    <a href="{{ route('office-expenses.index', ['category' => 'salary']) }}">Daily Expenses → Salary &amp; Wages</a>.</p>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="hr-card h-100">
                <h2><i class="fas fa-calendar-alt"></i> {{ $year }} at a glance</h2>
                @if(empty($yearRows))
                    <p class="hr-sub mb-0">No salary sheets in {{ $year }}.</p>
                @else
                    <div class="hr-mini-wrap">
                    <table class="hr-mini">
                        <thead><tr><th>Month</th><th class="n">Staff</th><th class="n">Net</th><th class="n">Paid</th><th class="n">Due</th></tr></thead>
                        <tbody>
                        @foreach($yearRows as $r)
                            <tr class="{{ $r['period'] === $period ? 'table-primary' : '' }}">
                                <td><a href="{{ route('salaries.report', ['period' => $r['period']]) }}">{{ $r['label'] }}</a></td>
                                <td class="n">{{ $r['employees'] }}</td><td class="n">{{ $m($r['net']) }}</td><td class="n">{{ $m($r['paid']) }}</td>
                                <td class="n {{ $r['due'] > 0 ? 'text-danger' : '' }}">{{ $m($r['due']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>Total</td><td></td>
                            <td class="n">{{ $m(collect($yearRows)->sum('net')) }}</td><td class="n">{{ $m(collect($yearRows)->sum('paid')) }}</td><td class="n">{{ $m(collect($yearRows)->sum('due')) }}</td></tr></tfoot>
                    </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('employees.partials.scripts')
@endsection

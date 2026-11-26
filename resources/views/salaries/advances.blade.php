@extends('layouts.app')

@section('title')
    Salary advances
@endsection

@section('css')
    @include('employees.partials.styles')
@endsection

@section('content')
@php $m = function ($v) { return number_format((float) $v, 2); }; @endphp
<div class="container-fluid py-4 db-page">
    <div class="db-head">
        <div>
            <h1><i class="fas fa-hand-holding-usd"></i> Salary advances</h1>
            <p>Money given ahead of salary. It is cut from coming salaries automatically when the sheet is made.</p>
        </div>
        <div class="db-head-actions">
            <a href="{{ route('employees.index') }}" class="db-hbtn"><i class="fas fa-id-badge"></i> Employees</a>
            <a href="{{ route('salaries.index') }}" class="db-hbtn"><i class="fas fa-money-check-alt"></i> Salary sheet</a>
            <button type="button" class="db-hbtn is-primary" data-bs-toggle="modal" data-bs-target="#hr-advance-modal" {{ $employees->isEmpty() ? 'disabled' : '' }}><i class="fas fa-plus"></i> Give advance</button>
        </div>
    </div>

    <div class="db-kpis">
        <div class="db-kpi" style="--db-kpi:#b45309;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-hourglass-half"></i> Still to recover</span>
            <span class="db-kpi-value">৳{{ $m($kpi['open']) }}</span>
            <span class="db-kpi-sub">{{ $openCount }} open advance{{ $openCount === 1 ? '' : 's' }}</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#E5267B;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-calendar"></i> Given in {{ $kpi['monthLabel'] }}</span>
            <span class="db-kpi-value">৳{{ $m($kpi['month']) }}</span>
            <span class="db-kpi-sub">&nbsp;</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#059669;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-undo"></i> Recovered so far</span>
            <span class="db-kpi-value">৳{{ $m($kpi['recovered']) }}</span>
            <span class="db-kpi-sub">through salary cuts</span>
        </div>
        <a href="{{ route('office-expenses.index', ['category' => 'salary']) }}" class="db-kpi" style="--db-kpi:#7c3aed">
            <span class="db-kpi-label"><i class="fas fa-book"></i> Ledger</span>
            <span class="db-kpi-value" style="font-size:1rem">Daily Expenses</span>
            <span class="db-kpi-sub">Advances &amp; salary are listed under Salary &amp; Wages</span>
        </a>
    </div>

    <form method="GET" action="{{ route('salary-advances.index') }}" class="db-hub" data-hr-filters role="search">
        <input type="hidden" name="show" value="{{ $filters['show'] }}">
        <div class="db-toolbar">
            <div class="db-search">
                <i class="fas fa-search"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search employee name, phone…" autocomplete="off" aria-label="Search advances">
                <button type="button" class="db-search-clear d-none" data-hr-clear-search aria-label="Clear search"><i class="fas fa-times-circle"></i></button>
            </div>
        </div>
        <div class="db-chips">
            <a class="db-chip {{ $filters['show'] === 'open' ? 'is-active' : '' }}" href="{{ route('salary-advances.index', ['q' => $filters['q'] ?: null]) }}"><span class="db-chip-dot" style="background:#f59e0b"></span> Open <span class="db-chip-n">{{ $openCount }}</span></a>
            <a class="db-chip {{ $filters['show'] === 'all' ? 'is-active' : '' }}" href="{{ route('salary-advances.index', ['show' => 'all', 'q' => $filters['q'] ?: null]) }}">All <span class="db-chip-n">{{ $allCount }}</span></a>
        </div>
    </form>

    <div class="db-table-card">
        <div class="table-responsive">
            <table class="table db-table hr-table">
                <thead><tr>
                    <th class="hr-col-emp">Employee</th><th style="width:150px">Given</th><th style="width:150px">Amount</th>
                    <th style="width:200px">Recovered</th><th class="hr-col-status">Status</th><th style="width:70px"></th>
                </tr></thead>
                <tbody>
                @forelse($advances as $a)
                    @php $p = $progress[$a->id] ?? ['recovered' => 0, 'left' => $a->amount]; $pct = $a->amount > 0 ? round($p['recovered'] / $a->amount * 100) : 0; @endphp
                    <tr>
                        <td class="hr-td-main">
                            <div class="db-client">
                                <span class="db-avatar">{{ optional($a->employee)->initials }}</span>
                                <div class="db-client-body">
                                    @if($a->employee && !$a->employee->trashed())
                                        <a href="{{ route('employees.show', $a->employee) }}" class="db-client-name">{{ $a->employee->name }}</a>
                                    @else
                                        <span class="db-client-name">{{ optional($a->employee)->name ?? 'Deleted' }}</span>
                                    @endif
                                    <div class="db-client-meta"><span>{{ optional($a->employee)->designation }}</span>@if($a->reason)<span><i class="far fa-sticky-note me-1"></i>{{ $a->reason }}</span>@endif</div>
                                </div>
                            </div>
                        </td>
                        <td class="hr-td-wide" data-label="Given">{{ $a->given_on->format('d M Y') }}<div class="hr-sub">{{ $a->method_label }}</div></td>
                        <td class="hr-td-wide" data-label="Amount"><span class="hr-strong">৳{{ $m($a->amount) }}</span>
                            <div class="hr-sub">{{ $a->installment ? '৳' . $m($a->installment) . ' / month' : 'All from next salary' }}</div></td>
                        <td class="hr-td-wide" data-label="Recovered">
                            <div class="db-money-top"><span>৳{{ $m($p['recovered']) }}</span><span class="db-money-of">{{ $p['left'] > 0 ? '৳' . $m($p['left']) . ' left' : 'done' }}</span></div>
                            <div class="db-bar"><span style="width:{{ $pct }}%"></span></div>
                        </td>
                        <td class="hr-td-status"><span class="db-pill {{ $p['left'] > 0 ? 'is-partial' : 'is-paid' }}">{{ $p['left'] > 0 ? 'Open' : 'Recovered' }}</span></td>
                        <td class="hr-td-wide">
                            <div class="db-actions">
                                @if($p['recovered'] <= 0)
                                    <form method="POST" action="{{ route('salary-advances.destroy', $a) }}" class="m-0" data-confirm="Remove this advance of ৳{{ $m($a->amount) }}? Its Daily Expenses entry is removed too." data-confirm-ok="Remove">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="db-act" title="Remove"><i class="fas fa-trash text-danger"></i><span class="d-md-none">Remove</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="hr-empty"><div class="db-empty"><i class="fas fa-hand-holding-usd"></i>
                        <strong>{{ $filters['show'] === 'open' ? 'No open advances' : 'No advances' }}</strong>
                        {{ $filters['show'] === 'open' && $allCount > 0 ? 'Everything given has been recovered.' : 'Use “Give advance” to record one.' }}</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('salaries.partials.advance_modal', ['employees' => $employees, 'today' => $today])
@endsection

@section('scripts')
    @include('employees.partials.scripts')
    @if($errors->any() || session('error'))
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.bootstrap && {{ old('employee_id') ? 'true' : 'false' }}) { bootstrap.Modal.getOrCreateInstance(document.getElementById('hr-advance-modal')).show(); }
        });
        </script>
    @endif
@endsection

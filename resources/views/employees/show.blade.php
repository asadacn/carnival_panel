@extends('layouts.app')

@section('title')
    {{ $employee->name }}
@endsection

@section('css')
    @include('employees.partials.styles')
@endsection

@section('content')
@php $money = function ($v) { return '৳' . number_format((float) $v, 2); }; @endphp
<div class="container-fluid py-4 db-page">
    <div class="db-head">
        <div>
            <h1><span class="db-avatar {{ $employee->isActive() ? '' : 'is-inactive' }}" style="width:44px;height:44px">{{ $employee->initials }}</span> {{ $employee->name }}</h1>
            <p>{{ $employee->designation }} ·
                <span class="db-pill {{ $employee->isActive() ? 'is-paid' : 'is-inactive' }}">{{ $employee->isActive() ? 'Active' : 'Inactive' }}</span>
                @if($employee->trashed()) <span class="db-pill is-unpaid">Deleted</span> @endif
            </p>
        </div>
        <div class="db-head-actions">
            <a href="{{ route('employees.index') }}" class="db-hbtn"><i class="fas fa-arrow-left"></i> Employees</a>
            <a href="{{ route('employees.edit', $employee) }}" class="db-hbtn"><i class="fas fa-pen"></i> Edit</a>
            <button type="button" class="db-hbtn is-accent" data-bs-toggle="modal" data-bs-target="#hr-advance-modal"><i class="fas fa-hand-holding-usd"></i> Give advance</button>
        </div>
    </div>

    <div class="db-kpis">
        <div class="db-kpi" style="--db-kpi:#2563eb;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-wallet"></i> Monthly salary</span>
            <span class="db-kpi-value">{{ $money($employee->monthly_salary) }}</span>
            <span class="db-kpi-sub">{{ $employee->payment_method_label }}{{ $employee->payment_account ? ' · ' . $employee->payment_account : '' }}</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#dc2626;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-exclamation-circle"></i> Salary due</span>
            <span class="db-kpi-value">{{ $money($stats['due']) }}</span>
            <span class="db-kpi-sub">across all months</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#059669;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-coins"></i> Paid in {{ $stats['year'] }}</span>
            <span class="db-kpi-value">{{ $money($stats['paid_year']) }}</span>
            <span class="db-kpi-sub">{{ $slips->count() }} salary month{{ $slips->count() === 1 ? '' : 's' }} on record</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#b45309;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-hand-holding-usd"></i> Advance open</span>
            <span class="db-kpi-value">{{ $money($stats['advance']) }}</span>
            <span class="db-kpi-sub">cut from coming salaries</span>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="hr-card">
                <h2><i class="fas fa-id-card"></i> Details</h2>
                <dl class="hr-dl">
                    <dt>Phone</dt><dd>@if($employee->phone)<a href="tel:{{ $employee->phone }}">{{ $employee->phone }}</a>@else — @endif</dd>
                    <dt>Designation</dt><dd>{{ $employee->designation }}</dd>
                    <dt>Joined</dt><dd>{{ $employee->join_date ? $employee->join_date->format('d M Y') : '—' }}</dd>
                    @if($employee->left_at)<dt>Left</dt><dd>{{ $employee->left_at->format('d M Y') }}</dd>@endif
                    <dt>Paid by</dt><dd>{{ $employee->payment_method_label }}</dd>
                    <dt>Account</dt><dd>{{ $employee->payment_account ?: '—' }}</dd>
                    <dt>NID</dt><dd>{{ $employee->nid ?: '—' }}</dd>
                    <dt>Address</dt><dd>{{ $employee->address ?: '—' }}</dd>
                    @if($employee->technician)
                        <dt>Technician</dt><dd><a href="{{ route('technicians') }}">{{ $employee->technician->name }}</a></dd>
                    @endif
                    <dt>Notes</dt><dd style="white-space:pre-line">{{ $employee->notes ?: '—' }}</dd>
                </dl>
                <hr>
                <div class="d-flex gap-2 flex-wrap">
                    <form method="POST" action="{{ route('employees.toggle-status', $employee) }}"
                          data-confirm="{{ $employee->isActive() ? 'No salary will be made for new months. Their history stays.' : 'They will be added to new salary sheets again.' }}"
                          data-confirm-title="{{ $employee->isActive() ? 'Deactivate ' . $employee->name . '?' : 'Activate ' . $employee->name . '?' }}"
                          data-confirm-ok="{{ $employee->isActive() ? 'Deactivate' : 'Activate' }}"
                          data-confirm-color="{{ $employee->isActive() ? '#dc2626' : '#059669' }}">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $employee->isActive() ? 'btn-outline-danger' : 'btn-outline-success' }}">
                            <i class="fas {{ $employee->isActive() ? 'fa-user-slash' : 'fa-user-check' }} me-1"></i>{{ $employee->isActive() ? 'Deactivate' : 'Activate' }}
                        </button>
                    </form>
                    @if($slips->isEmpty() && $advances->isEmpty())
                        <form method="POST" action="{{ route('employees.destroy', $employee) }}"
                              data-confirm="This employee has no salary history, so the record can be deleted." data-confirm-title="Delete {{ $employee->name }}?" data-confirm-ok="Delete">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-trash me-1"></i>Delete</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="hr-card">
                <h2><i class="fas fa-money-check-alt"></i> Salary by month</h2>
                @if($slips->isEmpty())
                    <div class="db-empty py-4"><i class="fas fa-calendar"></i><strong>No salary yet</strong>Make a month's salary sheet from the <a href="{{ route('salaries.index') }}">Salary sheet</a> page.</div>
                @else
                    <div class="hr-mini-wrap">
                    <table class="hr-mini">
                        <thead><tr><th>Month</th><th class="n">Basic</th><th class="n">+ Bonus</th><th class="n">− Cuts</th><th class="n">Net</th><th class="n">Paid</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @foreach($slips as $s)
                            <tr>
                                <td><a href="{{ route('salaries.index', ['period' => $s->period, 'q' => $employee->name]) }}" class="fw-semibold">{{ $s->period_label }}</a></td>
                                <td class="n">{{ number_format($s->basic_salary, 2) }}</td>
                                <td class="n text-success">{{ $s->bonus > 0 ? number_format($s->bonus, 2) : '—' }}</td>
                                <td class="n text-danger" title="Deduction {{ number_format($s->deduction, 2) }} · Advance cut {{ number_format($s->advance_deduction, 2) }}">{{ ($s->deduction + $s->advance_deduction) > 0 ? number_format($s->deduction + $s->advance_deduction, 2) : '—' }}</td>
                                <td class="n fw-bold">{{ number_format($s->net_salary, 2) }}</td>
                                <td class="n">{{ number_format($s->paid_amount, 2) }}</td>
                                <td><span class="db-pill is-{{ $s->status }}">{{ $s->status_label }}</span></td>
                                <td class="n"><a href="{{ route('salaries.payslip', $s) }}" target="_blank" rel="noopener" title="Payslip"><i class="fas fa-print"></i></a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                @endif
            </div>

            <div class="hr-card" id="advances">
                <h2><i class="fas fa-hand-holding-usd"></i> Advances</h2>
                @if($advances->isEmpty())
                    <p class="hr-sub mb-0">No advance given. Use <strong>Give advance</strong> above; it is cut from the coming salary automatically.</p>
                @else
                    <div class="hr-mini-wrap">
                    <table class="hr-mini">
                        <thead><tr><th>Given on</th><th class="n">Amount</th><th class="n">Per month</th><th class="n">Cut so far</th><th class="n">Left</th><th>Reason</th><th></th></tr></thead>
                        <tbody>
                        @foreach($advances as $a)
                            @php $p = $progress[$a->id] ?? ['recovered' => 0, 'left' => $a->amount]; @endphp
                            <tr>
                                <td>{{ $a->given_on->format('d M Y') }}<div class="hr-sub">{{ $a->method_label }}</div></td>
                                <td class="n fw-semibold">{{ number_format($a->amount, 2) }}</td>
                                <td class="n">{{ $a->installment ? number_format($a->installment, 2) : 'All at once' }}</td>
                                <td class="n">{{ number_format($p['recovered'], 2) }}</td>
                                <td class="n {{ $p['left'] > 0 ? 'text-danger fw-bold' : 'text-success' }}">{{ $p['left'] > 0 ? number_format($p['left'], 2) : 'Done' }}</td>
                                <td>{{ $a->reason ?: '—' }}</td>
                                <td class="n">
                                    @if($p['recovered'] <= 0)
                                        <form method="POST" action="{{ route('salary-advances.destroy', $a) }}" data-confirm="Remove this advance? Its Daily Expenses entry is removed too." data-confirm-ok="Remove">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-link btn-sm text-danger p-0" title="Remove"><i class="fas fa-trash"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                @endif
            </div>

            <div class="hr-card">
                <h2><i class="fas fa-receipt"></i> Payments</h2>
                @if($payments->isEmpty())
                    <p class="hr-sub mb-0">No salary paid yet.</p>
                @else
                    <div class="hr-mini-wrap">
                    <table class="hr-mini">
                        <thead><tr><th>Paid on</th><th>For</th><th class="n">Amount</th><th>Method</th><th>Ref / note</th></tr></thead>
                        <tbody>
                        @foreach($payments as $p)
                            <tr>
                                <td>{{ $p->paid_on->format('d M Y') }}</td>
                                <td>{{ optional($p->slip)->period_label }}</td>
                                <td class="n fw-semibold">{{ number_format($p->amount, 2) }}</td>
                                <td>{{ $p->method_label }}</td>
                                <td class="hr-sub">{{ trim(($p->reference ?: '') . ' ' . ($p->note ?: '')) ?: '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@include('salaries.partials.advance_modal', ['fixedEmployee' => $employee, 'employees' => collect(), 'today' => now('Asia/Dhaka')->toDateString()])
@endsection

@section('scripts')
    @include('employees.partials.scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        if (location.hash === '#advance' && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('hr-advance-modal')).show();
        }
    });
    </script>
@endsection

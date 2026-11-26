@extends('layouts.app')

@section('title')
    Employees
@endsection

@section('css')
    @include('employees.partials.styles')
@endsection

@section('content')
@php
    $money = function ($v) { return '৳' . number_format((float) $v, 0); };
    $month = $kpi['month'];
@endphp
<div class="container-fluid py-4 db-page" id="hr-employees">

    <div class="db-head">
        <div>
            <h1><i class="fas fa-id-badge"></i> Employees</h1>
            <p>Staff, their monthly salary and how they are paid.</p>
        </div>
        <div class="db-head-actions">
            <a href="{{ route('salary-advances.index') }}" class="db-hbtn"><i class="fas fa-hand-holding-usd"></i> Advances</a>
            <a href="{{ route('salaries.index') }}" class="db-hbtn is-accent"><i class="fas fa-money-check-alt"></i> Salary sheet</a>
            <a href="{{ route('employees.create') }}" class="db-hbtn is-primary"><i class="fas fa-user-plus"></i> New employee</a>
        </div>
    </div>

    <div class="db-kpis">
        <a href="{{ route('employees.index', ['status' => 'active']) }}" class="db-kpi" style="--db-kpi:#E5267B">
            <span class="db-kpi-label"><i class="fas fa-users"></i> Active staff</span>
            <span class="db-kpi-value">{{ $kpi['active'] }}</span>
            <span class="db-kpi-sub">{{ $counts['inactive'] }} inactive</span>
        </a>
        <a href="{{ route('salaries.index') }}" class="db-kpi" style="--db-kpi:#7c3aed">
            <span class="db-kpi-label"><i class="fas fa-wallet"></i> Monthly payroll</span>
            <span class="db-kpi-value">{{ $money($kpi['payroll']) }}</span>
            <span class="db-kpi-sub">salary of active staff</span>
        </a>
        <a href="{{ route('salaries.index', ['period' => $period]) }}" class="db-kpi" style="--db-kpi:#059669">
            <span class="db-kpi-label"><i class="fas fa-calendar-check"></i> {{ $periodLabel }}</span>
            @if($month['employees'] > 0)
                <span class="db-kpi-value">{{ $money($month['paid']) }} <small class="hr-sub">/ {{ $money($month['net']) }}</small></span>
                <span class="db-kpi-bar" aria-hidden="true"><span style="width:{{ $month['rate'] }}%"></span></span>
                <span class="db-kpi-sub">{{ $month['due'] > 0 ? $money($month['due']) . ' still to pay' : 'All paid' }}</span>
            @else
                <span class="db-kpi-value">—</span>
                <span class="db-kpi-sub">Salary sheet not made yet</span>
            @endif
        </a>
        <a href="{{ route('salary-advances.index') }}" class="db-kpi" style="--db-kpi:#b45309">
            <span class="db-kpi-label"><i class="fas fa-hand-holding-usd"></i> Advance to recover</span>
            <span class="db-kpi-value">{{ $money($kpi['advance']) }}</span>
            <span class="db-kpi-sub">cut from future salaries</span>
        </a>
    </div>

    @if($kpi['missing'] > 0 && $kpi['active'] > 0)
        <div class="hr-banner">
            <span><i class="fas fa-info-circle me-1"></i>
                <strong>{{ $kpi['missing'] }}</strong> active employee{{ $kpi['missing'] === 1 ? ' is' : 's are' }} not on the {{ $periodLabel }} salary sheet yet.</span>
            <form method="POST" action="{{ route('salaries.generate') }}">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-layer-group me-1"></i> Make {{ $periodLabel }} salary</button>
            </form>
        </div>
    @endif

    <form method="GET" action="{{ route('employees.index') }}" class="db-hub" data-hr-filters role="search">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <div class="db-toolbar">
            <div class="db-search">
                <i class="fas fa-search"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search name, phone, designation, bKash/bank no…"
                       autocomplete="off" spellcheck="false" aria-label="Search employees">
                <button type="button" class="db-search-clear d-none" data-hr-clear-search title="Clear search" aria-label="Clear search"><i class="fas fa-times-circle"></i></button>
            </div>
            <div class="db-select">
                <i class="fas fa-briefcase"></i>
                <label for="hr-designation" class="visually-hidden">Designation</label>
                <select id="hr-designation" name="designation" class="form-select {{ $filters['designation'] !== '' ? 'is-set' : '' }}">
                    <option value="">All designations</option>
                    @foreach($designations as $d)
                        <option value="{{ $d }}" {{ $filters['designation'] === $d ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </select>
            </div>
            <div class="db-select">
                <i class="fas fa-sort-amount-down"></i>
                <label for="hr-sort" class="visually-hidden">Sort</label>
                <select id="hr-sort" name="sort" class="form-select">
                    @foreach(['name' => 'Name A → Z', 'salary' => 'Highest salary', 'joined' => 'Joined first', 'newest' => 'Recently added'] as $k => $l)
                        <option value="{{ $k }}" {{ $filters['sort'] === $k ? 'selected' : '' }}>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="db-chips" aria-label="Status">
            @foreach(['active' => ['Active', '#10b981'], 'inactive' => ['Inactive', '#94a3b8'], 'all' => ['All', null]] as $k => [$label, $dot])
                <a class="db-chip {{ $filters['status'] === $k ? 'is-active' : '' }}"
                   href="{{ route('employees.index', array_merge(request()->except('page'), ['status' => $k])) }}">
                    @if($dot)<span class="db-chip-dot" style="background:{{ $dot }}"></span>@endif {{ $label }}
                    <span class="db-chip-n">{{ $counts[$k] }}</span>
                </a>
            @endforeach
        </div>

        @if($filters['q'] !== '' || $filters['designation'] !== '')
            <div class="db-summary">
                <span><strong>{{ $employees->total() }}</strong> match{{ $employees->total() === 1 ? 'es' : '' }}</span>
                <a href="{{ route('employees.index', ['status' => $filters['status']]) }}" class="small fw-semibold"><i class="fas fa-undo me-1"></i>Clear search &amp; filters</a>
            </div>
        @endif
    </form>

    <div class="db-table-card">
        <div class="table-responsive">
            <table class="table db-table hr-table">
                <thead>
                    <tr>
                        <th class="hr-col-emp">Employee</th>
                        <th class="hr-col-role">Designation</th>
                        <th class="hr-col-sal">Salary</th>
                        <th class="hr-col-month">{{ $periodLabel }}</th>
                        <th class="hr-col-status">Status</th>
                        <th class="hr-col-act text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($employees as $e)
                    @php $slip = $slips[$e->id] ?? null; $adv = $advanceOpen[$e->id] ?? 0; @endphp
                    <tr>
                        <td class="hr-td-main">
                            <div class="db-client">
                                <span class="db-avatar {{ $e->isActive() ? '' : 'is-inactive' }}">{{ $e->initials }}</span>
                                <div class="db-client-body">
                                    <a href="{{ route('employees.show', $e) }}" class="db-client-name">{{ $e->name }}</a>
                                    <div class="db-client-meta">
                                        @if($e->phone)<a href="tel:{{ $e->phone }}"><i class="fas fa-phone-alt me-1"></i>{{ $e->phone }}</a>@endif
                                        <span>{{ $e->payment_method_label }}{{ $e->payment_account ? ': ' . $e->payment_account : '' }}</span>
                                        @if($e->technician_id)<span class="db-tag" title="Linked to a technician">Technician</span>@endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="hr-td-wide" data-label="Designation">
                            <div class="fw-semibold">{{ $e->designation }}</div>
                            <div class="hr-sub">{{ $e->join_date ? 'Joined ' . $e->join_date->format('d M Y') : 'Join date not set' }}</div>
                        </td>
                        <td class="hr-td-wide" data-label="Salary">
                            <div class="hr-strong">{{ $money($e->monthly_salary) }}<span class="hr-sub fw-normal"> /month</span></div>
                            @if($adv > 0)<div class="hr-sub text-warning-emphasis"><i class="fas fa-hand-holding-usd me-1"></i>Advance {{ $money($adv) }}</div>@endif
                        </td>
                        <td class="hr-td-wide" data-label="{{ $periodLabel }}">
                            @if($slip)
                                <span class="db-pill is-{{ $slip->status }}">{{ $slip->status_label }}</span>
                                <div class="hr-sub mt-1">{{ $slip->due > 0 ? $money($slip->due) . ' due of ' . $money($slip->net_salary) : $money($slip->net_salary) . ' paid' }}</div>
                            @else
                                <span class="db-pill is-none">Not on sheet</span>
                            @endif
                        </td>
                        <td class="hr-td-status">
                            <span class="db-pill {{ $e->isActive() ? 'is-paid' : 'is-inactive' }}">{{ $e->isActive() ? 'Active' : 'Inactive' }}</span>
                            @if(!$e->isActive() && $e->left_at)<div class="hr-sub mt-1">Left {{ $e->left_at->format('d M Y') }}</div>@endif
                        </td>
                        <td class="hr-td-wide">
                            <div class="db-actions">
                                @if($slip && $slip->due > 0)
                                    <a class="db-act is-collect" style="background:var(--db-green);border-color:var(--db-green);color:#fff"
                                       href="{{ route('salaries.index', ['period' => $period, 'q' => $e->name]) }}"><i class="fas fa-money-bill-wave"></i> Pay</a>
                                @endif
                                <a class="db-act" href="{{ route('employees.show', $e) }}" title="Open"><i class="fas fa-eye"></i><span class="d-md-none">Open</span></a>
                                <a class="db-act" href="{{ route('employees.edit', $e) }}" title="Edit"><i class="fas fa-pen"></i><span class="d-md-none">Edit</span></a>
                                <div class="dropdown">
                                    <button type="button" class="db-act" data-bs-toggle="dropdown" data-fit-menu data-bs-popper-config='{"strategy":"fixed"}'
                                            aria-expanded="false" title="More" aria-label="More actions for {{ $e->name }}"><i class="fas fa-ellipsis-v"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('employees.show', $e) }}#advance"><i class="fas fa-hand-holding-usd text-warning"></i> Give advance</a></li>
                                        <li><a class="dropdown-item" href="{{ route('salaries.report', ['period' => $period]) }}"><i class="fas fa-chart-bar text-primary"></i> Salary report</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <form method="POST" action="{{ route('employees.toggle-status', $e) }}"
                                                  data-confirm="{{ $e->isActive() ? $e->name . ' will not get a salary in new months. Their history stays.' : $e->name . ' will be added to new salary sheets again.' }}"
                                                  data-confirm-title="{{ $e->isActive() ? 'Deactivate ' . $e->name . '?' : 'Activate ' . $e->name . '?' }}"
                                                  data-confirm-ok="{{ $e->isActive() ? 'Deactivate' : 'Activate' }}"
                                                  data-confirm-color="{{ $e->isActive() ? '#dc2626' : '#059669' }}">
                                                @csrf
                                                <button type="submit" class="dropdown-item {{ $e->isActive() ? 'text-danger' : 'text-success' }}">
                                                    <i class="fas {{ $e->isActive() ? 'fa-user-slash' : 'fa-user-check' }}"></i> {{ $e->isActive() ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="hr-empty">
                        <div class="db-empty">
                            <i class="fas fa-id-badge"></i>
                            @if($counts['all'] === 0 && $filters['q'] === '' && $filters['designation'] === '')
                                <strong>No employees yet</strong>
                                Add your staff to start making monthly salary sheets.
                                <div class="mt-3"><a href="{{ route('employees.create') }}" class="btn btn-primary btn-sm"><i class="fas fa-user-plus me-1"></i> New employee</a></div>
                            @else
                                <strong>No employees match</strong>
                                Try another search or status.
                            @endif
                        </div>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())
            <div class="db-foot">
                <span class="hr-sub">Showing {{ $employees->firstItem() }}–{{ $employees->lastItem() }} of {{ $employees->total() }}</span>
                {{ $employees->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
    @include('employees.partials.scripts')
@endsection

@extends('layouts.app')

@section('title')
    Bills
@endsection

@section('css')
    @include('due_bills.partials.list_styles')
@endsection

@section('content')
<div class="container-fluid py-4 db-page" id="db-page">

    <div class="db-head">
        <div>
            <h1><i class="fas fa-file-invoice-dollar"></i> Bills</h1>
            <p>Collect payments, send reminders and see who still owes — all from one list.</p>
        </div>
        <div class="db-head-actions">
            @can('reports.view')
                <a href="{{ route('due-bills.report') }}" class="db-hbtn"><i class="fas fa-chart-bar"></i> Report</a>
            @endcan
            <a href="{{ route('due-bill-payments.index') }}" class="db-hbtn"><i class="fas fa-receipt"></i> Payments</a>
            @can('billing.manage')
                <a href="{{ route('due-bills.generate') }}" class="db-hbtn is-accent" id="db-generate-link"><i class="fas fa-layer-group"></i> Monthly bills</a>
            @endcan
            <a href="{{ route('due-bills.create') }}" class="db-hbtn is-primary" id="db-new-link"><i class="fas fa-plus"></i> New bill</a>
        </div>
    </div>

    {{-- Summary cards: live numbers for the chosen month / ISP / search. Clicking one filters the list. --}}
    <div class="db-kpis">
        <button type="button" class="db-kpi" data-kpi-status="open" style="--db-kpi:#E5267B">
            <span class="db-kpi-label"><i class="fas fa-hand-holding-usd"></i> To collect</span>
            <span class="db-kpi-value" id="kpi-open-due">—</span>
            <span class="db-kpi-sub" id="kpi-open-sub">&nbsp;</span>
        </button>
        <button type="button" class="db-kpi" data-kpi-status="overdue" style="--db-kpi:#dc2626">
            <span class="db-kpi-label"><i class="fas fa-exclamation-circle"></i> Overdue</span>
            <span class="db-kpi-value" id="kpi-overdue-due">—</span>
            <span class="db-kpi-sub" id="kpi-overdue-sub">&nbsp;</span>
        </button>
        <button type="button" class="db-kpi" data-kpi-status="all" style="--db-kpi:#059669">
            <span class="db-kpi-label"><i class="fas fa-chart-pie"></i> <span id="kpi-billed-label">Billed</span></span>
            <span class="db-kpi-value" id="kpi-billed">—</span>
            <span class="db-kpi-bar" aria-hidden="true"><span id="kpi-billed-bar" style="width:0"></span></span>
            <span class="db-kpi-sub" id="kpi-billed-sub">&nbsp;</span>
        </button>
        <a href="{{ route('due-bill-payments.index') }}" class="db-kpi" style="--db-kpi:#7c3aed">
            <span class="db-kpi-label"><i class="fas fa-coins"></i> Collected today</span>
            <span class="db-kpi-value" id="kpi-today">—</span>
            <span class="db-kpi-sub" id="kpi-today-sub">&nbsp;</span>
        </a>
    </div>

    <div class="db-hub">
        <div class="db-toolbar">
            <div class="db-search">
                <i class="fas fa-search"></i>
                <input type="search" id="db-search" placeholder="Search name, customer ID, phone, month…" autocomplete="off"
                       spellcheck="false" aria-label="Search bills">
                <button type="button" class="db-search-clear d-none" id="db-search-clear" title="Clear search (Esc)" aria-label="Clear search">
                    <i class="fas fa-times-circle"></i>
                </button>
            </div>
            <div class="db-select">
                <i class="far fa-calendar"></i>
                <label for="db-period" class="visually-hidden">Month</label>
                <select id="db-period" class="form-select">
                    <option value="">All months</option>
                    @foreach($periods as $p)
                        <option value="{{ $p['value'] }}">{{ $p['label'] }}</option>
                    @endforeach
                </select>
            </div>
            @if($ispOptions->count() > 1)
                <div class="db-select">
                    <i class="fas fa-wifi"></i>
                    <label for="db-isp" class="visually-hidden">ISP</label>
                    <select id="db-isp" class="form-select">
                        <option value="">All ISPs</option>
                        @foreach($ispOptions as $isp)
                            <option value="{{ $isp }}">{{ ucfirst($isp) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="db-select">
                <i class="fas fa-sort-amount-down"></i>
                <label for="db-sort" class="visually-hidden">Sort</label>
                <select id="db-sort" class="form-select">
                    <option value="newest">Newest month first</option>
                    <option value="due_date">Due date: oldest first</option>
                    <option value="remaining">Highest due first</option>
                    <option value="name">Client name A → Z</option>
                    <option value="oldest">Oldest month first</option>
                </select>
            </div>
        </div>

        <div class="db-chips" id="db-chips" role="tablist" aria-label="Bill status">
            <button type="button" class="db-chip" data-status="open"><span class="db-chip-dot" style="background:#E5267B"></span> To collect <span class="db-chip-n" data-count="open">·</span></button>
            <button type="button" class="db-chip" data-status="overdue"><span class="db-chip-dot" style="background:#dc2626"></span> Overdue <span class="db-chip-n" data-count="overdue">·</span></button>
            <button type="button" class="db-chip" data-status="unpaid"><span class="db-chip-dot" style="background:#f87171"></span> Nothing paid <span class="db-chip-n" data-count="unpaid">·</span></button>
            <button type="button" class="db-chip" data-status="partial"><span class="db-chip-dot" style="background:#f59e0b"></span> Partly paid <span class="db-chip-n" data-count="partial">·</span></button>
            <button type="button" class="db-chip" data-status="paid"><span class="db-chip-dot" style="background:#10b981"></span> Paid <span class="db-chip-n" data-count="paid">·</span></button>
            <button type="button" class="db-chip" data-status="all">All bills <span class="db-chip-n" data-count="all">·</span></button>
        </div>

        <div class="db-summary" aria-live="polite">
            <span id="db-summary-text">Loading bills…</span>
            <button type="button" class="db-clear d-none" id="db-clear-all"><i class="fas fa-undo me-1"></i>Clear search &amp; filters</button>
        </div>
    </div>

    <div class="db-table-card" id="db-table-card">
        <div class="table-responsive">
            <table class="table db-table" id="bills-table">
                <thead>
                    <tr>
                        <th class="db-col-check"><input type="checkbox" class="db-check" id="db-check-page" title="Select every bill on this page" aria-label="Select page"></th>
                        <th class="db-col-client">Client</th>
                        <th class="db-col-month">Month &amp; due date</th>
                        <th class="db-col-money">Due / bill</th>
                        <th class="db-col-status">Status</th>
                        <th class="db-col-actions text-end">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <div class="db-bulk" id="db-bulk" role="region" aria-label="Selected bills">
        <span class="db-bulk-text"><strong id="db-bulk-count">0</strong> selected · <strong id="db-bulk-due">৳0</strong> due</span>
        <button type="button" class="is-remind" id="db-bulk-remind"><i class="fas fa-bell"></i> Send reminder SMS</button>
        <button type="button" class="is-clear" id="db-bulk-clear">Clear</button>
    </div>
</div>

@include('due_bills.partials.collect_modal')
@endsection

@section('scripts')
    @include('due_bills.partials.flash')
    @include('due_bills.partials.list_scripts')
@endsection

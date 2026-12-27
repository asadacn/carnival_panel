@extends('layouts.app')

@section('title')
    Billing Report
@endsection

@section('css')
    @include('due_bills.partials.list_styles')
<style>
    /* Report-only pieces; table, chips and hub come from list_styles (prefix db-). */
    .rp-ranges { display:flex; gap:6px; flex-wrap:wrap; align-items:center; }
    .rp-range-inputs { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .rp-range-inputs input { height:40px; border-radius:10px; border:1.5px solid #cbd5e1; padding:0 10px; font-size:.86rem; background:#fff; }
    .rp-range-inputs input:focus { border-color:var(--db-blue); box-shadow:0 0 0 4px rgba(229, 38, 123,.14); outline:none; }
    .rp-range-inputs span { color:var(--db-muted); font-size:.85rem; }
    @media (max-width: 575px) { .rp-range-inputs { width:100%; flex-wrap:nowrap; } .rp-range-inputs input { flex:1 1 0; min-width:0; } }
    .rp-row { display:flex; gap:10px 16px; flex-wrap:wrap; align-items:center; justify-content:space-between; }
    .rp-row + .rp-row { margin-top:12px; }

    .rp-panels { display:grid; grid-template-columns:minmax(0, 1.5fr) minmax(0, 1fr); gap:14px; margin-bottom:14px; }
    @media (max-width: 1199px) { .rp-panels { grid-template-columns:1fr; } }
    .rp-panel { background:#fff; border:1px solid var(--db-line); border-radius:14px; overflow:hidden; display:flex; flex-direction:column; }
    .rp-panel-head { padding:12px 16px; border-bottom:1px solid var(--db-line); display:flex; justify-content:space-between; align-items:center; gap:8px; }
    .rp-panel-head h2 { font-size:.95rem; font-weight:800; color:var(--db-ink); margin:0; display:flex; gap:8px; align-items:center; }
    .rp-panel-head h2 i { color:var(--db-blue); }
    .rp-panel-head small { color:var(--db-muted); font-size:.78rem; }
    .rp-panel-body { padding:4px 0; overflow-y:auto; overflow-x:hidden; max-height:430px; }
    @media (max-width: 575px) { .rp-panel-body { overflow-x:auto; } }
    .rp-side { display:flex; flex-direction:column; gap:14px; }

    table.rp-months { width:100%; border-collapse:separate; border-spacing:0; font-size:.86rem; font-variant-numeric:tabular-nums; }
    table.rp-months th { position:sticky; top:0; background:var(--db-soft); font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em;
                         color:var(--db-muted); padding:8px 12px; text-align:right; white-space:nowrap; z-index:1; }
    table.rp-months th:first-child, table.rp-months td:first-child { text-align:left; }
    table.rp-months td { padding:9px 12px; border-top:1px solid #f1f5f9; text-align:right; white-space:nowrap; }
    table.rp-months tbody tr { cursor:pointer; }
    table.rp-months tbody tr:hover td { background:#f8fbff; }
    table.rp-months tbody tr.is-on td { background:#FEF4F9; }
    table.rp-months tfoot td { font-weight:800; background:var(--db-soft); border-top:2px solid var(--db-line); }
    .rp-month { font-weight:700; color:var(--db-ink); }
    .rp-due { color:var(--db-red); font-weight:700; }
    .rp-rate { display:flex; align-items:center; gap:8px; justify-content:flex-end; }
    .rp-rate .db-bar { width:70px; margin:0; }
    .rp-rate b { min-width:36px; text-align:right; }
    @media (max-width: 575px) { .rp-hide-sm { display:none; } .rp-rate .db-bar { width:40px; } }

    .rp-aging { padding:10px 16px 14px; display:flex; flex-direction:column; gap:8px; }
    .rp-page button.rp-age { display:grid; grid-template-columns:120px 1fr auto; gap:10px; align-items:center; width:100%; text-align:left;
                             border:1px solid transparent; background:transparent; border-radius:10px; padding:6px 8px; cursor:pointer; transform:none; }
    .rp-page button.rp-age:hover { background:var(--db-soft); }
    .rp-page button.rp-age.is-on { border-color:var(--db-ink); background:#fff; }
    .rp-age-label { font-size:.82rem; font-weight:700; color:#334155; }
    .rp-age-bar { height:10px; background:#eef2f7; border-radius:99px; overflow:hidden; }
    .rp-age-bar span { display:block; height:100%; border-radius:99px; }
    .rp-age-num { font-size:.84rem; font-weight:800; color:var(--db-ink); font-variant-numeric:tabular-nums; text-align:right; white-space:nowrap; }
    .rp-age-num small { display:block; font-weight:600; color:var(--db-muted); font-size:.72rem; }

    .rp-debtors { list-style:none; margin:0; padding:0; }
    .rp-debtors li { border-top:1px solid #f1f5f9; }
    .rp-debtors li:first-child { border-top:0; }
    .rp-page button.rp-debtor { display:flex; justify-content:space-between; gap:10px; width:100%; text-align:left; border:0; background:transparent;
                                padding:9px 16px; cursor:pointer; align-items:center; transform:none; }
    .rp-page button.rp-debtor:hover { background:#f8fbff; }
    .rp-debtor-name { font-weight:700; color:var(--db-ink); font-size:.88rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .rp-debtor-sub { font-size:.75rem; color:var(--db-muted); }
    .rp-debtor-due { font-weight:800; color:var(--db-red); white-space:nowrap; font-variant-numeric:tabular-nums; text-align:right; }
    .rp-debtor-due small { display:block; color:var(--db-muted); font-weight:600; font-size:.72rem; }
    .rp-rank { width:22px; height:22px; border-radius:50%; background:#f1f5f9; color:#475569; font-size:.72rem; font-weight:800; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }

    .rp-isps { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:10px; padding:12px 16px 14px; }
    .rp-page button.rp-isp { border:1px solid var(--db-line); border-radius:12px; padding:10px 12px; background:#fff; text-align:left; cursor:pointer; transform:none; }
    .rp-page button.rp-isp:hover, .rp-page button.rp-isp.is-on { border-color:var(--db-blue); }
    .rp-isp b { display:block; font-size:.9rem; color:var(--db-ink); text-transform:capitalize; }
    .rp-isp span { display:block; font-size:.76rem; color:var(--db-muted); }

    .rp-token { display:inline-flex; align-items:center; gap:6px; background:#FEF4F9; color:#A3125A; border-radius:99px; padding:3px 6px 3px 10px; font-size:.8rem; font-weight:600; }
    .rp-page .rp-token button { border:0; background:rgba(55,48,163,.12); color:#A3125A; width:18px; height:18px; border-radius:50%; font-size:.65rem; display:inline-flex; align-items:center; justify-content:center; padding:0; transform:none; }
    .rp-empty { padding:24px 16px; text-align:center; color:var(--db-muted); font-size:.88rem; }
    .rp-col-due { width:110px; }
    .rp-col-receiver { width:150px; }
    .rp-receiver { overflow-wrap:anywhere; }
    .rp-receiver i { color:var(--db-muted); }
    /* cards: the report table has no checkbox column */
    .rp-page .db-table-card.is-cards table.db-table tbody tr { grid-template-columns:minmax(0,1fr) auto;
        grid-template-areas:"client status" "month month" "money money" "receiver receiver" "actions actions"; }
    .rp-page .db-table-card.is-cards td.rp-td-receiver { grid-area:receiver; }
    .rp-page .db-table-card.is-cards .rp-receiver.is-none { display:none; }
    .rp-page .db-table-card:not(.is-cards) .rp-receiver-label { display:none; }
</style>
@endsection

@section('content')
<div class="container-fluid py-4 db-page rp-page" id="rp-page">

    <div class="db-head">
        <div>
            <h1><i class="fas fa-chart-bar"></i> Billing report</h1>
            <p id="rp-title">All months</p>
        </div>
        <div class="db-head-actions">
            <a href="{{ route('due-bills.index') }}" class="db-hbtn"><i class="fas fa-list"></i> Bills</a>
            <a href="{{ route('due-bill-payments.report') }}" class="db-hbtn"><i class="fas fa-user-check"></i> Who received</a>
            <a href="{{ route('due-bills.report.print') }}" class="db-hbtn" id="rp-print" target="_blank" rel="noopener"><i class="fas fa-print"></i> Print / PDF</a>
            <a href="{{ route('due-bills.report.export') }}" class="db-hbtn is-accent" id="rp-export"><i class="fas fa-file-excel"></i> Download Excel</a>
        </div>
    </div>

    <div class="db-hub">
        <div class="rp-row">
            <div class="rp-ranges" id="rp-ranges" aria-label="Quick date ranges">
                <button type="button" class="db-chip" data-range="this">This month</button>
                <button type="button" class="db-chip" data-range="last">Last month</button>
                <button type="button" class="db-chip" data-range="3">Last 3 months</button>
                <button type="button" class="db-chip" data-range="6">Last 6 months</button>
                <button type="button" class="db-chip" data-range="year">This year</button>
                <button type="button" class="db-chip" data-range="all">All time</button>
            </div>
            <div class="rp-range-inputs">
                <label class="visually-hidden" for="rp-from">From month</label>
                <input type="month" id="rp-from" min="{{ $firstPeriod }}" title="From month">
                <span>to</span>
                <label class="visually-hidden" for="rp-to">To month</label>
                <input type="month" id="rp-to" title="To month">
            </div>
        </div>
        <div class="db-toolbar mt-3">
            <div class="db-search">
                <i class="fas fa-search"></i>
                <input type="search" id="db-search" placeholder="Search name, customer ID, phone, month…" autocomplete="off" spellcheck="false" aria-label="Search bills">
                <button type="button" class="db-search-clear d-none" id="db-search-clear" title="Clear search (Esc)" aria-label="Clear search"><i class="fas fa-times-circle"></i></button>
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
                    <option value="remaining">Highest due first</option>
                    <option value="due_date">Due date: oldest first</option>
                    <option value="name">Client name A → Z</option>
                    <option value="oldest">Oldest month first</option>
                </select>
            </div>
        </div>
        <div class="db-chips" id="db-chips" aria-label="Bill status">
            <button type="button" class="db-chip" data-status="all">All bills <span class="db-chip-n" data-count="all">·</span></button>
            <button type="button" class="db-chip" data-status="open"><span class="db-chip-dot" style="background:#E5267B"></span> To collect <span class="db-chip-n" data-count="open">·</span></button>
            <button type="button" class="db-chip" data-status="overdue"><span class="db-chip-dot" style="background:#dc2626"></span> Overdue <span class="db-chip-n" data-count="overdue">·</span></button>
            <button type="button" class="db-chip" data-status="unpaid"><span class="db-chip-dot" style="background:#f87171"></span> Nothing paid <span class="db-chip-n" data-count="unpaid">·</span></button>
            <button type="button" class="db-chip" data-status="partial"><span class="db-chip-dot" style="background:#f59e0b"></span> Partly paid <span class="db-chip-n" data-count="partial">·</span></button>
            <button type="button" class="db-chip" data-status="paid"><span class="db-chip-dot" style="background:#10b981"></span> Paid <span class="db-chip-n" data-count="paid">·</span></button>
        </div>
        <div class="db-summary" aria-live="polite">
            <span id="db-summary-text">Loading…</span>
            <span id="rp-tokens" class="d-inline-flex gap-2 flex-wrap"></span>
            <button type="button" class="db-clear d-none" id="db-clear-all"><i class="fas fa-undo me-1"></i>Reset report</button>
        </div>
    </div>

    <div class="db-kpis">
        <div class="db-kpi" style="--db-kpi:#E5267B; cursor:default">
            <span class="db-kpi-label"><i class="fas fa-file-invoice"></i> Billed</span>
            <span class="db-kpi-value" id="kpi-billed">—</span>
            <span class="db-kpi-sub" id="kpi-billed-sub">&nbsp;</span>
        </div>
        <div class="db-kpi" style="--db-kpi:#059669; cursor:default">
            <span class="db-kpi-label"><i class="fas fa-check-circle"></i> Collected</span>
            <span class="db-kpi-value" id="kpi-collected">—</span>
            <span class="db-kpi-bar" aria-hidden="true"><span id="kpi-rate-bar" style="width:0"></span></span>
            <span class="db-kpi-sub" id="kpi-collected-sub">&nbsp;</span>
        </div>
        <button type="button" class="db-kpi" data-kpi-status="open" style="--db-kpi:#d97706">
            <span class="db-kpi-label"><i class="fas fa-hand-holding-usd"></i> Still to collect</span>
            <span class="db-kpi-value" id="kpi-due">—</span>
            <span class="db-kpi-sub" id="kpi-due-sub">&nbsp;</span>
        </button>
        <button type="button" class="db-kpi" data-kpi-status="overdue" style="--db-kpi:#dc2626">
            <span class="db-kpi-label"><i class="fas fa-exclamation-circle"></i> Overdue</span>
            <span class="db-kpi-value" id="kpi-overdue">—</span>
            <span class="db-kpi-sub" id="kpi-overdue-sub">&nbsp;</span>
        </button>
    </div>

    <div class="rp-panels">
        <section class="rp-panel">
            <div class="rp-panel-head">
                <h2><i class="far fa-calendar-alt"></i> Month by month</h2>
                <small>Click a month to see only its bills</small>
            </div>
            <div class="rp-panel-body">
                <table class="rp-months">
                    <thead><tr><th>Month</th><th class="rp-hide-sm">Bills</th><th>Billed</th><th class="rp-hide-sm">Collected</th><th>Due</th><th>Collected %</th></tr></thead>
                    <tbody id="rp-months"><tr><td colspan="6" class="rp-empty">Loading…</td></tr></tbody>
                    <tfoot id="rp-months-foot"></tfoot>
                </table>
            </div>
        </section>
        <div class="rp-side">
            <section class="rp-panel">
                <div class="rp-panel-head">
                    <h2><i class="fas fa-hourglass-half"></i> How late is the money?</h2>
                    <small>Open bills only</small>
                </div>
                <div class="rp-aging" id="rp-aging"><div class="rp-empty">Loading…</div></div>
            </section>
            @if($ispOptions->count() > 1)
                <section class="rp-panel">
                    <div class="rp-panel-head"><h2><i class="fas fa-wifi"></i> By ISP</h2></div>
                    <div class="rp-isps" id="rp-isps"></div>
                </section>
            @endif
        </div>
    </div>

    <section class="rp-panel mb-3">
        <div class="rp-panel-head">
            <h2><i class="fas fa-user-clock"></i> Clients who owe the most</h2>
            <small>Click a client to see only their bills</small>
        </div>
        <ul class="rp-debtors" id="rp-debtors"><li class="rp-empty">Loading…</li></ul>
    </section>

    <div class="db-table-card" id="db-table-card">
        <div class="rp-panel-head"><h2><i class="fas fa-list"></i> Bills</h2><small id="rp-table-note"></small></div>
        <div class="table-responsive">
            <table class="table db-table" id="report-table">
                <thead>
                    <tr>
                        <th class="db-col-client">Client</th>
                        <th class="db-col-month">Month &amp; due date</th>
                        <th class="db-col-money">Due / bill</th>
                        <th class="db-col-status">Status</th>
                        <th class="rp-col-receiver">Received by</th>
                        <th class="rp-col-due text-end">&nbsp;</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('clients.partials.copy_script')
<script>
$(function () {
    var CUR = @json($currency);
    var FILTER_CLIENT = @json($filterClient);
    var AGE_LABELS = @json(\App\Services\DueBillListQuery::AGE_LABELS);
    var AGE_COLORS = { current: '#94a3b8', '1_30': '#f59e0b', '31_60': '#f97316', '61_90': '#ef4444', '90_plus': '#991b1b' };
    var URLS = {
        data: @json(route('due-bills.report')),
        exp: @json(route('due-bills.report.export')),
        print: @json(route('due-bills.report.print')),
        show: @json(route('due-bills.show', ['due_bill' => '__ID__']))
    };
    var STATUS_LABELS = { all: '', open: 'to collect', overdue: 'overdue', unpaid: 'with nothing paid', partial: 'partly paid', paid: 'paid' };

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { n = Math.round((Number(n) || 0) * 100) / 100; return CUR + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); }
    function plural(n, one, many) { return n.toLocaleString('en-IN') + ' ' + (n === 1 ? one : (many || one + 's')); }
    function ym(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); }
    function monthLabel(p) { var m = /^(\d{4})-(\d{2})$/.exec(p || ''); return m ? new Date(+m[1], +m[2] - 1, 1).toLocaleString('en-US', { month: 'short', year: 'numeric' }) : ''; }

    // ── state ─────────────────────────────────────────────────────────────
    var p = new URLSearchParams(window.location.search);
    var state = {
        from: p.get('from') || '', to: p.get('to') || '', isp: p.get('isp') || '', status: p.get('status') || 'all',
        age: p.get('age') || '', client_id: p.get('client_id') || '', q: p.get('q') || '', sort: p.get('sort') || 'newest'
    };
    if (!STATUS_LABELS.hasOwnProperty(state.status)) { state.status = 'all'; }
    if (!AGE_LABELS[state.age]) { state.age = ''; }

    function query(extra) {
        var q = new URLSearchParams();
        ['from', 'to', 'isp', 'age', 'client_id', 'q'].forEach(function (k) { if (state[k]) { q.set(k, state[k]); } });
        if (state.status !== 'all') { q.set('status', state.status); }
        if (state.sort !== 'newest') { q.set('sort', state.sort); }
        Object.keys(extra || {}).forEach(function (k) { q.set(k, extra[k]); });
        return q.toString();
    }

    function rangeKey() {
        var now = new Date(), cur = ym(now), last = ym(new Date(now.getFullYear(), now.getMonth() - 1, 1));
        if (!state.from && !state.to) { return 'all'; }
        if (state.from === last && state.to === last) { return 'last'; }
        if (state.to !== cur) { return ''; }
        if (state.from === cur) { return 'this'; }
        if (state.from === ym(new Date(now.getFullYear(), now.getMonth() - 2, 1))) { return '3'; }
        if (state.from === ym(new Date(now.getFullYear(), now.getMonth() - 5, 1))) { return '6'; }
        if (state.from === now.getFullYear() + '-01') { return 'year'; }
        return '';
    }

    function title() {
        var parts = [];
        if (state.from && state.to) { parts.push(state.from === state.to ? monthLabel(state.from) : monthLabel(state.from) + ' – ' + monthLabel(state.to)); }
        else if (state.from) { parts.push('From ' + monthLabel(state.from)); }
        else if (state.to) { parts.push('Up to ' + monthLabel(state.to)); }
        else { parts.push('All months'); }
        if (state.isp) { parts.push(state.isp.charAt(0).toUpperCase() + state.isp.slice(1)); }
        return parts.join(' · ');
    }

    function paintControls() {
        var r = rangeKey();
        $('#rp-ranges .db-chip').each(function () { $(this).toggleClass('is-active', this.dataset.range === r); });
        $('#rp-from').val(state.from); $('#rp-to').val(state.to);
        $('#db-search').val(state.q); $('#db-search-clear').toggleClass('d-none', !state.q);
        $('#db-isp').val(state.isp).toggleClass('is-set', !!state.isp);
        $('#db-sort').val(state.sort);
        $('#db-chips .db-chip').each(function () { $(this).toggleClass('is-active', this.dataset.status === state.status); });
        $('.db-kpi[data-kpi-status]').each(function () { $(this).toggleClass('is-active', this.dataset.kpiStatus === state.status); });
        $('#rp-title').text(title());

        var tokens = [];
        if (state.age) { tokens.push(['age', AGE_LABELS[state.age]]); }
        if (state.client_id) { tokens.push(['client_id', 'Client: ' + (FILTER_CLIENT && String(FILTER_CLIENT.id) === String(state.client_id) ? FILTER_CLIENT.name : '#' + state.client_id)]); }
        $('#rp-tokens').html(tokens.map(function (t) {
            return '<span class="rp-token">' + esc(t[1]) + '<button type="button" data-drop="' + t[0] + '" aria-label="Remove filter">&times;</button></span>';
        }).join(''));

        var changed = state.from || state.to || state.isp || state.age || state.client_id || state.q || state.status !== 'all';
        $('#db-clear-all').toggleClass('d-none', !changed);
        $('#rp-export').attr('href', URLS.exp + (query() ? '?' + query() : ''));
        $('#rp-print').attr('href', URLS.print + (query() ? '?' + query() : ''));
        history.replaceState(null, '', window.location.pathname + (query() ? '?' + query() : ''));
    }

    // ── table ─────────────────────────────────────────────────────────────
    var needSummary = true;

    function statusOf(r) {
        if (!r.is_open) { return ['is-paid', 'Paid']; }
        if (r.due_in_days !== null && r.due_in_days < 0) { return ['is-overdue', 'Overdue']; }
        if (r.paid_amount > 0) { return ['is-partial', 'Partly paid']; }
        return ['is-unpaid', 'Unpaid'];
    }

    var table = $('#report-table').DataTable({
        processing: true, serverSide: true, ordering: false, searching: true, autoWidth: false,
        pageLength: 25, lengthMenu: [[25, 50, 100], [25, 50, 100]],
        dom: 'rt<"db-foot"<"d-flex align-items-center gap-3 flex-wrap"li>p>',
        search: { search: state.q },
        ajax: {
            url: URLS.data,
            data: function (d) {
                ['from', 'to', 'isp', 'status', 'age', 'client_id', 'sort'].forEach(function (k) { d[k] = state[k]; });
                if (needSummary) { d.with_summary = 1; }
            }
        },
        language: {
            processing: '<i class="fas fa-spinner fa-spin me-2"></i>Loading…', info: '_START_–_END_ of _TOTAL_', infoEmpty: '', infoFiltered: '',
            lengthMenu: 'Show _MENU_', zeroRecords: '<div class="db-empty"><i class="far fa-folder-open"></i><strong>No bills for this report</strong>Try a wider date range or another status.</div>',
            emptyTable: '<div class="db-empty"><i class="far fa-folder-open"></i><strong>No bills for this report</strong>Try a wider date range or another status.</div>',
            paginate: { previous: '‹', next: '›' }
        },
        columns: [
            { data: null, className: 'db-td-client', render: function (d, t, r) {
                var name = r.client_name || 'Deleted client';
                return '<div class="db-client"><div class="db-avatar' + (r.client_status && r.client_status !== 'Active' ? ' is-inactive' : '') + '">' + esc((name.trim()[0] || '?').toUpperCase()) + '</div>'
                    + '<div class="db-client-body"><a href="#" class="db-client-name" data-client="' + r.client_id + '" data-name="' + esc(name) + '" title="Report for this client only">' + esc(name) + '</a>'
                    + '<div class="db-client-meta">' + (r.client_username ? '<button type="button" class="db-id cl-copy" data-copy="' + esc(r.client_username) + '" title="Copy customer ID">' + esc(r.client_username) + ' <i class="far fa-copy"></i></button>' : '')
                    + (r.client_contact ? '<a href="tel:' + esc(r.client_contact) + '"><i class="fas fa-phone-alt me-1"></i>' + esc(r.client_contact) + '</a>' : '') + '</div>'
                    + (r.client_address && !/^\s*(n\/?a|-+)?\s*$/i.test(r.client_address) ? '<div class="db-client-address" title="' + esc(r.client_address) + '"><i class="fas fa-map-marker-alt me-1"></i>' + esc(r.client_address) + '</div>' : '')
                    + '</div></div>';
            } },
            { data: null, className: 'db-td-month', render: function (d, t, r) {
                var due = '';
                if (r.due_label) {
                    if (r.is_open && r.due_in_days < 0) { due = '<div class="db-due is-late">' + plural(-r.due_in_days, 'day') + ' late · due ' + esc(r.due_label) + '</div>'; }
                    else { due = '<div class="db-due">Due ' + esc(r.due_label) + '</div>'; }
                }
                return '<div class="db-month">' + esc(r.period) + '</div>' + due;
            } },
            { data: null, className: 'db-td-money', render: function (d, t, r) {
                var pct = r.amount > 0 ? Math.min(100, Math.round(r.paid_amount / r.amount * 100)) : 0;
                return '<div class="db-money"><div class="db-money-top">'
                    + (r.is_open ? '<span class="db-money-due">' + money(r.remaining) + '</span>' : '<span class="db-money-due is-zero"><i class="fas fa-check-circle me-1"></i>Paid</span>')
                    + '<span class="db-money-of">' + (r.paid_amount > 0 && r.is_open ? money(r.paid_amount) + ' of ' : '') + money(r.amount) + '</span></div>'
                    + '<div class="db-bar"><span style="width:' + pct + '%"></span></div></div>';
            } },
            { data: null, className: 'db-td-status', render: function (d, t, r) { var s = statusOf(r); return '<span class="db-pill ' + s[0] + '">' + s[1] + '</span>'; } },
            { data: null, className: 'rp-td-receiver', render: function (d, t, r) {
                return r.received_by_names
                    ? '<div class="rp-receiver"><i class="fas fa-user-check me-1"></i><span class="rp-receiver-label">Received by </span>' + esc(r.received_by_names) + '</div>'
                    : '<div class="rp-receiver is-none text-muted">—</div>';
            } },
            { data: null, className: 'db-td-actions text-end', render: function (d, t, r) {
                return '<div class="db-actions"><a class="db-act" href="' + URLS.show.replace('__ID__', r.id) + '" title="Open bill"><i class="fas fa-arrow-right"></i><span>Open</span></a></div>';
            } }
        ],
        drawCallback: function (settings) {
            var json = settings.json || {};
            if (json.totals) { paintSummary(json); needSummary = false; }
            $('#rp-table-note').text(json.recordsFiltered != null ? plural(json.recordsFiltered, 'bill') : '');
        }
    });

    function paintSummary(j) {
        var t = j.totals, s = j.stats, counts = s.counts || {};
        $('#db-chips [data-count]').each(function () { var n = counts[this.dataset.count]; $(this).text(n == null ? '·' : n.toLocaleString('en-IN')); });

        $('#kpi-billed').text(money(t.billed));
        $('#kpi-billed-sub').text(plural(t.bills, 'bill') + ' · ' + plural(t.clients, 'client'));
        $('#kpi-collected').text(money(t.collected));
        $('#kpi-rate-bar').css('width', Math.min(100, t.rate) + '%');
        $('#kpi-collected-sub').text(t.rate + '% of what was billed');
        $('#kpi-due').text(money(s.open_due));
        $('#kpi-due-sub').text(plural(counts.open || 0, 'bill') + ' not fully paid');
        $('#kpi-overdue').text(money(s.overdue_due));
        $('#kpi-overdue-sub').text(counts.overdue ? plural(counts.overdue, 'bill') + ' past the due date' : 'Nothing past its due date');

        var parts = ['<strong>' + plural(t.bills, 'bill') + '</strong>'];
        if (STATUS_LABELS[state.status]) { parts.push(STATUS_LABELS[state.status]); }
        if (state.q) { parts.push('matching “' + esc(state.q) + '”'); }
        parts.push('· billed ' + esc(money(t.billed)) + ', collected ' + esc(money(t.collected)) + ' (' + t.rate + '%)');
        $('#db-summary-text').html(parts.join(' '));

        // month by month
        var months = j.monthly || [];
        if (!months.length) {
            $('#rp-months').html('<tr><td colspan="6" class="rp-empty">No bills in this range.</td></tr>'); $('#rp-months-foot').empty();
        } else {
            var single = state.from && state.from === state.to ? state.from : '';
            $('#rp-months').html(months.map(function (m) {
                return '<tr data-period="' + m.period + '" class="' + (m.period === single ? 'is-on' : '') + '" title="Show only ' + esc(m.label) + '">'
                    + '<td class="rp-month">' + esc(m.label) + '</td><td class="rp-hide-sm">' + m.bills + '</td><td>' + esc(money(m.billed)) + '</td>'
                    + '<td class="rp-hide-sm">' + esc(money(m.collected)) + '</td><td class="' + (m.due > 0 ? 'rp-due' : '') + '">' + (m.due > 0 ? esc(money(m.due)) : '—') + '</td>'
                    + '<td><div class="rp-rate"><div class="db-bar"><span style="width:' + Math.min(100, m.rate) + '%"></span></div><b>' + m.rate + '%</b></div></td></tr>';
            }).join(''));
            $('#rp-months-foot').html(months.length > 1
                ? '<tr><td>Total</td><td class="rp-hide-sm">' + t.bills + '</td><td>' + esc(money(t.billed)) + '</td><td class="rp-hide-sm">' + esc(money(t.collected)) + '</td><td>' + esc(money(t.due)) + '</td><td>' + t.rate + '%</td></tr>'
                : '');
        }

        // aging
        var aging = j.aging || [], max = Math.max.apply(null, aging.map(function (a) { return a.amount; }).concat([0]));
        $('#rp-aging').html(max <= 0 ? '<div class="rp-empty"><i class="fas fa-check-circle text-success me-1"></i>Nothing left to collect here.</div>' : aging.map(function (a) {
            return '<button type="button" class="rp-age' + (state.age === a.key ? ' is-on' : '') + '" data-age="' + a.key + '" title="Show these bills">'
                + '<span class="rp-age-label">' + esc(a.label) + '</span>'
                + '<span class="rp-age-bar"><span style="width:' + (max ? Math.round(a.amount / max * 100) : 0) + '%;background:' + AGE_COLORS[a.key] + '"></span></span>'
                + '<span class="rp-age-num">' + esc(money(a.amount)) + '<small>' + plural(a.bills, 'bill') + '</small></span></button>';
        }).join(''));

        // ISPs
        $('#rp-isps').html((j.isps || []).map(function (i) {
            return '<button type="button" class="rp-isp' + (state.isp === i.isp ? ' is-on' : '') + '" data-isp="' + esc(i.isp) + '"><b>' + esc(i.isp || 'No ISP') + '</b>'
                + '<span>Billed ' + esc(money(i.billed)) + '</span><span>Collected ' + esc(money(i.collected)) + ' (' + i.rate + '%)</span>'
                + '<span class="' + (i.due > 0 ? 'text-danger fw-bold' : '') + '">Due ' + esc(money(i.due)) + '</span></button>';
        }).join('') || '<div class="rp-empty">No bills.</div>');

        // top debtors
        var d = j.debtors || [];
        $('#rp-debtors').html(d.length ? d.map(function (c, i) {
            return '<li><button type="button" class="rp-debtor" data-client="' + c.client_id + '" data-name="' + esc(c.name) + '">'
                + '<span class="d-flex gap-2 align-items-center" style="min-width:0"><span class="rp-rank">' + (i + 1) + '</span><span style="min-width:0">'
                + '<span class="rp-debtor-name d-block">' + esc(c.name || 'Deleted client') + '</span>'
                + '<span class="rp-debtor-sub">' + esc(c.username || '') + (c.contact ? ' · ' + esc(c.contact) : '') + ' · ' + plural(c.bills, 'month') + '</span></span></span>'
                + '<span class="rp-debtor-due">' + esc(money(c.due)) + (c.days_late > 0 ? '<small>oldest ' + plural(c.days_late, 'day') + ' late</small>' : '<small>not due yet</small>') + '</span>'
                + '</button></li>';
        }).join('') : '<li class="rp-empty"><i class="fas fa-check-circle text-success me-1"></i>No one owes money in this report.</li>');
    }

    function reload() { needSummary = true; paintControls(); table.ajax.reload(); }

    // ── controls ──────────────────────────────────────────────────────────
    $('#rp-ranges').on('click', '.db-chip', function () {
        var now = new Date(), cur = ym(now);
        switch (this.dataset.range) {
            case 'this': state.from = cur; state.to = cur; break;
            case 'last': state.from = state.to = ym(new Date(now.getFullYear(), now.getMonth() - 1, 1)); break;
            case '3': state.from = ym(new Date(now.getFullYear(), now.getMonth() - 2, 1)); state.to = cur; break;
            case '6': state.from = ym(new Date(now.getFullYear(), now.getMonth() - 5, 1)); state.to = cur; break;
            case 'year': state.from = now.getFullYear() + '-01'; state.to = cur; break;
            default: state.from = ''; state.to = '';
        }
        reload();
    });
    $('#rp-from, #rp-to').on('change', function () {
        state.from = $('#rp-from').val(); state.to = $('#rp-to').val();
        if (state.from && state.to && state.from > state.to) { var x = state.from; state.from = state.to; state.to = x; }
        reload();
    });
    $('#db-chips').on('click', '.db-chip', function () { state.status = this.dataset.status; reload(); });
    $('.db-kpi[data-kpi-status]').on('click', function () { state.status = this.dataset.kpiStatus; reload(); });
    $('#db-isp').on('change', function () { state.isp = this.value; reload(); });
    $('#db-sort').on('change', function () { state.sort = this.value; paintControls(); table.ajax.reload(); });

    var timer = null;
    $('#db-search').on('input', function () {
        var v = this.value; $('#db-search-clear').toggleClass('d-none', !v);
        clearTimeout(timer);
        timer = setTimeout(function () { state.q = v.trim(); needSummary = true; paintControls(); table.search(state.q).draw(); }, 350);
    }).on('keydown', function (e) { if (e.key === 'Escape') { this.value = ''; $(this).trigger('input'); } });
    $('#db-search-clear').on('click', function () { $('#db-search').val('').trigger('input').focus(); });

    $('#rp-months').on('click', 'tr[data-period]', function () {
        var p = this.dataset.period;
        if (state.from === p && state.to === p) { state.from = ''; state.to = ''; } else { state.from = p; state.to = p; }
        reload();
    });
    $('#rp-aging').on('click', '[data-age]', function () { state.age = state.age === this.dataset.age ? '' : this.dataset.age; reload(); });
    $('#rp-isps').on('click', '[data-isp]', function () { state.isp = state.isp === this.dataset.isp ? '' : this.dataset.isp; reload(); });
    $(document).on('click', '[data-client]', function (e) {
        e.preventDefault();
        state.client_id = this.dataset.client; FILTER_CLIENT = { id: Number(this.dataset.client), name: this.dataset.name };
        reload();
        document.getElementById('rp-page').scrollIntoView({ behavior: 'smooth' });
    });
    $('#rp-tokens').on('click', '[data-drop]', function () { state[this.dataset.drop] = ''; reload(); });
    $('#db-clear-all').on('click', function () {
        state = { from: '', to: '', isp: '', status: 'all', age: '', client_id: '', q: '', sort: state.sort };
        $('#db-search').val(''); table.search('');
        reload();
    });

    var card = document.getElementById('db-table-card');
    function layout() { card.classList.toggle('is-cards', card.clientWidth < 900); }
    if (window.ResizeObserver) { new ResizeObserver(layout).observe(card); } else { $(window).on('resize', layout); }
    layout();

    paintControls();
});
</script>
@endsection

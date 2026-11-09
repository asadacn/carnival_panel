@extends('layouts.app')

@section('title')
    Monthly Bills
@endsection

@section('css')
<style>
    .gb-page { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --soft:#f8fafc; }
    .gb-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    .gb-head h1 { font-size:1.45rem; font-weight:800; color:var(--ink); margin:0; display:flex; gap:10px; align-items:center; }
    .gb-head h1 i { color:#059669; }
    .gb-head p { margin:4px 0 0; color:var(--muted); font-size:.9rem; max-width:720px; }
    .gb-page a.gb-back { display:inline-flex; gap:8px; align-items:center; height:40px; padding:0 14px; border-radius:10px; border:1px solid var(--line); background:#fff; color:#334155; font-weight:600; text-decoration:none; font-size:.88rem; }
    .gb-page a.gb-back:hover { background:var(--soft); }
    .gb-card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:16px; margin-bottom:14px; }
    .gb-step { font-size:.72rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:var(--muted); margin-bottom:12px; display:flex; gap:8px; align-items:center; }
    .gb-step b { width:22px; height:22px; border-radius:50%; background:var(--ink); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:.72rem; }
    .gb-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px 14px; align-items:start; }
    .gb-grid label.gb-l { font-size:.8rem; font-weight:700; color:#334155; margin-bottom:5px; display:block; }
    .gb-grid .form-control, .gb-grid .form-select { height:42px; border-radius:10px; border:1.5px solid #cbd5e1; }
    .gb-hint { font-size:.76rem; color:var(--muted); margin-top:4px; }
    .gb-switch { display:flex; align-items:center; gap:8px; height:42px; }

    .gb-stats { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:12px; }
    .gb-page button.gb-stat { border:1px solid var(--line); background:var(--soft); border-radius:12px; padding:10px 14px; text-align:left; min-width:150px; cursor:pointer; transform:none; }
    .gb-page button.gb-stat.is-on { border-color:var(--ink); box-shadow:0 0 0 2px var(--ink) inset; background:#fff; }
    .gb-stat span { display:block; font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); }
    .gb-stat strong { font-size:1.25rem; color:var(--ink); font-variant-numeric:tabular-nums; }
    .gb-stat.is-ready strong { color:#047857; }
    .gb-stat.is-warn strong { color:#b45309; }

    .gb-tools { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:10px; }
    .gb-tools input[type=search] { height:40px; border-radius:10px; border:1.5px solid #cbd5e1; padding:0 12px; flex:1 1 240px; min-width:0; }
    .gb-table-wrap { max-height:520px; overflow:auto; border:1px solid var(--line); border-radius:12px; }
    table.gb-table { width:100%; border-collapse:collapse; font-size:.88rem; }
    table.gb-table th { position:sticky; top:0; background:var(--soft); z-index:1; font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); padding:9px 10px; border-bottom:1px solid var(--line); text-align:left; white-space:nowrap; }
    table.gb-table td { padding:9px 10px; border-top:1px solid #f1f5f9; vertical-align:middle; }
    table.gb-table tr.is-off td { color:#94a3b8; }
    table.gb-table td.num, table.gb-table th.num { text-align:right; font-variant-numeric:tabular-nums; }
    .gb-name { font-weight:700; color:var(--ink); }
    .gb-sub { font-size:.76rem; color:var(--muted); }
    .gb-badge { font-size:.72rem; font-weight:700; padding:3px 9px; border-radius:99px; white-space:nowrap; }
    .gb-badge.ready { background:#dcfce7; color:#166534; }
    .gb-badge.billed { background:#e2e8f0; color:#334155; }
    .gb-badge.no_price { background:#fef3c7; color:#92400e; }
    .gb-badge.done { background:#059669; color:#fff; }
    .gb-badge.failed { background:#fee2e2; color:#991b1b; }
    .gb-check { width:18px; height:18px; accent-color:#059669; cursor:pointer; }
    .gb-empty { text-align:center; padding:40px 10px; color:var(--muted); }

    .gb-bar { position:sticky; bottom:12px; z-index:5; background:var(--ink); color:#fff; border-radius:14px; padding:12px 14px 12px 18px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; box-shadow:0 16px 36px -14px rgba(15,23,42,.65); }
    .gb-bar-text { flex:1 1 260px; font-size:.92rem; }
    .gb-page button.gb-go { background:#10b981; color:#fff; border:0; height:42px; border-radius:10px; padding:0 18px; font-weight:700; transform:none; }
    .gb-page button.gb-go:hover { background:#059669; }
    .gb-page button.gb-go:disabled { opacity:.5; }
    .gb-progress { height:8px; background:rgba(255,255,255,.15); border-radius:99px; overflow:hidden; flex:1 1 100%; display:none; }
    .gb-progress span { display:block; height:100%; background:#34d399; width:0; transition:width .3s; }
    .gb-result { border-radius:12px; padding:14px 16px; margin-bottom:14px; display:none; }
    .gb-result.ok { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .gb-result.warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; }
</style>
@endsection

@section('content')
<div class="container-fluid py-4 gb-page">
    <div class="gb-head">
        <div>
            <h1><i class="fas fa-layer-group"></i> Monthly bills</h1>
            <p>Create one month's bill for all your active clients in one go. Each client is billed their package price;
               clients who already have a bill for that month are skipped, and advance money pays the new bill automatically.</p>
        </div>
        <a href="{{ route('due-bills.index') }}" class="gb-back"><i class="fas fa-arrow-left"></i> Back to bills</a>
    </div>

    <div class="gb-card">
        <div class="gb-step"><b>1</b> Choose the month</div>
        <div class="gb-grid">
            <div>
                <label class="gb-l" for="gb-period">Bill month</label>
                <input type="month" class="form-control" id="gb-period" value="{{ $period }}" required>
            </div>
            @if($ispOptions->count() > 1)
                <div>
                    <label class="gb-l" for="gb-isp">ISP</label>
                    <select class="form-select" id="gb-isp">
                        <option value="">All ISPs</option>
                        @foreach($ispOptions as $isp)
                            <option value="{{ $isp }}">{{ ucfirst($isp) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="gb-l" for="gb-bill-date">Bill date</label>
                <input type="date" class="form-control" id="gb-bill-date" required>
            </div>
            <div>
                <label class="gb-l" for="gb-due-date">Due date</label>
                <input type="date" class="form-control" id="gb-due-date" required>
                <div class="gb-hint" id="gb-due-hint">&nbsp;</div>
            </div>
            <div>
                <label class="gb-l">Who</label>
                <div class="gb-switch form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="gb-expired">
                    <label class="form-check-label" for="gb-expired">Also bill <b>Expired</b> clients</label>
                </div>
                <div class="gb-hint">Closed clients are never billed.</div>
            </div>
            <div>
                <label class="gb-l">SMS</label>
                <div class="gb-switch form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="gb-sms" checked>
                    <label class="form-check-label" for="gb-sms">Send each client a bill SMS</label>
                </div>
            </div>
        </div>
    </div>

    <div class="gb-result" id="gb-result"></div>

    <div class="gb-card">
        <div class="gb-step"><b>2</b> Check the list <span class="ms-1 fw-normal text-lowercase" id="gb-period-label"></span></div>
        <div class="gb-stats" id="gb-stats">
            <button type="button" class="gb-stat is-ready is-on" data-show="ready"><span>Will be billed</span><strong id="gb-n-ready">—</strong></button>
            <button type="button" class="gb-stat" data-show="billed"><span>Already billed</span><strong id="gb-n-billed">—</strong></button>
            <button type="button" class="gb-stat is-warn" data-show="no_price"><span>No package price</span><strong id="gb-n-noprice">—</strong></button>
            <button type="button" class="gb-stat" data-show="all"><span>All clients</span><strong id="gb-n-all">—</strong></button>
        </div>
        <div class="gb-tools">
            <input type="search" id="gb-search" placeholder="Find a client in this list…" autocomplete="off">
            <span class="small text-muted" id="gb-list-note"></span>
        </div>
        <div class="gb-table-wrap">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th style="width:40px"><input type="checkbox" class="gb-check" id="gb-check-all" title="Select all clients that can be billed" checked></th>
                        <th>Client</th>
                        <th>Package</th>
                        <th class="num">Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody id="gb-rows"><tr><td colspan="5" class="gb-empty"><i class="fas fa-spinner fa-spin me-2"></i>Loading clients…</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="gb-bar">
        <div class="gb-bar-text" id="gb-bar-text">Loading…</div>
        <button type="button" class="gb-go" id="gb-go" disabled><i class="fas fa-bolt me-1"></i> Create bills</button>
        <div class="gb-progress" id="gb-progress"><span></span></div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(function () {
    var CUR = @json($currency);
    var PREVIEW = @json(route('due-bills.generate.preview'));
    var RUN = @json(route('due-bills.generate.run'));
    var BILLS = @json(route('due-bills.index'));
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var BATCH = 20;

    var rows = [], picked = new Set(), view = 'ready', running = false, lastLoad = 0, outcome = {};

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { n = Math.round((Number(n) || 0) * 100) / 100; return CUR + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); }
    function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : (many || one + 's')); }

    // Bill date: today when billing the current month, otherwise the 1st of that month. Due date: 7 days later.
    function defaultDates() {
        var p = $('#gb-period').val(); if (!p) { return; }
        var y = +p.slice(0, 4), m = +p.slice(5, 7), now = new Date();
        var bill = (now.getFullYear() === y && now.getMonth() + 1 === m) ? now : new Date(y, m - 1, 1);
        var due = new Date(bill.getTime()); due.setDate(due.getDate() + 7);
        $('#gb-bill-date').val(iso(bill));
        $('#gb-due-date').val(iso(due)).attr('min', iso(bill));
        dueHint();
    }
    function dueHint() {
        var b = $('#gb-bill-date').val(), d = $('#gb-due-date').val();
        if (!b || !d) { $('#gb-due-hint').html('&nbsp;'); return; }
        var days = Math.round((new Date(d) - new Date(b)) / 864e5);
        $('#gb-due-hint').text(days < 0 ? 'Due date is before the bill date' : (days === 0 ? 'Due the same day' : days + ' days to pay'));
        $('#gb-due-date').attr('min', b);
        paintBar();
    }

    function load() {
        var stamp = ++lastLoad;
        picked.clear(); outcome = {};
        $('#gb-rows').html('<tr><td colspan="5" class="gb-empty"><i class="fas fa-spinner fa-spin me-2"></i>Loading clients…</td></tr>');
        $('#gb-go').prop('disabled', true);
        $.getJSON(PREVIEW, { period: $('#gb-period').val(), isp: $('#gb-isp').val() || '', include_expired: $('#gb-expired').is(':checked') ? 1 : 0 })
            .done(function (r) {
                if (stamp !== lastLoad) { return; }
                rows = r.rows;
                rows.forEach(function (x) { if (x.state === 'ready') { picked.add(x.id); } });
                $('#gb-period-label').text('· ' + r.period_label);
                $('#gb-n-ready').text(r.summary.ready);
                $('#gb-n-billed').text(r.summary.billed);
                $('#gb-n-noprice').text(r.summary.no_price);
                $('#gb-n-all').text(rows.length);
                $('#gb-list-note').text(r.summary.no_price ? 'Clients with no package price are left out — set their package on the client page first.' : '');
                paint();
            })
            .fail(function () { $('#gb-rows').html('<tr><td colspan="5" class="gb-empty text-danger">Could not load the clients. Reload the page.</td></tr>'); });
    }

    function badge(x) {
        var o = outcome[x.id];
        if (o && o.ok) { return '<span class="gb-badge done"><i class="fas fa-check me-1"></i>Created' + (o.advance_applied > 0 ? ' · paid from advance' : '') + '</span>'; }
        if (o && !o.ok) { return '<span class="gb-badge failed" title="' + esc(o.message) + '">' + esc(o.skipped ? 'Skipped' : 'Failed') + '</span>'; }
        if (x.state === 'ready') { return '<span class="gb-badge ready">Will be billed</span>'; }
        if (x.state === 'billed') { return '<span class="gb-badge billed">Already billed ' + esc(money(x.billed)) + '</span>'; }
        return '<span class="gb-badge no_price">No price for package</span>';
    }

    function paint() {
        var q = $('#gb-search').val().trim().toLowerCase();
        var list = rows.filter(function (x) {
            if (view !== 'all' && x.state !== view) { return false; }
            if (!q) { return true; }
            return [x.name, x.username, x.contact, x.package].join(' ').toLowerCase().indexOf(q) !== -1;
        });
        $('#gb-stats .gb-stat').each(function () { $(this).toggleClass('is-on', this.dataset.show === view); });

        if (!list.length) {
            var msg = rows.length ? 'No clients here.' : 'No active clients found for this ISP.';
            if (view === 'ready' && !q && rows.length) { msg = 'Everyone already has a bill for this month (or has no package price).'; }
            $('#gb-rows').html('<tr><td colspan="5" class="gb-empty">' + esc(msg) + '</td></tr>');
        } else {
            $('#gb-rows').html(list.map(function (x) {
                var can = x.state === 'ready' && !outcome[x.id];
                return '<tr class="' + (can && !picked.has(x.id) ? 'is-off' : '') + '">'
                    + '<td>' + (can ? '<input type="checkbox" class="gb-check gb-one" value="' + x.id + '"' + (picked.has(x.id) ? ' checked' : '') + ' aria-label="Bill ' + esc(x.name) + '">' : '') + '</td>'
                    + '<td><div class="gb-name">' + esc(x.name) + '</div><div class="gb-sub">' + esc(x.username || '') + (x.contact ? ' · ' + esc(x.contact) : '')
                    + (x.status !== 'Active' ? ' · <span class="text-danger">' + esc(x.status) + '</span>' : '') + '</div></td>'
                    + '<td>' + esc(x.package || '—') + (x.isp ? '<div class="gb-sub">' + esc(x.isp) + '</div>' : '') + '</td>'
                    + '<td class="num">' + (x.price ? esc(money(x.price)) : '—') + '</td>'
                    + '<td>' + badge(x) + '</td></tr>';
            }).join(''));
        }
        var ready = rows.filter(function (x) { return x.state === 'ready' && !outcome[x.id]; });
        $('#gb-check-all').prop('checked', ready.length > 0 && ready.every(function (x) { return picked.has(x.id); }))
            .prop('indeterminate', picked.size > 0 && picked.size < ready.length);
        paintBar();
    }

    function chosen() { return rows.filter(function (x) { return picked.has(x.id) && x.state === 'ready' && !outcome[x.id]; }); }

    function paintBar() {
        if (running) { return; }
        var list = chosen(), total = list.reduce(function (s, x) { return s + Number(x.price || 0); }, 0);
        var datesOk = $('#gb-bill-date').val() && $('#gb-due-date').val() && $('#gb-due-date').val() >= $('#gb-bill-date').val();
        $('#gb-bar-text').html(list.length
            ? '<b>' + plural(list.length, 'bill') + '</b> for ' + esc($('#gb-period-label').text().replace('· ', '')) + ' · total <b>' + esc(money(total)) + '</b>'
              + ($('#gb-sms').is(':checked') ? ' · SMS on' : ' · no SMS')
            : 'Nothing selected to bill.');
        $('#gb-go').prop('disabled', !list.length || !datesOk)
            .html('<i class="fas fa-bolt me-1"></i> Create ' + (list.length ? plural(list.length, 'bill') : 'bills'));
    }

    // ── events ───────────────────────────────────────────────────────────
    $('#gb-period').on('change', function () { defaultDates(); load(); });
    $('#gb-isp, #gb-expired').on('change', load);
    $('#gb-bill-date, #gb-due-date').on('change', dueHint);
    $('#gb-sms').on('change', paintBar);
    $('#gb-search').on('input', paint);
    $('#gb-stats').on('click', '.gb-stat', function () { view = this.dataset.show; paint(); });
    $('#gb-rows').on('change', '.gb-one', function () {
        var id = Number(this.value);
        if (this.checked) { picked.add(id); } else { picked.delete(id); }
        $(this).closest('tr').toggleClass('is-off', !this.checked);
        paint();
    });
    $('#gb-check-all').on('change', function () {
        var on = this.checked;
        rows.forEach(function (x) { if (x.state === 'ready' && !outcome[x.id]) { if (on) { picked.add(x.id); } else { picked.delete(x.id); } } });
        paint();
    });

    window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });

    $('#gb-go').on('click', function () {
        var list = chosen(); if (!list.length) { return; }
        var total = list.reduce(function (s, x) { return s + Number(x.price || 0); }, 0);
        var period = $('#gb-period-label').text().replace('· ', '');
        Swal.fire({
            title: 'Create ' + plural(list.length, 'bill') + '?',
            html: '<div class="text-start small">'
                + '<div><b>Month:</b> ' + esc(period) + '</div>'
                + '<div><b>Total:</b> ' + esc(money(total)) + '</div>'
                + '<div><b>Bill date:</b> ' + esc($('#gb-bill-date').val()) + ' · <b>Due:</b> ' + esc($('#gb-due-date').val()) + '</div>'
                + '<div><b>SMS:</b> ' + ($('#gb-sms').is(':checked') ? 'each client gets a bill SMS' : 'no SMS') + '</div>'
                + '<div class="text-muted mt-2">Keep this page open until it finishes.</div></div>',
            icon: 'question', showCancelButton: true, confirmButtonText: 'Create bills', confirmButtonColor: '#059669'
        }).then(function (res) { if (res.isConfirmed) { run(list); } });
    });

    function run(list) {
        running = true;
        var ids = list.map(function (x) { return x.id; });
        var done = 0, ok = 0, skipped = 0, failed = 0, advance = 0;
        var payload = {
            _token: CSRF, period: $('#gb-period').val(), bill_date: $('#gb-bill-date').val(), due_date: $('#gb-due-date').val(),
            send_sms: $('#gb-sms').is(':checked') ? 1 : 0
        };
        $('#gb-go').prop('disabled', true);
        $('#gb-period, #gb-isp, #gb-expired, #gb-bill-date, #gb-due-date, #gb-sms').prop('disabled', true);
        $('#gb-progress').show();

        function step() {
            if (!ids.length) { return finish(); }
            var batch = ids.splice(0, BATCH);
            $('#gb-bar-text').html('<i class="fas fa-spinner fa-spin me-2"></i>Creating bills… <b>' + done + '</b> of ' + list.length);
            $.ajax({ url: RUN, type: 'POST', data: $.extend({}, payload, { client_ids: batch }), dataType: 'json' })
                .done(function (r) {
                    (r.results || []).forEach(function (x) {
                        outcome[x.client_id] = x;
                        if (x.ok) { ok++; if (x.advance_applied > 0) { advance++; } } else if (x.skipped) { skipped++; } else { failed++; }
                    });
                })
                .fail(function (x) {
                    var msg = (x.responseJSON && x.responseJSON.message) || 'Request failed';
                    batch.forEach(function (id) { outcome[id] = { ok: false, message: msg }; failed++; });
                })
                .always(function () {
                    done += batch.length;
                    $('#gb-progress span').css('width', Math.round(done / list.length * 100) + '%');
                    paint();
                    step();
                });
        }

        function finish() {
            running = false;
            $('#gb-period, #gb-isp, #gb-expired, #gb-bill-date, #gb-due-date, #gb-sms').prop('disabled', false);
            $('#gb-progress').hide();
            var link = BILLS + '?status=all&period=' + encodeURIComponent($('#gb-period').val());
            var html = '<div class="fw-bold mb-1"><i class="fas ' + (failed ? 'fa-exclamation-triangle' : 'fa-check-circle') + ' me-1"></i>'
                + plural(ok, 'bill') + ' created' + (skipped ? ', ' + skipped + ' skipped (already billed)' : '') + (failed ? ', ' + plural(failed, 'failure') : '') + '.</div>'
                + (advance ? '<div class="small">' + plural(advance, 'bill') + ' paid fully or partly from the client’s advance.</div>' : '')
                + (failed ? '<div class="small">Failed rows are marked in the list — hover them to see why.</div>' : '')
                + '<a class="btn btn-sm btn-success mt-2" href="' + link + '"><i class="fas fa-list me-1"></i>Open these bills</a>';
            $('#gb-result').attr('class', 'gb-result ' + (failed ? 'warn' : 'ok')).html(html).show();
            view = failed ? 'all' : view;
            paint();
            $('#gb-result')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        step();
    }

    defaultDates();
    load();
});
</script>
@endsection

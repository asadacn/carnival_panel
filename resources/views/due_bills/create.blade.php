@extends('layouts.app')

@section('title')
    New Bill
@endsection

@section('css')
<style>
    .nb-page { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --soft:#f8fafc; max-width:1100px; }
    .nb-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    .nb-head h1 { font-size:1.45rem; font-weight:800; color:var(--ink); margin:0; display:flex; gap:10px; align-items:center; }
    .nb-head h1 i { color:#E5267B; }
    .nb-head p { margin:4px 0 0; color:var(--muted); font-size:.9rem; }
    .nb-page a.nb-link { display:inline-flex; gap:8px; align-items:center; height:40px; padding:0 14px; border-radius:10px; border:1px solid var(--line); background:#fff; color:#334155; font-weight:600; text-decoration:none; font-size:.88rem; }
    .nb-page a.nb-link:hover { background:var(--soft); }
    .nb-grid { display:grid; grid-template-columns:minmax(0, 1.4fr) minmax(0, 1fr); gap:16px; align-items:start; }
    @media (max-width: 991px) { .nb-grid { grid-template-columns:1fr; } }
    .nb-card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:18px; }
    .nb-card h2 { font-size:.74rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:var(--muted); margin:0 0 12px; }
    .nb-field { margin-bottom:14px; }
    .nb-field label { font-size:.82rem; font-weight:700; color:#334155; margin-bottom:5px; display:block; }
    .nb-field .form-control, .nb-field .form-select { height:44px; border-radius:10px; border:1.5px solid #cbd5e1; }
    .nb-field textarea.form-control { height:auto; }
    .nb-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    @media (max-width: 575px) { .nb-row { grid-template-columns:1fr; } }
    .nb-hint { font-size:.76rem; color:var(--muted); margin-top:4px; }
    .nb-error { font-size:.8rem; color:#b91c1c; font-weight:600; margin-top:4px; }
    .nb-amount { position:relative; }
    .nb-amount span { position:absolute; left:14px; top:50%; transform:translateY(-50%); font-weight:700; color:var(--muted); z-index:5; }
    .nb-amount input.form-control { padding-left:32px !important; font-weight:800; font-size:1.1rem; }
    .nb-page .select2-container .select2-selection--single { height:44px !important; border:1.5px solid #cbd5e1 !important; border-radius:10px !important; display:flex !important; align-items:center; }
    .nb-page .select2-container .select2-selection__arrow { height:42px !important; }
    .nb-actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:6px; }
    .nb-page button.nb-btn { height:44px; border-radius:10px; padding:0 18px; font-weight:700; border:1px solid var(--line); background:#fff; color:#334155; transform:none; }
    .nb-page button.nb-btn.is-primary { background:#E5267B; border-color:#E5267B; color:#fff; }
    .nb-page button.nb-btn.is-primary:hover { background:#C21766; }
    .nb-page button.nb-btn:disabled { opacity:.5; }

    .nb-side-empty { color:var(--muted); font-size:.88rem; text-align:center; padding:26px 8px; }
    .nb-side-empty i { font-size:1.6rem; color:#cbd5e1; display:block; margin-bottom:8px; }
    .nb-fact { display:flex; justify-content:space-between; gap:10px; padding:8px 0; border-bottom:1px dashed var(--line); font-size:.88rem; }
    .nb-fact span { color:var(--muted); }
    .nb-fact strong { color:var(--ink); text-align:right; }
    .nb-alert { border-radius:10px; padding:10px 12px; font-size:.85rem; margin-top:12px; display:flex; gap:8px; }
    .nb-alert.is-warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; }
    .nb-alert.is-bad { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
    .nb-alert.is-ok { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .nb-alert a { color:inherit; font-weight:700; }
    .nb-bills { list-style:none; padding:0; margin:8px 0 0; font-size:.84rem; }
    .nb-bills li { display:flex; justify-content:space-between; padding:4px 0; }
    .nb-bills li b { color:#b91c1c; }
</style>
@endsection

@section('content')
<div class="container-fluid py-4 nb-page">
    <div class="nb-head">
        <div>
            <h1><i class="fas fa-file-invoice"></i> New bill</h1>
            <p>Bill one client for one month. To bill everyone at once, use
               <a href="{{ route('due-bills.generate', ['period' => $period]) }}">Monthly bills</a>.</p>
        </div>
        <a href="{{ route('due-bills.index') }}" class="nb-link"><i class="fas fa-arrow-left"></i> Back to bills</a>
    </div>

    <form action="{{ route('due-bills.store') }}" method="POST" id="nb-form" novalidate>
        @csrf
        <input type="hidden" name="month" id="nb-month" value="{{ old('month') }}">
        <input type="hidden" name="year" id="nb-year" value="{{ old('year') }}">
        <input type="hidden" name="after" id="nb-after" value="">

        <div class="nb-grid">
            <div class="nb-card">
                <div class="nb-field">
                    <label for="client_id">Client</label>
                    <select name="client_id" id="client_id" class="form-select" required>
                        <option value=""></option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}" {{ (int) old('client_id', $selectedClient) === $client->id ? 'selected' : '' }}>
                                {{ $client->name }} ({{ $client->username }}){{ $client->closed_at ? ' — Closed' : ($client->status !== 'Active' ? ' — ' . $client->status : '') }}
                            </option>
                        @endforeach
                    </select>
                    @error('client_id')<div class="nb-error">{{ $message }}</div>@enderror
                </div>

                <div class="nb-row">
                    <div class="nb-field">
                        <label for="nb-period">Bill month</label>
                        <input type="month" class="form-control" id="nb-period"
                               value="{{ old('year') && old('month') ? sprintf('%04d-%02d', old('year'), old('month')) : $period }}" required>
                        @error('month')<div class="nb-error">{{ $message }}</div>@enderror
                        @error('message')<div class="nb-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="nb-field">
                        <label for="amount">Amount</label>
                        <div class="nb-amount">
                            <span>{{ $currency }}</span>
                            <input type="number" name="amount" id="amount" class="form-control" value="{{ old('amount') }}" min="0.01" step="0.01" inputmode="decimal" placeholder="0" required>
                        </div>
                        <div class="nb-hint" id="nb-amount-hint">Filled from the client's package.</div>
                        @error('amount')<div class="nb-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="nb-row">
                    <div class="nb-field">
                        <label for="bill_date">Bill date</label>
                        <input type="date" name="bill_date" id="bill_date" class="form-control" value="{{ old('bill_date', date('Y-m-d')) }}" required>
                        @error('bill_date')<div class="nb-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="nb-field">
                        <label for="due_date">Due date</label>
                        <input type="date" name="due_date" id="due_date" class="form-control" value="{{ old('due_date', now()->addDays(7)->format('Y-m-d')) }}" required>
                        <div class="nb-hint" id="nb-due-hint">&nbsp;</div>
                        @error('due_date')<div class="nb-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="nb-field">
                    <label for="notes">Note <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="notes" id="notes" class="form-control" rows="2" placeholder="Shown on the bill page only">{{ old('notes') }}</textarea>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="send_sms" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="send_sms" name="send_sms" value="1" {{ old('send_sms', '1') === '1' ? 'checked' : '' }}>
                    <label class="form-check-label" for="send_sms" id="nb-sms-label">Send the client a bill SMS</label>
                </div>

                <div class="nb-actions">
                    <button type="submit" class="nb-btn is-primary" id="nb-save"><i class="fas fa-check me-1"></i> Create bill</button>
                    <button type="submit" class="nb-btn" id="nb-save-another" data-after="another"><i class="fas fa-plus me-1"></i> Create &amp; add another</button>
                </div>
            </div>

            <div class="nb-card" id="nb-side" aria-live="polite">
                <h2>About this client</h2>
                <div class="nb-side-empty" id="nb-side-empty"><i class="far fa-user"></i>Pick a client to see their package, unpaid bills and whether this month is already billed.</div>
                <div id="nb-side-body" class="d-none"></div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
    @include('due_bills.partials.flash')
<script>
$(function () {
    var CUR = @json($currency);
    var PRICE_URL = @json(route('clients.package-price', ['clientId' => '__ID__']));
    var BILLS_URL = @json(route('ajax.client.bills', ['clientId' => '__ID__']));
    var LIST_URL = @json(route('due-bills.index'));
    var COLLECT_URL = @json(route('due-bills.show', ['due_bill' => '__ID__']));
    var amountTouched = {{ old('amount') ? 'true' : 'false' }};
    var dueTouched = {{ old('due_date') ? 'true' : 'false' }};
    var clientBills = [], duplicate = null, loadStamp = 0;

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { n = Math.round((Number(n) || 0) * 100) / 100; return CUR + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); }
    function monthName(y, m) { return new Date(y, m - 1, 1).toLocaleString('en-US', { month: 'long', year: 'numeric' }); }
    function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }

    $('#client_id').select2({ placeholder: 'Search a client by name or customer ID…', allowClear: true, width: '100%' });

    function period() { var p = $('#nb-period').val(); return p ? { y: +p.slice(0, 4), m: +p.slice(5, 7) } : null; }

    function paintSide() {
        var id = $('#client_id').val(), p = period();
        if (!id) { $('#nb-side-empty').removeClass('d-none'); $('#nb-side-body').addClass('d-none'); duplicate = null; guard(); return; }
        var open = clientBills.filter(function (b) { return b.status !== 'paid' && Number(b.amount) - Number(b.paid_amount) > 0; });
        var owed = open.reduce(function (s, b) { return s + Number(b.amount) - Number(b.paid_amount); }, 0);
        duplicate = p ? clientBills.find(function (b) { return +b.year === p.y && +b.month === p.m; }) : null;

        var html = '<div class="nb-fact"><span>Package</span><strong id="nb-pkg">' + esc($('#nb-side-body').data('pkg') || '—') + '</strong></div>'
            + '<div class="nb-fact"><span>Bills so far</span><strong>' + clientBills.length + '</strong></div>'
            + '<div class="nb-fact"><span>Unpaid now</span><strong class="' + (owed > 0 ? 'text-danger' : 'text-success') + '">' + (owed > 0 ? esc(money(owed)) : 'Nothing') + '</strong></div>';

        if (open.length) {
            html += '<ul class="nb-bills">' + open.slice(0, 5).map(function (b) {
                return '<li><span>' + esc(monthName(b.year, b.month)) + '</span><b>' + esc(money(Number(b.amount) - Number(b.paid_amount))) + '</b></li>';
            }).join('') + (open.length > 5 ? '<li><span>… and ' + (open.length - 5) + ' more</span></li>' : '') + '</ul>';
        }

        if (duplicate) {
            html += '<div class="nb-alert is-bad"><i class="fas fa-ban mt-1"></i><div><b>' + esc(monthName(p.y, p.m)) + ' is already billed</b> ('
                + esc(money(duplicate.amount)) + ', ' + esc(String(duplicate.status).replace('_', ' ')) + '). '
                + '<a href="' + COLLECT_URL.replace('__ID__', duplicate.id) + '">Open that bill</a> or pick another month.</div></div>';
        } else if (p) {
            html += '<div class="nb-alert is-ok"><i class="fas fa-check-circle mt-1"></i><div>' + esc(monthName(p.y, p.m)) + ' is not billed yet.</div></div>';
        }
        if (owed > 0) {
            html += '<div class="nb-alert is-warn"><i class="fas fa-info-circle mt-1"></i><div>The bill SMS will also show the older unpaid amount. '
                + '<a href="' + LIST_URL + '?status=open&client_id=' + encodeURIComponent(id) + '">Collect those</a></div></div>';
        }
        $('#nb-side-body').html(html).removeClass('d-none');
        $('#nb-side-empty').addClass('d-none');
        guard();
    }

    function guard() {
        $('#nb-save, #nb-save-another').prop('disabled', !!duplicate);
    }

    function loadClient() {
        var id = $('#client_id').val(), stamp = ++loadStamp;
        clientBills = []; duplicate = null;
        $('#nb-side-body').data('pkg', '');
        if (!id) { paintSide(); return; }
        $('#nb-side-empty').removeClass('d-none').html('<i class="fas fa-spinner fa-spin"></i>Loading client…');
        $.when(
            $.getJSON(BILLS_URL.replace('__ID__', id)),
            $.getJSON(PRICE_URL.replace('__ID__', id)).then(null, function () { return $.Deferred().resolve([{}]); })
        ).done(function (billsRes, priceRes) {
            if (stamp !== loadStamp) { return; }
            clientBills = (billsRes[0] && billsRes[0].bills) || [];
            var price = priceRes[0] || {};
            if (price.success) {
                $('#nb-side-body').data('pkg', price.package_name + ' · ' + money(price.price));
                if (!amountTouched) { $('#amount').val(price.price); }
                $('#nb-amount-hint').text('Package price of ' + price.package_name + '.');
            } else {
                $('#nb-side-body').data('pkg', 'No price found');
                $('#nb-amount-hint').text('No package price found — type the amount.');
            }
            paintSide();
        }).fail(function () {
            $('#nb-side-empty').html('<i class="fas fa-exclamation-triangle text-danger"></i>Could not load this client.');
        });
    }

    function dueHint() {
        var b = $('#bill_date').val(), d = $('#due_date').val();
        if (!b || !d) { $('#nb-due-hint').html('&nbsp;'); return; }
        var days = Math.round((new Date(d) - new Date(b)) / 864e5);
        $('#nb-due-hint').text(days < 0 ? 'Due date must be on or after the bill date' : (days === 0 ? 'Due the same day' : days + ' days to pay'))
            .toggleClass('text-danger', days < 0);
    }

    $('#client_id').on('change', function () { amountTouched = false; loadClient(); });
    $('#amount').on('input', function () { amountTouched = true; });
    $('#nb-period').on('change', paintSide);
    $('#bill_date').on('change', function () {
        if (!dueTouched && this.value) { var d = new Date(this.value); d.setDate(d.getDate() + 7); $('#due_date').val(iso(d)); }
        dueHint();
    });
    $('#due_date').on('change', function () { dueTouched = true; dueHint(); });

    $('#nb-form button[type=submit]').on('click', function () { $('#nb-after').val(this.dataset.after || ''); });
    $('#nb-form').on('submit', function (e) {
        var p = period();
        if (!p || !$('#client_id').val() || !(Number($('#amount').val()) > 0) || duplicate) {
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: 'Check the form', text: duplicate ? 'This month is already billed for this client.' : 'Pick a client, a month and an amount above zero.' });
            return;
        }
        $('#nb-month').val(p.m); $('#nb-year').val(p.y);
        $('#nb-save, #nb-save-another').prop('disabled', true);
        $('#nb-save').html('<i class="fas fa-spinner fa-spin me-1"></i> Saving…');
    });

    dueHint();
    if ($('#client_id').val()) { loadClient(); }
});
</script>
@endsection

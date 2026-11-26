@extends('layouts.app')

@section('title')
    Advance &amp; Security Deposit
@endsection

@section('css')
<style>
    .wl-kpi { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:16px 18px; height:100%; box-shadow:0 1px 3px rgba(15,23,42,.05); }
    .wl-kpi .wl-label { font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:#64748b; }
    .wl-kpi .wl-value { font-size:1.6rem; font-weight:800; color:#0f172a; line-height:1.2; }
    .wl-kpi .wl-sub { font-size:.78rem; color:#64748b; }
    .wl-book td { padding:.35rem .25rem; }
    .wl-book tr.wl-total td { border-top:2px solid #0f172a; font-weight:800; padding-top:.55rem; }
    .wl-book .wl-muted td { color:#64748b; font-size:.85rem; }
    .wl-note { background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px 16px; font-size:.85rem; color:#475569; }
</style>
@endsection

@section('content')
<section class="section">
    <div class="section-header cv-band">
        <div>
            <h1 class="mb-0"><i class="fas fa-piggy-bank me-2 text-info"></i>Advance &amp; Security Deposit</h1>
            <p class="text-muted small mb-0">অগ্রিম ও জামানত — money held for clients. It is not income until it pays a bill (advance) or is deducted (deposit).</p>
        </div>
    </div>

    @include('stisla-templates::common.errors')

    <div class="section-body">
        @unless($ready)
            <div class="alert alert-warning">
                The advance / deposit tables are not created yet. Run <code>php artisan migrate</code> to enable this feature.
            </div>
        @else

        {{-- Money we are holding --}}
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="wl-kpi" style="border-top:3px solid #0ea5e9;">
                    <div class="wl-label">Advance held (অগ্রিম)</div>
                    <div class="wl-value">৳{{ number_format($held['advance'], 2) }}</div>
                    <div class="wl-sub">{{ $holders['advance'] }} client(s) · will be used on their future bills</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="wl-kpi" style="border-top:3px solid #f59e0b;">
                    <div class="wl-label">Security deposits held (জামানত)</div>
                    <div class="wl-value">৳{{ number_format($held['deposit'], 2) }}</div>
                    <div class="wl-sub">{{ $holders['deposit'] }} client(s) · refundable when the connection closes</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="wl-kpi" style="border-top:3px solid #ef4444;">
                    <div class="wl-label">Owed to clients (liability)</div>
                    <div class="wl-value">৳{{ number_format($held['advance'] + $held['deposit'], 2) }}</div>
                    <div class="wl-sub">Do not count this as income or spend it as profit</div>
                </div>
            </div>
        </div>

        {{-- Filters shared by the cash book and the list --}}
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">From</label>
                        <input type="date" id="f_from" class="form-control">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">To</label>
                        <input type="date" id="f_to" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="btn-group w-100" role="group">
                            <button type="button" class="btn btn-outline-secondary" data-range="today">Today</button>
                            <button type="button" class="btn btn-outline-secondary" data-range="month">This month</button>
                            <button type="button" class="btn btn-outline-secondary" data-range="all">All time</button>
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Wallet</label>
                        <select id="f_wallet" class="form-select">
                            <option value="">Both</option>
                            @foreach($wallets as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Type</label>
                        <select id="f_type" class="form-select">
                            <option value="">All</option>
                            @foreach($types as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            {{-- Cash book --}}
            <div class="col-lg-5">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold"><i class="fas fa-cash-register me-2"></i>Cash book <span class="text-muted fw-normal small" id="book_range"></span></div>
                    <div class="card-body">
                        <table class="table table-borderless wl-book mb-0">
                            <tr><td>Bill payments received <span class="text-muted small">(cash, bKash, Nagad, bank)</span></td><td class="text-end" id="b_bill">—</td></tr>
                            <tr><td>+ Advance received</td><td class="text-end" id="b_adv_in">—</td></tr>
                            <tr><td>+ Security deposits received</td><td class="text-end" id="b_dep_in">—</td></tr>
                            <tr><td>− Advance refunded</td><td class="text-end text-danger" id="b_adv_out">—</td></tr>
                            <tr><td>− Deposits refunded</td><td class="text-end text-danger" id="b_dep_out">—</td></tr>
                            <tr class="wl-total"><td>Net cash in hand movement</td><td class="text-end" id="b_net">—</td></tr>
                            <tr class="wl-muted"><td colspan="2" class="pt-3 fw-semibold">Settled without cash (already counted above when received)</td></tr>
                            <tr class="wl-muted"><td>Bills paid from advance</td><td class="text-end" id="b_from_adv">—</td></tr>
                            <tr class="wl-muted"><td>Bills paid from deposit</td><td class="text-end" id="b_from_dep">—</td></tr>
                            <tr class="wl-muted"><td>Deposit deducted — kept by company (income)</td><td class="text-end" id="b_deducted">—</td></tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="wl-note h-100">
                    <div class="fw-bold mb-2"><i class="fas fa-lightbulb me-1 text-warning"></i>How this money is treated</div>
                    <ul class="mb-0 ps-3">
                        <li><b>Advance (অগ্রিম)</b> is prepaid service money. It is kept as a balance, then used automatically on the client's next bills (oldest first). It becomes income only when it pays a bill — you will see that as a bill payment with method <i>Advance</i>.</li>
                        <li><b>Security deposit (জামানত)</b> is refundable. It is never used for monthly bills. When the connection closes, <i>settle</i> it: refund the client, adjust it against unpaid bills, and/or deduct for unreturned or damaged equipment (only the deducted part becomes income, with a written reason).</li>
                        <li>Both are <b>cash you hold but owe back</b>, so they appear in the cash book as money received, but never in profit.</li>
                        <li>A wrong entry is <b>cancelled</b>, never deleted, so the history stays complete.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white p-0">
                <ul class="nav nav-tabs" id="wlTabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#wl_tx" type="button"><i class="fas fa-list me-1"></i>Transactions</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#wl_bal" type="button"><i class="fas fa-users me-1"></i>Clients holding a balance</button></li>
                </ul>
            </div>
            <div class="card-body tab-content">
                <div class="tab-pane fade show active" id="wl_tx">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                        <input type="text" id="f_search" class="form-control" style="max-width:320px;" placeholder="Search client name, ID or phone…">
                        <select id="f_state" class="form-select" style="max-width:200px;">
                            <option value="active">Active entries</option>
                            <option value="voided">Cancelled only</option>
                            <option value="all">Active + cancelled</option>
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="wlTx">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th><th>Receipt</th><th>Client</th><th>Wallet</th><th>Type</th>
                                    <th class="text-end">Amount</th><th>Method</th><th>Note</th><th>By</th><th></th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="wl_bal">
                    <p class="text-muted small">Closed clients are listed first — their deposit is waiting to be settled.</p>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="wlBal">
                            <thead class="table-light">
                                <tr><th>#</th><th>Client</th><th>ISP</th><th class="text-end">Advance</th><th class="text-end">Security deposit</th><th></th></tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endunless
    </div>
</section>

@if($ready)
    @include('clients.partials.wallet_scripts')
@endif
@endsection

@section('scripts')
@if($ready)
<script>
$(function () {
    var money = function (n) {
        return '৳' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var ymd = function (d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };

    function setRange(kind) {
        var now = new Date();
        if (kind === 'today') {
            $('#f_from').val(ymd(now)); $('#f_to').val(ymd(now));
        } else if (kind === 'month') {
            $('#f_from').val(ymd(new Date(now.getFullYear(), now.getMonth(), 1))); $('#f_to').val(ymd(now));
        } else {
            $('#f_from').val(''); $('#f_to').val('');
        }
    }
    setRange('month');

    function fillBook(s) {
        if (!s) { return; }
        $('#b_bill').text(money(s.bill_cash));
        $('#b_adv_in').text(money(s.advance_in));
        $('#b_dep_in').text(money(s.deposit_in));
        $('#b_adv_out').text(money(s.advance_out));
        $('#b_dep_out').text(money(s.deposit_out));
        $('#b_net').text(money(s.net_cash));
        $('#b_from_adv').text(money(s.from_advance));
        $('#b_from_dep').text(money(s.from_deposit));
        $('#b_deducted').text(money(s.deposit_deducted));
        $('#book_range').text(s.from || s.to ? '(' + (s.from || '…') + ' → ' + (s.to || '…') + ')' : '(all time)');
    }

    var tx = $('#wlTx').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        ordering: false,
        pageLength: 25,
        dom: '<"row"<"col-sm-12"tr>><"row mt-2"<"col-sm-6"i><"col-sm-6 text-end"p>>',
        ajax: {
            url: @json(route('client-wallet.index')),
            data: function (d) {
                d.from = $('#f_from').val();
                d.to = $('#f_to').val();
                d.wallet = $('#f_wallet').val();
                d.type = $('#f_type').val();
                d.state = $('#f_state').val();
            },
            dataSrc: function (json) { fillBook(json.summary); return json.data; }
        },
        columns: [
            { data: 'date', name: 'txn_date', searchable: false },
            { data: 'receipt', name: 'receipt', searchable: false },
            { data: 'client', name: 'client' },
            { data: 'wallet_badge', name: 'wallet', searchable: false },
            { data: 'type_label', name: 'type', searchable: false },
            { data: 'amount_formatted', name: 'amount', searchable: false, className: 'text-end' },
            { data: 'method', name: 'payment_method', searchable: false },
            { data: 'note_text', name: 'note', searchable: false },
            { data: 'by', name: 'by', searchable: false },
            { data: 'action', name: 'action', searchable: false, className: 'text-end' }
        ],
        language: { emptyTable: 'No entries for this filter.' }
    });

    var bal = $('#wlBal').DataTable({
        processing: true,
        serverSide: false,
        ordering: false,
        pageLength: 25,
        ajax: { url: @json(route('client-wallet.index')), data: { table: 'balances' } },
        columns: [
            { data: 'DT_RowIndex' },
            { data: 'client' },
            { data: 'isp' },
            { data: 'advance_formatted', className: 'text-end' },
            { data: 'deposit_formatted', className: 'text-end' },
            { data: 'action', className: 'text-end' }
        ],
        language: { emptyTable: 'No client is holding advance or deposit.' }
    });

    $('#f_from,#f_to,#f_wallet,#f_type,#f_state').on('change', function () { tx.ajax.reload(); });
    $('#f_search').on('input', function () { tx.search($(this).val()).draw(); });
    $('[data-range]').on('click', function () { setRange($(this).data('range')); tx.ajax.reload(); });

    window.walletOnChange = function () {
        tx.ajax.reload(null, false);
        bal.ajax.reload(null, false);
    };
});
</script>
@endif
@endsection

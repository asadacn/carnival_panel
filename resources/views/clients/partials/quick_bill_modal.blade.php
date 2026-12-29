{{-- Quick bill dialog of /clients (row menu "Quick Bill", or one ticked client + "Bill").
     Opened by showQuickBillModal() in clients/index.blade.php, which fills it from
     clients.package-price (amount) and clients.due-summary (open bills + months already billed).
     One screen, no required clicks: month and amount are pre-filled, Enter creates the bill.
     "Will pay on" puts the client on the call list for that day (BillCallList::promise). --}}
@php
    $notices = app(\App\Services\NoticeSettings::class)->all();
    $payReminder = 'On that day they are on the call list'
        . ($notices['promise_push'] ? ', collectors get a notification' : '')
        . ($notices['promise_sms'] ? ', the client gets an SMS' : '') . '.';
@endphp
<style>
    #quickBillModal .modal-content { border-radius:16px; border:0; overflow:hidden; }
    #quickBillModal .modal-header { background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:14px 18px; }
    #quickBillModal .qbm-title { font-weight:800; font-size:1.05rem; color:#0f172a; margin:0; }
    #quickBillModal .qbm-who { font-size:.85rem; color:#64748b; margin-top:2px; }
    #quickBillModal .qbm-who strong { color:#334155; }
    #quickBillModal .modal-body { padding:14px 18px; }
    #quickBillModal form.modal-content { max-height:calc(100vh - 1rem); }
    .qbm-label { font-size:.8rem; font-weight:700; color:#334155; margin-bottom:6px; display:flex; justify-content:space-between; align-items:baseline; gap:8px; }
    .qbm-label small { font-weight:600; color:#94a3b8; font-size:.72rem; }

    .qbm-months { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; margin-bottom:14px; }
    .qbm-months input { position:absolute; opacity:0; pointer-events:none; }
    .qbm-months label { position:relative; border:1.5px solid #e2e8f0; border-radius:10px; text-align:center; padding:7px 4px 6px; cursor:pointer; margin:0; transition:all .12s; line-height:1.15; }
    .qbm-months label b { display:block; font-size:.9rem; color:#334155; }
    .qbm-months label span { display:block; font-size:.68rem; font-weight:600; color:#94a3b8; text-transform:uppercase; letter-spacing:.04em; margin-top:2px; }
    .qbm-months input:checked + label { border-color:#d97706; background:#fffbeb; }
    .qbm-months input:checked + label b { color:#92400e; }
    .qbm-months input:checked + label span { color:#b45309; }
    .qbm-months input:focus-visible + label { box-shadow:0 0 0 3px rgba(217,119,6,.25); }
    .qbm-months input:disabled + label { cursor:not-allowed; background:#f8fafc; border-style:dashed; }
    .qbm-months input:disabled + label b { color:#94a3b8; text-decoration:line-through; }
    .qbm-months input:disabled + label span { color:#059669; }

    .qbm-amount { position:relative; }
    .qbm-amount span { position:absolute; z-index:5; left:14px; top:50%; transform:translateY(-50%); font-weight:700; color:#64748b; font-size:1.1rem; }
    .qbm-amount input { height:52px; font-size:1.35rem; font-weight:800; padding-left:34px !important; border-radius:12px; border:1.5px solid #cbd5e1; font-variant-numeric:tabular-nums; }
    .qbm-amount input:focus { border-color:#d97706; box-shadow:0 0 0 4px rgba(217,119,6,.15); }
    .qbm-quick { display:flex; gap:6px; margin-top:8px; flex-wrap:wrap; }
    .qbm-quick:empty { display:none; }
    #quickBillModal button.qbm-q { border:1px solid #e2e8f0; background:#fff; border-radius:999px; font-size:.78rem; font-weight:600; padding:3px 12px; color:#334155; transform:none; }
    #quickBillModal button.qbm-q:hover { background:#f1f5f9; }
    #quickBillModal button.qbm-q.is-on { background:#0f172a; color:#fff; border-color:#0f172a; }

    .qbm-dues { margin-top:14px; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; }
    .qbm-dues-line { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 12px; font-size:.84rem; }
    .qbm-dues-line strong { font-variant-numeric:tabular-nums; white-space:nowrap; }
    .qbm-dues-line + .qbm-dues-line { border-top:1px solid #f1f5f9; }
    .qbm-dues-line.is-prev { color:#b45309; background:#fffbeb; }
    .qbm-dues-line.is-total { color:#b91c1c; background:#fef2f2; font-weight:700; }
    .qbm-dues-line.is-total strong { font-size:1.05rem; }
    .qbm-dues-line.is-clear { color:#047857; background:#ecfdf5; font-weight:600; justify-content:flex-start; }
    .qbm-dues-line.is-wait { color:#94a3b8; }
    #quickBillModal button.qbm-more { background:none; border:0; padding:0; font-size:.75rem; font-weight:600; color:#b45309; text-decoration:underline; transform:none; }
    .qbm-bills { padding:4px 12px 8px; background:#fffdf5; border-top:1px dashed #fde68a; }
    .qbm-bill { display:flex; justify-content:space-between; gap:8px; font-size:.78rem; padding:3px 0; color:#475569; }
    .qbm-bill strong { font-variant-numeric:tabular-nums; color:#b91c1c; }
    .qbm-bill .qb-chip { margin-left:4px; }

    .qbm-extra { margin-top:14px; display:grid; grid-template-columns:minmax(0, 10.5rem) minmax(0, 1fr); gap:10px; }
    .qbm-hint { grid-column:1 / -1; font-size:.76rem; color:#64748b; margin-top:-3px; }
    @media (max-width: 480px) { .qbm-extra { grid-template-columns:minmax(0, 1fr); } }
    #quickBillModal .form-control { border-radius:10px; }
    .qbm-error { color:#b91c1c; font-size:.84rem; margin-top:10px; font-weight:600; }

    #quickBillModal .modal-footer { border-top:1px solid #e2e8f0; padding:12px 18px; gap:8px; flex-wrap:nowrap; }
    #quickBillModal .modal-footer > * { margin:0; }
    #quickBillModal button.qbm-btn { border-radius:10px; height:44px; padding:0 16px; font-weight:700; font-size:.92rem; transform:none; white-space:nowrap; }
    #quickBillModal button.qbm-cancel { background:#fff; border:1px solid #e2e8f0; color:#475569; font-weight:600; margin-right:auto !important; }
    #quickBillModal button.qbm-collect { background:#fff; border:1.5px solid #059669; color:#047857; }
    #quickBillModal button.qbm-collect:hover { background:#ecfdf5; }
    #quickBillModal button.qbm-create { background:#d97706; border:0; color:#fff; }
    #quickBillModal button.qbm-create:hover { background:#b45309; }
    #quickBillModal button.qbm-btn:disabled { opacity:.55; }
    @media (max-width: 480px) {
        #quickBillModal .modal-footer { flex-wrap:wrap; }
        #quickBillModal button.qbm-cancel { display:none; }
        #quickBillModal button.qbm-collect, #quickBillModal button.qbm-create { flex:1 1 0; padding:0 8px; }
    }
</style>

<div class="modal fade" id="quickBillModal" tabindex="-1" aria-labelledby="quickBillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="quick_bill_form" novalidate autocomplete="off">
            <input type="hidden" id="quick_client_id">
            <div class="modal-header">
                <div>
                    <h5 class="qbm-title" id="quickBillModalLabel"><i class="fas fa-receipt text-warning me-1"></i> Quick bill</h5>
                    <div class="qbm-who"><strong id="quick_client_name">&nbsp;</strong></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="qbm-label">Month</div>
                <div class="qbm-months" id="qbmMonths" role="radiogroup" aria-label="Billing month"></div>

                <label class="qbm-label" for="quick_amount">Bill amount <small id="qbmPkg"></small></label>
                <div class="qbm-amount">
                    <span class="qbm-cur">৳</span>
                    <input type="number" class="form-control" id="quick_amount" min="0.01" step="0.01" inputmode="decimal" required placeholder="0">
                </div>
                <div class="qbm-quick" id="qbmQuick"></div>

                <div class="qbm-dues" id="qbmDues"><div class="qbm-dues-line is-wait"><span><i class="fas fa-spinner fa-spin me-1"></i> Checking old dues…</span></div></div>

                <div class="qbm-extra">
                    <div>
                        <label class="qbm-label" for="quick_pay_on">Will pay on <small>optional</small></label>
                        <input type="date" class="form-control" id="quick_pay_on" min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addDays(90)->toDateString() }}">
                    </div>
                    <div>
                        <label class="qbm-label" for="quick_notes">Note <small>optional</small></label>
                        <input type="text" class="form-control" id="quick_notes" maxlength="1000" placeholder="e.g. will pay after salary">
                    </div>
                    <div class="qbm-hint d-none" id="qbmPayHint"><i class="fas fa-bell me-1"></i>{{ $payReminder }}</div>
                </div>

                <div class="qbm-error d-none" id="qbmError" role="alert"></div>
            </div>

            <div class="modal-footer">
                <button type="button" class="qbm-btn qbm-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="qbm-btn qbm-collect" id="qbmCreateCollect" title="Create the bill, then take the payment"><i class="fas fa-hand-holding-usd me-1"></i> Bill &amp; collect</button>
                <button type="submit" class="qbm-btn qbm-create" id="qbmCreate" disabled><i class="fas fa-check me-1"></i> Create bill</button>
            </div>
        </form>
    </div>
</div>

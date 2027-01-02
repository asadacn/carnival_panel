{{-- "Collect payment" dialog, shared by the bills list and the bill page.
     Open it with DbCollect.open(billId, onDone). onDone(result, info) runs after a save; return true from it to skip the toast. Uses POST due-bills/{id}/collect (DueBillService::collect). --}}
<style>
    #dbCollectModal .modal-content { border-radius:16px; border:0; overflow:hidden; }
    #dbCollectModal .modal-header { background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:14px 18px; }
    #dbCollectModal .dbc-title { font-weight:800; font-size:1.05rem; color:#0f172a; margin:0; }
    #dbCollectModal .dbc-who { font-size:.85rem; color:#64748b; margin-top:2px; }
    #dbCollectModal .dbc-who strong { color:#334155; }
    #dbCollectModal .modal-body { padding:14px 18px; }
    #dbCollectModal form.modal-content { max-height:calc(100vh - 1rem); }
    .dbc-figures { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-bottom:12px; }
    .dbc-fig { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:8px 10px; }
    .dbc-fig span { display:block; font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#64748b; }
    .dbc-fig strong { font-size:1rem; color:#0f172a; font-variant-numeric:tabular-nums; }
    .dbc-fig.is-due { background:#fef2f2; border-color:#fecaca; }
    .dbc-fig.is-due strong { color:#b91c1c; }
    .dbc-note { font-size:.82rem; border-radius:10px; padding:8px 10px; margin-bottom:12px; display:flex; gap:8px; align-items:flex-start; }
    .dbc-note.is-info { background:#FEF4F9; color:#C21766; }
    .dbc-note.is-warn { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
    .dbc-label { font-size:.8rem; font-weight:700; color:#334155; margin-bottom:6px; display:block; }
    .dbc-amount { position:relative; }
    .dbc-amount span { position:absolute; z-index:5; left:14px; top:50%; transform:translateY(-50%); font-weight:700; color:#64748b; font-size:1.1rem; }
    .dbc-amount input { height:52px; font-size:1.35rem; font-weight:800; padding-left:34px !important; border-radius:12px; border:1.5px solid #cbd5e1; font-variant-numeric:tabular-nums; }
    .dbc-amount input:focus { border-color:#059669; box-shadow:0 0 0 4px rgba(5,150,105,.15); }
    .dbc-quick { display:flex; gap:6px; margin-top:8px; flex-wrap:wrap; }
    #dbCollectModal button.dbc-q { border:1px solid #e2e8f0; background:#fff; border-radius:999px; font-size:.78rem; font-weight:600; padding:4px 12px; color:#334155; transform:none; }
    #dbCollectModal button.dbc-q:hover { background:#f1f5f9; }
    #dbCollectModal button.dbc-q.is-on { background:#0f172a; color:#fff; border-color:#0f172a; }
    .dbc-methods { display:grid; grid-template-columns:repeat(5,1fr); gap:6px; }
    @media (max-width: 420px) { .dbc-methods { grid-template-columns:repeat(3,1fr); } }
    .dbc-methods input { position:absolute; opacity:0; pointer-events:none; }
    .dbc-methods label { display:block; width:100%; border:1.5px solid #e2e8f0; border-radius:10px; text-align:center; padding:8px 4px; font-size:.82rem; font-weight:700; color:#475569; cursor:pointer; margin:0; transition:all .12s; }
    .dbc-methods label i { display:block; font-size:1rem; margin-bottom:3px; color:#94a3b8; }
    .dbc-methods input:checked + label { border-color:#059669; background:#ecfdf5; color:#065f46; }
    .dbc-methods input:checked + label i { color:#059669; }
    .dbc-methods input:focus-visible + label { box-shadow:0 0 0 3px rgba(5,150,105,.25); }
    #dbCollectModal .form-control { border-radius:10px; }
    .dbc-row { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    @media (max-width: 480px) { .dbc-row { grid-template-columns:1fr; } }
    .dbc-error { color:#b91c1c; font-size:.84rem; margin-top:8px; font-weight:600; }
    #dbCollectModal .modal-footer { border-top:1px solid #e2e8f0; padding:12px 18px; gap:8px; }
    #dbCollectModal button.dbc-submit { background:#059669; color:#fff; border:0; border-radius:10px; height:44px; padding:0 20px; font-weight:700; font-size:.95rem; transform:none; }
    #dbCollectModal button.dbc-submit:hover { background:#047857; }
    #dbCollectModal button.dbc-submit:disabled { opacity:.55; }
    #dbCollectModal button.dbc-cancel { background:#fff; border:1px solid #e2e8f0; border-radius:10px; height:44px; padding:0 16px; font-weight:600; color:#475569; transform:none; }
    .dbc-loading { text-align:center; padding:40px 0; color:#64748b; }
</style>

<div class="modal fade" id="dbCollectModal" tabindex="-1" aria-labelledby="dbCollectTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="dbCollectForm" novalidate autocomplete="off">
            <div class="modal-header">
                <div>
                    <h5 class="dbc-title" id="dbCollectTitle"><i class="fas fa-hand-holding-usd text-success me-1"></i> Collect payment</h5>
                    <div class="dbc-who" id="dbcWho">&nbsp;</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="dbc-loading" id="dbcLoading"><i class="fas fa-spinner fa-spin me-2"></i>Loading bill…</div>
                <div id="dbcBody" class="d-none">
                    <div class="dbc-figures">
                        <div class="dbc-fig"><span>Bill</span><strong id="dbcBill">—</strong></div>
                        <div class="dbc-fig"><span>Paid</span><strong id="dbcPaid">—</strong></div>
                        <div class="dbc-fig is-due"><span>Due</span><strong id="dbcDue">—</strong></div>
                    </div>
                    <div class="dbc-note is-info d-none" id="dbcOther"></div>

                    <label class="dbc-label" for="dbcAmount">Amount received</label>
                    <div class="dbc-amount">
                        <span id="dbcCur">৳</span>
                        <input type="number" class="form-control" id="dbcAmount" name="amount" min="0.01" step="0.01" inputmode="decimal" required>
                    </div>
                    <div class="dbc-quick" id="dbcQuick"></div>

                    <div class="dbc-note is-warn d-none mt-2" id="dbcExcess">
                        <i class="fas fa-exclamation-triangle mt-1"></i>
                        <div>
                            <div id="dbcExcessText"></div>
                            <div class="form-check mt-1 mb-0">
                                <input class="form-check-input" type="checkbox" id="dbcKeepAdvance" name="keep_excess_as_advance" value="1">
                                <label class="form-check-label" for="dbcKeepAdvance" id="dbcKeepLabel">Keep the extra as advance</label>
                            </div>
                        </div>
                    </div>

                    <label class="dbc-label mt-3">Method</label>
                    <div class="dbc-methods" id="dbcMethods">
                        @foreach(['cash' => ['Cash', 'fa-money-bill-wave'], 'bkash' => ['bKash', 'fa-mobile-alt'], 'nagad' => ['Nagad', 'fa-mobile-alt'], 'bank' => ['Bank', 'fa-university'], 'other' => ['Other', 'fa-ellipsis-h']] as $value => [$label, $icon])
                            <div>
                                <input type="radio" name="payment_method" id="dbcM-{{ $value }}" value="{{ $value }}" @if($value === 'cash') checked @endif>
                                <label for="dbcM-{{ $value }}"><i class="fas {{ $icon }}"></i>{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>

                    <div class="dbc-row mt-3">
                        <div id="dbcTrxWrap" class="d-none">
                            <label class="dbc-label" for="dbcTrx">Transaction ID <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" class="form-control" id="dbcTrx" name="transaction_id" maxlength="191" placeholder="e.g. 9KX7A2B1">
                        </div>
                        <div>
                            <label class="dbc-label" for="dbcDate">Date</label>
                            <input type="date" class="form-control" id="dbcDate" name="payment_date" required>
                            @if(\App\Models\DueBillPayment::countsOnEntryDay())
                                <small class="text-muted d-block mt-1">Saved on the payment. The money is counted in today's collection.</small>
                            @endif
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="dbc-label" for="dbcNotes">Note <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="dbcNotes" name="notes" maxlength="1000" placeholder="e.g. paid by his son">
                    </div>

                    <div class="form-check form-switch mt-3 mb-0" id="dbcSmsWrap">
                        <input class="form-check-input" type="checkbox" role="switch" id="dbcSms" name="send_sms" value="1" checked>
                        <label class="form-check-label" for="dbcSms" id="dbcSmsLabel">Send confirmation SMS</label>
                    </div>

                    <div class="dbc-error d-none" id="dbcError" role="alert"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="dbc-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="dbc-submit" id="dbcSubmit" disabled>Collect</button>
            </div>
        </form>
    </div>
</div>

<script>
    window.DbCollect = (function () {
        var modalEl = document.getElementById('dbCollectModal');
        var form = document.getElementById('dbCollectForm');
        var $ = function (id) { return document.getElementById(id); };
        var state = { bill: null, info: null, onDone: null, busy: false };
        var infoUrl = @json(route('due-bills.collect-info', ['id' => '__ID__']));
        var postUrl = @json(route('due-bills.collect', ['id' => '__ID__']));
        var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        function esc(v) {
            return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        function money(n, cur) {
            n = Math.round((Number(n) || 0) * 100) / 100;
            return (cur || '৳') + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
        }
        function modal() {
            // Lives under <body> so no transformed / clipped page container can trap it under the backdrop.
            if (modalEl.parentNode !== document.body) { document.body.appendChild(modalEl); }
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        function lastMethod() { try { return localStorage.getItem('dbc.method') || 'cash'; } catch (e) { return 'cash'; } }
        function rememberMethod(m) { try { localStorage.setItem('dbc.method', m); } catch (e) {} }

        function method() { var c = form.querySelector('input[name="payment_method"]:checked'); return c ? c.value : 'cash'; }

        function refresh() {
            var info = state.info; if (!info) { return; }
            var cur = info.currency;
            var due = info.bill.remaining;
            var amount = Math.round((parseFloat($('dbcAmount').value) || 0) * 100) / 100;
            var excess = Math.round((amount - due) * 100) / 100;

            $('dbcTrxWrap').classList.toggle('d-none', method() === 'cash');

            [].forEach.call($('dbcQuick').querySelectorAll('.dbc-q'), function (b) {
                b.classList.toggle('is-on', Number(b.dataset.amount) === amount);
            });

            var blocked = false;
            if (excess > 0) {
                $('dbcExcess').classList.remove('d-none');
                $('dbcExcessText').textContent = 'That is ' + money(excess, cur) + ' more than this bill needs.';
                $('dbcKeepLabel').textContent = !info.wallet_ready
                    ? 'Advance is not set up yet — enter at most ' + money(due, cur)
                    : (info.other_due > 0
                        ? 'Use the extra ' + money(excess, cur) + ' for the other unpaid bills (anything left is kept as advance)'
                        : 'Keep the extra ' + money(excess, cur) + ' as advance (used on the next bill)');
                $('dbcKeepAdvance').disabled = !info.wallet_ready;
                blocked = !$('dbcKeepAdvance').checked;
            } else {
                $('dbcExcess').classList.add('d-none');
                $('dbcKeepAdvance').checked = false;
            }

            var ok = amount > 0 && !blocked && !state.busy && $('dbcDate').value;
            $('dbcSubmit').disabled = !ok;
            $('dbcSubmit').innerHTML = state.busy
                ? '<i class="fas fa-spinner fa-spin me-1"></i> Saving…'
                : '<i class="fas fa-check me-1"></i> Collect ' + esc(amount > 0 ? money(amount, cur) : '');
        }

        function fill(info) {
            state.info = info;
            var cur = info.currency, b = info.bill, c = info.client || {};
            $('dbcCur').textContent = cur;
            $('dbcWho').innerHTML = '<strong>' + esc(c.name || 'Client') + '</strong>'
                + (c.username ? ' · ' + esc(c.username) : '') + ' · ' + esc(b.period);
            $('dbcBill').textContent = money(b.amount, cur);
            $('dbcPaid').textContent = money(b.paid, cur);
            $('dbcDue').textContent = money(b.remaining, cur);

            var notes = [];
            if (info.other_due > 0) {
                notes.push('Also owes <strong>' + esc(money(info.other_due, cur)) + '</strong> for '
                    + info.other_bills.length + ' other month' + (info.other_bills.length > 1 ? 's' : '') + ' ('
                    + info.other_bills.slice(0, 3).map(function (o) { return esc(o.period); }).join(', ')
                    + (info.other_bills.length > 3 ? '…' : '') + ').');
            }
            if (info.advance > 0) {
                notes.push('Holds <strong>' + esc(money(info.advance, cur)) + '</strong> advance.');
            }
            $('dbcOther').innerHTML = notes.length ? '<i class="fas fa-info-circle mt-1"></i><div>' + notes.join(' ') + '</div>' : '';
            $('dbcOther').classList.toggle('d-none', !notes.length);

            var quick = [];
            if (b.remaining > 0) {
                quick.push(['Full ' + money(b.remaining, cur), b.remaining]);
                var half = Math.round(b.remaining / 2);
                if (half > 0 && half < b.remaining) { quick.push(['Half ' + money(half, cur), half]); }
            }
            if (info.other_due > 0 && info.wallet_ready) {
                // Clears every open bill: the extra over this bill goes to advance, which pays the others at once.
                var all = Math.round((b.remaining + info.other_due) * 100) / 100;
                quick.push(['All dues ' + money(all, cur), all, true]);
            }
            $('dbcQuick').innerHTML = quick.map(function (q) {
                return '<button type="button" class="dbc-q" data-amount="' + q[1] + '"' + (q[2] ? ' data-all="1"' : '') + '>' + esc(q[0]) + '</button>';
            }).join('');

            $('dbcAmount').value = b.remaining > 0 ? b.remaining : '';
            $('dbcDate').value = info.today;
            $('dbcDate').max = info.today;
            $('dbcTrx').value = '';
            $('dbcNotes').value = '';
            $('dbcKeepAdvance').checked = false;
            var m = form.querySelector('input[name="payment_method"][value="' + lastMethod() + '"]');
            if (m) { m.checked = true; }

            $('dbcSmsWrap').classList.toggle('d-none', !c.contact);
            $('dbcSms').checked = !!c.contact;
            $('dbcSmsLabel').textContent = c.contact ? 'Send confirmation SMS to ' + c.contact : 'No phone number — no SMS';

            $('dbcError').classList.add('d-none');
            $('dbcLoading').classList.add('d-none');
            $('dbcBody').classList.remove('d-none');
            refresh();
            setTimeout(function () { $('dbcAmount').focus(); $('dbcAmount').select(); }, 180);
        }

        function open(billId, onDone) {
            state = { bill: billId, info: null, onDone: onDone || null, busy: false };
            $('dbcLoading').classList.remove('d-none');
            $('dbcLoading').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading bill…';
            $('dbcBody').classList.add('d-none');
            $('dbcWho').innerHTML = '&nbsp;';
            $('dbcSubmit').disabled = true;
            modal().show();

            fetch(infoUrl.replace('__ID__', billId), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (info) { if (state.bill === billId) { fill(info); } })
                .catch(function () {
                    $('dbcLoading').innerHTML = '<i class="fas fa-exclamation-triangle text-danger me-2"></i>Could not load this bill. Close and try again.';
                });
        }

        function showError(msg) {
            $('dbcError').textContent = msg;
            $('dbcError').classList.remove('d-none');
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        $('dbcQuick').addEventListener('click', function (e) {
            var b = e.target.closest('.dbc-q'); if (!b) { return; }
            $('dbcAmount').value = b.dataset.amount;
            if (b.dataset.all) { $('dbcKeepAdvance').checked = true; }
            refresh(); $('dbcAmount').focus();
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (state.busy || !state.info || $('dbcSubmit').disabled) { return; }
            state.busy = true; refresh();
            $('dbcError').classList.add('d-none');

            var body = new FormData(form);
            if (!$('dbcSms').checked) { body.set('send_sms', '0'); }
            rememberMethod(method());

            fetch(postUrl.replace('__ID__', state.bill), {
                method: 'POST', body: body,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }
            })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, json: j }; }); })
                .then(function (res) {
                    state.busy = false;
                    if (!res.ok) {
                        var j = res.json || {};
                        var first = j.errors ? Object.values(j.errors)[0] : null;
                        showError((first && first[0]) || j.message || ('Could not save (error ' + res.status + ').'));
                        refresh();
                        return;
                    }
                    var done = state.onDone, info = state.info, data = res.json;
                    modal().hide();
                    if (data.auto_print) {
                        window.location.href = data.invoice_url;
                        return;
                    }
                    // A page that handles the result itself (e.g. reloads) returns true from onDone.
                    if (typeof done === 'function' && done(data, info) === true) { return; }
                    Swal.fire({
                        toast: true, position: 'top-end', icon: 'success', showConfirmButton: true, showCloseButton: true,
                        confirmButtonText: '<i class="fas fa-print me-1"></i> Print receipt', confirmButtonColor: '#059669',
                        timer: 9000, timerProgressBar: true,
                        title: 'Payment saved', text: data.message + (data.sms_sent ? ' SMS sent.' : '')
                    }).then(function (r) { if (r.isConfirmed) { window.open(data.invoice_url, '_blank'); } });
                })
                .catch(function () {
                    state.busy = false; refresh();
                    showError('Network problem — the payment may not be saved. Check the bill before trying again.');
                });
        });

        // Clients list "Pay": open the dialog on the client's oldest unpaid bill.
        // opts.onDone as for open(); opts.onNoBill() runs when nothing is due (default: an info message).
        var clientUrl = @json(route('due-bills.client-collect-bill', ['clientId' => '__ID__']));
        function openForClient(clientId, opts) {
            opts = opts || {};
            return fetch(clientUrl.replace('__ID__', clientId), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (res) {
                    if (res.bill_id) { open(res.bill_id, opts.onDone); return; }
                    if (typeof opts.onNoBill === 'function') { opts.onNoBill(res); return; }
                    Swal.fire({ icon: 'info', title: 'Nothing due', text: (res.client && res.client.name ? res.client.name : 'This client') + ' has no unpaid bill.' });
                })
                .catch(function () {
                    Swal.fire({ icon: 'error', title: 'Could not load', text: 'Could not load this client\'s bills. Try again.' });
                });
        }

        return { open: open, openForClient: openForClient };
    })();
</script>

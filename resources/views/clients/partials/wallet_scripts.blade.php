{{--
    Pop-up forms for client advance (অগ্রিম) and security deposit (জামানত).
    Needs jQuery and SweetAlert2 (both are loaded by layouts.app).

    Pages may define window.walletOnChange = function () { ... } to refresh themselves
    after a change; otherwise the page is reloaded.
--}}
@once
@push('scripts')
<script>
(function () {
    var URLS = {
        snapshot: @json(route('client-wallet.snapshot', ':id')),
        receive:  @json(route('client-wallet.receive', ':id')),
        refund:   @json(route('client-wallet.refund', ':id')),
        settle:   @json(route('client-wallet.settle', ':id')),
        apply:    @json(route('client-wallet.apply', ':id')),
        voidTx:   @json(route('client-wallet.void', ':id'))
    };
    var CSRF = @json(csrf_token());

    var WALLET_NAME = { advance: 'Advance (অগ্রিম)', deposit: 'Security Deposit (জামানত)' };

    // ── helpers ──────────────────────────────────────────────────────────────
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) {
        return '৳' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function today() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function endpoint(tpl, id) { return tpl.replace(':id', encodeURIComponent(id)); }

    function request(type, tpl, id, data) {
        return $.ajax({
            url: endpoint(tpl, id),
            type: type,
            dataType: 'json',
            data: type === 'POST' ? $.extend({ _token: CSRF }, data || {}) : (data || {})
        });
    }
    function errorText(xhr) {
        var j = xhr && xhr.responseJSON;
        if (j && j.errors) {
            return $.map(j.errors, function (list) { return list.join('<br>'); }).join('<br>');
        }
        if (j && j.message) { return esc(j.message); }
        return 'Something went wrong. Please try again.';
    }
    function refresh() {
        if (typeof window.walletOnChange === 'function') { window.walletOnChange(); return; }
        window.location.hash = '#wallet';
        window.location.reload();
    }
    function methodSelect(id) {
        return '<select id="' + id + '" class="form-select">'
            + '<option value="cash">Cash</option><option value="bkash">bKash</option>'
            + '<option value="nagad">Nagad</option><option value="bank">Bank</option><option value="other">Other</option>'
            + '</select>';
    }
    function field(label, inner) {
        return '<div class="mb-2"><label class="form-label small fw-semibold mb-1">' + label + '</label>' + inner + '</div>';
    }
    function commonFields(noteLabel, noteRequired) {
        return '<div class="row g-2">'
            + '<div class="col-6">' + field('Method', methodSelect('w_method')) + '</div>'
            + '<div class="col-6">' + field('Date', '<input id="w_date" type="date" class="form-control" value="' + today() + '" max="' + today() + '">') + '</div>'
            + '</div>'
            + field('Transaction ID <span class="text-muted fw-normal">(optional)</span>', '<input id="w_txn" type="text" class="form-control" maxlength="191" placeholder="bKash / bank reference">')
            + field(noteLabel, '<textarea id="w_note" class="form-control" rows="2" maxlength="500"' + (noteRequired ? ' placeholder="Required"' : '') + '></textarea>')
            + '<div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="w_sms" checked>'
            + '<label class="form-check-label small" for="w_sms">Send confirmation SMS to the client</label></div>';
    }
    function infoBox(html, tone) {
        var colors = { info: '#FEF4F9;border:1px solid #F8C6DD;color:#13224F', warn: '#fffbeb;border:1px solid #fde68a;color:#78350f', ok: '#f0fdf4;border:1px solid #bbf7d0;color:#14532d' };
        return '<div class="small text-start mb-3" style="background:' + colors[tone || 'info'] + ';border-radius:10px;padding:10px 12px;">' + html + '</div>';
    }
    function loadSnapshot(clientId) {
        Swal.fire({ title: 'Loading…', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
        return request('GET', URLS.snapshot, clientId).fail(function () {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load the client wallet.' });
        });
    }
    function showDone(res, title) {
        var html = '<p class="mb-2">' + esc(res.message) + '</p>';
        if (res.balances) {
            html += '<div class="small text-muted">Advance: <b>' + money(res.balances.advance)
                + '</b> &nbsp;·&nbsp; Security deposit: <b>' + money(res.balances.deposit) + '</b></div>';
        }
        if (res.sms_sent === false && res.sms_requested) {
            html += '<div class="small text-warning mt-2"><i class="fas fa-exclamation-triangle"></i> The SMS could not be sent.</div>';
        }
        Swal.fire({
            icon: 'success',
            title: title,
            html: html,
            showDenyButton: !!res.receipt_url,
            denyButtonText: '<i class="fas fa-print"></i> Print receipt',
            denyButtonColor: '#0ea5e9',
            confirmButtonText: 'Done',
            confirmButtonColor: '#10b981',
            allowOutsideClick: false
        }).then(function (r) {
            if (r.isDenied && res.receipt_url) { window.open(res.receipt_url, '_blank'); }
            refresh();
        });
    }
    function submit(tpl, clientId, data, title) {
        data.send_sms = $('#w_sms').is(':checked') ? 1 : 0;
        return request('POST', tpl, clientId, data).then(function (res) {
            res.sms_requested = !!data.send_sms;
            return res;
        }, function (xhr) {
            Swal.showValidationMessage(errorText(xhr));
            return false;
        });
    }

    // ── Receive advance / deposit ────────────────────────────────────────────
    window.walletReceive = function (clientId, clientName, wallet) {
        loadSnapshot(clientId).done(function (snap) {
            var note = wallet === 'advance'
                ? 'Current advance: <b>' + money(snap.advance) + '</b>.'
                    + (snap.dues > 0
                        ? '<br>Unpaid dues: <b>' + money(snap.dues) + '</b>. The advance is adjusted against these first (oldest bill first); only the rest stays as advance.'
                        : '<br>No unpaid bills. The whole amount stays as advance and is used automatically on the next bills.')
                : 'Current security deposit: <b>' + money(snap.deposit) + '</b>.'
                    + '<br>It is <b>refundable</b>, is <b>not income</b>, and is never used for monthly bills automatically. Settle it when the connection is closed.';

            Swal.fire({
                title: 'Receive ' + WALLET_NAME[wallet],
                html: '<div class="text-start">'
                    + '<div class="small text-muted mb-2">' + esc(clientName) + '</div>'
                    + infoBox(note, wallet === 'advance' ? 'info' : 'warn')
                    + field('Amount (৳) <span class="text-danger">*</span>', '<input id="w_amount" type="number" min="0.01" step="0.01" class="form-control form-control-lg" placeholder="0.00">')
                    + commonFields('Note <span class="text-muted fw-normal">(optional)</span>', false)
                    + '</div>',
                showCancelButton: true,
                confirmButtonText: 'Receive money',
                confirmButtonColor: '#10b981',
                focusConfirm: false,
                showLoaderOnConfirm: true,
                didOpen: function () { $('#w_amount').trigger('focus'); },
                preConfirm: function () {
                    var amount = parseFloat($('#w_amount').val());
                    if (!(amount > 0)) { Swal.showValidationMessage('Enter an amount greater than zero.'); return false; }
                    return submit(URLS.receive, clientId, {
                        wallet: wallet,
                        amount: amount,
                        payment_method: $('#w_method').val(),
                        transaction_id: $('#w_txn').val(),
                        txn_date: $('#w_date').val(),
                        note: $('#w_note').val()
                    });
                }
            }).then(function (r) {
                if (r.isConfirmed && r.value) { showDone(r.value, wallet === 'advance' ? 'Advance received' : 'Deposit received'); }
            });
        });
    };

    // ── Refund (cash out) ────────────────────────────────────────────────────
    window.walletRefund = function (clientId, clientName, wallet) {
        loadSnapshot(clientId).done(function (snap) {
            var balance = wallet === 'advance' ? snap.advance : snap.deposit;
            if (!(balance > 0)) {
                Swal.fire({ icon: 'info', title: 'Nothing to refund', text: 'There is no ' + wallet + ' balance for this client.' });
                return;
            }
            Swal.fire({
                title: 'Refund ' + WALLET_NAME[wallet],
                html: '<div class="text-start">'
                    + '<div class="small text-muted mb-2">' + esc(clientName) + '</div>'
                    + infoBox('Available: <b>' + money(balance) + '</b>. This is money you hand back to the client.', 'warn')
                    + field('Refund amount (৳) <span class="text-danger">*</span>', '<input id="w_amount" type="number" min="0.01" max="' + balance + '" step="0.01" class="form-control form-control-lg" value="' + balance + '">')
                    + commonFields('Note <span class="text-muted fw-normal">(optional)</span>', false)
                    + '</div>',
                showCancelButton: true,
                confirmButtonText: 'Refund',
                confirmButtonColor: '#dc2626',
                focusConfirm: false,
                showLoaderOnConfirm: true,
                preConfirm: function () {
                    var amount = parseFloat($('#w_amount').val());
                    if (!(amount > 0)) { Swal.showValidationMessage('Enter an amount greater than zero.'); return false; }
                    if (amount > balance + 0.0001) { Swal.showValidationMessage('Cannot refund more than ' + money(balance) + '.'); return false; }
                    return submit(URLS.refund, clientId, {
                        wallet: wallet,
                        amount: amount,
                        payment_method: $('#w_method').val(),
                        transaction_id: $('#w_txn').val(),
                        txn_date: $('#w_date').val(),
                        note: $('#w_note').val()
                    });
                }
            }).then(function (r) {
                if (r.isConfirmed && r.value) { showDone(r.value, 'Refund recorded'); }
            });
        });
    };

    // ── Settle the security deposit (closing a connection) ───────────────────
    window.walletSettleDeposit = function (clientId, clientName) {
        loadSnapshot(clientId).done(function (snap) {
            var deposit = Number(snap.deposit) || 0;
            if (!(deposit > 0)) {
                Swal.fire({ icon: 'info', title: 'No deposit', text: 'This client has no security deposit to settle.' });
                return;
            }
            var dues = Number(snap.dues) || 0;
            var adjustDefault = Math.min(dues, deposit);
            var refundDefault = Math.round((deposit - adjustDefault) * 100) / 100;

            Swal.fire({
                title: 'Settle Security Deposit',
                width: 560,
                html: '<div class="text-start">'
                    + '<div class="small text-muted mb-2">' + esc(clientName) + '</div>'
                    + infoBox('Deposit held: <b>' + money(deposit) + '</b> &nbsp;·&nbsp; Unpaid dues: <b>' + money(dues) + '</b>'
                        + '<br>Split the deposit into: money <b>refunded</b> to the client, <b>adjusted</b> against unpaid bills, and any <b>deduction</b> you keep (unreturned / damaged equipment).', 'warn')
                    + '<div class="row g-2">'
                    + '<div class="col-4">' + field('Refund (৳)', '<input id="w_refund" type="number" min="0" step="0.01" class="form-control" value="' + refundDefault + '">') + '</div>'
                    + '<div class="col-4">' + field('Adjust to dues (৳)', '<input id="w_adjust" type="number" min="0" step="0.01" class="form-control" value="' + adjustDefault + '">') + '</div>'
                    + '<div class="col-4">' + field('Deduct (৳)', '<input id="w_forfeit" type="number" min="0" step="0.01" class="form-control" value="0">') + '</div>'
                    + '</div>'
                    + '<div id="w_sum" class="small fw-semibold mb-2"></div>'
                    + commonFields('Reason / note <span class="text-muted fw-normal">(required if you deduct)</span>', true)
                    + '</div>',
                showCancelButton: true,
                confirmButtonText: 'Settle deposit',
                confirmButtonColor: '#d97706',
                focusConfirm: false,
                showLoaderOnConfirm: true,
                didOpen: function () {
                    var recalc = function () {
                        var sum = (parseFloat($('#w_refund').val()) || 0) + (parseFloat($('#w_adjust').val()) || 0) + (parseFloat($('#w_forfeit').val()) || 0);
                        var left = Math.round((deposit - sum) * 100) / 100;
                        $('#w_sum').html(left < 0
                            ? '<span class="text-danger">More than the deposit by ' + money(-left) + '</span>'
                            : 'Left in deposit after this: <span class="' + (left === 0 ? 'text-success' : 'text-body') + '">' + money(left) + '</span>');
                    };
                    $('#w_refund,#w_adjust,#w_forfeit').on('input', recalc);
                    recalc();
                },
                preConfirm: function () {
                    var refund = parseFloat($('#w_refund').val()) || 0;
                    var adjust = parseFloat($('#w_adjust').val()) || 0;
                    var forfeit = parseFloat($('#w_forfeit').val()) || 0;
                    if (refund + adjust + forfeit <= 0) { Swal.showValidationMessage('Enter at least one amount.'); return false; }
                    if (refund + adjust + forfeit > deposit + 0.0001) { Swal.showValidationMessage('The parts add up to more than the deposit (' + money(deposit) + ').'); return false; }
                    if (adjust > dues + 0.0001) { Swal.showValidationMessage('Adjustment is more than the unpaid dues (' + money(dues) + ').'); return false; }
                    if (forfeit > 0 && !$.trim($('#w_note').val())) { Swal.showValidationMessage('Please write the reason for the deduction.'); return false; }
                    return submit(URLS.settle, clientId, {
                        refund: refund,
                        adjust: adjust,
                        forfeit: forfeit,
                        payment_method: $('#w_method').val(),
                        transaction_id: $('#w_txn').val(),
                        txn_date: $('#w_date').val(),
                        note: $('#w_note').val()
                    });
                }
            }).then(function (r) {
                if (r.isConfirmed && r.value) { showDone(r.value, 'Deposit settled'); }
            });
        });
    };

    // ── Use the advance on unpaid bills now ──────────────────────────────────
    window.walletApplyAdvance = function (clientId) {
        Swal.fire({
            icon: 'question',
            title: 'Adjust advance to dues?',
            text: 'The advance will pay this client\'s unpaid bills, oldest first.',
            showCancelButton: true,
            confirmButtonText: 'Adjust now',
            confirmButtonColor: '#0ea5e9',
            showLoaderOnConfirm: true,
            preConfirm: function () {
                return request('POST', URLS.apply, clientId).then(function (res) { return res; }, function (xhr) {
                    Swal.showValidationMessage(errorText(xhr));
                    return false;
                });
            }
        }).then(function (r) {
            if (r.isConfirmed && r.value) { showDone(r.value, 'Done'); }
        });
    };

    // ── Cancel a wrongly entered row ─────────────────────────────────────────
    window.voidWalletTx = function (txId) {
        Swal.fire({
            icon: 'warning',
            title: 'Cancel this entry?',
            text: 'It stays in the history marked as cancelled, and the balance is corrected.',
            input: 'text',
            inputPlaceholder: 'Reason (e.g. typed the wrong amount)',
            showCancelButton: true,
            confirmButtonText: 'Yes, cancel it',
            confirmButtonColor: '#dc2626',
            showLoaderOnConfirm: true,
            preConfirm: function (reason) {
                return request('POST', URLS.voidTx, txId, { reason: reason }).then(function (res) { return res; }, function (xhr) {
                    Swal.showValidationMessage(errorText(xhr));
                    return false;
                });
            }
        }).then(function (r) {
            if (r.isConfirmed && r.value) {
                Swal.fire({ icon: 'success', title: 'Cancelled', text: r.value.message, timer: 1400, showConfirmButton: false }).then(refresh);
            }
        });
    };

    // Open the wallet tab when the page was reloaded with #wallet
    $(function () {
        if (window.location.hash === '#wallet') {
            var btn = document.getElementById('wallet-tab');
            if (btn && window.bootstrap) { new bootstrap.Tab(btn).show(); }
        }
    });
})();
</script>
@endpush
@endonce

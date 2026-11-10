{{-- Client profile behaviour: tabs (kept in the URL hash), money tiles, bill filter, Collect / reminder / New bill,
     and refreshing the Billing / Payments / Activity panels after an action without reloading the page. --}}
<script>
(function () {
    'use strict';

    var billingUrl  = @json(route('clients.billing', $client->id));
    var remindUrl   = @json(route('due-bills.send-reminder', ['id' => '__ID__']));
    var currency    = @json($billing['currency']);
    var csrf        = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var billFilter  = 'all';
    var walletStale = false;   // a payment kept money as advance: the wallet tab is reloaded when opened

    function toast(icon, title, text) {
        if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, text: text || '', showConfirmButton: false, timer: 3500, timerProgressBar: true });
    }

    function money(n) {
        return currency + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // ── tabs ─────────────────────────────────────────────────────────
    function showTab(id) {
        var btn = document.getElementById(id + '-tab');
        if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
        return btn;
    }

    document.querySelectorAll('#clientTabs [data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var id = btn.id.replace(/-tab$/, '');
            if (history.replaceState) history.replaceState(null, '', '#' + id);
            if (id === 'wallet' && walletStale) { window.location.reload(); }
            if (id === 'comments' && typeof loadInlineComments === 'function') loadInlineComments();
        });
    });

    // open the tab named in the URL (#payments, #wallet …) once every script on the page has loaded
    var startTab = (window.location.hash || '').replace('#', '');
    if (startTab && document.getElementById(startTab + '-tab')) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { showTab(startTab); });
        else showTab(startTab);
    }
    // a link to another tab of this same page (…/clients/5#payments) only changes the hash, it does not reload
    window.addEventListener('hashchange', function () {
        var id = (window.location.hash || '').replace('#', '');
        if (id && document.getElementById(id + '-tab')) showTab(id);
    });

    // money tiles jump to their tab
    document.addEventListener('click', function (e) {
        var tile = e.target.closest('[data-go-tab]');
        if (!tile) return;
        var btn = showTab(tile.getAttribute('data-go-tab'));
        if (btn) {
            var card = btn.closest('.cp-card');
            var top = card.getBoundingClientRect().top + window.scrollY - 80;
            window.scrollTo({ top: top, behavior: 'smooth' });
        }
    });

    // ── bill filter ──────────────────────────────────────────────────
    function applyBillFilter() {
        var pane = document.getElementById('cpBillsPane');
        if (!pane) return;
        var shown = 0;
        pane.querySelectorAll('[data-bill-filter]').forEach(function (b) {
            b.classList.toggle('is-on', b.getAttribute('data-bill-filter') === billFilter);
        });
        pane.querySelectorAll('tr[data-bill-row]').forEach(function (tr) {
            var ok = billFilter === 'all' || tr.getAttribute('data-bill-row') === billFilter;
            tr.classList.toggle('d-none', !ok);
            if (ok) shown++;
        });
        var empty = pane.querySelector('.cp-filter-empty');
        if (empty) empty.classList.toggle('d-none', shown > 0);
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-bill-filter]');
        if (!b) return;
        billFilter = b.getAttribute('data-bill-filter');
        applyBillFilter();
    });

    // ── refresh the money panels ─────────────────────────────────────
    function setBadge(id, value, alert) {
        var el = document.getElementById(id);
        if (!el) return;
        el.textContent = value;
        if (alert !== undefined) el.classList.toggle('is-alert', !!alert);
    }

    function refreshBilling() {
        return fetch(billingUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then(function (data) {
                document.getElementById('cpSummary').innerHTML = data.html.summary;
                document.getElementById('cpBillsPane').innerHTML = data.html.bills;
                document.getElementById('cpPaymentsPane').innerHTML = data.html.payments;
                document.getElementById('cpActivityPane').innerHTML = data.html.activity;
                applyBillFilter();

                setBadge('cpBadgeBills', data.counts.open || data.counts.bills, data.counts.open > 0);
                setBadge('cpBadgePayments', data.counts.payments);

                var btn = document.getElementById('cpCollectBtn');
                if (btn) {
                    btn.setAttribute('data-collect', data.collect_bill_id || '');
                    btn.classList.toggle('d-none', !data.collect_bill_id);
                    document.getElementById('cpCollectAmount').textContent = money(data.total_due);
                }
                if (window.CpNewBill) CpNewBill.setBilled(data.billed_periods || []);
                return data;
            })
            .catch(function () {
                toast('warning', 'Saved, but the page could not refresh', 'Reload the page to see the latest figures.');
            });
    }
    window.cpRefreshBilling = refreshBilling;

    // ── collect a payment (shared dialog: due_bills/partials/collect_modal) ──
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-collect]');
        if (!b || !b.getAttribute('data-collect') || !window.DbCollect) return;
        e.preventDefault();
        DbCollect.open(parseInt(b.getAttribute('data-collect'), 10), function (data) {
            if (/advance/i.test(data.message || '')) walletStale = true;
            refreshBilling();
            return false;   // let the dialog show its "Payment saved · Print receipt" toast
        });
    });

    // ── payment reminder SMS ─────────────────────────────────────────
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-remind]');
        if (!b || b.disabled) return;
        b.disabled = true;
        var icon = b.querySelector('i');
        if (icon) icon.className = 'fas fa-spinner fa-spin';
        fetch(remindUrl.replace('__ID__', b.getAttribute('data-remind')), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }
        })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
            .then(function (res) {
                toast(res.ok ? 'success' : 'info', res.ok ? 'Reminder sent' : 'Reminder not sent', (res.json && res.json.message) || '');
                if (icon) icon.className = res.ok ? 'fas fa-check' : 'fas fa-bell';
                b.disabled = res.ok;
            })
            .catch(function () {
                toast('error', 'Could not send the reminder');
                if (icon) icon.className = 'fas fa-bell';
                b.disabled = false;
            });
    });

    // ── new bill ─────────────────────────────────────────────────────
    window.CpNewBill = (function () {
        var modalEl = document.getElementById('cpNewBillModal');
        var form = document.getElementById('cpNewBillForm');
        if (!modalEl || !form) return null;
        var billed = [];
        try { billed = JSON.parse(form.getAttribute('data-billed') || '[]'); } catch (err) { billed = []; }
        var period = document.getElementById('cpNbPeriod');
        var exists = document.getElementById('cpNbExists');
        var error = document.getElementById('cpNbError');
        var submit = document.getElementById('cpNbSubmit');
        var busy = false;

        function check() {
            var taken = billed.indexOf(period.value) !== -1;
            exists.classList.toggle('d-none', !taken);
            submit.disabled = busy || taken || !period.value;
            return !taken;
        }

        function open() {
            error.classList.add('d-none');
            // suggest the first month that has no bill yet, starting from this month
            if (billed.indexOf(period.value) !== -1) {
                var d = new Date();
                for (var i = 0; i < 24; i++) {
                    var v = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
                    if (billed.indexOf(v) === -1) { period.value = v; break; }
                    d.setMonth(d.getMonth() + 1);
                }
            }
            check();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            setTimeout(function () { document.getElementById('cpNbAmount').focus(); }, 250);
        }

        period.addEventListener('input', check);
        period.addEventListener('change', check);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (busy || !check()) return;
            var parts = period.value.split('-');
            var body = new FormData(form);
            body.set('year', parts[0]);
            body.set('month', String(parseInt(parts[1], 10)));
            body.set('send_sms', document.getElementById('cpNbSms').checked ? '1' : '0');

            busy = true; submit.disabled = true;
            submit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating…';
            error.classList.add('d-none');

            fetch(form.getAttribute('data-store-url'), {
                method: 'POST', body: body, credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }
            })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, json: j }; }); })
                .then(function (res) {
                    busy = false;
                    submit.innerHTML = '<i class="fas fa-check"></i> Create bill';
                    if (!res.ok) {
                        var j = res.json || {};
                        var first = j.errors ? Object.values(j.errors)[0] : null;
                        error.textContent = (first && first[0]) || j.message || ('Could not create the bill (error ' + res.status + ').');
                        error.classList.remove('d-none');
                        check();
                        return;
                    }
                    var d = res.json;
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    billed.push(period.value);
                    var text = 'Bill amount ' + money(d.amount) + '.';
                    if (d.advance_applied > 0) text += ' ' + money(d.advance_applied) + ' paid from advance.';
                    if (d.total_due > 0) text += ' Total due now ' + money(d.total_due) + '.';
                    toast('success', 'Bill created', text);
                    if (d.advance_applied > 0) walletStale = true;
                    showTab('billing');
                    refreshBilling();
                })
                .catch(function () {
                    busy = false;
                    submit.innerHTML = '<i class="fas fa-check"></i> Create bill';
                    error.textContent = 'Network problem — check the Billing tab before trying again.';
                    error.classList.remove('d-none');
                    check();
                });
        });

        return {
            open: open,
            setBilled: function (list) { billed = list.slice(); }
        };
    })();

    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-action="new-bill"]') || !window.CpNewBill) return;
        e.preventDefault();
        CpNewBill.open();
    });
})();
</script>

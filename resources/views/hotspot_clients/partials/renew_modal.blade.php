{{--
    Renew dialog for hotspot clients: days, amount received, how it was paid.
    Open it with any element that has class "js-hs-renew" and these data attributes:
      data-id, data-name, data-fee (monthly fee or empty), data-expires (Y-m-d or empty), data-action (POST url)
--}}
<div class="modal fade" id="hsRenewModal" tabindex="-1" aria-labelledby="hsRenewTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="" id="hsRenewForm" class="modal-content border-0 shadow rounded-4 overflow-hidden" novalidate>
            @csrf
            <input type="hidden" name="renew_client_id" id="hsRenewClientId" value="{{ old('renew_client_id') }}">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold" id="hsRenewTitle"><i class="fas fa-bolt me-2"></i> Renew <span id="hsRenewName"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-bold small mb-1">Days</label>
                <div class="d-flex flex-wrap gap-2 mb-2" id="hsRenewDays">
                    @foreach([30, 15, 7, 1] as $d)
                        <button type="button" class="btn btn-sm btn-outline-success hs-chip" data-days="{{ $d }}">{{ $d }} days</button>
                    @endforeach
                    <input type="number" min="1" max="366" name="days" id="hsRenewDaysInput" class="form-control form-control-sm" style="width: 90px;" value="{{ old('days', 30) }}" required>
                </div>
                <div class="small text-muted mb-3">New expiry: <b class="text-dark" id="hsRenewExpiry">—</b> <span id="hsRenewFrom"></span></div>

                <label class="form-label fw-bold small mb-1" for="hsRenewAmount">Amount received (৳)</label>
                <input type="number" min="0" step="1" name="amount" id="hsRenewAmount" class="form-control form-control-lg fw-bold mb-1" value="{{ old('amount') }}" placeholder="e.g. 500" required>
                <div class="small text-muted mb-3" id="hsRenewFeeHint"></div>

                <label class="form-label fw-bold small mb-1">Paid by</label>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @foreach(\App\Models\HotspotPayment::METHODS as $key => $label)
                        <input type="radio" class="btn-check" name="payment_method" id="hsPm{{ $key }}" value="{{ $key }}" {{ old('payment_method', 'cash') === $key ? 'checked' : '' }}>
                        <label class="btn btn-sm btn-outline-primary" for="hsPm{{ $key }}">{{ $label }}</label>
                    @endforeach
                </div>
                <input type="text" name="transaction_id" id="hsRenewTrx" class="form-control form-control-sm mb-2" maxlength="60" placeholder="Transaction ID (bKash / Nagad / bank)" value="{{ old('transaction_id') }}">

                <a href="#" class="small" id="hsRenewNoteToggle">+ Add a note</a>
                <input type="text" name="note" id="hsRenewNote" class="form-control form-control-sm mt-2 d-none" maxlength="255" placeholder="Note (optional)" value="{{ old('note') }}">

                @if(app(\App\Services\HotspotSettings::class)->smsOn('renewed'))
                    <div class="form-check mt-3 mb-0 small">
                        <input type="hidden" name="skip_sms" value="1">
                        <input class="form-check-input" type="checkbox" name="skip_sms" value="0" id="hsRenewSms" checked>
                        <label class="form-check-label" for="hsRenewSms"><i class="fas fa-sms text-success me-1"></i> Send the client a thank-you SMS</label>
                    </div>
                @endif

                @if(old('renew_client_id') && $errors->hasAny(['days', 'amount', 'payment_method', 'transaction_id', 'note']))
                    <div class="alert alert-danger small mt-3 mb-0">
                        @foreach(['days', 'amount', 'payment_method', 'transaction_id', 'note'] as $f)
                            @error($f)<div>{{ $message }}</div>@enderror
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success px-4 fw-bold" id="hsRenewSubmit"><i class="fas fa-check me-1"></i> Renew &amp; save payment</button>
            </div>
        </form>
    </div>
</div>

<style>
    #hsRenewDays .hs-chip.active { background:#198754; color:#fff; }
</style>

@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('hsRenewModal');
    if (!modalEl) return;
    // the page sections create their own stacking context: keep the dialog above the backdrop
    document.body.appendChild(modalEl);
    var form = document.getElementById('hsRenewForm');
    var daysInput = document.getElementById('hsRenewDaysInput');
    var amount = document.getElementById('hsRenewAmount');
    var trx = document.getElementById('hsRenewTrx');
    var note = document.getElementById('hsRenewNote');
    var state = { fee: null, expires: null, amountTouched: false };
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var fmt = function (d) { return String(d.getDate()).padStart(2, '0') + ' ' + months[d.getMonth()] + ' ' + d.getFullYear(); };

    function refresh() {
        var days = parseInt(daysInput.value, 10) || 0;
        document.querySelectorAll('#hsRenewDays .hs-chip').forEach(function (c) {
            c.classList.toggle('active', parseInt(c.getAttribute('data-days'), 10) === days);
        });
        var today = new Date(); today.setHours(0, 0, 0, 0);
        var base = today, from = 'from today';
        if (state.expires) {
            var p = state.expires.split('-');
            var exp = new Date(+p[0], +p[1] - 1, +p[2]);
            if (exp >= today) { base = exp; from = '(added to the current expiry ' + fmt(exp) + ')'; }
        }
        var end = new Date(base.getTime()); end.setDate(end.getDate() + days);
        document.getElementById('hsRenewExpiry').textContent = days ? fmt(end) : '—';
        document.getElementById('hsRenewFrom').textContent = days ? from : '';
        if (state.fee !== null && !state.amountTouched && days) {
            amount.value = Math.round(state.fee * days / 30);
        }
        var method = (form.querySelector('input[name=payment_method]:checked') || {}).value;
        trx.classList.toggle('d-none', method === 'cash');
    }

    window.hsOpenRenew = function (btn, keepValues) {
        form.action = btn.getAttribute('data-action');
        document.getElementById('hsRenewClientId').value = btn.getAttribute('data-id');
        document.getElementById('hsRenewName').textContent = btn.getAttribute('data-name');
        var fee = btn.getAttribute('data-fee');
        state.fee = fee !== null && fee !== '' ? parseFloat(fee) : null;
        state.expires = btn.getAttribute('data-expires') || null;
        state.amountTouched = !!keepValues;
        if (!keepValues) {
            daysInput.value = 30;
            amount.value = '';
            trx.value = '';
            note.value = '';
            note.classList.add('d-none');
            var cash = document.getElementById('hsPmcash');
            if (cash) cash.checked = true;
        }
        document.getElementById('hsRenewFeeHint').textContent = state.fee !== null
            ? 'Monthly fee ৳' + state.fee.toLocaleString() + ' → filled in for the days chosen. Change it if the client paid a different amount (0 = free).'
            : 'No monthly fee saved for this client: type what was received (set a fee on the Edit page to fill this in next time).';
        refresh();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        setTimeout(function () { amount.focus(); amount.select(); }, 300);
    };

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-hs-renew');
        if (btn) { e.preventDefault(); window.hsOpenRenew(btn, false); }
    });
    document.querySelectorAll('#hsRenewDays .hs-chip').forEach(function (c) {
        c.addEventListener('click', function () { daysInput.value = c.getAttribute('data-days'); refresh(); });
    });
    daysInput.addEventListener('input', refresh);
    amount.addEventListener('input', function () { state.amountTouched = true; });
    form.querySelectorAll('input[name=payment_method]').forEach(function (r) { r.addEventListener('change', refresh); });
    document.getElementById('hsRenewNoteToggle').addEventListener('click', function (e) {
        e.preventDefault(); note.classList.remove('d-none'); note.focus();
    });
    form.addEventListener('submit', function (e) {
        if (amount.value === '' || isNaN(parseFloat(amount.value)) || !(parseInt(daysInput.value, 10) >= 1)) {
            e.preventDefault();
            amount.classList.add('is-invalid');
            amount.focus();
            return;
        }
        document.getElementById('hsRenewSubmit').disabled = true;
    });

    // validation failed on the server: open the dialog again with what was typed
    @php
        $hsRenewFailedId = old('renew_client_id') && $errors->hasAny(['days', 'amount', 'payment_method', 'transaction_id', 'note'])
            ? (string) old('renew_client_id') : null;
    @endphp
    var failedId = @json($hsRenewFailedId);
    if (failedId) {
        var btn = document.querySelector('.js-hs-renew[data-id="' + failedId + '"]');
        if (btn) { window.hsOpenRenew(btn, true); if (note.value) note.classList.remove('d-none'); }
    }
})();
</script>
@endpush

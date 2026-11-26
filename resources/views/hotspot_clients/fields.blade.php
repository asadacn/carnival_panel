<!-- Name Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('name', 'Client Name <span class="text-danger">*</span>', ['class' => 'form-label fw-bold'], false) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-user text-muted"></i></span>
        {!! Form::text('name', null, ['class' => 'form-control border-start-0 ps-0', 'placeholder' => 'Enter client name', 'required']) !!}
    </div>
</div>

<!-- Contact Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('contact', 'Contact Number <span class="text-danger">*</span>', ['class' => 'form-label fw-bold'], false) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-phone-alt text-muted"></i></span>
        {!! Form::text('contact', null, ['class' => 'form-control border-start-0 ps-0', 'placeholder' => 'Enter contact number', 'required']) !!}
    </div>
</div>

<!-- Address Field -->
<div class="form-group col-md-12 col-lg-4 mb-3">
    {!! Form::label('adrress', 'Address', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-map-marker-alt text-muted"></i></span>
        {!! Form::text('adrress', null, ['class' => 'form-control border-start-0 ps-0', 'placeholder' => 'Enter full address']) !!}
    </div>
</div>

<div class="col-12"><hr class="my-3 text-muted"></div>

<div class="col-12 mb-2">
    <h6 class="text-secondary fw-bold"><i class="fas fa-network-wired me-2"></i> Connection Details</h6>
</div>

<!-- Onu Mac Field -->
<div class="form-group col-md-6 col-lg-3 mb-3">
    {!! Form::label('onu_mac', 'ONU MAC Address <span class="text-danger">*</span>', ['class' => 'form-label fw-bold'], false) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-ethernet text-muted"></i></span>
        {!! Form::text('onu_mac', null, ['class' => 'form-control border-start-0 ps-0', 'placeholder' => 'XX:XX:XX:XX:XX:XX', 'required']) !!}
    </div>
</div>

<!-- Onu Owner Field -->
<div class="form-group col-md-6 col-lg-3 mb-3">
    {!! Form::label('onu_owner', 'ONU Owner', ['class' => 'form-label fw-bold']) !!}
    {!! Form::select('onu_owner', ['Client' => 'Client', 'Company' => 'Company'], null, ['class' => 'form-select']) !!}
</div>

<!-- Cable Field -->
<div class="form-group col-md-6 col-lg-3 mb-3">
    {!! Form::label('cable', 'Cable Length (m)', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        {!! Form::number('cable', null, ['class' => 'form-control border-end-0', 'placeholder' => '0']) !!}
        <span class="input-group-text bg-light text-muted">meters</span>
    </div>
</div>

<!-- Cable owner Field -->
<div class="form-group col-md-6 col-lg-3 mb-3">
    {!! Form::label('cable_owner', 'Cable Owner', ['class' => 'form-label fw-bold']) !!}
    {!! Form::select('cable_owner', ['Company' => 'Company', 'Client' => 'Client'], null, ['class' => 'form-select']) !!}
</div>

@php
    $mkLeases = app(\App\Services\MikrotikSyncService::class)->leases();
@endphp
<div class="col-12"><hr class="my-3 text-muted"></div>

<div class="col-12 mb-2 d-flex justify-content-between align-items-center flex-wrap">
    <h6 class="text-secondary fw-bold mb-0"><i class="fas fa-shield-alt me-2"></i> MikroTik Auto Block</h6>
    <a href="{{ route('mikrotik.index') }}" class="small">Setup &amp; device list <i class="fas fa-arrow-right"></i></a>
</div>
<div class="col-12 mb-2">
    <small class="text-muted">Internet goes off by itself when the package ends and comes back on renew. Add every device of this client the MikroTik sees (TV, NVR, box...): with the ONU in bridge mode that is the device's own MAC.</small>
</div>

<!-- Device MACs Field (a client may have several devices) -->
@php
    $mkMacs = old('device_macs', isset($hotspotClient) ? $hotspotClient->deviceMacs() : []);
    $mkMacs = is_array($mkMacs) && count($mkMacs) ? array_values($mkMacs) : [''];
@endphp
<div class="form-group col-md-6 col-lg-4 mb-3">
    <label class="form-label fw-bold">Devices on MikroTik (MAC)</label>
    <div id="mkMacRows">
        @foreach($mkMacs as $i => $mac)
            <div class="input-group mb-1 mk-mac-row">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-tv text-muted"></i></span>
                <input type="text" name="device_macs[]" value="{{ $mac }}" list="mkLeaseList" autocomplete="off"
                       class="form-control border-start-0 ps-0 font-monospace{{ $errors->has('device_macs.'.$i) ? ' is-invalid' : '' }}"
                       placeholder="{{ count($mkLeases) ? 'Type or pick from router list' : 'AA:BB:CC:DD:EE:FF' }}">
                <button type="button" class="btn btn-outline-secondary" title="Remove this device" onclick="mkRemoveMac(this)"><i class="fas fa-times"></i></button>
            </div>
            @error('device_macs.'.$i)<div class="text-danger small mb-1">{{ $message }}</div>@enderror
        @endforeach
    </div>
    @error('device_macs')<div class="text-danger small mb-1">{{ $message }}</div>@enderror
    <button type="button" class="btn btn-link btn-sm p-0" onclick="mkAddMac()"><i class="fas fa-plus me-1"></i> Add another device</button>
    @if(count($mkLeases))
        <datalist id="mkLeaseList">
            @foreach($mkLeases as $lease)
                <option value="{{ $lease['mac'] }}">{{ $lease['ip'] }} {{ $lease['host'] }}</option>
            @endforeach
        </datalist>
    @endif
</div>

<!-- IP Address Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('ip_address', 'Fixed IP (optional)', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-map-pin text-muted"></i></span>
        {!! Form::text('ip_address', null, ['class' => 'form-control border-start-0 ps-0 font-monospace' . ($errors->has('ip_address') ? ' is-invalid' : ''), 'placeholder' => 'only for a static-IP device', 'autocomplete' => 'off']) !!}
    </div>
    @error('ip_address')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
</div>

<!-- Internet Access Field -->
<div class="form-group col-md-12 col-lg-4 mb-3">
    {!! Form::label('internet_access', 'Internet', ['class' => 'form-label fw-bold']) !!}
    {!! Form::select('internet_access', \App\Models\HotspotClient::ACCESS_OPTIONS, isset($hotspotClient) ? ($hotspotClient->internet_access ?: 'auto') : 'auto', ['class' => 'form-select']) !!}
</div>

<div class="col-12"><hr class="my-3 text-muted"></div>

<div class="col-12 mb-2">
    <h6 class="text-secondary fw-bold"><i class="fas fa-calendar-alt me-2"></i> Package & Expiration Settings</h6>
</div>

<!-- Expiry Date Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    <label for="expires_at" class="form-label fw-bold">
        Expiry Date
        @if(isset($hotspotClient) && $hotspotClient->expires_at)
            @if($hotspotClient->isExpired())
                <span class="badge bg-danger ms-1">Expired</span>
            @else
                <span class="badge bg-success ms-1">Active</span>
            @endif
        @endif
    </label>
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-calendar-check text-muted"></i></span>
        <input type="date" name="expires_at" id="expires_at" class="form-control border-start-0 ps-0"
               value="{{ isset($hotspotClient) && $hotspotClient->expires_at ? $hotspotClient->expires_at->format('Y-m-d') : old('expires_at') }}">
    </div>
    <div class="mt-2 d-flex flex-wrap gap-1">
        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setExpiryDays(30)">+30 Days</button>
        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setExpiryDays(15)">+15 Days</button>
        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setExpiryDays(7)">+7 Days</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setExpiryToday()">Today</button>
        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="clearExpiry()">Clear</button>
    </div>
</div>

<!-- Status Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('status', 'Client Status', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-toggle-on text-muted"></i></span>
        {!! Form::select('status', ['active' => 'Active', 'inactive' => 'Inactive'], isset($hotspotClient) ? $hotspotClient->status : 'active', ['class' => 'form-select border-start-0 ps-0', 'id' => 'status']) !!}
    </div>
</div>

<!-- Speed Package Field -->
@php
    $hsSpeed = old('speed_mbps', isset($hotspotClient) ? $hotspotClient->speed_mbps : null);
    $hsSpeedOptions = ['' => 'Unlimited'];
    foreach (\App\Models\HotspotClient::SPEED_OPTIONS as $mbps) {
        $hsSpeedOptions[$mbps] = $mbps . ' Mbps';
    }
    if ($hsSpeed && !isset($hsSpeedOptions[$hsSpeed])) {
        $hsSpeedOptions[$hsSpeed] = $hsSpeed . ' Mbps';   // keep a speed that is no longer in the list
    }
    $hsPrices = app(\App\Services\HotspotSettings::class)->prices();   // speed (0 = unlimited) => monthly price
@endphp
<div class="form-group col-md-6 col-lg-4 mb-3">
    <label class="form-label fw-bold">Speed package</label>
    <div class="d-flex flex-wrap gap-2">
        @foreach($hsSpeedOptions as $value => $label)
            @php $hsPrice = $hsPrices[(int) $value] ?? null; @endphp
            <input type="radio" class="btn-check" name="speed_mbps" id="hsSpeed{{ $value ?: 'unl' }}" value="{{ $value }}" data-price="{{ $hsPrice !== null ? (int) $hsPrice : '' }}" {{ (string) $hsSpeed === (string) $value ? 'checked' : '' }}>
            <label class="btn btn-sm btn-outline-primary" for="hsSpeed{{ $value ?: 'unl' }}">{{ $label }}@if($hsPrice !== null) <span class="opacity-75">· ৳{{ number_format($hsPrice) }}</span>@endif</label>
        @endforeach
    </div>
    <small class="text-muted">For all of this client's devices together. The MikroTik applies it at its next sync.</small>
    @error('speed_mbps')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
</div>

<!-- Monthly Data Limit Field -->
@php
    $hsCap = old('data_cap_gb', isset($hotspotClient) ? $hotspotClient->data_cap_gb : null);
    $hsCapOptions = ['' => 'No limit'];
    foreach (\App\Models\HotspotClient::DATA_CAP_OPTIONS as $gb) {
        $hsCapOptions[$gb] = $gb . ' GB';
    }
    if ($hsCap && !isset($hsCapOptions[$hsCap])) {
        $hsCapOptions[$hsCap] = $hsCap . ' GB';
    }
@endphp
<div class="form-group col-md-6 col-lg-4 mb-3">
    <label class="form-label fw-bold">Monthly data limit</label>
    <div class="d-flex flex-wrap gap-2">
        @foreach($hsCapOptions as $value => $label)
            <input type="radio" class="btn-check" name="data_cap_gb" id="hsCap{{ $value ?: 'none' }}" value="{{ $value }}" {{ (string) $hsCap === (string) $value ? 'checked' : '' }}>
            <label class="btn btn-sm btn-outline-primary" for="hsCap{{ $value ?: 'none' }}">{{ $label }}</label>
        @endforeach
    </div>
    <small class="text-muted">After this much data in a month the speed drops (fair usage); full speed again on the 1st.</small>
    @error('data_cap_gb')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
</div>

<!-- Monthly Fee Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('monthly_fee', 'Monthly fee (৳)', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-coins text-muted"></i></span>
        {!! Form::number('monthly_fee', isset($hotspotClient) && $hotspotClient->monthly_fee !== null ? (float) $hotspotClient->monthly_fee : null, ['class' => 'form-control border-start-0 ps-0' . ($errors->has('monthly_fee') ? ' is-invalid' : ''), 'placeholder' => 'e.g. 500', 'min' => '0', 'step' => '1']) !!}
    </div>
    <small class="text-muted" id="hsFeeHint">Fills in the amount when you renew (fee × days ÷ 30).</small>
    @error('monthly_fee')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
</div>
<script>
    // empty fee = the speed package's price (Hotspot > Settings); show which one
    (function () {
        var fee = document.getElementById('monthly_fee'), hint = document.getElementById('hsFeeHint');
        if (!fee || !hint) { return; }
        function refresh() {
            var picked = document.querySelector('input[name="speed_mbps"]:checked');
            var price = picked ? picked.getAttribute('data-price') : '';
            fee.placeholder = price ? 'Package price ৳' + Number(price).toLocaleString('en-US') : 'e.g. 500';
            hint.textContent = price
                ? 'Leave empty to use the package price (৳' + Number(price).toLocaleString('en-US') + '), or write this client's own fee. Renew fills in fee × days ÷ 30.'
                : 'Fills in the amount when you renew (fee × days ÷ 30). Package prices: Hotspot > Settings.';
        }
        document.querySelectorAll('input[name="speed_mbps"]').forEach(function (r) { r.addEventListener('change', refresh); });
        refresh();
    })();
</script>

<!-- Package Days Field -->
<div class="form-group col-md-6 col-lg-4 mb-3">
    {!! Form::label('package_days', 'Package Validity (Days)', ['class' => 'form-label fw-bold']) !!}
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0"><i class="fas fa-clock text-muted"></i></span>
        {!! Form::number('package_days', isset($hotspotClient) ? $hotspotClient->package_days : null, ['class' => 'form-control border-start-0 ps-0', 'placeholder' => 'e.g. 30', 'id' => 'package_days', 'min' => '1']) !!}
    </div>
</div>

<!-- Submit Field -->
<div class="form-group col-sm-12 mt-4 text-end">
    <a href="{{ route('hotspotClients.index') }}" class="btn btn-light px-4 me-2 shadow-sm rounded-pill fw-bold">Cancel</a>
    {!! Form::button('<i class="fas fa-save me-1"></i> Save Client', ['type' => 'submit', 'class' => 'btn btn-primary px-5 shadow-sm rounded-pill fw-bold']) !!}
</div>

<script>
    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function setExpiryDays(days) {
        const target = new Date();
        target.setDate(target.getDate() + days);
        document.getElementById('expires_at').value = formatDate(target);
        const pkgDaysInput = document.getElementById('package_days');
        if (pkgDaysInput) {
            pkgDaysInput.value = days;
        }
        const statusSelect = document.getElementById('status');
        if (statusSelect) {
            statusSelect.value = 'active';
        }
    }

    function mkAddMac() {
        var rows = document.getElementById('mkMacRows');
        var row = rows.querySelector('.mk-mac-row').cloneNode(true);
        var input = row.querySelector('input');
        input.value = '';
        input.classList.remove('is-invalid');
        rows.appendChild(row);
        input.focus();
    }

    function mkRemoveMac(btn) {
        var rows = document.querySelectorAll('#mkMacRows .mk-mac-row');
        var row = btn.closest('.mk-mac-row');
        if (rows.length > 1) {
            row.remove();
        } else {
            row.querySelector('input').value = '';   // keep one row so the form still sends the list
        }
    }

    function setExpiryToday() {
        document.getElementById('expires_at').value = formatDate(new Date());
    }

    function clearExpiry() {
        document.getElementById('expires_at').value = '';
        const statusSelect = document.getElementById('status');
        if (statusSelect) {
            statusSelect.value = 'inactive';
        }
    }
</script>

<style>
    .form-control:focus, .form-select:focus {
        border-color: #E5267B;
        box-shadow: 0 0 0 0.2rem rgba(229, 38, 123, 0.25);
    }
    .input-group-text {
        color: #adb5bd;
    }
    .form-control::placeholder {
        color: #ced4da;
    }
    .form-control {
        border-radius: 0 0.375rem 0.375rem 0;
    }
    .input-group > .form-control:not(:first-child) {
        border-left: 0;
    }
    .input-group > .form-control:not(:last-child) {
        border-right: 0;
        border-radius: 0.375rem 0 0 0.375rem;
    }
</style>

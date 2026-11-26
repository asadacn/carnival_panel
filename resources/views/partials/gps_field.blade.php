{{-- GPS location input with a "Get my location" button (browser geolocation).
     @include('partials.gps_field', ['name' => 'gps_location', 'value' => $model->gps_location ?? null, 'inputClass' => 'form-control'])
     Fills "lat, lng" (6 decimals, about 10 cm). Works only on https:// or localhost; the button explains when not. --}}
@php
    $gpsName = $name ?? 'gps_location';
    $gpsId = $id ?? ('gps-' . \Illuminate\Support\Str::random(6));
    $gpsValue = old($gpsName, $value ?? null);
@endphp
<div class="gpsf" data-gps>
    <div class="gpsf-row">
        <input type="text" name="{{ $gpsName }}" id="{{ $gpsId }}" value="{{ $gpsValue }}" class="{{ $inputClass ?? 'form-control' }} gpsf-input"
               placeholder="{{ $placeholder ?? '24.894900, 89.950000' }}" autocomplete="off" inputmode="decimal">
        <button type="button" class="gpsf-btn" data-gps-fetch title="Fill with this device's current location">
            <i class="fas fa-crosshairs"></i><span>Get my location</span>
        </button>
    </div>
    <div class="gpsf-meta">
        <span class="gpsf-status" data-gps-status aria-live="polite"></span>
        <a class="gpsf-map" data-gps-map href="#" target="_blank" rel="noopener" hidden><i class="fas fa-map-marked-alt"></i> Open in map</a>
    </div>
</div>

@once
<style>
    .gpsf{display:grid;gap:6px}
    .gpsf-row{display:flex;gap:8px;align-items:stretch}
    .gpsf-row .gpsf-input{flex:1;min-width:0}
    .gpsf-btn{display:inline-flex;align-items:center;gap:8px;white-space:nowrap;border:0;border-radius:12px;padding:0 14px;min-height:42px;
        background:#13224F;color:#fff;font-weight:700;font-size:13.5px;cursor:pointer;transition:background .2s,transform .2s}
    .gpsf-btn:hover{background:#E5267B;transform:translateY(-1px)}
    .gpsf-btn[disabled]{opacity:.75;cursor:progress;transform:none}
    .gpsf-btn.is-busy i{animation:gpsfSpin 1s linear infinite}
    .gpsf-btn.is-done{background:#16A36A}
    .gpsf-meta{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;min-height:18px}
    .gpsf-status{font-size:12.5px;color:#5A6482}
    .gpsf-status.is-ok{color:#16A36A;font-weight:700}
    .gpsf-status.is-warn{color:#B45309;font-weight:600}
    .gpsf-status.is-bad{color:#E0483F;font-weight:600}
    .gpsf-map{font-size:12.5px;font-weight:700;color:#1E6FD9;text-decoration:none}
    .gpsf-map:hover{text-decoration:underline}
    @keyframes gpsfSpin{to{transform:rotate(360deg)}}
    @media (max-width:480px){.gpsf-btn span{display:none}}
    @media (prefers-reduced-motion:reduce){.gpsf-btn.is-busy i{animation:none}}
</style>
<script>
(function () {
    var COORDS = /^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/;

    function mapLink(box) {
        var input = box.querySelector('.gpsf-input'), a = box.querySelector('[data-gps-map]');
        var v = input.value.trim();
        a.hidden = v === '';
        if (v) a.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(v);
    }
    function say(box, text, tone) {
        var s = box.querySelector('[data-gps-status]');
        s.textContent = text || '';
        s.className = 'gpsf-status' + (tone ? ' is-' + tone : '');
    }

    function fetchFor(box) {
        var btn = box.querySelector('[data-gps-fetch]'), input = box.querySelector('.gpsf-input');
        if (!('geolocation' in navigator)) { say(box, 'This browser cannot share its location. Type the coordinates instead.', 'bad'); return; }
        if (!window.isSecureContext) {
            say(box, 'Location only works when the panel is opened with https:// (or on localhost). Type the coordinates, or open the panel over https.', 'bad');
            return;
        }
        if (input.value.trim() && !btn.dataset.sure) {
            btn.dataset.sure = '1';
            say(box, 'This replaces the location already typed. Click again to continue.', 'warn');
            setTimeout(function () { delete btn.dataset.sure; }, 5000);
            return;
        }
        delete btn.dataset.sure;
        btn.disabled = true; btn.classList.add('is-busy'); btn.classList.remove('is-done');
        say(box, 'Finding your location… allow access if the browser asks.');

        // Ask for a few seconds and keep the most accurate reading (phones improve quickly).
        var best = null, done = false, watch = null;
        function finish() {
            if (done) return; done = true;
            if (watch !== null) navigator.geolocation.clearWatch(watch);
            btn.disabled = false; btn.classList.remove('is-busy');
            if (!best) return;
            var c = best.coords;
            input.value = c.latitude.toFixed(6) + ', ' + c.longitude.toFixed(6);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            var acc = Math.round(c.accuracy);
            btn.classList.add('is-done');
            if (acc > 100) say(box, 'Filled, but only accurate to about ' + acc + ' m. Try again outside or on a phone for a closer fix.', 'warn');
            else say(box, 'Filled from this device · accurate to about ' + acc + ' m.', 'ok');
            mapLink(box);
        }
        function fail(err) {
            if (best) { finish(); return; }
            done = true;
            if (watch !== null) navigator.geolocation.clearWatch(watch);
            btn.disabled = false; btn.classList.remove('is-busy');
            var msg = err && err.code === 1 ? 'Location access was blocked. Allow location for this site in the browser settings, then try again.'
                    : err && err.code === 3 ? 'Took too long to get a location. Move near a window or turn on GPS, then try again.'
                    : 'Could not get a location from this device. Type the coordinates instead.';
            say(box, msg, 'bad');
        }
        watch = navigator.geolocation.watchPosition(function (pos) {
            if (!best || pos.coords.accuracy < best.coords.accuracy) best = pos;
            if (pos.coords.accuracy <= 20) finish();
        }, fail, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
        setTimeout(function () { if (!done) { best ? finish() : fail({ code: 3 }); } }, 8000);
    }

    function wire(root) {
        (root || document).querySelectorAll('[data-gps]').forEach(function (box) {
            if (box.dataset.wired) return;
            box.dataset.wired = '1';
            var input = box.querySelector('.gpsf-input');
            box.querySelector('[data-gps-fetch]').addEventListener('click', function () { fetchFor(box); });
            input.addEventListener('input', function () {
                mapLink(box);
                var v = input.value.trim();
                if (!v) { say(box, ''); return; }
                if (!COORDS.test(v)) say(box, 'Use “latitude, longitude”, e.g. 24.894900, 89.950000.', 'warn');
                else if (!box.querySelector('[data-gps-fetch]').classList.contains('is-done')) say(box, '');
            });
            mapLink(box);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { wire(); });
    else wire();
    window.GpsField = { wire: wire };
})();
</script>
@endonce

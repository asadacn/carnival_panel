@extends('layouts.app')

@section('title', 'Client map')

@php
    $may = Gate::allows('clients.manage');
    $share = $total ? 100 * $points->count() / $total : 0;
@endphp
@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<div class="cm-page">
    <x-cv-hero title="Client map" bn="ক্লায়েন্ট ম্যাপ" icon="fa-map-marked-alt"
        subtitle="Clients whose location is saved. Red pins have no internet right now, so a broken line shows up as a red group."
        :chips="[['icon' => 'fa-map-marker-alt', 'text' => $points->count() . ' of ' . $total . ' clients on the map (' . round($share, $share < 10 ? 1 : 0) . '%)', 'tone' => 'plain']]" />

    @foreach ($outages as $o)
        <div class="cm-out" role="alert"><i class="fas fa-broadcast-tower"></i> <span><b>Possible line outage: {{ $o['label'] }}</b> {{ $o['clients'] }} clients without internet since {{ $o['since']->format('h:i A') }}.</span></div>
    @endforeach

    @if ($points->isEmpty() && !$may)
        <div class="cm-empty">
            <i class="fas fa-crosshairs"></i>
            <b>No client has a saved location yet</b>
            <p>A technician saves it with one tap at the client's house: My tickets → "I am at the house: save location". A collector and the client (in the client portal) can do the same.</p>
        </div>
    @else
        <div class="cm-bar">
            <input type="search" id="cmSearch" placeholder="Name, ID, phone or address" aria-label="Search on the map">
            <select id="cmIsp" aria-label="ISP"><option value="">All ISPs</option>@foreach ($isps as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select>
            <select id="cmShow" aria-label="Which clients">
                <option value="">All clients</option><option value="ticket">With an open ticket</option><option value="down">No internet</option><option value="expired">Expired</option>
            </select>
            <button type="button" id="cmMe"><i class="fas fa-crosshairs"></i> Near me</button>
            <span id="cmCount" aria-live="polite"></span>
        </div>
        <div class="cm-main @if ($may) has-side @endif">
            @if ($may)
            <section class="cm-side" aria-label="Clients without a location">
                <h2>No location yet <b id="cmLeft"></b></h2>
                <p>Pick a client, then tap their house on the map.</p>
                <input type="search" id="cmFind" placeholder="Name, ID, phone or address" aria-label="Search clients without a location">
                <ul id="cmList"></ul>
                <p id="cmNote" role="status"></p>
            </section>
            @endif
            <div class="cm-box">
                <div class="cm-put" id="cmPut" hidden>
                    <p aria-live="polite"><b id="cmWho"></b><span id="cmHow"></span></p>
                    <button type="button" id="cmCancel">Cancel</button><button type="button" id="cmSave" class="is-main" hidden>Save here</button>
                </div>
                <div id="cmMap" class="cm-map"></div>
            </div>
        </div>
        <ul class="cm-key"><li><i style="background:#D92D20"></i> No internet</li><li><i style="background:#E98A15"></i> Other open ticket</li><li><i style="background:#7A849E"></i> Expired</li><li><i style="background:#1E9E5A"></i> OK</li></ul>
    @endif
</div>
<style>
    .cm-out{display:flex;gap:12px;align-items:center;margin-bottom:12px;padding:12px 16px;border-radius:14px;background:#FFF1F0;border:1px solid #FECACA;color:#7A2E0E}
    .cm-out b{color:#B42318}
    .cm-empty{background:#fff;border:1px solid var(--cv-line);border-radius:18px;padding:44px 22px;text-align:center;color:var(--cv-muted)}
    .cm-empty i{font-size:30px;color:var(--cv-brand)}.cm-empty b{display:block;margin:12px 0 6px;color:var(--cv-ink);font-size:18px}.cm-empty p{max-width:520px;margin:0 auto}
    .cm-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px}
    .cm-bar input,.cm-bar select,.cm-bar button{min-height:44px;border:1px solid var(--cv-line);border-radius:12px;background:#fff;padding:0 13px;font-size:14px;color:var(--cv-ink)}
    .cm-bar input{flex:1 1 220px;min-width:0}
    .cm-bar button{font-weight:700}
    #cmCount{color:var(--cv-muted);font-size:13.5px}
    .cm-map{height:max(420px,calc(100vh - 330px));border-radius:18px;border:1px solid var(--cv-line);z-index:0;isolation:isolate}
    .cm-main{display:grid;gap:12px}.cm-box{position:relative;min-width:0}
    .cm-side{display:flex;flex-direction:column;gap:8px;min-width:0;background:#fff;border:1px solid var(--cv-line);border-radius:18px;padding:14px}
    .cm-side h2{font-size:16px;margin:0;color:var(--cv-ink)}.cm-side h2 b{color:var(--cv-muted);font-weight:600}.cm-side p{margin:0;color:var(--cv-muted);font-size:13.5px}
    .cm-side input{min-height:44px;border:1px solid var(--cv-line);border-radius:12px;padding:0 13px;font-size:14px;color:var(--cv-ink);width:100%}
    .cm-side ul{list-style:none;margin:0;padding:0;overflow:auto;max-height:260px}
    .cm-side li button{display:block;width:100%;text-align:left;border:0;border-top:1px solid var(--cv-line);background:none;padding:10px 6px;color:var(--cv-ink);overflow-wrap:anywhere}
    .cm-side li button:hover{background:#F6F8FD}.cm-side li button[aria-pressed=true]{background:#FEF1F7;box-shadow:inset 3px 0 0 var(--cv-brand)}
    .cm-side li b,.cm-side li span{display:block}.cm-side li span{font-size:13px;color:var(--cv-muted);line-height:1.45}.cm-side li .bad{color:#B42318;font-weight:600}
    .cm-put{position:absolute;z-index:2;top:10px;left:56px;right:10px;display:flex;flex-wrap:wrap;align-items:center;gap:8px;background:#fff;border-radius:14px;padding:10px 12px;box-shadow:0 6px 22px rgba(19,34,79,.22)}
    .cm-put[hidden]{display:none}.cm-put p{flex:1 1 190px;margin:0!important;line-height:1.4;overflow-wrap:anywhere}.cm-put b,.cm-put span{display:block}.cm-put span{font-size:13px;color:var(--cv-muted)}
    .cm-put button{min-height:44px;padding:0 16px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink)}.cm-put button.is-main{background:var(--cv-brand);border-color:var(--cv-brand);color:#fff}.cm-put button:disabled{opacity:.6}
    .cm-box.is-putting .leaflet-container{cursor:crosshair}.cm-box.is-putting .leaflet-top.leaflet-right{top:auto;bottom:24px}
    .cm-pin{color:var(--cv-brand);font-size:40px;line-height:40px;text-align:center;filter:drop-shadow(0 2px 2px rgba(0,0,0,.35)) drop-shadow(0 0 1px #fff)}
    .cm-pin i{display:block;font-size:40px!important;line-height:40px}
    .cm-pop button{border:0;background:none;padding:0;font-weight:700;color:var(--cv-brand-d,#B81860)}
    @media (min-width:992px){.cm-main.has-side{grid-template-columns:320px minmax(0,1fr)}.has-side .cm-side{height:max(420px,calc(100vh - 330px))}.cm-side ul{max-height:none;flex:1}}
    .cm-key{display:flex;flex-wrap:wrap;gap:6px 18px;list-style:none;margin:12px 0 0;padding:0;font-size:13.5px;color:var(--cv-muted)}
    .cm-key i{display:inline-block;width:11px;height:11px;border-radius:50%;margin-right:5px}
    .cm-pop b{display:block;font-size:14.5px}.cm-pop span{display:block;color:#5D6784;font-size:12.5px;line-height:1.45}.cm-pop .bad{color:#B42318;font-weight:700}
    .cm-pop p{display:flex;flex-wrap:wrap;gap:6px 14px;margin:8px 0 0!important}.cm-pop a{font-weight:700}
</style>
@endsection

@if ($points->isNotEmpty() || $may)
@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    if (!window.L) { $('cmMap').textContent = 'The map could not be loaded. Check the internet connection.'; return; }
    var points = {!! json_encode($points, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
    var may = @json($may), total = {{ (int) $total }}, placing = null, pin = null;
    var clientUrl = @json(url('clients')), ticketUrl = @json(route('tickets.live')), mayTicket = @json(Gate::allows('tickets.handle'));
    var map = L.map('cmMap', {preferCanvas: true});
    var streets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    // roofs are easier to recognise than streets in a village
    var photo = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 19, maxNativeZoom: 18, attribution: 'Imagery &copy; Esri, Maxar, Earthstar Geographics'});
    L.control.layers({'Map': streets, 'Satellite': photo}, null, {collapsed: false}).addTo(map);
    map.setView([23.8, 90.3], 7);   // all of Bangladesh, until there are pins to look at
    var layer = L.layerGroup().addTo(map);

    function el(tag, text, cls) { var e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }
    function link(text, href, out) { var a = el('a', text); a.href = href; if (out) { a.target = '_blank'; a.rel = 'noopener'; } return a; }
    function popup(p) {
        var d = el('div', '', 'cm-pop'), row = el('p');
        d.appendChild(el('b', p.name));
        d.appendChild(el('span', [p.code, p.package].filter(Boolean).join(' · ')));
        if (p.address) d.appendChild(el('span', p.address));
        if (p.ticket) d.appendChild(el('span', 'Ticket #' + p.ticket.id + ': ' + p.ticket.type, 'bad'));
        row.appendChild(link('Directions', 'https://www.google.com/maps/dir/?api=1&destination=' + p.lat + ',' + p.lng, true));
        if (p.phone) row.appendChild(link('Call', 'tel:' + p.phone.replace(/[^\d+]/g, '')));
        row.appendChild(link('Profile', clientUrl + '/' + p.id));
        if (p.ticket && mayTicket) row.appendChild(link('Ticket', ticketUrl + '?status=all&q=' + p.ticket.id));
        if (may) { var move = el('button', 'Move pin'); move.type = 'button'; move.onclick = function () { map.closePopup(); begin(p); }; row.appendChild(move); }
        d.appendChild(row);
        return d;
    }
    function draw(fit) {
        var q = $('cmSearch').value.trim().toLowerCase(), isp = $('cmIsp').value, show = $('cmShow').value, at = [];
        layer.clearLayers();
        // problems last, so they lie on top of the others
        points.filter(function (p) {
            return (!isp || p.isp === isp) && (!q || (p.name + ' ' + p.code + ' ' + p.phone + ' ' + p.address).toLowerCase().indexOf(q) > -1) &&
                (!show || (show === 'ticket' && p.ticket) || (show === 'down' && p.ticket && p.ticket.down) || (show === 'expired' && p.expired));
        }).sort(function (a, b) { return !!a.ticket - !!b.ticket; }).forEach(function (p) {
            var color = p.ticket ? (p.ticket.down ? '#D92D20' : '#E98A15') : (p.expired ? '#7A849E' : '#1E9E5A');
            if (placing && placing.id === p.id) return;
            var dot = L.circleMarker([p.lat, p.lng], {radius: p.ticket ? 10 : 8, color: '#fff', weight: 2, fillColor: color, fillOpacity: placing ? .55 : 1}).addTo(layer);
            // while a pin is being placed a tap on a neighbour means "here", so it goes on to the map
            if (!placing) dot.bindPopup(function () { return popup(p); });
            at.push([p.lat, p.lng]);
        });
        $('cmCount').textContent = at.length + (at.length === 1 ? ' client' : ' clients');
        if (fit && at.length) map.fitBounds(at, {padding: [40, 40], maxZoom: 17});
    }
    var wait;
    $('cmSearch').addEventListener('input', function () { clearTimeout(wait); wait = setTimeout(function () { draw(true); }, 250); });
    ['cmIsp', 'cmShow'].forEach(function (id) { $(id).addEventListener('change', function () { draw(true); }); });
    var me;
    $('cmMe').addEventListener('click', function () { map.locate({setView: true, maxZoom: 17, enableHighAccuracy: true}); });
    map.on('locationfound', function (e) { if (me) me.remove(); me = L.circle(e.latlng, {radius: Math.min(e.accuracy, 300), color: '#1E6FD9'}).addTo(map).bindPopup('You are here').openPopup(); });
    map.on('locationerror', function () { alert('Your location was not found. Allow location for this site and turn GPS on.'); });
    draw(true);
    if (!may) return;

    // ── putting a client on the map ──
    var box = document.querySelector('.cm-box'), list = $('cmList'), rows = [], left = 0, asked = 0;
    function mark() { list.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(!!placing && +b.dataset.id === placing.id)); }); }
    function begin(p) {
        end();
        placing = p;
        $('cmWho').textContent = p.name + (p.code ? ' (' + p.code + ')' : '');
        $('cmPut').hidden = false; $('cmSave').hidden = true; box.classList.add('is-putting');
        if (p.lat) { map.setView([p.lat, p.lng], Math.max(map.getZoom(), 17)); put([p.lat, p.lng]); }
        else $('cmHow').textContent = 'Tap the house on the map.' + (p.address ? ' Address: ' + p.address : '');
        draw(false); mark();
        if (box.getBoundingClientRect().top < 0 || box.getBoundingClientRect().top > innerHeight / 2) box.scrollIntoView({block: 'start'});
    }
    function end() {
        placing = null;
        if (pin) { pin.remove(); pin = null; }
        $('cmPut').hidden = true; box.classList.remove('is-putting');
        draw(false); mark();
    }
    function put(at) {
        if (!pin) pin = L.marker(at, {draggable: true, autoPan: true, icon: L.divIcon({className: 'cm-pin', html: '<i class="fas fa-map-marker-alt"></i>', iconSize: [40, 40], iconAnchor: [20, 40]})}).addTo(map);
        pin.setLatLng(at);
        $('cmHow').textContent = 'Drag the pin until its tip is on the house, then save.';
        $('cmSave').hidden = false;
    }
    map.on('click', function (e) {
        if (!placing || $('cmSave').disabled) return;
        put(e.latlng);
        if (map.getZoom() < 17) map.setView(e.latlng, 17);
    });
    $('cmCancel').addEventListener('click', end);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && placing && !$('cmSave').disabled) end(); });
    $('cmSave').addEventListener('click', function () {
        var p = placing, at = pin.getLatLng().wrap(), b = $('cmSave'), stop = $('cmCancel');
        b.disabled = stop.disabled = true; b.textContent = 'Saving…'; pin.dragging.disable();
        function back(text) { b.disabled = stop.disabled = false; b.textContent = 'Save here'; if (text) { $('cmHow').textContent = text; if (pin) pin.dragging.enable(); } }
        fetch(clientUrl + '/' + p.id + '/location', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}'},
            body: JSON.stringify({lat: at.lat, lng: at.lng})
        }).then(function (r) {
            if (r.ok || r.status === 422) return r.json().then(function (d) { return {ok: r.ok, d: d}; });
            return {ok: false, d: {message: r.status === 404 ? 'This client is closed or deleted.' : 'Not saved. Reload the page and try again.'}};
        }).then(function (r) {
            if (!r.ok) { back(r.d.message); return; }
            back();
            points = points.filter(function (x) { return x.id !== p.id; }).concat([r.d.point]);
            if (rows.some(function (x) { return x.id === p.id; })) { rows = rows.filter(function (x) { return x.id !== p.id; }); left--; }
            end(); show(p.name + ' is on the map.');
            var share = 100 * points.length / total;
            document.querySelector('.cm-page .cv-ph-chip').lastChild.textContent = points.length + ' of ' + total + ' clients on the map (' + +share.toFixed(share < 10 ? 1 : 0) + '%)';
            if (!rows.length && left) load();
        }).catch(function () { back('No connection, not saved. Try again.'); });
    });

    function show(note) {
        list.textContent = '';
        rows.forEach(function (p) {
            var li = el('li'), b = el('button');
            b.type = 'button'; b.dataset.id = p.id; b.onclick = function () { if (!$('cmSave').disabled) begin(p); };
            b.appendChild(el('b', p.name));
            b.appendChild(el('span', [p.code, p.phone].filter(Boolean).join(' · ')));
            if (p.address) b.appendChild(el('span', p.address));
            if (p.ticket) b.appendChild(el('span', 'Open ticket #' + p.ticket.id + ': ' + p.ticket.type, 'bad'));
            li.appendChild(b); list.appendChild(li);
        });
        mark();
        $('cmLeft').textContent = '(' + left.toLocaleString('en-IN') + ')';
        $('cmNote').textContent = note || (!left ? ($('cmFind').value.trim() ? 'Nobody found. They may be on the map already.' : 'Every client is on the map.') : (left > rows.length ? 'Showing ' + rows.length + ' of ' + left.toLocaleString('en-IN') + '. Search to find the others.' : ''));
    }
    function load() {
        var n = ++asked;
        fetch(@json(route('clients.map.missing')) + '?q=' + encodeURIComponent($('cmFind').value.trim()) + '&isp=' + encodeURIComponent($('cmIsp').value), {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw 0; return r.json(); })
            .then(function (d) { if (n === asked) { rows = d.rows; left = d.count; show(); } })
            .catch(function () { if (n === asked) $('cmNote').textContent = 'The list could not be loaded. Check the connection and reload.'; });
    }
    var later;
    $('cmFind').addEventListener('input', function () { clearTimeout(later); later = setTimeout(load, 300); });
    $('cmIsp').addEventListener('change', load);
    load();
})();
</script>
@endsection
@endif

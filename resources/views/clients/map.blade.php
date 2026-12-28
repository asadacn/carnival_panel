@extends('layouts.app')

@section('title', 'Client map')

@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<div class="cm-page">
    <x-cv-hero title="Client map" bn="ক্লায়েন্ট ম্যাপ" icon="fa-map-marked-alt"
        subtitle="Clients whose location is saved. Red pins have no internet right now, so a broken line shows up as a red group."
        :chips="[['icon' => 'fa-map-marker-alt', 'text' => $points->count() . ' of ' . $total . ' clients on the map', 'tone' => 'plain']]" />

    @foreach ($outages as $o)
        <div class="cm-out" role="alert"><i class="fas fa-broadcast-tower"></i> <span><b>Possible line outage: {{ $o['label'] }}</b> {{ $o['clients'] }} clients without internet since {{ $o['since']->format('h:i A') }}.</span></div>
    @endforeach

    @if ($points->isEmpty())
        <div class="cm-empty">
            <i class="fas fa-crosshairs"></i>
            <b>No client has a saved location yet</b>
            <p>A technician saves it with one tap at the client's house: My tickets → "I am at the house: save location". In the office, use GPS location on the client's edit page.</p>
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
        <div id="cmMap" class="cm-map"></div>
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
    .cm-key{display:flex;flex-wrap:wrap;gap:6px 18px;list-style:none;margin:12px 0 0;padding:0;font-size:13.5px;color:var(--cv-muted)}
    .cm-key i{display:inline-block;width:11px;height:11px;border-radius:50%;margin-right:5px}
    .cm-pop b{display:block;font-size:14.5px}.cm-pop span{display:block;color:#5D6784;font-size:12.5px;line-height:1.45}.cm-pop .bad{color:#B42318;font-weight:700}
    .cm-pop p{display:flex;flex-wrap:wrap;gap:6px 14px;margin:8px 0 0!important}.cm-pop a{font-weight:700}
</style>
@endsection

@if ($points->isNotEmpty())
@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    if (!window.L) { $('cmMap').textContent = 'The map could not be loaded. Check the internet connection.'; return; }
    var points = {!! json_encode($points, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
    var clientUrl = @json(url('clients')), ticketUrl = @json(route('tickets.live')), mayTicket = @json(Gate::allows('tickets.handle'));
    var map = L.map('cmMap', {preferCanvas: true});
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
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
            L.circleMarker([p.lat, p.lng], {radius: p.ticket ? 10 : 8, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1}).bindPopup(function () { return popup(p); }).addTo(layer);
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
})();
</script>
@endsection
@endif

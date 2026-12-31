@extends('layouts.app')

@section('title', 'Client map')

@php
    $may = Gate::allows('clients.manage');
    $share = $total ? 100 * $points->count() / $total : 0;
    // the map itself is public/js/client-map.js
    $setup = [
        'points' => $points, 'boxes' => $boxes, 'people' => $people, 'total' => $total, 'may' => $may, 'openBox' => $openBox,
        'types' => \App\Models\NetworkPoint::TYPES, 'token' => csrf_token(), 'mayTicket' => Gate::allows('tickets.handle'),
        'url' => [
            'client' => url('clients'), 'ticket' => route('tickets.live'), 'missing' => route('clients.map.missing'), 'search' => route('clients.quick-search'),
            'box' => url('clients/map/boxes'), 'points' => url('network-points'), 'assign' => route('field-collection.assign'),
        ],
    ];
@endphp
@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<div class="cm-page">
    <x-cv-hero title="Client map" bn="ক্লায়েন্ট ম্যাপ" icon="fa-map-marked-alt"
        subtitle="Clients whose location is saved. Red pins have no internet right now, so a broken line shows up as a red group."
        :chips="[['icon' => 'fa-map-marker-alt', 'text' => $points->count() . ' of ' . $total . ' clients on the map (' . round($share, $share < 10 ? 1 : 0) . '%)', 'tone' => 'plain']]" />

    @foreach ($outages as $o)
        <div class="cm-out" role="alert"><i class="fas fa-broadcast-tower"></i> <span><b>Possible line outage: {{ $o['label'] }}</b> {{ $o['clients'] }} clients without internet since {{ $o['since']->format('h:i A') }}.
            @if (isset($o['box']))<button type="button" data-box="{{ $o['box']['id'] }}">Show the box</button>@endif</span></div>
    @endforeach

    @if ($points->isEmpty() && !$may)
        <div class="cm-empty">
            <i class="fas fa-crosshairs"></i>
            <b>No client has a saved location yet</b>
            <p>A technician saves it with one tap at the client's house: My tickets → "I am at the house: save location". A collector and the client (in the client portal) can do the same.</p>
        </div>
    @else
        <div class="cm-modes" role="group" aria-label="What to show">
            <button type="button" data-mode="status" aria-pressed="true">Line status</button>
            <button type="button" data-mode="due" aria-pressed="false">Unpaid bills</button>
            @if ($boxes !== null)
                <button type="button" data-mode="boxes" aria-pressed="false">Boxes and poles</button>
                <button type="button" data-mode="check" aria-pressed="false">New connection</button>
            @endif
        </div>
        <div class="cm-bar">
            <input type="search" id="cmSearch" placeholder="Name, ID, phone or address" aria-label="Search on the map">
            <select id="cmIsp" aria-label="ISP"><option value="">All ISPs</option>@foreach ($isps as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select>
            <select id="cmShow" aria-label="Which clients">
                <option value="">All clients</option><option value="ticket">With an open ticket</option><option value="down">No internet</option><option value="expired">Expired</option>
            </select>
            <button type="button" id="cmMe"><i class="fas fa-crosshairs"></i> Near me</button>
            <span id="cmCount" aria-live="polite"></span>
        </div>
        <div class="cm-main" id="cmMain">
            <div class="cm-side" id="cmSide">
                @if ($may)
                <section data-side="status" aria-label="Clients without a location">
                    <h2>No location yet <b id="cmLeft"></b></h2>
                    <p>Pick a client, then tap their house on the map.</p>
                    <input type="search" id="cmFind" placeholder="Name, ID, phone or address" aria-label="Search clients without a location">
                    <ul id="cmList"></ul>
                    <p id="cmNote" role="status"></p>
                </section>
                @endif
                <section data-side="due" aria-label="Unpaid bills in view" hidden>
                    <h2>In this part of the map</h2>
                    <p id="cmDueSum" class="cm-sum" aria-live="polite"></p>
                    @if ($people->isNotEmpty())
                    <div class="cm-give">
                        <label for="cmWhoGets">Give these clients to a collector</label>
                        <select id="cmWhoGets"><option value="">Pick a collector</option>@foreach ($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                        <button type="button" id="cmGive" class="cm-btn is-main">Give</button>
                        <p id="cmGiveNote" role="status"></p>
                    </div>
                    @endif
                    <ul id="cmDueList"></ul>
                </section>
                @if ($boxes !== null)
                <section data-side="boxes" aria-label="Boxes and poles" hidden><div id="cmBoxes"></div></section>
                <section data-side="check" aria-label="Check a new connection" hidden>
                    <h2>New connection</h2>
                    <p>Tap the new client's house on the map to see the nearest boxes and how much cable it takes.</p>
                    <div id="cmCheck" aria-live="polite"></div>
                </section>
                @endif
            </div>
            <div class="cm-box">
                <div class="cm-put" id="cmPut" hidden>
                    <p aria-live="polite"><b id="cmWho"></b><span id="cmHow"></span></p>
                    <button type="button" id="cmCancel">Cancel</button><button type="button" id="cmSave" class="is-main" hidden>Save here</button>
                </div>
                <div id="cmMap" class="cm-map"></div>
            </div>
        </div>
        <ul class="cm-key" id="cmKey"></ul>
    @endif
</div>
<style>
    .cm-page [hidden]{display:none!important}
    .cm-out{display:flex;gap:12px;align-items:center;margin-bottom:12px;padding:12px 16px;border-radius:14px;background:#FFF1F0;border:1px solid #FECACA;color:#7A2E0E}
    .cm-out b{color:#B42318}.cm-out button{border:0;background:none;padding:0;font-weight:700;color:#B42318;text-decoration:underline}
    .cm-empty{background:#fff;border:1px solid var(--cv-line);border-radius:18px;padding:44px 22px;text-align:center;color:var(--cv-muted)}
    .cm-empty i{font-size:30px;color:var(--cv-brand)}.cm-empty b{display:block;margin:12px 0 6px;color:var(--cv-ink);font-size:18px}.cm-empty p{max-width:520px;margin:0 auto}
    .cm-modes{display:flex;gap:6px;overflow-x:auto;margin-bottom:10px;padding:2px}
    .cm-modes button{flex:none;min-height:44px;padding:0 16px;border-radius:12px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink)}
    .cm-modes button[aria-pressed=true]{background:#13224F;border-color:#13224F;color:#fff}
    .cm-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px}
    .cm-bar input,.cm-bar select,.cm-bar button{min-height:44px;border:1px solid var(--cv-line);border-radius:12px;background:#fff;padding:0 13px;font-size:14px;color:var(--cv-ink)}
    .cm-bar input{flex:1 1 220px;min-width:0}
    .cm-bar button{font-weight:700}
    #cmCount{color:var(--cv-muted);font-size:13.5px}
    .cm-map{height:max(420px,calc(100vh - 390px));border-radius:18px;border:1px solid var(--cv-line);z-index:0;isolation:isolate}
    .cm-main{display:grid;gap:12px}.cm-box{position:relative;min-width:0}
    .cm-side{min-width:0;background:#fff;border:1px solid var(--cv-line);border-radius:18px;padding:14px}
    .cm-side section,.cm-side section>div:first-child:last-child{display:flex;flex-direction:column;gap:8px;min-height:0}
    .cm-side h2{font-size:16px;margin:0;color:var(--cv-ink);overflow-wrap:anywhere}.cm-side h2 b{color:var(--cv-muted);font-weight:600}.cm-side p{margin:0;color:var(--cv-muted);font-size:13.5px;line-height:1.45;overflow-wrap:anywhere}
    .cm-side .cm-sum{font-size:15px;color:var(--cv-ink)}.cm-side .cm-sum b{display:block;font-size:24px;line-height:1.25}
    .cm-side label{display:grid;gap:4px;margin:0;font-size:13.5px;font-weight:600;color:var(--cv-ink)}
    .cm-side input,.cm-side select{min-height:44px;border:1px solid var(--cv-line);border-radius:12px;padding:0 13px;font-size:14px;color:var(--cv-ink);width:100%;background:#fff}
    .cm-side ul{list-style:none;margin:0;padding:0;overflow:auto;max-height:260px}
    .cm-side li>button{display:block;width:100%;text-align:left;border:0;border-top:1px solid var(--cv-line);background:none;padding:10px 6px;color:var(--cv-ink);overflow-wrap:anywhere}
    .cm-side li>button:hover{background:#F6F8FD}.cm-side li>button[aria-pressed=true]{background:#FEF1F7;box-shadow:inset 3px 0 0 var(--cv-brand);padding-left:12px}
    .cm-side li b,.cm-side li span{display:block}.cm-side li span{font-size:13px;color:var(--cv-muted);line-height:1.45}.cm-side .bad,.cm-side li .bad{color:#B42318;font-weight:600}
    .cm-side li.cm-two{display:flex;align-items:center;gap:8px;border-top:1px solid var(--cv-line);padding:8px 6px}.cm-side li.cm-two>div{flex:1;min-width:0;overflow-wrap:anywhere}
    .cm-side li.cm-two>button{width:auto;flex:none;border:1px solid var(--cv-line);padding:0 12px}
    .cm-give{display:grid;grid-template-columns:1fr auto;gap:8px;padding:10px;border-radius:12px;background:#F6F8FD}.cm-give label,.cm-give p{grid-column:1/-1}
    .cm-btn{min-height:44px;padding:0 14px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink)}.cm-btn.is-main{background:var(--cv-brand);border-color:var(--cv-brand);color:#fff}.cm-btn.is-bad{color:#B42318}.cm-btn:disabled{opacity:.6}
    a.cm-btn{display:inline-flex;align-items:center;text-decoration:none}
    .cm-acts{display:flex;flex-wrap:wrap;gap:8px}
    .cm-put{position:absolute;z-index:2;top:10px;left:56px;right:10px;display:flex;flex-wrap:wrap;align-items:center;gap:8px;background:#fff;border-radius:14px;padding:10px 12px;box-shadow:0 6px 22px rgba(19,34,79,.22)}
    .cm-put p{flex:1 1 190px;margin:0!important;line-height:1.4;overflow-wrap:anywhere}.cm-put b,.cm-put span{display:block}.cm-put span{font-size:13px;color:var(--cv-muted)}
    .cm-put button{min-height:44px;padding:0 16px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink)}.cm-put button.is-main{background:var(--cv-brand);border-color:var(--cv-brand);color:#fff}.cm-put button:disabled{opacity:.6}
    .cm-box.is-tapping .leaflet-container{cursor:crosshair}.cm-box.is-putting .leaflet-top.leaflet-right{top:auto;bottom:24px}
    .cm-key{display:flex;flex-wrap:wrap;gap:6px 18px;list-style:none;margin:12px 0 0;padding:0;font-size:13.5px;color:var(--cv-muted)}
    .cm-key i{display:inline-block;width:11px;height:11px;border-radius:50%;margin-right:5px}.cm-key i.sq{border-radius:3px}
    .cm-pop{max-height:240px;overflow:auto}.cm-pop b{display:block;font-size:14.5px}.cm-pop span{display:block;color:#5D6784;font-size:12.5px;line-height:1.45}.cm-pop .bad{color:#B42318;font-weight:700}
    .cm-pop p{display:flex;flex-wrap:wrap;gap:6px 14px;margin:8px 0 0!important}.cm-pop a{font-weight:700}
    .cm-pin{color:var(--cv-brand);text-align:center;filter:drop-shadow(0 2px 2px rgba(0,0,0,.35)) drop-shadow(0 0 1px #fff)}
    .cm-pin i{display:block;font-size:40px!important;line-height:40px}
    .cm-pop button{border:0;background:none;padding:0;font-weight:700;color:var(--cv-brand-d,#B81860);text-align:left}
    .cm-group{display:grid;place-items:center;border-radius:50%;border:3px solid #fff;color:#fff;font:700 13px/1 inherit;font-family:inherit;box-shadow:0 2px 8px rgba(19,34,79,.35)}
    .cm-node{display:grid;place-items:center;border-radius:7px;border:2px solid #fff;background:#13224F;color:#fff;font-weight:700;font-size:11px;box-shadow:0 1px 5px rgba(19,34,79,.45)}
    .cm-node.is-pole{border-radius:50%;background:#6B7280}.cm-node.is-olt{background:#6D28D9}.cm-node.is-alert{background:#D92D20;box-shadow:0 0 0 6px rgba(217,45,32,.28)}.cm-node.is-on{outline:3px solid var(--cv-brand);outline-offset:1px}
    .leaflet-tooltip.cm-tag{padding:1px 6px;border:0;border-radius:6px;font-weight:700;font-size:12px;color:#13224F;box-shadow:0 1px 4px rgba(19,34,79,.3)}.leaflet-tooltip.cm-tag::before{display:none}
    @media (min-width:992px){
        .cm-main.has-side{grid-template-columns:330px minmax(0,1fr)}
        .cm-side{height:max(420px,calc(100vh - 390px));display:flex;flex-direction:column;overflow:auto}
        .cm-side section[data-side=status],.cm-side section[data-side=due]{flex:1}
        .cm-side section[data-side=status] ul,.cm-side section[data-side=due] ul{max-height:none;flex:1;min-height:120px}
        .cm-side section[data-side=boxes] ul{max-height:none}
    }
</style>
@endsection

@if ($points->isNotEmpty() || $may)
@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>window.CLIENT_MAP = {!! json_encode($setup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};</script>
<script src="{{ asset('js/client-map.js') }}?v={{ \App\Support\AssetVersion::current() }}"></script>
@endsection
@endif

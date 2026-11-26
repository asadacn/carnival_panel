@extends('layouts.app')

@section('title')
    Hotspot Zones
@endsection

@section('content')
@php
    $mapUrl = function ($gps) {
        $gps = trim((string) $gps);
        return $gps === '' ? null : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($gps);
    };
    $dash = '<span class="zn-none">—</span>';
@endphp
<div class="zn-page">

    <div class="cv-band">
        <div>
            <h1><i class="fas fa-broadcast-tower"></i> Hotspot zones</h1>
            <p>Every zone with its router, ONU, card seller, UPS and map location.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('data.transfer')
                <a href="{{ route('hotspots.export') }}" class="btn"><i class="fas fa-file-export"></i> Export</a>
                <a href="{{ route('hotspots.import.create') }}" class="btn"><i class="fas fa-file-import"></i> Import</a>
            @endcan
            <a href="{{ route('hotspotZones.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Add zone</a>
        </div>
    </div>

    {{-- Summary: each card is also a filter --}}
    <div class="zn-kpis" role="group" aria-label="Filter zones">
        <button type="button" class="zn-kpi is-on" data-filter="all" style="--c:#13224F;--bg:rgba(19,34,79,.08)">
            <span class="zn-kpi-ic"><i class="fas fa-layer-group"></i></span>
            <span class="zn-kpi-l">All zones</span><b>{{ $stats['total'] }}</b>
        </button>
        <button type="button" class="zn-kpi" data-filter="enabled" style="--c:#16A36A;--bg:rgba(22,163,106,.12)">
            <span class="zn-kpi-ic"><i class="fas fa-check-circle"></i></span>
            <span class="zn-kpi-l">Enabled</span><b>{{ $stats['enabled'] }}</b>
        </button>
        <button type="button" class="zn-kpi" data-filter="disabled" style="--c:#E0483F;--bg:rgba(224,72,63,.12)">
            <span class="zn-kpi-ic"><i class="fas fa-times-circle"></i></span>
            <span class="zn-kpi-l">Disabled</span><b>{{ $stats['disabled'] }}</b>
        </button>
        <button type="button" class="zn-kpi" data-filter="ups" style="--c:#E07B0B;--bg:rgba(247,147,30,.13)">
            <span class="zn-kpi-ic"><i class="fas fa-car-battery"></i></span>
            <span class="zn-kpi-l">With UPS</span><b>{{ $stats['ups'] }}</b>
        </button>
        <button type="button" class="zn-kpi" data-filter="gps" style="--c:#1E6FD9;--bg:rgba(30,111,217,.11)">
            <span class="zn-kpi-ic"><i class="fas fa-map-marker-alt"></i></span>
            <span class="zn-kpi-l">On the map</span><b>{{ $stats['gps'] }}</b>
        </button>
        <button type="button" class="zn-kpi" data-filter="missing" style="--c:#E5267B;--bg:rgba(229,38,123,.10)">
            <span class="zn-kpi-ic"><i class="fas fa-clipboard-list"></i></span>
            <span class="zn-kpi-l">Info missing</span><b id="zn-missing-count">0</b>
        </button>
    </div>

    {{-- Toolbar --}}
    <div class="zn-bar">
        <div class="zn-search">
            <i class="fas fa-search"></i>
            <input type="search" id="zn-q" placeholder="Search zone ID, name, MAC, serial, seller, phone…" autocomplete="off" aria-label="Search zones">
            <kbd>/</kbd>
        </div>
        <label class="zn-sort">
            <i class="fas fa-sort-amount-down"></i>
            <select id="zn-sort" aria-label="Sort zones">
                <option value="id">Zone ID</option>
                <option value="title">Name A–Z</option>
                <option value="updated">Recently updated</option>
                <option value="missing">Most info missing</option>
            </select>
        </label>
        <div class="zn-view" role="group" aria-label="Layout">
            <button type="button" data-view="cards" class="is-on" title="Cards"><i class="fas fa-th-large"></i></button>
            <button type="button" data-view="table" title="Table"><i class="fas fa-list"></i></button>
        </div>
    </div>
    <div class="zn-count" id="zn-count" aria-live="polite"></div>

    {{-- Cards --}}
    <div class="zn-cards" id="zn-cards">
        @foreach ($zones as $z)
            @php
                $seller = $sellers->get((int) $z->card_seller);
                $map = $mapUrl($z->gps_location);
                $ups = $z->hasUps();
                $missing = collect([
                    'router MAC' => $z->device_mac, 'router serial' => $z->device_serial, 'ONU MAC' => $z->onu_mac,
                    'card seller' => $z->card_seller, 'GPS' => $z->gps_location,
                ])->filter(fn ($v) => trim((string) $v) === '')->keys();
                $search = mb_strtolower(implode(' ', array_filter([
                    $z->zone_id, $z->zone_title, $z->device_brand, $z->device_mac, $z->device_serial, $z->onu_brand, $z->onu_mac,
                    optional($seller)->name, optional($seller)->contact, optional($seller)->store_title, $z->usp_model, $z->usp_adapter, $z->gps_location,
                ])));
            @endphp
            <article class="zn-card {{ $z->isEnabled() ? '' : 'is-off' }}"
                     data-id="{{ $z->zone_id }}" data-title="{{ mb_strtolower($z->zone_title) }}" data-updated="{{ optional($z->updated_at)->timestamp ?? 0 }}"
                     data-enabled="{{ $z->isEnabled() ? 1 : 0 }}" data-ups="{{ $ups ? 1 : 0 }}" data-gps="{{ $map ? 1 : 0 }}" data-missing="{{ $missing->count() }}"
                     data-search="{{ $search }}">
                <header class="zn-card-h">
                    <span class="zn-zid">{{ $z->zone_id ?: '—' }}</span>
                    <span class="zn-state {{ $z->isEnabled() ? 'on' : 'off' }}"><i></i>{{ $z->isEnabled() ? 'Enabled' : 'Disabled' }}</span>
                </header>
                <h3 class="zn-title"><a href="{{ route('hotspotZones.show', $z->id) }}">{{ $z->zone_title }}</a></h3>

                <dl class="zn-facts">
                    <div>
                        <dt><i class="fas fa-wifi"></i> Router</dt>
                        <dd>
                            <b>{{ $z->device_brand ?: '—' }}</b>
                            <span>MAC @if ($z->device_mac)<code>{{ $z->device_mac }}</code><button type="button" class="zn-copy" data-copy="{{ $z->device_mac }}" title="Copy router MAC" aria-label="Copy router MAC"><i class="far fa-copy"></i></button>@else{!! $dash !!}@endif</span>
                            <span>Serial @if ($z->device_serial)<code>{{ $z->device_serial }}</code>@else{!! $dash !!}@endif</span>
                        </dd>
                    </div>
                    <div>
                        <dt><i class="fas fa-broadcast-tower"></i> ONU</dt>
                        <dd>
                            <b>{{ $z->onu_brand ?: '—' }}</b>
                            <span>MAC @if ($z->onu_mac)<code>{{ $z->onu_mac }}</code><button type="button" class="zn-copy" data-copy="{{ $z->onu_mac }}" title="Copy ONU MAC" aria-label="Copy ONU MAC"><i class="far fa-copy"></i></button>@else{!! $dash !!}@endif</span>
                        </dd>
                    </div>
                    <div>
                        <dt><i class="fas fa-id-card"></i> Card seller</dt>
                        <dd>
                            @if ($seller)
                                <b>{{ $seller->name }}</b>
                                @if ($seller->store_title)<span>{{ $seller->store_title }}</span>@endif
                                @if ($seller->contact)<span><a href="tel:{{ $seller->contact }}">{{ $seller->contact }}</a></span>@endif
                            @elseif ($z->card_seller)
                                <b>#{{ $z->card_seller }}</b><span class="zn-warn">Seller not found</span>
                            @else
                                {!! $dash !!}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt><i class="fas fa-car-battery"></i> Power</dt>
                        <dd>
                            <b class="{{ $ups ? 'zn-yes' : 'zn-no' }}">{{ $ups ? 'UPS fitted' : 'No UPS' }}</b>
                            @if ($z->usp_model)<span>Model {{ $z->usp_model }}</span>@endif
                            @if ($z->usp_adapter)<span>Adapter {{ $z->usp_adapter }}</span>@endif
                        </dd>
                    </div>
                </dl>

                <div class="zn-loc">
                    @if ($map)
                        <a href="{{ $map }}" target="_blank" rel="noopener"><i class="fas fa-map-marker-alt"></i> {{ \Illuminate\Support\Str::limit($z->gps_location, 34) }}</a>
                        @if ($z->gps_updated_at)<span>· {{ \Carbon\Carbon::parse($z->gps_updated_at)->diffForHumans() }}</span>@endif
                    @else
                        <span class="zn-none"><i class="fas fa-map-marker-alt"></i> No GPS location</span>
                    @endif
                </div>

                @if ($missing->isNotEmpty())
                    <div class="zn-missing"><i class="fas fa-info-circle"></i> Missing: {{ $missing->implode(', ') }}</div>
                @endif

                <footer class="zn-card-f">
                    <span class="zn-upd" title="{{ optional($z->updated_at)->format('d M Y H:i') }}">Updated {{ optional($z->updated_at)->diffForHumans() ?? '—' }}</span>
                    <div class="zn-acts">
                        <a href="{{ route('hotspotZones.show', $z->id) }}" class="zn-act" title="Open"><i class="fas fa-eye"></i></a>
                        <a href="{{ route('hotspotZones.edit', $z->id) }}" class="zn-act is-edit" title="Edit"><i class="fas fa-pen"></i></a>
                        <button type="button" class="zn-act is-del" title="Delete" data-del="{{ route('hotspotZones.destroy', $z->id) }}" data-name="{{ $z->zone_title }}"><i class="fas fa-trash"></i></button>
                    </div>
                </footer>
            </article>
        @endforeach
    </div>

    {{-- Table: every field in one row --}}
    <div class="zn-table-wrap" id="zn-table" hidden>
        <table class="zn-table">
            <thead>
                <tr>
                    <th>Zone</th><th>Status</th><th>Router</th><th>Router MAC</th><th>Router serial</th><th>ONU</th><th>ONU MAC</th>
                    <th>Card seller</th><th>UPS</th><th>UPS model</th><th>Adapter</th><th>GPS</th><th>Updated</th><th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($zones as $z)
                    @php $seller = $sellers->get((int) $z->card_seller); $map = $mapUrl($z->gps_location); @endphp
                    <tr data-ref="{{ $loop->index }}">
                        <td><a href="{{ route('hotspotZones.show', $z->id) }}" class="zn-t-title">{{ $z->zone_title }}</a><small class="zn-zid">{{ $z->zone_id ?: '—' }}</small></td>
                        <td><span class="zn-state {{ $z->isEnabled() ? 'on' : 'off' }}"><i></i>{{ $z->isEnabled() ? 'Enabled' : 'Disabled' }}</span></td>
                        <td>{!! $z->device_brand ? e($z->device_brand) : $dash !!}</td>
                        <td>@if ($z->device_mac)<code>{{ $z->device_mac }}</code>@else{!! $dash !!}@endif</td>
                        <td>@if ($z->device_serial)<code>{{ $z->device_serial }}</code>@else{!! $dash !!}@endif</td>
                        <td>{!! $z->onu_brand ? e($z->onu_brand) : $dash !!}</td>
                        <td>@if ($z->onu_mac)<code>{{ $z->onu_mac }}</code>@else{!! $dash !!}@endif</td>
                        <td>@if ($seller){{ $seller->name }}@if ($seller->contact)<small>{{ $seller->contact }}</small>@endif @elseif ($z->card_seller)#{{ $z->card_seller }} @else{!! $dash !!}@endif</td>
                        <td>{!! $z->hasUps() ? '<span class="zn-yes">Yes</span>' : '<span class="zn-no">No</span>' !!}</td>
                        <td>{!! $z->usp_model ? e($z->usp_model) : $dash !!}</td>
                        <td>{!! $z->usp_adapter ? e($z->usp_adapter) : $dash !!}</td>
                        <td>@if ($map)<a href="{{ $map }}" target="_blank" rel="noopener"><i class="fas fa-map-marker-alt"></i> Map</a>@if ($z->gps_updated_at)<small>{{ \Carbon\Carbon::parse($z->gps_updated_at)->format('d M Y') }}</small>@endif @else{!! $dash !!}@endif</td>
                        <td><small>{{ optional($z->updated_at)->format('d M Y') }}</small></td>
                        <td class="zn-t-acts">
                            <a href="{{ route('hotspotZones.edit', $z->id) }}" class="zn-act is-edit" title="Edit"><i class="fas fa-pen"></i></a>
                            <button type="button" class="zn-act is-del" title="Delete" data-del="{{ route('hotspotZones.destroy', $z->id) }}" data-name="{{ $z->zone_title }}"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="zn-empty" id="zn-empty" @if ($zones->isNotEmpty()) hidden @endif>
        <span><i class="fas fa-broadcast-tower"></i></span>
        <b id="zn-empty-t">{{ $zones->isEmpty() ? 'No hotspot zones yet' : 'No zone matches' }}</b>
        <p id="zn-empty-p">{{ $zones->isEmpty() ? 'Add your first zone, or import them from a file.' : 'Try another search or filter.' }}</p>
        @if ($zones->isEmpty())<a href="{{ route('hotspotZones.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Add zone</a>@endif
    </div>

    @can('clients.delete')
        <details class="zn-danger">
            <summary><i class="fas fa-exclamation-triangle"></i> Danger zone</summary>
            <form action="{{ route('hotspots.erase') }}" method="POST" id="zn-erase">
                @csrf
                <p>Erase <b>every</b> hotspot zone record. Use this only before a fresh import. You will be asked for your password.</p>
                <button type="submit" class="zn-erase-btn"><i class="fas fa-trash-alt"></i> Erase all zones</button>
            </form>
        </details>
    @endcan
</div>

{{-- Delete confirm --}}
<div class="zn-overlay" id="zn-del" hidden>
    <div class="zn-modal" role="dialog" aria-modal="true" aria-labelledby="zn-del-t">
        <span class="zn-modal-ic"><i class="fas fa-trash"></i></span>
        <h3 id="zn-del-t">Delete this zone?</h3>
        <p id="zn-del-p"></p>
        <form method="POST" id="zn-del-form">
            @csrf
            @method('DELETE')
            <div class="zn-modal-f">
                <button type="button" class="zn-btn" data-close>Cancel</button>
                <button type="submit" class="zn-btn is-danger">Delete zone</button>
            </div>
        </form>
    </div>
</div>

<style>
.zn-page{--ink:#0F1B3D;--navy:#13224F;--muted:#5A6482;--line:#E6E8F1;--soft:#F6F7FB;--brand:#E5267B;--green:#16A36A;--red:#E0483F;--sky:#1E6FD9;
    display:grid;gap:16px;padding-bottom:28px;color:var(--ink)}
.zn-page *{box-sizing:border-box}
@media (prefers-reduced-motion:reduce){.zn-page *{animation:none!important;transition:none!important}}

.zn-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}
@media (max-width:1300px){.zn-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:560px){.zn-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
.zn-kpi{display:grid;grid-template-columns:auto 1fr;grid-template-rows:auto auto;gap:2px 10px;align-items:center;text-align:left;background:#fff;border:1.5px solid var(--line);border-radius:16px;padding:12px 14px;cursor:pointer;transition:transform .3s cubic-bezier(.2,.7,.2,1),border-color .25s,box-shadow .3s}
.zn-kpi:hover{transform:translateY(-3px);box-shadow:0 14px 28px -20px rgba(15,27,61,.4)}
.zn-kpi.is-on{border-color:var(--c);box-shadow:0 0 0 3px var(--bg)}
.zn-kpi-ic{grid-row:span 2;width:38px;height:38px;border-radius:11px;display:grid;place-items:center;background:var(--bg);color:var(--c)}
.zn-kpi-l{font-size:12px;font-weight:700;color:var(--muted)}
.zn-kpi b{font:800 22px/1.1 "Outfit",sans-serif;color:var(--ink)}

.zn-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.zn-search{position:relative;flex:1 1 320px;min-width:0}
.zn-search i{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:var(--brand)}
.zn-search input{width:100%;height:46px;border:1.5px solid var(--line);border-radius:14px;background:#fff;padding:0 44px 0 42px;font-size:14.5px;color:var(--ink);transition:border-color .2s,box-shadow .2s}
.zn-search input:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
.zn-search kbd{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:var(--soft);border:1px solid var(--line);color:var(--muted);border-radius:6px;font-size:11px;padding:3px 7px}
.zn-sort{position:relative;margin:0}
.zn-sort i{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--muted);pointer-events:none}
.zn-sort select{height:46px;border:1.5px solid var(--line);border-radius:14px;background:#fff;padding:0 14px 0 36px;font-weight:600;font-size:14px;color:var(--ink);cursor:pointer}
.zn-view{display:inline-flex;background:#fff;border:1.5px solid var(--line);border-radius:14px;padding:4px}
.zn-view button{width:38px;height:36px;border:0;background:transparent;border-radius:10px;color:var(--muted);cursor:pointer;transition:background .2s,color .2s}
.zn-view button.is-on{background:var(--navy);color:#fff}
.zn-count{color:var(--muted);font-size:13px;margin-top:-6px}

.zn-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:16px}
.zn-card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 18px;display:grid;gap:10px;align-content:start;position:relative;transition:transform .35s cubic-bezier(.2,.7,.2,1),box-shadow .35s,border-color .35s;animation:znIn .45s cubic-bezier(.2,.7,.2,1) both}
.zn-card:hover{transform:translateY(-4px);border-color:transparent;box-shadow:0 20px 40px -26px rgba(15,27,61,.45)}
.zn-card::before{content:"";position:absolute;left:0;top:18px;bottom:18px;width:3px;border-radius:0 3px 3px 0;background:var(--green)}
.zn-card.is-off::before{background:var(--red)}
.zn-card-h{display:flex;justify-content:space-between;align-items:center;gap:8px}
.zn-zid{font-family:"SFMono-Regular",Consolas,monospace;font-size:12px;font-weight:700;color:var(--brand);background:#FDECF4;border-radius:8px;padding:3px 8px;display:inline-block}
.zn-state{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:800;border-radius:999px;padding:4px 10px;white-space:nowrap}
.zn-state i{width:7px;height:7px;border-radius:50%;background:currentColor}
.zn-state.on{background:#E3F6EC;color:var(--green)}
.zn-state.off{background:#FCE9E8;color:var(--red)}
.zn-title{font:700 18px/1.25 "Outfit",sans-serif;margin:0}
.zn-title a{color:var(--ink);text-decoration:none}
.zn-title a:hover{color:var(--brand)}
.zn-facts{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0}
.zn-facts > div{background:var(--soft);border-radius:12px;padding:10px 12px;min-width:0}
.zn-facts dt{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:4px}
.zn-facts dt i{color:#9AA2BD;margin-right:4px}
.zn-facts dd{margin:0;display:grid;gap:2px;font-size:12.5px;color:var(--muted);min-width:0}
.zn-facts dd b{font-size:14px;color:var(--ink);font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.zn-facts dd span{display:flex;align-items:center;flex-wrap:wrap;gap:3px 5px;min-width:0}
.zn-facts code{font-size:11.5px;color:var(--navy);background:#fff;border-radius:6px;padding:1px 5px;word-break:break-all}
.zn-facts a{color:var(--sky);text-decoration:none;font-weight:600}
.zn-yes{color:var(--green)!important;font-weight:800}.zn-no{color:#9AA2BD!important;font-weight:700}
.zn-warn{color:#E07B0B;font-weight:700}
.zn-none{color:#B7BED6}
.zn-copy{border:0;background:transparent;color:#9AA2BD;padding:2px 4px;border-radius:6px;cursor:pointer;line-height:1}
.zn-copy:hover{background:#fff;color:var(--brand)}
.zn-copy.is-done{color:var(--green)}
.zn-loc{font-size:13px;color:var(--muted);display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.zn-loc a{color:var(--sky);font-weight:700;text-decoration:none}
.zn-loc a:hover{text-decoration:underline}
.zn-missing{font-size:12.5px;color:#B45309;background:#FEF6E7;border-radius:10px;padding:7px 10px}
.zn-card-f{display:flex;justify-content:space-between;align-items:center;gap:8px;border-top:1px solid var(--line);padding-top:10px}
.zn-upd{font-size:12px;color:#8A92AD}
.zn-acts{display:flex;gap:6px}
.zn-act{width:34px;height:34px;border-radius:10px;border:0;display:grid;place-items:center;background:var(--soft);color:var(--navy);cursor:pointer;text-decoration:none;transition:background .2s,color .2s,transform .2s}
.zn-act:hover{background:var(--navy);color:#fff;transform:translateY(-1px)}
.zn-act.is-edit:hover{background:var(--brand)}
.zn-act.is-del{color:var(--red)}
.zn-act.is-del:hover{background:var(--red);color:#fff}
@media (max-width:420px){.zn-facts{grid-template-columns:1fr}}

.zn-table-wrap{background:#fff;border:1px solid var(--line);border-radius:18px;overflow:auto;max-height:70vh}
.zn-table{width:100%;border-collapse:separate;border-spacing:0;font-size:13.5px;min-width:1400px}
.zn-table th{position:sticky;top:0;background:var(--soft);font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);padding:11px 12px;text-align:left;border-bottom:1px solid var(--line);z-index:1;white-space:nowrap}
.zn-table td{padding:10px 12px;border-bottom:1px solid #F0F2F8;vertical-align:top}
.zn-table tbody tr:hover{background:#FBFBFE}
.zn-table td small{display:block;color:#8A92AD;font-size:11.5px;margin-top:2px}
.zn-table code{font-size:12px;color:var(--navy)}
.zn-t-title{font-weight:700;color:var(--ink);text-decoration:none}
.zn-t-title:hover{color:var(--brand)}
.zn-table a{color:var(--sky)}
.zn-t-acts{display:flex;gap:6px}

.zn-empty{display:grid;justify-items:center;gap:8px;text-align:center;background:#fff;border:1px dashed #CDD2E3;border-radius:18px;padding:44px 16px}
.zn-empty > span{width:56px;height:56px;border-radius:16px;display:grid;place-items:center;background:#FDECF4;color:var(--brand);font-size:22px}
.zn-empty p{margin:0;color:var(--muted)}

.zn-danger{background:#fff;border:1px solid #F5C6C3;border-radius:16px;padding:12px 16px;color:#991B1B}
.zn-danger summary{cursor:pointer;font-weight:700}
.zn-danger form{display:grid;gap:10px;margin-top:10px}
.zn-danger p{margin:0;color:var(--muted)}
.zn-erase-btn{justify-self:start;border:0;background:var(--red);color:#fff;font-weight:700;border-radius:12px;height:42px;padding:0 16px;cursor:pointer}
.zn-erase-btn.is-sure{background:#991B1B}

.zn-overlay{position:fixed;inset:0;background:rgba(15,27,61,.5);backdrop-filter:blur(2px);display:grid;place-items:center;z-index:1080;padding:16px}
.zn-modal{background:#fff;border-radius:20px;padding:24px;max-width:400px;width:100%;text-align:center;display:grid;gap:10px;justify-items:center;box-shadow:0 30px 80px -24px rgba(15,27,61,.6);animation:znIn .3s both}
.zn-modal-ic{width:54px;height:54px;border-radius:16px;display:grid;place-items:center;background:#FCE9E8;color:var(--red);font-size:20px}
.zn-modal h3{font:800 20px "Outfit",sans-serif;margin:0}
.zn-modal p{margin:0;color:var(--muted)}
.zn-modal form{width:100%}
.zn-modal-f{display:flex;gap:8px;justify-content:center;margin-top:6px}
.zn-btn{height:42px;padding:0 18px;border-radius:12px;border:1.5px solid var(--line);background:#fff;font-weight:700;cursor:pointer}
.zn-btn.is-danger{background:var(--red);border-color:var(--red);color:#fff}
@keyframes znIn{from{opacity:.001;transform:translateY(10px)}to{opacity:1;transform:none}}
</style>
@endsection

@section('scripts')
<script>
(function () {
    var cards = [].slice.call(document.querySelectorAll('.zn-card'));
    var rows = [].slice.call(document.querySelectorAll('.zn-table tbody tr'));
    var cardWrap = document.getElementById('zn-cards'), tableWrap = document.getElementById('zn-table'), tbody = document.querySelector('.zn-table tbody');
    var q = document.getElementById('zn-q'), sortSel = document.getElementById('zn-sort');
    var empty = document.getElementById('zn-empty'), count = document.getElementById('zn-count');
    var filter = 'all', total = cards.length;

    document.getElementById('zn-missing-count').textContent = cards.filter(function (c) { return +c.dataset.missing > 0; }).length;

    function keep(c) {
        var d = c.dataset;
        if (filter === 'enabled' && d.enabled !== '1') return false;
        if (filter === 'disabled' && d.enabled !== '0') return false;
        if (filter === 'ups' && d.ups !== '1') return false;
        if (filter === 'gps' && d.gps !== '1') return false;
        if (filter === 'missing' && !(+d.missing > 0)) return false;
        var term = q.value.trim().toLowerCase();
        return !term || d.search.indexOf(term) !== -1;
    }
    function sorter(a, b) {
        var s = sortSel.value;
        if (s === 'title') return a.dataset.title.localeCompare(b.dataset.title);
        if (s === 'updated') return (+b.dataset.updated) - (+a.dataset.updated);
        if (s === 'missing') return (+b.dataset.missing) - (+a.dataset.missing);
        return a.dataset.id.localeCompare(b.dataset.id, undefined, { numeric: true });
    }
    function apply() {
        var order = cards.slice().sort(sorter), shown = 0;
        order.forEach(function (c) {
            var ok = keep(c);
            c.hidden = !ok;
            cardWrap.appendChild(c);
            var row = rows[cards.indexOf(c)];
            if (row) { row.hidden = !ok; tbody.appendChild(row); }
            if (ok) shown++;
        });
        count.textContent = total ? (shown === total ? total + ' zones' : shown + ' of ' + total + ' zones') : '';
        empty.hidden = shown > 0;
        if (total && !shown) {
            document.getElementById('zn-empty-t').textContent = 'No zone matches';
            document.getElementById('zn-empty-p').textContent = 'Try another search or filter.';
        }
    }

    document.querySelectorAll('.zn-kpi').forEach(function (b) {
        b.addEventListener('click', function () {
            filter = (filter === b.dataset.filter && filter !== 'all') ? 'all' : b.dataset.filter;
            document.querySelectorAll('.zn-kpi').forEach(function (x) { x.classList.toggle('is-on', x.dataset.filter === filter); });
            apply();
        });
    });
    var t; q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(apply, 120); });
    sortSel.addEventListener('change', apply);
    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') { e.preventDefault(); q.focus(); }
    });

    // Cards / table (remembered on this device)
    function setView(v) {
        var table = v === 'table';
        tableWrap.hidden = !table || !total; cardWrap.hidden = table;
        document.querySelectorAll('.zn-view button').forEach(function (b) { b.classList.toggle('is-on', b.dataset.view === v); });
        try { localStorage.setItem('zn-view', v); } catch (e) {}
    }
    document.querySelectorAll('.zn-view button').forEach(function (b) { b.addEventListener('click', function () { setView(b.dataset.view); }); });
    var saved = 'cards'; try { saved = localStorage.getItem('zn-view') || 'cards'; } catch (e) {}
    setView(saved);

    // Copy MAC
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.zn-copy'); if (!b) return;
        var text = b.dataset.copy;
        function done() { b.classList.add('is-done'); b.innerHTML = '<i class="fas fa-check"></i>'; setTimeout(function () { b.classList.remove('is-done'); b.innerHTML = '<i class="far fa-copy"></i>'; }, 1400); }
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () {});
        else { var i = document.createElement('input'); i.value = text; document.body.appendChild(i); i.select(); try { document.execCommand('copy'); done(); } catch (x) {} i.remove(); }
    });

    // Delete dialog
    var ov = document.getElementById('zn-del'), form = document.getElementById('zn-del-form');
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-del]');
        if (b) {
            form.action = b.dataset.del;
            document.getElementById('zn-del-p').textContent = '“' + b.dataset.name + '” will be removed from the zone list.';
            ov.hidden = false; form.querySelector('[data-close]').focus(); return;
        }
        if (e.target === ov || e.target.closest('[data-close]')) ov.hidden = true;
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') ov.hidden = true; });

    // Erase all asks twice
    var erase = document.getElementById('zn-erase');
    if (erase) erase.addEventListener('submit', function (e) {
        var btn = erase.querySelector('button');
        if (!btn.classList.contains('is-sure')) {
            e.preventDefault(); btn.classList.add('is-sure'); btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Click again to erase every zone';
            setTimeout(function () { btn.classList.remove('is-sure'); btn.innerHTML = '<i class="fas fa-trash-alt"></i> Erase all zones'; }, 5000);
        }
    });

    apply();
})();
</script>
@endsection

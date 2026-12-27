@extends('layouts.app')
@section('title')
    MikroTik Auto Block
@endsection
@section('content')
<section class="section mk-page">
    <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 cv-band">
        <h1 class="page-title-heading">
            <span class="page-title-icon"><i class="fas fa-shield-alt"></i></span>
            MikroTik Auto Block
        </h1>
        <div class="d-flex align-items-center gap-2">
            @if($routerOnline)
                <span class="mk-pill mk-pill-ok"><i class="fas fa-circle"></i> Router connected · {{ $lastSyncAt->diffForHumans() }}</span>
            @elseif($lastSyncAt)
                <span class="mk-pill mk-pill-bad"><i class="fas fa-circle"></i> Router silent since {{ $lastSyncAt->diffForHumans() }}</span>
            @else
                <span class="mk-pill mk-pill-wait"><i class="fas fa-circle"></i> Router not connected yet</span>
            @endif
            @if(!$enabled)
                <span class="mk-pill mk-pill-bad"><i class="fas fa-pause"></i> Blocking OFF</span>
            @elseif($blockUnknown && count($unknown))
                <a href="#mkNewDevices" class="mk-pill mk-pill-bad text-decoration-none"><i class="fas fa-user-lock"></i> {{ count($unknown) }} new device{{ count($unknown) > 1 ? 's' : '' }} waiting</a>
            @endif
        </div>
    </div>

    <div class="section-body">
        {{-- KPIs --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="mk-kpi"><span class="mk-kpi-label">Clients with a device</span><span class="mk-kpi-value">{{ $withDevice->count() }}</span></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="mk-kpi mk-kpi-red"><span class="mk-kpi-label">Blocked now</span><span class="mk-kpi-value">{{ $enabled ? $blockedClients->count() : 0 }}</span></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="mk-kpi mk-kpi-amber"><span class="mk-kpi-label">Clients without device</span><span class="mk-kpi-value">{{ $withoutDevice->count() }}</span></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="mk-kpi"><span class="mk-kpi-label">Devices on router</span><span class="mk-kpi-value">{{ count($devices) }}</span></div>
            </div>
        </div>

        {{-- How it works --}}
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body">
                <div class="row g-3 mk-steps">
                    <div class="col-md-4"><span class="mk-step">1</span><b>Install once</b><br><small class="text-muted">Paste the command below into the MikroTik terminal (Winbox → New Terminal).</small></div>
                    <div class="col-md-4"><span class="mk-step">2</span><b>Link devices</b><br><small class="text-muted">In "Devices on the router", pick the client for each TV / CCTV device. A client can have several devices.</small></div>
                    <div class="col-md-4"><span class="mk-step">3</span><b>Done</b><br><small class="text-muted">Package ends → internet off within {{ $interval }} min{{ $grace ? ' (after '.$grace.' h grace)' : '' }}. Renew → back on within {{ $interval }} min. No OLT, no ONU disable.</small></div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            {{-- Install --}}
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-0 pt-4"><h5 class="mb-0 fw-bold"><i class="fas fa-terminal text-primary me-2"></i> Step 1 · Install on the MikroTik</h5></div>
                    <div class="card-body">
                        @if($oldScript)
                            <div class="alert alert-danger small mb-3">
                                <b><i class="fas fa-sync me-1"></i> The router still runs an old script</b> — blocking works, but data usage, live speed, speed packages and the Router dashboard on the hosted panel need the new one.
                                Paste the install command below into the MikroTik terminal again.
                            </div>
                        @endif
                        @if($baseLocalOnly)
                            <div class="alert alert-warning small mb-3">
                                <b><i class="fas fa-exclamation-triangle me-1"></i> The router cannot open <code>{{ $siteUrl }}</code></b> — that name only works on this PC.
                                Set <b>Panel address for the router</b> (Settings) to this PC's network address first @if(count($lanAddresses)) — e.g.
                                    @foreach($lanAddresses as $ip)
                                        <a href="#" class="mk-use-url fw-bold" data-url="http://{{ $ip }}:8099">http://{{ $ip }}:8099</a>@if(!$loop->last), @endif
                                    @endforeach
                                @endif.
                                Keep this PC switched on: the router syncs only while the panel is reachable (when it is off, blocks simply stay as they are).
                            </div>
                        @endif
                        <p class="mb-2 small text-muted">Copy this one line, open <b>Winbox → New Terminal</b>, paste (right click → Paste) and press Enter. Run it again after changing the sync interval or making a new secret link.</p>
                        <div class="mk-code-wrap">
                            <pre class="mk-code" id="mkInstall">{{ $installCommand }}</pre>
                            <button type="button" class="btn btn-primary btn-sm mk-copy" data-copy="#mkInstall"><i class="fas fa-copy me-1"></i> Copy</button>
                        </div>
                        <ul class="small text-muted mt-3 mb-2 ps-3">
                            <li>Needs RouterOS 6.45 or newer (made for 6.49; v7 is fine too) and the DHCP server of the TV / CCTV network on this router.</li>
                            <li>The router must be able to open <code>{{ $syncUrl }}</code> — no public IP or port forward needed.</li>
                            <li>If the panel is down, the router keeps the blocks as they are. Nobody gets blocked by mistake.</li>
                            <li>To check: MikroTik <b>Log</b> shows <code>panel-sync: blocked …</code> / <code>unblocked …</code>; blocked devices are in <b>IP → Firewall → Raw</b>.</li>
                        </ul>
                        <details>
                            <summary class="small fw-bold text-primary">Install by hand instead (Winbox → System → Scripts)</summary>
                            <p class="small text-muted mt-2 mb-2">Add a script named <code>panel-sync</code> (policies read, write, policy, test), paste this as its Source, then add a Scheduler <code>panel-sync</code> with interval <code>{{ $interval }}m</code>, start time <code>startup</code>, on-event <code>/system script run panel-sync</code>.</p>
                            <div class="mk-code-wrap">
                                <pre class="mk-code mk-code-tall" id="mkScript">{{ $routerScript }}</pre>
                                <button type="button" class="btn btn-outline-primary btn-sm mk-copy" data-copy="#mkScript"><i class="fas fa-copy me-1"></i> Copy</button>
                            </div>
                        </details>
                    </div>
                </div>
            </div>

            {{-- Settings --}}
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-0 pt-4"><h5 class="mb-0 fw-bold"><i class="fas fa-sliders-h text-primary me-2"></i> Settings</h5></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('mikrotik.settings') }}">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label fw-bold" for="mkPanelUrl">Panel address for the router</label>
                                <input type="text" class="form-control font-monospace{{ $errors->has('panel_url') ? ' is-invalid' : '' }}" id="mkPanelUrl" name="panel_url"
                                       value="{{ old('panel_url', $panelUrl) }}" placeholder="{{ $siteUrl }}" autocomplete="off">
                                @error('panel_url')<div class="text-danger small mt-1">Write it like http://192.168.10.25:8099 (no path at the end).</div>@enderror
                                <div class="small text-muted">Empty = {{ $siteUrl }}. Panel on an office PC: that PC's address, e.g. <code>http://192.168.10.25:8099</code>. After changing it, paste the install command again.</div>
                            </div>
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="enabled" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="mkEnabled" name="enabled" value="1" {{ $enabled ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="mkEnabled">Block expired clients</label>
                                <div class="small text-muted">Turn off to let every device through (emergency switch).</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold" for="mkGrace">Grace time after expiry</label>
                                <div class="input-group">
                                    <input type="number" min="0" max="720" class="form-control" id="mkGrace" name="grace_hours" value="{{ old('grace_hours', $grace) }}">
                                    <span class="input-group-text">hours</span>
                                </div>
                                <div class="small text-muted">0 = block right when the expiry date ends. 24 = one extra day.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold" for="mkFup">Speed after the data limit</label>
                                <div class="input-group">
                                    <input type="number" min="1" max="1000" class="form-control" id="mkFup" name="fup_mbps" value="{{ old('fup_mbps', $fupMbps) }}">
                                    <span class="input-group-text">Mbps</span>
                                </div>
                                <div class="small text-muted mb-3">Clients with a monthly data limit drop to this speed until the month ends.</div>
                                <label class="form-label fw-bold" for="mkInterval">Router checks every</label>
                                <div class="input-group">
                                    <input type="number" min="1" max="60" class="form-control" id="mkInterval" name="interval" value="{{ old('interval', $interval) }}">
                                    <span class="input-group-text">minutes</span>
                                </div>
                                <div class="small text-muted">Changing this needs the install command again.</div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save me-1"></i> Save</button>
                        </form>
                        <hr>
                        <div class="small text-muted mb-1">Router last called from <b>{{ $lastSyncIp ?: '—' }}</b>{{ $lastSyncAt ? ' at '.$lastSyncAt->format('d M Y, h:i A') : '' }}.</div>
                        <form method="POST" action="{{ route('mikrotik.token') }}" onsubmit="return confirm('Make a new secret link? The router stops syncing until you paste the new install command.');">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm text-danger p-0"><i class="fas fa-key me-1"></i> Make a new secret link</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- New devices --}}
        @php
            $unknownOnline = array_filter($unknown, fn ($d) => $d['online']);
        @endphp
        <div class="card border-0 shadow-sm rounded-4 mt-4 mk-newdev {{ $blockUnknown ? 'mk-newdev-on' : '' }}" id="mkNewDevices">
            <div class="card-body d-flex flex-wrap gap-3 align-items-start">
                <div class="mk-newdev-icon"><i class="fas {{ $blockUnknown ? 'fa-user-lock' : 'fa-door-open' }}"></i></div>
                <div class="flex-grow-1" style="min-width: 260px;">
                    @if($blockUnknown)
                        <h6 class="fw-bold mb-1">Block new devices: ON</h6>
                        <div class="small text-muted">A device that belongs to no client gets <b>no internet</b> (within {{ $interval }} min of connecting). It still shows below: <b>Link</b> it to a client, or <b>Allow</b> it (office / staff device).</div>
                        @if(count($unknown))
                            <div class="mt-2"><span class="badge rounded-pill bg-danger">{{ count($unknown) }} new device{{ count($unknown) > 1 ? 's' : '' }} blocked</span> <small class="text-muted">see the top of "Devices on the router"</small></div>
                        @endif
                    @else
                        <h6 class="fw-bold mb-1">Block new devices: OFF</h6>
                        <div class="small text-muted">A device that belongs to no client gets internet freely: no block, no speed limit, no data count.
                            @if(count($unknownOnline)) <b class="text-dark">{{ count($unknownOnline) }} such device{{ count($unknownOnline) > 1 ? 's are' : ' is' }} on the router now.</b>@endif
                        </div>
                    @endif
                    @if(count($allowedDevices))
                        <div class="mt-2 small">
                            <span class="text-muted">Always allowed without a client:</span>
                            @foreach($allowedDevices as $mac => $a)
                                <form method="POST" action="{{ route('mikrotik.disallow') }}" class="d-inline m-0" onsubmit="return confirm('Remove {{ $mac }} from the allowed list?{{ $blockUnknown ? ' It will lose internet on the next sync.' : '' }}');">
                                    @csrf
                                    <input type="hidden" name="mac" value="{{ $mac }}">
                                    <span class="mk-chip-allowed" title="{{ $mac }}">{{ $a['name'] ?: $mac }} <button type="submit" class="btn btn-link p-0 ms-1 text-muted" title="Remove from the allowed list"><i class="fas fa-times"></i></button></span>
                                </form>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div>
                    @if($blockUnknown)
                        <form method="POST" action="{{ route('mikrotik.blockUnknown') }}" class="m-0" onsubmit="return confirm('Turn off? Devices that belong to nobody get internet again from the next sync.');">
                            @csrf
                            <input type="hidden" name="on" value="0">
                            <button type="submit" class="btn btn-light border"><i class="fas fa-lock-open me-1"></i> Turn off</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('mikrotik.blockUnknown') }}" class="m-0" style="max-width: 340px;" onsubmit="return mkConfirmBlockUnknown(this);">
                            @csrf
                            <input type="hidden" name="on" value="1">
                            @if(count($unknownOnline))
                                <div class="form-check small mb-2">
                                    <input type="hidden" name="allow_current" value="0">
                                    <input class="form-check-input" type="checkbox" name="allow_current" value="1" id="mkAllowCurrent" checked>
                                    <label class="form-check-label" for="mkAllowCurrent">Keep the {{ count($unknownOnline) }} unlinked device{{ count($unknownOnline) > 1 ? 's' : '' }} on the router now working (put them on the allowed list). Only devices that come later are blocked.</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-danger"><i class="fas fa-user-lock me-1"></i> Block new devices</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Devices --}}
        <div class="card border-0 shadow-sm rounded-4 mt-4">
            <div class="card-header bg-white border-0 pt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 fw-bold"><i class="fas fa-tv text-primary me-2"></i> Step 2 · Devices on the router</h5>
                <div class="d-flex align-items-center gap-2">
                    @if($apiConfigured)
                        <button type="button" class="btn btn-sm btn-outline-success" id="mkLiveBtn" onclick="mkToggleLive()"><i class="fas fa-circle me-1 small"></i> <span>Live speed</span></button>
                    @endif
                    <input type="search" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Filter MAC / IP / name..." oninput="mkFilter(this.value)">
                </div>
            </div>
            <div class="card-body p-0">
                @if(empty($devices))
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-plug fa-2x mb-2 opacity-50"></i>
                        <div>No device list yet. It appears here after the router's first sync (step 1).</div>
                        <div class="small">You can also type a client's device MAC on the client's Edit page.</div>
                    </div>
                @else
                @php
                    // tab of each device: blocked / allowed (internet on) / not linked to anyone and not managed
                    $mkGroup = fn ($d) => $d['blocked'] ? 'blocked' : ($d['client'] || $d['allowed'] || $d['panel_pc'] ? 'allowed' : 'other');
                    $mkCounts = array_count_values(array_map($mkGroup, $devices));
                @endphp
                <div class="px-4 pt-1 pb-2 d-flex flex-wrap gap-2" id="mkTabs" role="tablist">
                    <button type="button" class="mk-tab active" data-tab="all">All <span>{{ count($devices) }}</span></button>
                    <button type="button" class="mk-tab mk-tab-red" data-tab="blocked"><i class="fas fa-ban me-1"></i>Blocked <span>{{ $mkCounts['blocked'] ?? 0 }}</span></button>
                    <button type="button" class="mk-tab mk-tab-green" data-tab="allowed"><i class="fas fa-check me-1"></i>Allowed <span>{{ $mkCounts['allowed'] ?? 0 }}</span></button>
                    <button type="button" class="mk-tab" data-tab="other">Not managed <span>{{ $mkCounts['other'] ?? 0 }}</span></button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 mk-table" id="mkDevices">
                        <thead class="text-uppercase text-secondary small">
                            <tr><th class="ps-4">Device</th><th>IP</th><th>Client</th><th>Internet</th><th class="text-end">Now <small class="text-lowercase">↓ / ↑</small></th><th class="text-end">Today</th><th class="text-end pe-4">This month</th></tr>
                        </thead>
                        <tbody>
                        @foreach($devices as $d)
                            <tr data-group="{{ $mkGroup($d) }}" data-search="{{ strtolower($d['mac'].' '.$d['ip'].' '.$d['host'].' '.($d['client']->name ?? '')) }}">
                                <td class="ps-4">
                                    <div class="fw-bold font-monospace">{{ $d['mac'] }}</div>
                                    <small class="text-muted">{{ $d['host'] ?: 'no name' }}@if($d['status']) · {{ $d['status'] }}@endif</small>
                                </td>
                                <td class="font-monospace">{{ $d['ip'] ?: '—' }}</td>
                                <td style="min-width: 260px;">
                                    @if($d['client'])
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div>
                                                <a href="{{ route('hotspotClients.edit', $d['client']->id) }}" class="fw-bold">{{ $d['client']->name }}</a>
                                                <div class="small text-muted">{{ $d['client']->contact }} · {{ $d['client']->speedLabel() }}@if($d['client']->data_cap_gb && app(\App\Services\MikrotikSyncService::class)->overDataCap($d['client'], (int) ($monthUsage[$d['client']->id] ?? 0))) <b class="text-danger">(limit used: slowed)</b>@endif · exp {{ $d['client']->expires_at ? $d['client']->expires_at->format('d M Y') : '—' }}@if($d['client']->devices->count() > 1) · {{ $d['client']->devices->count() }} devices @endif</div>
                                            </div>
                                            @if(in_array($d['mac'], $d['client']->deviceMacs(), true))
                                                <form method="POST" action="{{ route('mikrotik.unlink') }}" class="m-0" onsubmit="return confirm('Remove {{ $d['mac'] }} from {{ addslashes($d['client']->name) }}? The router will stop blocking this device.');">
                                                    @csrf
                                                    <input type="hidden" name="mac" value="{{ $d['mac'] }}">
                                                    <button type="submit" class="btn btn-sm btn-link text-muted p-0" title="Remove this device from the client"><i class="fas fa-unlink"></i></button>
                                                </form>
                                            @endif
                                        </div>
                                    @elseif($d['panel_pc'])
                                        <div class="small text-muted"><i class="fas fa-desktop me-1"></i> This PC (runs the panel): never blocked as a new device.</div>
                                    @else
                                        @if($d['allowed'])
                                            <div class="small mb-1"><i class="fas fa-check-circle text-success me-1"></i> Allowed without a client{{ $d['allowed']['name'] ? ': '.$d['allowed']['name'] : '' }}</div>
                                        @endif
                                        <div class="d-flex gap-1">
                                            <form method="POST" action="{{ route('mikrotik.link') }}" class="d-flex gap-1 m-0 flex-grow-1">
                                                @csrf
                                                <input type="hidden" name="mac" value="{{ $d['mac'] }}">
                                                <select name="client_id" class="form-select form-select-sm mk-client-select" required>
                                                    <option value="">Whose device is this?</option>
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-primary text-nowrap"><i class="fas fa-link"></i> Link</button>
                                            </form>
                                            @if(!$d['allowed'])
                                                <form method="POST" action="{{ route('mikrotik.allow') }}" class="m-0" onsubmit="return mkAllowName(this);">
                                                    @csrf
                                                    <input type="hidden" name="mac" value="{{ $d['mac'] }}">
                                                    <input type="hidden" name="name" value="{{ $d['host'] }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-success text-nowrap" title="Always give internet without a client (office PC, staff phone)"><i class="fas fa-check"></i> Allow</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if($d['offline'] && $d['blocked'])
                                        <span class="badge rounded-pill bg-danger"><i class="fas fa-ban me-1"></i> New · blocked</span>
                                        <div class="small text-muted">not connected now</div>
                                    @elseif(!$d['client'] && $d['blocked'])
                                        <span class="badge rounded-pill bg-danger"><i class="fas fa-ban me-1"></i> New · blocked</span>
                                    @elseif(!$d['client'] && ($d['allowed'] || $d['panel_pc']))
                                        <span class="badge rounded-pill bg-success"><i class="fas fa-check me-1"></i> Allowed</span>
                                    @elseif(!$d['client'] && !$d['blocked'])
                                        <span class="badge rounded-pill bg-light text-secondary border">Not managed</span>
                                    @elseif($d['blocked'])
                                        <span class="badge rounded-pill bg-danger"><i class="fas fa-ban me-1"></i> Blocked</span>
                                    @else
                                        <span class="badge rounded-pill bg-success"><i class="fas fa-check me-1"></i> On</span>
                                    @endif
                                </td>
                                @php $t = $usageTotals[$d['mac']] ?? []; @endphp
                                <td class="text-end font-monospace small text-nowrap mk-live" data-mac="{{ $d['mac'] }}">{{ $d['client'] ? '·' : '' }}</td>
                                <td class="text-end small text-nowrap">
                                    @if(isset($t['today']))<b>{{ \App\Services\MikrotikUsageService::human($t['today'][0] + $t['today'][1]) }}</b>@else<span class="text-muted">—</span>@endif
                                </td>
                                <td class="text-end small text-nowrap pe-4">
                                    @if(isset($t['month']))
                                        <b>{{ \App\Services\MikrotikUsageService::human($t['month'][0] + $t['month'][1]) }}</b>
                                        @if($d['client'])<a href="{{ route('hotspotClients.show', $d['client']->id) }}#usage" class="ms-1" title="Usage graph"><i class="fas fa-chart-bar"></i></a>@endif
                                    @else<span class="text-muted">—</span>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="text-center text-muted small py-4 d-none" id="mkDevicesEmpty">No device here.</div>
                </div>
                <div class="mk-pager px-4 py-3" data-pager-for="#mkDevices tbody tr"></div>
                {{-- client options rendered once, copied into every "Whose device" select --}}
                <template id="mkClientOptions">
                    @foreach($linkableClients as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}{{ $c->contact ? ' · '.$c->contact : '' }}{{ $c->devices->count() ? ' ('.$c->devices->count().' device'.($c->devices->count() > 1 ? 's' : '').')' : '' }}</option>
                    @endforeach
                </template>
                @endif
            </div>
        </div>

        <div class="row g-4 mt-0">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-0 pt-4"><h6 class="mb-0 fw-bold text-danger"><i class="fas fa-ban me-2"></i> Blocked now ({{ $enabled ? $blockedClients->count() : 0 }})</h6></div>
                    <div class="card-body pt-2">
                        @if(!$enabled)
                            <div class="text-muted small">Blocking is switched off.</div>
                        @else
                            @forelse($blockedClients as $c)
                                <div class="mk-row mk-blocked-row">
                                    <div>
                                        <a href="{{ route('hotspotClients.edit', $c->id) }}" class="fw-bold">{{ $c->name }}</a>
                                        <div class="small text-muted">{{ $c->contact }} ·
                                            @if($c->internet_access === 'block') always off
                                            @elseif($c->status === 'inactive') inactive
                                            @elseif(!$c->expires_at) no package yet
                                            @else expired {{ $c->expires_at->format('d M Y') }}
                                            @endif
                                        </div>
                                    </div>
                                    @if(($c->internet_access ?: 'auto') === 'auto')
                                        <button type="button" class="btn btn-sm btn-outline-warning text-dark text-nowrap js-hs-extend" title="Keep online a few days without payment" data-name="{{ $c->name }}" data-action="{{ route('hotspotClients.extend', $c->id) }}" data-recent="{{ $c->extensions_recent_count ?? 0 }}"><i class="fas fa-hourglass-half"></i> Pay later</button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-success text-nowrap js-hs-renew" title="Renew: internet back on at the next sync" data-id="{{ $c->id }}" data-name="{{ $c->name }}" data-fee="{{ $c->effectiveFee() ?? '' }}" data-expires="{{ $c->expires_at ? $c->expires_at->format('Y-m-d') : '' }}" data-action="{{ route('hotspotClients.activate', $c->id) }}"><i class="fas fa-bolt"></i> Renew</button>
                                </div>
                            @empty
                                <div class="text-muted small">Nobody is blocked.</div>
                            @endforelse
                            <div class="mk-pager pt-2" data-pager-for=".mk-blocked-row" data-per-page="10"></div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-0 pt-4"><h6 class="mb-0 fw-bold text-warning"><i class="fas fa-question-circle me-2"></i> Clients without a device ({{ $withoutDevice->count() }})</h6></div>
                    <div class="card-body pt-2">
                        <p class="small text-muted mb-2">These clients cannot be blocked automatically yet. Link their device above, or type the MAC on their Edit page.</p>
                        @forelse($withoutDevice as $c)
                            <div class="mk-row mk-nodevice-row">
                                <div><span class="fw-bold">{{ $c->name }}</span> <span class="small text-muted">{{ $c->contact }}</span></div>
                                <a href="{{ route('hotspotClients.edit', $c->id) }}" class="btn btn-sm btn-light border">Edit</a>
                            </div>
                        @empty
                            <div class="text-muted small">Every client has a device. 👍</div>
                        @endforelse
                        <div class="mk-pager pt-2" data-pager-for=".mk-nodevice-row" data-per-page="10"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Live speed: RouterOS API --}}
        <div class="card border-0 shadow-sm rounded-4 mt-4" id="mkApi">
            <div class="card-header bg-white border-0 pt-4">
                <h5 class="mb-0 fw-bold"><i class="fas fa-tachometer-alt text-primary me-2"></i> Data usage &amp; live speed</h5>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-lg-7 small text-muted">
                        <p class="mb-2"><b class="text-dark">Daily / monthly usage</b> needs nothing extra: the router script counts every linked device and reports it on each sync (only while this panel is reachable; usage while it is off is added at the next sync).</p>
                        <p class="mb-2"><b class="text-dark">Live speed</b> reads the counters straight from the MikroTik every 3 seconds. Make a read-only login for the panel once, in the MikroTik terminal:</p>
                        <div class="mk-code-wrap mb-2">
                            <pre class="mk-code" id="mkApiCmd">/ip service set api disabled=no address={{ $apiAllowList }}
/user add name=panel-read group=read address={{ $apiAllowList }} password=CHANGE-ME
/user set [find name=panel-read] address={{ $apiAllowList }}</pre>
                            <button type="button" class="btn btn-outline-primary btn-sm mk-copy" data-copy="#mkApiCmd"><i class="fas fa-copy me-1"></i> Copy</button>
                        </div>
                        <p class="mb-2">Replace <code>CHANGE-ME</code> with a password of your own before pressing Enter, then type the same password here. The API is opened only for {{ $api['server_ip'] ? 'the office PC and the hosted server' : 'this PC' }}, and the user can only read. If <code>panel-read</code> already exists, the <code>/user add</code> line just fails and the last line updates its addresses.</p>
                        <p class="mb-0"><b class="text-dark">Hosted panel</b> (e.g. on a domain): fill in the router's public address and the server's IP on the right. The hosted panel then uses the public address, the office panel keeps using the local one, and the command above lets both in. On shared hosting, outgoing connections to port {{ $api['port'] }} may be blocked: ask the host to open it if the test says the router cannot be reached.</p>
                    </div>
                    <div class="col-lg-5">
                        <form method="POST" action="{{ route('mikrotik.api') }}">
                            @csrf
                            <div class="row g-2">
                                <div class="col-8">
                                    <label class="form-label fw-bold small mb-1" for="mkApiHost">Router local address</label>
                                    <input class="form-control form-control-sm font-monospace" id="mkApiHost" name="api_host" value="{{ old('api_host', $api['lan_host'] ?: $apiHostGuess) }}" placeholder="192.168.10.1" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label fw-bold small mb-1" for="mkApiPort">API port</label>
                                    <input class="form-control form-control-sm font-monospace" id="mkApiPort" name="api_port" type="number" value="{{ old('api_port', $api['port']) }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-bold small mb-1" for="mkApiUser">User</label>
                                    <input class="form-control form-control-sm" id="mkApiUser" name="api_user" value="{{ old('api_user', $api['user'] ?: 'panel-read') }}" autocomplete="off" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-bold small mb-1" for="mkApiPass">Password</label>
                                    <input class="form-control form-control-sm" id="mkApiPass" name="api_password" type="password" autocomplete="new-password" placeholder="{{ $api['has_password'] ? 'saved — leave empty to keep' : '' }}">
                                </div>
                                <div class="col-12 pt-2 small fw-bold text-muted">For the hosted panel (optional)</div>
                                <div class="col-7">
                                    <label class="form-label fw-bold small mb-1" for="mkApiPublicHost">Router public address</label>
                                    <input class="form-control form-control-sm font-monospace" id="mkApiPublicHost" name="api_public_host" value="{{ old('api_public_host', $api['public_host']) }}" placeholder="public IP or xxxx.sn.mynetname.net">
                                </div>
                                <div class="col-5">
                                    <label class="form-label fw-bold small mb-1" for="mkApiServerIp">Hosted server IP</label>
                                    <input class="form-control form-control-sm font-monospace" id="mkApiServerIp" name="api_server_ip" value="{{ old('api_server_ip', $api['server_ip']) }}" placeholder="103.161.46.131">
                                </div>
                                <div class="col-12 small text-muted">
                                    This panel {{ $api['hosted'] ? 'runs on the internet (hosted)' : 'runs in the office' }} and connects to
                                    <code>{{ $api['host'] ?: '-' }}</code>{{ $api['hosted'] && $api['public_host'] === '' ? ' (no public address saved yet: the local address cannot be reached from the internet)' : '' }}.
                                </div>
                            </div>
                            @foreach(['api_host', 'api_port', 'api_user', 'api_password', 'api_public_host', 'api_server_ip'] as $f)
                                @error($f)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            @endforeach
                            <button type="submit" class="btn btn-primary btn-sm mt-3 w-100"><i class="fas fa-plug me-1"></i> Save &amp; test</button>
                            @if($apiConfigured)<div class="small text-success mt-2"><i class="fas fa-check-circle me-1"></i> Live speed is set up — use <b>Live speed</b> above the device list.</div>@endif
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

@include('hotspot_clients.partials.renew_modal')
@include('hotspot_clients.partials.extend_modal')

<style>
    .mk-pill { display:inline-flex; align-items:center; gap:.4rem; padding:.35rem .8rem; border-radius:999px; font-size:.8rem; font-weight:600; }
    .mk-pill i.fa-circle { font-size:.55rem; }
    .mk-pill-ok { background:rgba(16,185,129,.12); color:#047857; }
    .mk-pill-bad { background:rgba(239,68,68,.12); color:#b91c1c; }
    .cv-band .mk-pill-ok { background:rgba(16,185,129,.22); color:#A7F3D0; }
    .cv-band .mk-pill-bad { background:rgba(239,68,68,.28); color:#FECACA; }
    .cv-band .mk-pill-wait { background:rgba(255,255,255,.14); color:#E2E8F0; }
    .mk-pill-wait { background:rgba(100,116,139,.12); color:#475569; }
    .mk-kpi { background:#fff; border-radius:1rem; padding:1rem 1.2rem; box-shadow:0 1px 3px rgba(15,23,42,.06); display:flex; flex-direction:column; border-left:4px solid #E5267B; }
    .mk-kpi-red { border-left-color:#ef4444; }
    .mk-kpi-amber { border-left-color:#f59e0b; }
    .mk-kpi-label { font-size:.78rem; color:#64748b; font-weight:600; }
    .mk-kpi-value { font-size:1.6rem; font-weight:800; color:#0f172a; }
    .mk-step { display:inline-flex; width:26px; height:26px; border-radius:50%; background:#C21766; color:#fff; font-weight:700; font-size:.85rem; align-items:center; justify-content:center; margin-right:.5rem; }
    .mk-code-wrap { position:relative; }
    .mk-code { background:#0f172a; color:#e2e8f0; border-radius:.75rem; padding:1rem 1rem 1rem 1rem; padding-right:6rem; font-size:.78rem; white-space:pre-wrap; word-break:break-all; margin:0; }
    .mk-code-tall { max-height:320px; overflow:auto; white-space:pre; word-break:normal; }
    .mk-copy { position:absolute; top:.6rem; right:.6rem; }
    .mk-table td { padding-top:.7rem; padding-bottom:.7rem; }
    .mk-row { display:flex; justify-content:space-between; align-items:center; gap:.75rem; padding:.55rem 0; border-bottom:1px solid #f1f5f9; }
    .mk-row:last-child { border-bottom:0; }
    .mk-tab { border:1px solid #e2e8f0; background:#fff; color:#475569; border-radius:999px; padding:.3rem .85rem; font-size:.82rem; font-weight:600; }
    .mk-tab span { display:inline-block; min-width:1.5rem; margin-left:.3rem; padding:0 .4rem; border-radius:999px; background:#f1f5f9; font-size:.75rem; }
    .mk-tab.active { background:#0f172a; border-color:#0f172a; color:#fff; }
    .mk-tab.active span { background:rgba(255,255,255,.2); }
    .mk-tab-red.active { background:#dc2626; border-color:#dc2626; }
    .mk-tab-green.active { background:#059669; border-color:#059669; }
    .mk-pager { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem; font-size:.82rem; color:#64748b; }
    .mk-pager:empty { display:none; }
    .mk-pager .btn { min-width:2rem; }
    .mk-newdev { border-left:4px solid #94a3b8 !important; }
    .mk-newdev-on { border-left-color:#ef4444 !important; }
    .mk-newdev-icon { width:42px; height:42px; border-radius:12px; display:flex; align-items:center; justify-content:center; background:#f1f5f9; color:#475569; font-size:1.1rem; }
    .mk-newdev-on .mk-newdev-icon { background:rgba(239,68,68,.12); color:#b91c1c; }
    .mk-chip-allowed { display:inline-flex; align-items:center; padding:.15rem .6rem; margin:.15rem .15rem 0 0; border-radius:999px; background:rgba(16,185,129,.1); color:#047857; font-weight:600; }
    .mk-chip-allowed .btn { font-size:.75rem; line-height:1; }
</style>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.mk-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var el = document.querySelector(btn.getAttribute('data-copy'));
            var text = el ? el.textContent : '';
            var done = function () {
                var old = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check me-1"></i> Copied';
                setTimeout(function () { btn.innerHTML = old; }, 1800);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                var ta = document.createElement('textarea');
                ta.value = text; document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    });

    (function () {
        var tpl = document.getElementById('mkClientOptions');
        if (!tpl) return;
        document.querySelectorAll('.mk-client-select').forEach(function (sel) {
            sel.appendChild(tpl.content.cloneNode(true));
        });
    })();

    document.querySelectorAll('.mk-use-url').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var input = document.getElementById('mkPanelUrl');
            input.value = a.getAttribute('data-url');
            input.focus();
            input.scrollIntoView({ block: 'center' });
        });
    });

    // ---- live speed ----
    var mkLiveTimer = null;
    function mkFmtBps(b) {
        if (b === null || b === undefined) return '…';
        var u = ['bps', 'Kbps', 'Mbps', 'Gbps'], i = 0;
        while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; }
        return (i === 0 ? Math.round(b) : b.toFixed(b >= 100 ? 0 : 1)) + ' ' + u[i];
    }
    function mkPollLive() {
        fetch(@json(route('mikrotik.live')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var btn = document.getElementById('mkLiveBtn');
                if (!res.ok) {
                    btn.querySelector('span').textContent = 'Live: error';
                    btn.title = res.error || '';
                    btn.classList.replace('btn-success', 'btn-outline-danger');
                    return;
                }
                btn.title = '';
                if (Object.keys(res.devices).length === 0) {
                    btn.querySelector('span').textContent = 'Live: no meters yet';
                    btn.title = 'The router has no usage counters yet: install the new script (Step 1), counters appear right after it runs.';
                } else {
                    btn.querySelector('span').textContent = 'Live: on';
                }
                document.querySelectorAll('.mk-live').forEach(function (td) {
                    var d = res.devices[td.getAttribute('data-mac')];
                    if (!d) { td.innerHTML = '<span class="text-muted" title="Not counted yet (device not linked, or before the next router sync)">—</span>'; return; }
                    var busy = (d.down_bps || 0) + (d.up_bps || 0) > 1000000;
                    td.innerHTML = '<span class="' + (busy ? 'text-success fw-bold' : '') + '">↓ ' + mkFmtBps(d.down_bps) + '</span><br><span class="text-muted">↑ ' + mkFmtBps(d.up_bps) + '</span>';
                });
            })
            .catch(function () {});
    }
    function mkToggleLive() {
        var btn = document.getElementById('mkLiveBtn');
        if (mkLiveTimer) {
            clearInterval(mkLiveTimer); mkLiveTimer = null;
            btn.className = 'btn btn-sm btn-outline-success';
            btn.querySelector('span').textContent = 'Live speed';
            return;
        }
        btn.className = 'btn btn-sm btn-success';
        btn.querySelector('span').textContent = 'Live: on';
        mkPollLive();
        mkLiveTimer = setInterval(mkPollLive, 3000);
    }

    // "Allow": ask a name so the allowed list stays readable (prefilled with the device's own name)
    function mkAllowName(form) {
        var input = form.querySelector('input[name="name"]');
        var name = window.prompt('Allow this device without a client. Name it (e.g. Office PC, Manager phone):', input.value || '');
        if (name === null) {
            return false;
        }
        input.value = name.trim();
        return true;
    }

    function mkConfirmBlockUnknown(form) {
        var keep = form.querySelector('#mkAllowCurrent');
        return window.confirm(keep && !keep.checked
            ? 'Every device on the router that belongs to no client loses internet on the next sync, staff phones and office PCs too (this PC excepted). Continue?'
            : 'From now on a new device gets internet only after you link it to a client or allow it. Continue?');
    }

    // Pages of rows: every .mk-pager shows its rows (data-pager-for) N at a time. A row with
    // data-hidden="1" (other tab / filtered out) is skipped. Nothing is shown when one page is enough.
    var mkPagers = {};
    function mkPage(pager, page) {
        var sel = pager.getAttribute('data-pager-for'), per = parseInt(pager.getAttribute('data-per-page') || '25', 10);
        var all = Array.prototype.slice.call(document.querySelectorAll(sel));
        var rows = all.filter(function (r) { return r.getAttribute('data-hidden') !== '1'; });
        var pages = Math.max(1, Math.ceil(rows.length / per));
        page = Math.min(Math.max(1, page || 1), pages);
        mkPagers[sel] = page;
        all.forEach(function (r) { r.style.display = 'none'; });
        rows.slice((page - 1) * per, page * per).forEach(function (r) { r.style.display = ''; });
        if (rows.length <= per) { pager.innerHTML = ''; return rows.length; }

        var btn = function (p, label, on, off) {
            return '<button type="button" class="btn btn-sm ' + (on ? 'btn-primary' : 'btn-light border') + '" data-page="' + p + '"' + (off ? ' disabled' : '') + '>' + label + '</button>';
        };
        var nums = [];
        for (var p = 1; p <= pages; p++) {
            if (p === 1 || p === pages || Math.abs(p - page) <= 1) nums.push(btn(p, p, p === page));
            else if (nums[nums.length - 1] !== '…') nums.push('…');
        }
        pager.innerHTML = '<span>' + ((page - 1) * per + 1) + '–' + Math.min(page * per, rows.length) + ' of ' + rows.length + '</span>'
            + '<div class="d-flex gap-1 align-items-center">' + btn(page - 1, '‹', false, page === 1) + nums.join('') + btn(page + 1, '›', false, page === pages) + '</div>';
        return rows.length;
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.mk-pager [data-page]');
        if (b) mkPage(b.closest('.mk-pager'), parseInt(b.getAttribute('data-page'), 10));
    });

    var mkTab = 'all', mkQuery = '';
    function mkApplyDevices() {
        var tbodyRows = document.querySelectorAll('#mkDevices tbody tr');
        tbodyRows.forEach(function (tr) {
            var inTab = mkTab === 'all' || tr.getAttribute('data-group') === mkTab;
            var hit = !mkQuery || (tr.getAttribute('data-search') || '').indexOf(mkQuery) !== -1;
            tr.setAttribute('data-hidden', inTab && hit ? '0' : '1');
        });
        var pager = document.querySelector('.mk-pager[data-pager-for="#mkDevices tbody tr"]');
        if (!pager) return;
        var shown = mkPage(pager, 1);
        document.getElementById('mkDevicesEmpty').classList.toggle('d-none', shown > 0);
    }
    function mkFilter(q) {
        mkQuery = (q || '').toLowerCase().trim();
        mkApplyDevices();
    }
    document.querySelectorAll('#mkTabs .mk-tab').forEach(function (t) {
        t.addEventListener('click', function () {
            document.querySelectorAll('#mkTabs .mk-tab').forEach(function (x) { x.classList.remove('active'); });
            t.classList.add('active');
            mkTab = t.getAttribute('data-tab');
            try { localStorage.setItem('mkDevicesTab', mkTab); } catch (e) {}
            mkApplyDevices();
        });
    });
    (function () {
        var saved = null;
        try { saved = localStorage.getItem('mkDevicesTab'); } catch (e) {}
        var t = saved && document.querySelector('#mkTabs .mk-tab[data-tab="' + saved + '"]');
        if (t) t.click(); else mkApplyDevices();
        document.querySelectorAll('.mk-pager').forEach(function (p) {
            if (p.getAttribute('data-pager-for') !== '#mkDevices tbody tr') mkPage(p, 1);
        });
    })();
</script>
@endpush

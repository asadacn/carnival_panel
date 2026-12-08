@extends('layouts.app')
@section('title')
    Router Dashboard
@endsection
@section('content')
@php $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b); @endphp
<section class="section">
    <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 cv-band">
        <h1 class="page-title-heading">
            <span class="page-title-icon"><i class="fas fa-server"></i></span>
            Router Dashboard <small class="text-muted fs-6 ms-2" id="rdBoard"></small>
        </h1>
        <div class="d-flex align-items-center gap-2">
            <span class="rd-pill" id="rdState"><i class="fas fa-circle"></i> <span>{{ $apiConfigured ? 'Connecting…' : 'API login not set up' }}</span></span>
        </div>
    </div>

    <div class="section-body">
        @if(!$apiConfigured)
            <div class="alert alert-warning">The dashboard reads the router over its API. Set up the read-only API login first: <a href="{{ route('mikrotik.index') }}#mkApi">MikroTik page → Data usage &amp; live speed</a>.</div>
        @endif

        {{-- Router health --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-2"><div class="rd-kpi"><span>CPU</span><b id="rdCpu">—</b><div class="rd-bar"><i id="rdCpuBar"></i></div></div></div>
            <div class="col-6 col-lg-2"><div class="rd-kpi"><span>Memory</span><b id="rdMem">—</b><div class="rd-bar"><i id="rdMemBar"></i></div></div></div>
            <div class="col-6 col-lg-2"><div class="rd-kpi"><span>Temperature</span><b id="rdTemp">—</b><small id="rdVolt"></small></div></div>
            <div class="col-6 col-lg-2"><div class="rd-kpi"><span>Router up for</span><b id="rdUptime" class="fs-6">—</b><small id="rdVersion"></small></div></div>
            <div class="col-12 col-lg-4"><div class="rd-kpi rd-kpi-net">
                <span>Internet (uplink) · <span id="rdUplinkName"></span></span>
                <div class="d-flex align-items-baseline gap-3 flex-wrap">
                    <b id="rdUplinkState">—</b>
                    <span class="text-success fw-bold">↓ <span id="rdRx">—</span></span>
                    <span class="text-primary fw-bold">↑ <span id="rdTx">—</span></span>
                </div>
                <small id="rdUplinkInfo"></small>
            </div></div>
        </div>
        <div class="alert alert-info small py-2 d-none" id="rdFirmware"></div>
        <div class="alert alert-danger small py-2 d-none" id="rdError"></div>

        <div class="row g-3 mb-4">
            <div class="col-12 col-lg-8"><div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body py-3">
                <div class="small fw-bold text-muted mb-1" id="rdChartTitle">Internet speed (last 5 minutes)</div>
                <div style="height: 180px;"><canvas id="rdChart"></canvas></div>
            </div></div></div>
            <div class="col-12 col-lg-4"><div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                <div class="small fw-bold text-muted mb-2">Hotspot clients</div>
                <div class="rd-row"><span>Devices online (DHCP)</span><b id="rdBound">—</b></div>
                <div class="rd-row"><span>Clients with a device</span><b>{{ $counts['devices'] }} / {{ $counts['clients'] }}</b></div>
                <div class="rd-row"><span>Blocked now</span><b class="{{ $counts['blocked'] ? 'text-danger' : '' }}">{{ $counts['blocked'] }}</b></div>
                <div class="rd-row"><span>On "Pay later"</span><b class="{{ $counts['pay_later'] ? 'text-warning' : '' }}">{{ $counts['pay_later'] }}</b></div>
                <div class="rd-row"><span>Data limit used (slowed)</span><b class="{{ $counts['over_limit'] ? 'text-danger' : '' }}">{{ $counts['over_limit'] }}</b></div>
                <div class="rd-row"><span>Last router sync</span><b class="{{ $routerOnline ? 'text-success' : 'text-danger' }}">{{ $lastSyncAt ? $lastSyncAt->diffForHumans() : 'never' }}</b></div>
            </div></div></div>
        </div>

        {{-- Top users --}}
        <div class="row g-3 mb-4">
            <div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 pt-3"><h6 class="fw-bold mb-0"><i class="fas fa-bolt text-success me-2"></i>Using the most right now</h6></div>
                <div class="card-body pt-1" id="rdTopNow"><div class="text-muted small">Waiting for two readings…</div></div>
            </div></div>
            <div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 pt-3"><h6 class="fw-bold mb-0"><i class="fas fa-database text-primary me-2"></i>Top data users this month</h6></div>
                <div class="card-body pt-1">
                    @forelse($topMonth as $i => $t)
                        <div class="rd-row">
                            <span><span class="text-muted me-2">{{ $i + 1 }}.</span><a href="{{ route('hotspotClients.show', $t->hotspot_client_id) }}#usage">{{ $names[$t->hotspot_client_id] ?? 'deleted client' }}</a></span>
                            <span><b>{{ $human($t->total) }}</b> <small class="text-muted">↓ {{ $human($t->down) }} · ↑ {{ $human($t->up) }}</small></span>
                        </div>
                    @empty
                        <div class="text-muted small">No usage counted yet this month.</div>
                    @endforelse
                </div>
            </div></div>
        </div>

        {{-- Backups --}}
        <div class="card border-0 shadow-sm rounded-4" id="backups">
            <div class="card-header bg-white border-0 pt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="fw-bold mb-0"><i class="fas fa-save text-primary me-2"></i>Router config backups</h5>
                <form method="POST" action="{{ route('mikrotik.backups.now') }}" class="m-0">
                    @csrf
                    <button class="btn btn-primary btn-sm" {{ $apiConfigured ? '' : 'disabled' }}><i class="fas fa-download me-1"></i> Back up now</button>
                </form>
            </div>
            <div class="card-body pt-2">
                <p class="small text-muted mb-2">
                    Once a day the panel saves the router's full configuration (<code>/export</code>) on this PC and keeps the last 60.
                    If the router ever breaks or is reset, a saved file can be pasted back into a new router.
                    Last good backup: <b class="{{ $backupLastOk ? 'text-dark' : 'text-danger' }}">{{ $backupLastOk ? $backupLastOk->format('d M Y, h:i A') . ' (' . $backupLastOk->diffForHumans() . ')' : 'none yet' }}</b>.
                </p>
                @if($backupError)
                    <div class="alert alert-danger small py-2">{{ $backupError }}</div>
                @endif

                <details {{ $backupLastOk ? '' : 'open' }} class="mb-3">
                    <summary class="small fw-bold text-primary">One-time setup on the router (lets the panel log in with its own key over SSH)</summary>
                    <p class="small text-muted mt-2 mb-2">Paste into the MikroTik terminal. SSH is opened only for {{ $api['server_ip'] ? 'the office PC and the hosted server' : 'this PC' }}, and the panel logs in as <code>{{ $api['user'] ?: 'panel-read' }}</code> with a key, not a password.</p>
                    <div class="position-relative">
                        <pre class="rd-code" id="rdBackupCmd">/ip service set ssh disabled=no address={{ $sshAllowList }}
/tool fetch url="{{ $backupKeyUrl }}" dst-path=panel-backup.pub
:delay 2s
/user ssh-keys import public-key-file=panel-backup.pub user={{ $api['user'] ?: 'panel-read' }}</pre>
                        <button type="button" class="btn btn-outline-primary btn-sm rd-copy" data-copy="#rdBackupCmd"><i class="fas fa-copy me-1"></i> Copy</button>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Then press <b>Back up now</b> to check it works. The files hold the router's passwords (e.g. the PPPoE login), so only logged-in panel users can download them.</p>
                </details>

                @if(count($backups))
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="text-uppercase text-secondary"><tr><th>Saved</th><th>Size</th><th>Change</th><th class="text-end"></th></tr></thead>
                            <tbody>
                                @foreach(array_slice($backups, 0, 15) as $b)
                                    <tr>
                                        <td>{{ $b['at']->format('d M Y, h:i A') }}</td>
                                        <td>{{ $human($b['size']) }}</td>
                                        <td>
                                            @if($b['changed'] === null)<span class="text-muted">first</span>
                                            @elseif($b['changed'])<span class="badge bg-warning text-dark">config changed</span>
                                            @else<span class="text-muted">same as before</span>@endif
                                        </td>
                                        <td class="text-end"><a href="{{ route('mikrotik.backups.download', $b['name']) }}"><i class="fas fa-download me-1"></i>Download</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($backups) > 15)<div class="small text-muted mt-1">{{ count($backups) - 15 }} older backups are kept too.</div>@endif
                @endif
            </div>
        </div>

        {{-- Panel's router login --}}
        @if($login)
            <div class="card border-0 shadow-sm rounded-4 mt-4" id="login">
                <div class="card-header bg-white border-0 pt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0"><i class="fas fa-user-shield text-primary me-2"></i>The panel's router login</h5>
                    @if($login['sensitive'] || $login['write'])
                        <span class="rd-pill bad"><i class="fas fa-circle"></i> Can see {{ $login['write'] ? 'and change' : '' }} more than it needs</span>
                    @else
                        <span class="rd-pill ok"><i class="fas fa-circle"></i> Read-only, no passwords</span>
                    @endif
                </div>
                <div class="card-body pt-2">
                    <p class="small text-muted mb-2">
                        The panel logs in as <code>{{ $login['user'] }}</code> (group <code>{{ $login['group'] }}</code>).
                        @if($login['write']) <b class="text-danger">This group can change the router.</b>@endif
                        @if($login['sensitive']) <b class="text-danger">This group can read the router's passwords</b> (PPPoE login, Wi-Fi keys, users), so the backups hold them too.@endif
                        @if(!$login['sensitive'] && !$login['write']) It can read settings and counters, but not passwords, and cannot change anything. Backups are saved without passwords: after restoring one, type the PPPoE password again.@endif
                    </p>
                    @if($login['sensitive'] || $login['write'])
                        <details>
                            <summary class="small fw-bold text-primary">Make it read-only without passwords (2 lines, optional)</summary>
                            <p class="small text-muted mt-2 mb-2">Paste into the MikroTik terminal. The panel keeps working (live speed, dashboard, backups), but backups will no longer contain passwords: keep the PPPoE password written down somewhere safe.</p>
                            <div class="position-relative">
                                <pre class="rd-code" id="rdLoginCmd">/user group add name=panel-ro policy=read,api,ssh comment="Carnival panel: read only, no passwords"
/user set [find name="{{ $login['user'] }}"] group=panel-ro</pre>
                                <button type="button" class="btn btn-outline-primary btn-sm rd-copy" data-copy="#rdLoginCmd"><i class="fas fa-copy me-1"></i> Copy</button>
                            </div>
                        </details>
                    @endif
                </div>
            </div>
        @endif
    </div>
</section>

<style>
    .rd-pill { display:inline-flex; align-items:center; gap:.4rem; padding:.35rem .8rem; border-radius:999px; font-size:.8rem; font-weight:600; background:rgba(100,116,139,.12); color:#475569; }
    .rd-pill i.fa-circle { font-size:.55rem; }
    .rd-pill.ok { background:rgba(16,185,129,.12); color:#047857; }
    .rd-pill.bad { background:rgba(239,68,68,.12); color:#b91c1c; }
    .rd-kpi { background:#fff; border-radius:1rem; padding:.9rem 1.1rem; box-shadow:0 1px 3px rgba(15,23,42,.06); height:100%; display:flex; flex-direction:column; border-left:4px solid #E5267B; }
    .rd-kpi-net { border-left-color:#10b981; }
    .rd-kpi span { font-size:.76rem; color:#64748b; font-weight:600; }
    .rd-kpi b { font-size:1.45rem; color:#0f172a; }
    .rd-kpi small { color:#94a3b8; font-size:.72rem; }
    .rd-bar { height:6px; background:#eef2f7; border-radius:4px; margin-top:.35rem; overflow:hidden; }
    .rd-bar i { display:block; height:100%; width:0; background:#10b981; transition:width .4s; }
    .rd-row { display:flex; justify-content:space-between; gap:.75rem; padding:.42rem 0; border-bottom:1px solid #f1f5f9; font-size:.86rem; }
    .rd-row:last-child { border-bottom:0; }
    .rd-code { background:#0f172a; color:#e2e8f0; border-radius:.75rem; padding:1rem 6rem 1rem 1rem; font-size:.78rem; white-space:pre-wrap; word-break:break-all; margin:0; }
    .rd-copy { position:absolute; top:.6rem; right:.6rem; }
</style>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var fmtBps = function (b) {
        if (b === null || b === undefined) return '—';
        var u = ['bps', 'Kbps', 'Mbps', 'Gbps'], i = 0;
        while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; }
        return (i === 0 ? Math.round(b) : b.toFixed(b >= 100 ? 0 : 1)) + ' ' + u[i];
    };
    var bar = function (id, pct) {
        var el = document.getElementById(id);
        el.style.width = (pct || 0) + '%';
        el.style.background = pct >= 85 ? '#ef4444' : (pct >= 60 ? '#f59e0b' : '#10b981');
    };
    var set = function (id, v) { document.getElementById(id).textContent = v; };
    var clientUrl = @json(url('hotspotClients')) + '/';

    document.querySelectorAll('.rd-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = document.querySelector(btn.getAttribute('data-copy')).textContent;
            (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : Promise.reject())
                .catch(function () { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); })
                .finally(function () { btn.innerHTML = '<i class="fas fa-check me-1"></i> Copied'; });
        });
    });

    var points = 60;
    var chart = new Chart(document.getElementById('rdChart'), {
        type: 'line',
        data: { labels: Array(points).fill(''), datasets: [
            { label: 'Download', data: Array(points).fill(null), borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.12)', fill: true, tension: .3, pointRadius: 0 },
            { label: 'Upload', data: Array(points).fill(null), borderColor: '#E5267B', backgroundColor: 'rgba(229, 38, 123,.08)', fill: true, tension: .3, pointRadius: 0 }
        ] },
        options: { responsive: true, maintainAspectRatio: false, animation: false,
            plugins: { tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + fmtBps(c.raw * 1e6); } } } },
            scales: { x: { display: false }, y: { beginAtZero: true, title: { display: true, text: 'Mbps' } } } }
    });

    function poll() {
        if (document.hidden) return;
        fetch(@json(route('mikrotik.dashboard.data')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var state = document.getElementById('rdState'), err = document.getElementById('rdError');
                if (!res.ok) {
                    state.className = 'rd-pill bad'; state.querySelector('span').textContent = 'Router not reachable';
                    err.textContent = res.error; err.classList.remove('d-none');
                    return;
                }
                err.classList.add('d-none');
                var r = res.router, pushed = res.source === 'router';
                state.className = 'rd-pill ok';
                state.querySelector('span').textContent = pushed ? 'Router online · sent ' + res.at : 'Router online';
                state.title = pushed ? 'This server cannot reach the router, so the router sends its status at every sync. Open the panel on the office PC for second-by-second numbers.' : '';
                set('rdChartTitle', pushed ? 'Internet speed (one reading per router sync)' : 'Internet speed (last 5 minutes)');
                if (pushed !== pushMode) { pushMode = pushed; clearInterval(timer); timer = setInterval(poll, pushed ? 30000 : 5000); }
                set('rdBoard', r.board + ' · RouterOS ' + (r.version || ''));
                set('rdCpu', r.cpu_load === null ? '—' : r.cpu_load + '%'); bar('rdCpuBar', r.cpu_load);
                set('rdMem', r.memory_used === null ? '—' : r.memory_used + '%'); bar('rdMemBar', r.memory_used);
                set('rdTemp', r.temperature ? r.temperature + ' °C' : '—');
                set('rdVolt', r.voltage ? r.voltage + ' V' : '');
                set('rdUptime', r.uptime_human || '—');
                set('rdVersion', 'disk ' + (r.disk_used === null ? '—' : r.disk_used + '% used'));
                set('rdBound', r.dhcp_bound);
                var fw = document.getElementById('rdFirmware');
                if (r.firmware_newer) { fw.textContent = 'RouterBOOT firmware ' + r.firmware + ' is older than RouterOS (' + r.firmware_newer + '). Upgrade it in System → RouterBOARD → Upgrade, then reboot at a quiet time.'; fw.classList.remove('d-none'); }
                else { fw.classList.add('d-none'); }

                var up = r.uplinks[0];
                if (up) {
                    set('rdUplinkName', up.name);
                    var stateEl = document.getElementById('rdUplinkState');
                    stateEl.textContent = up.running ? 'Connected' : (up.disabled ? 'Disabled' : 'DOWN');
                    stateEl.className = up.running ? 'text-success' : 'text-danger';
                    set('rdRx', fmtBps(up.rx_bps)); set('rdTx', fmtBps(up.tx_bps));
                    set('rdUplinkInfo', up.running ? ('up for ' + (up.uptime_human || '—') + (up.address ? ' · WAN IP ' + up.address : '')) : 'The internet line is not connected.');
                    var ds = chart.data.datasets;
                    if (pushed) {
                        // the router's own readings, one per sync
                        var h = (res.history || []).slice(-points), pad = Array(points - h.length).fill(null);
                        var mb = function (v) { return v === null || v === undefined ? null : v / 1e6; };
                        chart.data.labels = pad.map(function () { return ''; }).concat(h.map(function (p) { return new Date(p.at * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); }));
                        ds[0].data = pad.concat(h.map(function (p) { return mb(p.rx); }));
                        ds[1].data = pad.slice().concat(h.map(function (p) { return mb(p.tx); }));
                    } else {
                        ds[0].data.push(up.rx_bps === null ? null : up.rx_bps / 1e6); ds[0].data.shift();
                        ds[1].data.push(up.tx_bps === null ? null : up.tx_bps / 1e6); ds[1].data.shift();
                    }
                    chart.update();
                } else {
                    set('rdUplinkState', 'No PPPoE line found');
                }

                var box = document.getElementById('rdTopNow');
                var rows = (res.top || []).filter(function (t) { return t.down_bps !== null; });
                if (!rows.length) { box.innerHTML = '<div class="text-muted small">' + (res.top && res.top.length ? 'Waiting for two readings…' : 'No usage counters on the router yet.') + '</div>'; return; }
                box.innerHTML = rows.map(function (t, i) {
                    var who = t.client_id ? '<a href="' + clientUrl + t.client_id + '#usage">' + esc(t.client) + '</a>' : esc(t.mac);
                    return '<div class="rd-row"><span><span class="text-muted me-2">' + (i + 1) + '.</span>' + who + '</span>'
                        + '<span><b class="text-success">↓ ' + fmtBps(t.down_bps) + '</b> <small class="text-muted">↑ ' + fmtBps(t.up_bps) + '</small></span></div>';
                }).join('');
            })
            .catch(function () {});
    }
    // polled even without an API login: the router may send its status by itself
    var pushMode = false, timer = setInterval(poll, 5000);
    poll();
})();
</script>
@endpush

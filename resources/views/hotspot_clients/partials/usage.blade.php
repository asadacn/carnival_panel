{{-- Data usage of a hotspot client: today / this month, live speed (MikroTik API) and the last 30 days. --}}
@php
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $todayUp = 0; $todayDown = 0; $monthUp = 0; $monthDown = 0;
    foreach ($usageTotals as $t) {
        $todayUp += $t['today'][0] ?? 0; $todayDown += $t['today'][1] ?? 0;
        $monthUp += $t['month'][0] ?? 0; $monthDown += $t['month'][1] ?? 0;
    }
@endphp
<div class="card border-0 shadow-sm rounded-4 mt-4" id="usage">
    <div class="card-header bg-white border-0 pt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold"><i class="fas fa-chart-area text-primary me-2"></i> Data usage</h5>
        <a href="{{ route('mikrotik.index') }}" class="small">MikroTik Auto Block <i class="fas fa-arrow-right"></i></a>
    </div>
    <div class="card-body">
        @if(!count($usageMacs))
            <div class="text-muted small">No device is linked to this client yet, so the router cannot count its data. Link the TV / NVR on the MikroTik page or add its MAC on the Edit page.</div>
        @else
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3"><div class="us-kpi"><span>Today</span><b>{{ $human($todayUp + $todayDown) }}</b><small>↓ {{ $human($todayDown) }} · ↑ {{ $human($todayUp) }}</small></div></div>
                <div class="col-6 col-lg-3"><div class="us-kpi"><span>This month</span><b>{{ $human($monthUp + $monthDown) }}</b><small>↓ {{ $human($monthDown) }} · ↑ {{ $human($monthUp) }}</small></div></div>
                <div class="col-6 col-lg-3"><div class="us-kpi us-live"><span>Download now</span><b id="usNowDown">{{ $liveEnabled ? '…' : '—' }}</b><small>all {{ count($usageMacs) }} device{{ count($usageMacs) > 1 ? 's' : '' }}</small></div></div>
                <div class="col-6 col-lg-3"><div class="us-kpi us-live"><span>Upload now</span><b id="usNowUp">{{ $liveEnabled ? '…' : '—' }}</b><small id="usLiveNote">{{ $liveEnabled ? 'updates every 3 s' : 'live speed not set up' }}</small></div></div>
            </div>

            @if($hotspotClient->data_cap_gb)
                @php $capBytes = $hotspotClient->data_cap_gb * 1073741824; $pct = min(100, $capBytes ? round($monthUsed * 100 / $capBytes) : 0); @endphp
                <div class="mb-4">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-bold text-muted">Monthly data limit</span>
                        <span class="{{ $overCap ? 'text-danger fw-bold' : 'text-muted' }}">{{ $human($monthUsed) }} of {{ $hotspotClient->data_cap_gb }} GB
                            @if($overCap) · limit used, slowed to {{ $capSpeed }} Mbps until the 1st @endif</span>
                    </div>
                    <div class="progress" style="height: 10px;">
                        <div class="progress-bar {{ $overCap ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : 'bg-success') }}" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            @endif

            @if($liveEnabled)
                <div class="mb-4">
                    <div class="small fw-bold text-muted mb-1">Live speed (last 3 minutes)</div>
                    <div style="height: 200px;"><canvas id="usLiveChart"></canvas></div>
                </div>
            @else
                <div class="alert alert-light border small">For a live speed graph, set up the MikroTik API login on the <a href="{{ route('mikrotik.index') }}#mkApi">MikroTik page</a>.</div>
            @endif

            <div class="small fw-bold text-muted mb-1">Last 30 days</div>
            <div style="height: 240px;"><canvas id="usDailyChart"></canvas></div>
            <div class="small text-muted mt-2">Counted by the MikroTik and saved at every sync while the panel PC is on; use while it is off is added to the day of the next sync.</div>
        @endif
    </div>
</div>

<style>
    .us-kpi { background:#f8fafc; border-radius:.9rem; padding:.8rem 1rem; display:flex; flex-direction:column; border-left:4px solid #E5267B; }
    .us-kpi.us-live { border-left-color:#10b981; }
    .us-kpi span { font-size:.75rem; color:#64748b; font-weight:600; }
    .us-kpi b { font-size:1.35rem; color:#0f172a; }
    .us-kpi small { color:#94a3b8; font-size:.72rem; }
</style>

@if(count($usageMacs))
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    var GB = 1024 * 1024 * 1024;
    var daily = @json($usageDaily);
    var fmtBytes = function (b) {
        var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
        while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
        return (i === 0 ? Math.round(b) : b.toFixed(b >= 100 ? 0 : 1)) + ' ' + u[i];
    };
    var fmtBps = function (b) {
        if (b === null || b === undefined) return '…';
        var u = ['bps', 'Kbps', 'Mbps', 'Gbps'], i = 0;
        while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; }
        return (i === 0 ? Math.round(b) : b.toFixed(b >= 100 ? 0 : 1)) + ' ' + u[i];
    };

    new Chart(document.getElementById('usDailyChart'), {
        type: 'bar',
        data: {
            labels: daily.map(function (d) { var p = d.date.split('-'); return p[2] + '/' + p[1]; }),
            datasets: [
                { label: 'Download', data: daily.map(function (d) { return d.down / GB; }), backgroundColor: '#E5267B', stack: 's' },
                { label: 'Upload', data: daily.map(function (d) { return d.up / GB; }), backgroundColor: '#F49BC4', stack: 's' }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + fmtBytes(c.raw * GB); } } } },
            scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, title: { display: true, text: 'GB' } } }
        }
    });

    @if($liveEnabled)
    var macs = @json($usageMacs);
    var points = 60;
    var liveChart = new Chart(document.getElementById('usLiveChart'), {
        type: 'line',
        data: {
            labels: Array(points).fill(''),
            datasets: [
                { label: 'Download', data: Array(points).fill(null), borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.12)', fill: true, tension: .3, pointRadius: 0 },
                { label: 'Upload', data: Array(points).fill(null), borderColor: '#E5267B', backgroundColor: 'rgba(229, 38, 123,.08)', fill: true, tension: .3, pointRadius: 0 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            plugins: { tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + fmtBps(c.raw * 1e6); } } } },
            scales: { x: { display: false }, y: { beginAtZero: true, title: { display: true, text: 'Mbps' } } }
        }
    });

    var poll = function () {
        if (document.hidden) return;
        fetch(@json(route('mikrotik.live')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var note = document.getElementById('usLiveNote');
                if (!res.ok) { note.textContent = res.error || 'live speed error'; note.classList.add('text-danger'); return; }
                var counted = macs.some(function (m) { return !!res.devices[m]; });
                note.textContent = counted ? 'updates every 3 s' : 'router is not counting this client yet (new script needed)';
                note.classList.toggle('text-danger', !counted);
                var down = null, up = null;
                macs.forEach(function (m) {
                    var d = res.devices[m];
                    if (d && d.down_bps !== null) { down = (down || 0) + d.down_bps; }
                    if (d && d.up_bps !== null) { up = (up || 0) + d.up_bps; }
                });
                document.getElementById('usNowDown').textContent = fmtBps(down);
                document.getElementById('usNowUp').textContent = fmtBps(up);
                var ds = liveChart.data.datasets;
                ds[0].data.push(down === null ? null : down / 1e6); ds[0].data.shift();
                ds[1].data.push(up === null ? null : up / 1e6); ds[1].data.shift();
                liveChart.update();
            })
            .catch(function () {});
    };
    poll();
    setInterval(poll, 3000);
    @endif
})();
</script>
@endpush
@endif

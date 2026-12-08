{{-- Data usage of a hotspot client: today / this month, live speed (MikroTik API) and the last 30 days. --}}
@php
    $human = fn ($b) => \App\Services\MikrotikUsageService::human((int) $b);
    $todayUp = 0; $todayDown = 0; $monthUp = 0; $monthDown = 0;
    foreach ($usageTotals as $t) {
        $todayUp += $t['today'][0] ?? 0; $todayDown += $t['today'][1] ?? 0;
        $monthUp += $t['month'][0] ?? 0; $monthDown += $t['month'][1] ?? 0;
    }
@endphp
@php
    $days30 = 0; $busiest = null;
    foreach ($usageDaily as $d) { $sum = (int) $d['down'] + (int) $d['up']; $days30 += $sum; if (!$busiest || $sum > $busiest[1]) { $busiest = [$d['date'], $sum]; } }
@endphp
<div class="hc-card mb-4" id="usage">
    <div class="hc-card-head">
        <h5><i class="fas fa-chart-area"></i> Data usage</h5>
        @if(count($usageMacs))<span class="small text-muted">{{ count($usageMacs) }} device{{ count($usageMacs) > 1 ? 's' : '' }} counted</span>@endif
    </div>
    @if(!count($usageMacs))
        <div class="hc-empty">No device is linked to this client yet, so the router cannot count its data. Link the TV / NVR on the <a href="{{ route('mikrotik.index') }}">Auto block page</a> or add its MAC on the <a href="{{ route('hotspotClients.edit', $hotspotClient->id) }}">Edit page</a>.</div>
    @else
        <div class="hc-stats">
            <div><span>Today</span><b>{{ $human($todayUp + $todayDown) }}</b><small>↓ {{ $human($todayDown) }} · ↑ {{ $human($todayUp) }}</small></div>
            <div><span>This month</span><b>{{ $human($monthUp + $monthDown) }}</b><small>↓ {{ $human($monthDown) }} · ↑ {{ $human($monthUp) }}</small></div>
            <div class="hc-stat-live"><span><i class="fas fa-circle"></i> Download now</span><b id="usNowDown">{{ $liveEnabled ? '…' : '—' }}</b><small>all devices together</small></div>
            <div class="hc-stat-live"><span><i class="fas fa-circle"></i> Upload now</span><b id="usNowUp">{{ $liveEnabled ? '…' : '—' }}</b><small id="usLiveNote">{{ $liveEnabled ? 'updates every 3 s' : 'only on the office PC' }}</small></div>
        </div>

        @if($liveEnabled)
            <div class="hc-chart-title">Live speed <span>last 3 minutes</span></div>
            <div class="hc-chart" style="height: 190px;"><canvas id="usLiveChart"></canvas></div>
        @endif

        <div class="hc-chart-title">Last 30 days <span>{{ $human($days30) }} in total @if($busiest && $busiest[1] > 0) · busiest {{ \Carbon\Carbon::parse($busiest[0])->format('d M') }} ({{ $human($busiest[1]) }})@endif</span></div>
        <div class="hc-chart" style="height: 230px;"><canvas id="usDailyChart"></canvas></div>
        <div class="small text-muted px-4 pb-4">Counted by the MikroTik and saved at every router sync.</div>
    @endif
</div>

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

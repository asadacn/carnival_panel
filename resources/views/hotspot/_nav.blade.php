{{--
    Hotspot tab bar: shown by the layout on every hotspot page, so the whole hotspot business works
    like one page with tabs (one item in the left menu).
--}}
@php
    $hsCounts = app(\App\Services\HotspotHubService::class)->navCounts();
    $hsTabs = [
        ['route' => 'hotspot.hub',             'icon' => 'fa-th-large',    'label' => __('menu.hotspot_overview'),    'active' => request()->is('hotspot')],
        ['route' => 'hotspotClients.index',    'icon' => 'fa-tv',          'label' => __('menu.hotspot_clients_tab'), 'active' => request()->is('hotspotClients*'),
         'badge' => $hsCounts['expired'] ?: $hsCounts['expiring'], 'tone' => $hsCounts['expired'] ? 'red' : 'amber',
         'hint' => $hsCounts['expired'] . ' expired · ' . $hsCounts['expiring'] . ' expiring soon'],
        ['route' => 'hotspotPayments.index',   'icon' => 'fa-coins',       'label' => __('menu.hotspot_collections_tab'), 'active' => request()->is('hotspot-payments*')],
        ['route' => 'mikrotik.dashboard',      'icon' => 'fa-server',      'label' => __('menu.hotspot_router_tab'),    'active' => request()->is('mikrotik/dashboard*'),
         'dot' => $hsCounts['routerSeen'] ? ($hsCounts['routerOnline'] ? 'ok' : 'bad') : null],
        ['route' => 'mikrotik.index',          'icon' => 'fa-shield-alt',  'label' => __('menu.hotspot_autoblock_tab'), 'active' => request()->is('mikrotik') || request()->is('mikrotik/settings*'),
         'badge' => $hsCounts['unknown'], 'tone' => 'red', 'hint' => $hsCounts['unknown'] . ' new device(s) waiting'],
        ['route' => 'hotspotZones.index',      'icon' => 'fa-broadcast-tower', 'label' => __('menu.hotspot_zones_tab'), 'active' => request()->is('hotspotZones*', 'hotspot/import*', 'hotspot/export*')],
        ['route' => 'cardSellers.index',       'icon' => 'fa-id-card',     'label' => __('models/cardSellers.plural'), 'active' => request()->is('cardSellers*')],
        ['route' => 'hotspot.report',          'icon' => 'fa-chart-bar',   'label' => __('menu.hotspot_report_tab'),   'active' => request()->is('hotspot/report*')],
        ['route' => 'hotspot.settings',        'icon' => 'fa-cog',         'label' => __('menu.hotspot_settings_tab'), 'active' => request()->is('hotspot/settings*'),
         'badge' => $hsCounts['setupNeeded'] ?? 0, 'tone' => 'amber', 'hint' => 'Something needs setting up'],
    ];
    // only the tabs this user's role may open (config/roles.php)
    $hsTabs = array_values(array_filter($hsTabs, function ($t) {
        $perm = \App\Support\Roles::permissionForRoute($t['route']);
        return $perm === null || \App\Support\Roles::allows(auth()->user(), $perm);
    }));
@endphp
<div class="hs-nav-wrap">
    <nav class="hs-nav" aria-label="Hotspot">
        <span class="hs-nav-brand"><i class="fas fa-wifi"></i><span>Hotspot</span></span>
        <div class="hs-nav-track" id="hsNavTrack">
            <span class="hs-nav-glider" id="hsNavGlider" aria-hidden="true"></span>
            @foreach($hsTabs as $t)
                <a href="{{ route($t['route']) }}" class="hs-nav-tab {{ $t['active'] ? 'is-active' : '' }}" @if($t['active']) aria-current="page" @endif
                   @if(!empty($t['hint']) && !empty($t['badge'])) title="{{ $t['hint'] }}" @endif>
                    <i class="fas {{ $t['icon'] }}"></i>
                    <span>{{ $t['label'] }}</span>
                    @if(!empty($t['badge']))<span class="hs-nav-badge hs-nav-badge-{{ $t['tone'] }}">{{ $t['badge'] }}</span>@endif
                    @if(!empty($t['dot']))<span class="hs-nav-dot hs-nav-dot-{{ $t['dot'] }}" title="{{ $t['dot'] === 'ok' ? 'Router connected' : 'Router silent' }}"></span>@endif
                </a>
            @endforeach
        </div>
    </nav>
    <div class="hs-nav-progress" id="hsNavProgress"></div>
</div>

<style>
    /* sticks under the navbar; the page colour fills the gap so text never shows above the tabs */
    .hs-nav-wrap {
        position: sticky; top: var(--navbar-height, 64px); z-index: 20; margin: -6px 0 1.1rem; padding: 6px 0 0;
        background: linear-gradient(#f4f6f9 0, #f4f6f9 calc(100% - 14px), rgba(244, 246, 249, 0) 100%);
    }
    .hs-nav {
        display: flex; align-items: center; gap: .75rem;
        background: rgba(255, 255, 255, .9);
        -webkit-backdrop-filter: saturate(160%) blur(10px); backdrop-filter: saturate(160%) blur(10px);
        border: 1px solid #e8ecf4; border-radius: 16px; padding: .4rem;
        box-shadow: 0 6px 20px rgba(15, 23, 42, .05);
    }
    .hs-nav-brand {
        display: inline-flex; align-items: center; gap: .5rem; flex: none;
        padding: .45rem .85rem .45rem .55rem; font-weight: 800; color: #0f172a; letter-spacing: .01em;
        border-right: 1px solid #eef1f6;
    }
    .hs-nav-brand i {
        width: 30px; height: 30px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center;
        background: linear-gradient(135deg, #E5267B, #06b6d4); color: #fff; font-size: .85rem;
    }
    .hs-nav-track { position: relative; display: flex; gap: .2rem; overflow-x: auto; scrollbar-width: none; flex: 1; }
    .hs-nav-track::-webkit-scrollbar { display: none; }
    .hs-nav-glider {
        position: absolute; top: 0; left: 0; height: 100%; width: 0; border-radius: 12px; z-index: 0;
        background: linear-gradient(135deg, #C21766, #E5267B); box-shadow: 0 6px 16px rgba(194, 23, 102, .28);
        transition: transform .35s cubic-bezier(.22, 1, .36, 1), width .35s cubic-bezier(.22, 1, .36, 1), opacity .2s;
        opacity: 0;
    }
    .hs-nav-tab {
        position: relative; z-index: 1; display: inline-flex; align-items: center; gap: .5rem; white-space: nowrap;
        padding: .55rem .95rem; border-radius: 12px; color: #475569; font-weight: 600; font-size: .88rem;
        text-decoration: none !important; transition: color .2s, background-color .2s;
    }
    .hs-nav-tab i { font-size: .85rem; opacity: .8; }
    .hs-nav-tab:hover { color: #0f172a; background: #f1f5fb; }
    .hs-nav-tab.is-active, .hs-nav-tab.is-active:hover { color: #fff; background: transparent; }
    .hs-nav-track:not(.has-glider) .hs-nav-tab.is-active { background: linear-gradient(135deg, #C21766, #E5267B); }
    .hs-nav-tab.is-active i { opacity: 1; }
    .hs-nav-badge {
        min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; font-size: .7rem; font-weight: 800;
        display: inline-flex; align-items: center; justify-content: center; line-height: 1;
    }
    .hs-nav-badge-red { background: #fee2e2; color: #b91c1c; }
    .hs-nav-badge-amber { background: #fef3c7; color: #92400e; }
    .hs-nav-tab.is-active .hs-nav-badge { background: rgba(255, 255, 255, .25); color: #fff; }
    .hs-nav-dot { width: 8px; height: 8px; border-radius: 50%; }
    .hs-nav-dot-ok { background: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, .18); }
    .hs-nav-dot-bad { background: #ef4444; box-shadow: 0 0 0 3px rgba(239, 68, 68, .18); }
    .hs-nav-progress {
        position: absolute; left: 14px; right: 14px; bottom: 2px; height: 3px; border-radius: 3px;
        background: linear-gradient(90deg, #E5267B, #06b6d4); transform: scaleX(0); transform-origin: left; opacity: 0;
    }
    .hs-nav-progress.is-loading { opacity: 1; transition: transform 2.5s cubic-bezier(.1, .7, .2, 1); transform: scaleX(.85); }
    @media (max-width: 1499px) {
        .hs-nav-brand span { display: none; }
        .hs-nav-brand { padding-right: .5rem; }
        .hs-nav-tab { padding: .55rem .7rem; gap: .4rem; }
    }
    @media (max-width: 767px) {
        .hs-nav-brand span { display: none; }
        .hs-nav-brand { padding-right: .5rem; }
        .hs-nav-tab { padding: .5rem .75rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .hs-nav-glider, .hs-nav-progress.is-loading { transition: none; }
    }
</style>
<script>
    (function () {
        var track = document.getElementById('hsNavTrack');
        var glider = document.getElementById('hsNavGlider');
        if (!track || !glider) { return; }

        function moveTo(tab, instant) {
            if (!tab) { glider.style.opacity = 0; return; }
            if (instant) { glider.style.transition = 'none'; }
            glider.style.width = tab.offsetWidth + 'px';
            glider.style.transform = 'translateX(' + tab.offsetLeft + 'px)';
            glider.style.opacity = 1;
            if (instant) { glider.offsetWidth; glider.style.transition = ''; }
        }

        var active = track.querySelector('.hs-nav-tab.is-active');
        track.classList.add('has-glider');
        moveTo(active, true);
        if (active && active.scrollIntoView) {
            track.scrollLeft = Math.max(0, active.offsetLeft - 40);
        }
        // the first measure can come before the icon font / web font is in: measure again when sizes change
        function remeasure() {
            var tab = track.querySelector('.hs-nav-tab.is-active');
            moveTo(tab, true);
            // keep the active tab in view when the bar has to scroll
            if (tab && (tab.offsetLeft + tab.offsetWidth > track.scrollLeft + track.clientWidth || tab.offsetLeft < track.scrollLeft)) {
                track.scrollLeft = Math.max(0, tab.offsetLeft + tab.offsetWidth - track.clientWidth + 16);
            }
        }
        window.addEventListener('resize', remeasure);
        window.addEventListener('load', remeasure);
        if (document.fonts && document.fonts.ready) { document.fonts.ready.then(remeasure); }
        if (window.ResizeObserver) {
            var ro = new ResizeObserver(function () {
                var tab = track.querySelector('.hs-nav-tab.is-active');
                if (tab && Math.abs(tab.offsetWidth - parseFloat(glider.style.width || 0)) > 0.5) { remeasure(); }
            });
            track.querySelectorAll('.hs-nav-tab').forEach(function (t) { ro.observe(t); });
        }

        var prefetched = {};
        track.querySelectorAll('.hs-nav-tab').forEach(function (tab) {
            // warm the next page while the pointer rests on it
            tab.addEventListener('mouseenter', function () {
                if (prefetched[tab.href] || tab.classList.contains('is-active')) { return; }
                prefetched[tab.href] = true;
                var l = document.createElement('link');
                l.rel = 'prefetch'; l.href = tab.href;
                document.head.appendChild(l);
            });
            tab.addEventListener('click', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 || tab.classList.contains('is-active')) { return; }
                var old = track.querySelector('.hs-nav-tab.is-active');
                if (old) { old.classList.remove('is-active'); }
                tab.classList.add('is-active');
                moveTo(tab);
                document.getElementById('hsNavProgress').classList.add('is-loading');
            });
        });
        // back / forward cache: undo the click state
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) { return; }
            document.getElementById('hsNavProgress').classList.remove('is-loading');
            track.querySelectorAll('.hs-nav-tab').forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('aria-current') === 'page'); });
            moveTo(track.querySelector('.hs-nav-tab.is-active'), true);
        });
    })();
</script>

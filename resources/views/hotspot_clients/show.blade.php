@extends('layouts.app')
@section('title', $hotspotClient->name . ' Details')

@section('content')
<section class="section hc-page">
    @include('stisla-templates::common.errors')
    @include('hotspot_clients.show_fields')
    <div class="row g-4">
        <div class="col-xl-8 order-2 order-xl-1">
            @include('hotspot_clients.partials.usage')
            @include('hotspot_clients.partials.payments')
        </div>
        <div class="col-xl-4 order-1 order-xl-2">
            @include('hotspot_clients.partials.devices')
        </div>
    </div>
    @include('hotspot_clients.partials.renew_modal')
    @include('hotspot_clients.partials.extend_modal')
</section>

<!-- Quick Edit Expiry Date Modal for Show View -->
<div class="modal fade" id="showExpiryModal" tabindex="-1" role="dialog" aria-labelledby="showExpiryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fs-5 fw-bold" id="showExpiryModalLabel">
                    <i class="fas fa-calendar-alt me-2"></i> Edit Expiry Date
                </h5>
                <button type="button" class="btn-close btn-close-white close text-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="{{ route('hotspotClients.update', $hotspotClient->id) }}">
                @csrf
                @method('PATCH')
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Client Name</label>
                        <input type="text" class="form-control bg-light fw-bold" value="{{ $hotspotClient->name }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="showModalExpiresAt" class="form-label fw-bold">Expiry Date</label>
                        <input type="date" name="expires_at" id="showModalExpiresAt" class="form-control shadow-sm"
                               value="{{ $hotspotClient->expires_at ? $hotspotClient->expires_at->format('Y-m-d') : '' }}">
                        <div class="mt-2 d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setShowModalExpiryDays(30)">+30 Days</button>
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setShowModalExpiryDays(15)">+15 Days</button>
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setShowModalExpiryDays(7)">+7 Days</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="setShowModalExpiryToday()">Today</button>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.75rem;" onclick="clearShowModalExpiry()">Clear</button>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label for="showModalStatus" class="form-label fw-bold">Status</label>
                        <select name="status" id="showModalStatus" class="form-select shadow-sm">
                            <option value="active" {{ $hotspotClient->status === 'active' ? 'selected' : '' }}>Active</option>
                            <option value="inactive" {{ $hotspotClient->status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">
                        <i class="fas fa-save me-1"></i> Update Expiry
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .hc-page { --hc-pink:#E5267B; --hc-ink:#0f172a; --hc-muted:#64748b; --hc-line:#eef2f7; }
    .hc-page .min-w-0 { min-width:0; }

    /* header */
    .hc-hero { background:linear-gradient(120deg,#16204a 0%,#2a1f5e 60%,#4a1d5c 100%); color:#fff; border-radius:1.25rem; padding:1.1rem 1.5rem 1.4rem; margin-bottom:1.25rem; box-shadow:0 10px 30px rgba(22,32,74,.18); }
    .hc-back { color:rgba(255,255,255,.7); font-size:.8rem; font-weight:600; text-decoration:none; }
    .hc-back:hover { color:#fff; }
    .hc-hero-main { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; margin-top:.6rem; }
    .hc-id { display:flex; align-items:center; gap:1rem; min-width:0; }
    .hc-avatar { width:58px; height:58px; flex:0 0 58px; border-radius:1rem; background:var(--hc-pink); display:flex; align-items:center; justify-content:center; font-weight:800; font-size:1.3rem; box-shadow:0 6px 18px rgba(229,38,123,.45); }
    .hc-name { font-size:1.55rem; font-weight:800; margin:0; color:#fff; line-height:1.2; word-break:break-word; }
    .hc-meta { display:flex; flex-wrap:wrap; gap:.35rem 1.1rem; margin-top:.35rem; font-size:.84rem; color:rgba(255,255,255,.75); }
    .hc-meta a { color:#fff; text-decoration:none; font-weight:600; }
    .hc-meta i { opacity:.7; margin-right:.3rem; }
    .hc-pill { display:inline-flex; align-items:center; gap:.35rem; padding:.22rem .7rem; border-radius:999px; font-size:.75rem; font-weight:700; }
    .hc-pill-ok { background:rgba(16,185,129,.2); color:#6ee7b7; }
    .hc-pill-bad { background:rgba(239,68,68,.22); color:#fca5a5; }
    .hc-pill-muted { background:rgba(255,255,255,.14); color:#e2e8f0; }
    .hc-pill-warn { background:rgba(245,158,11,.22); color:#fcd34d; }

    .hc-actions { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; }
    .hc-btn { display:inline-flex; align-items:center; gap:.45rem; padding:.55rem 1rem; border-radius:.75rem; border:1px solid rgba(255,255,255,.22); background:rgba(255,255,255,.08); color:#fff; font-weight:700; font-size:.86rem; text-decoration:none; cursor:pointer; line-height:1.2; }
    .hc-btn:hover { background:rgba(255,255,255,.16); color:#fff; }
    .hc-btn-primary { background:var(--hc-pink); border-color:var(--hc-pink); }
    .hc-btn-primary:hover { background:#cc1f6c; }
    .hc-btn-glow { box-shadow:0 0 0 4px rgba(229,38,123,.3); }
    .hc-btn-dark { background:var(--hc-ink); border-color:var(--hc-ink); }
    .hc-btn-dark:hover { background:#1e293b; }
    .hc-more { position:relative; }
    .hc-more summary { list-style:none; }
    .hc-more summary::-webkit-details-marker { display:none; }
    .hc-menu { position:absolute; right:0; top:calc(100% + .4rem); z-index:30; background:#fff; border-radius:.9rem; box-shadow:0 12px 32px rgba(15,23,42,.18); padding:.35rem; min-width:220px; }
    .hc-menu form { margin:0; }
    .hc-menu button { display:flex; align-items:center; gap:.6rem; width:100%; border:0; background:none; padding:.55rem .75rem; border-radius:.6rem; font-size:.86rem; font-weight:600; color:var(--hc-ink); text-align:left; }
    .hc-menu button:hover { background:#f1f5f9; }
    .hc-menu i { width:16px; text-align:center; color:var(--hc-muted); }
    .hc-menu .text-danger i { color:inherit; }

    /* key numbers */
    .hc-kpi { background:#fff; border-radius:1rem; padding:.95rem 1.1rem; height:100%; display:flex; flex-direction:column; gap:.1rem; box-shadow:0 1px 3px rgba(15,23,42,.06); border-top:4px solid var(--hc-pink); }
    .hc-kpi-ok { border-top-color:#10b981; }
    .hc-kpi-warn { border-top-color:#f59e0b; }
    .hc-kpi-bad { border-top-color:#ef4444; }
    .hc-kpi-label { font-size:.74rem; font-weight:700; color:var(--hc-muted); text-transform:uppercase; letter-spacing:.03em; }
    .hc-kpi-label i { margin-right:.3rem; }
    .hc-kpi b { font-size:1.35rem; color:var(--hc-ink); line-height:1.25; }
    .hc-kpi small { color:var(--hc-muted); font-size:.78rem; }
    .hc-kpi-foot { margin-top:auto; padding-top:.35rem; color:#94a3b8 !important; }
    .hc-bar { height:6px; background:var(--hc-line); border-radius:4px; margin-top:.5rem; overflow:hidden; }
    .hc-bar i { display:block; height:100%; background:#10b981; border-radius:4px; }
    .hc-kpi-warn .hc-bar i, .hc-bar i.warn { background:#f59e0b; }
    .hc-kpi-bad .hc-bar i, .hc-bar i.bad { background:#ef4444; }

    /* cards */
    .hc-card { background:#fff; border-radius:1.1rem; box-shadow:0 1px 3px rgba(15,23,42,.06); overflow:hidden; }
    .hc-card-head { display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; padding:1.1rem 1.4rem .6rem; }
    .hc-card-head h5 { margin:0; font-weight:800; font-size:1.02rem; color:var(--hc-ink); }
    .hc-card-head h5 i { color:var(--hc-pink); margin-right:.45rem; }
    .hc-empty { padding:.4rem 1.4rem 1.3rem; color:var(--hc-muted); font-size:.86rem; }
    .hc-row { display:flex; justify-content:space-between; gap:1rem; padding:.6rem 1.4rem; border-top:1px solid var(--hc-line); font-size:.86rem; }
    .hc-row span { color:var(--hc-muted); }
    .hc-row b { text-align:right; color:var(--hc-ink); }
    .hc-mono { font-family:ui-monospace,SFMono-Regular,Consolas,monospace; font-size:.78rem; color:var(--hc-muted); }

    .hc-dev { display:flex; align-items:center; gap:.8rem; padding:.7rem 1.4rem; border-top:1px solid var(--hc-line); font-size:.86rem; }
    .hc-dot { width:10px; height:10px; flex:0 0 10px; border-radius:50%; background:#cbd5e1; }
    .hc-dot.on { background:#10b981; box-shadow:0 0 0 4px rgba(16,185,129,.18); }

    .hc-reset { margin:.4rem 1rem 1rem; padding:1rem; border-radius:.9rem; background:#f8fafc; border:1px solid var(--hc-line); }
    .hc-reset-icon { width:38px; height:38px; flex:0 0 38px; border-radius:.7rem; background:rgba(229,38,123,.1); color:var(--hc-pink); display:flex; align-items:center; justify-content:center; }
    .hc-note { margin-top:.75rem; font-size:.8rem; padding:.55rem .75rem; border-radius:.6rem; background:#eef2ff; color:#3730a3; }
    .hc-note-ok { background:#ecfdf5; color:#047857; }
    .hc-note-warn { background:#fffbeb; color:#92400e; }

    .hc-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.75rem; padding:.3rem 1.4rem 1rem; }
    .hc-stats > div { background:#f8fafc; border-radius:.85rem; padding:.7rem .9rem; display:flex; flex-direction:column; min-width:0; }
    .hc-stats span { font-size:.72rem; font-weight:700; color:var(--hc-muted); }
    .hc-stats b { font-size:1.2rem; color:var(--hc-ink); }
    .hc-stats small { font-size:.72rem; color:#94a3b8; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .hc-stat-live span i { font-size:.45rem; color:#10b981; vertical-align:middle; margin-right:.2rem; }
    .hc-chart-title { padding:.2rem 1.4rem .3rem; font-size:.8rem; font-weight:800; color:var(--hc-ink); }
    .hc-chart-title span { font-weight:600; color:var(--hc-muted); margin-left:.4rem; }
    .hc-chart { padding:0 1.4rem 1rem; }

    .hc-table thead th { font-size:.7rem; color:var(--hc-muted); border-bottom:1px solid var(--hc-line); background:#fafbfc; }
    .hc-table td { border-color:var(--hc-line); }

    @media (max-width: 767.98px) {
        .hc-hero { padding:1rem; border-radius:1rem; }
        .hc-name { font-size:1.25rem; }
        .hc-avatar { width:48px; height:48px; flex-basis:48px; font-size:1.05rem; }
        .hc-actions { width:100%; }
        .hc-actions > .hc-btn-primary { flex:1; justify-content:center; }
        .hc-stats { grid-template-columns:repeat(2,minmax(0,1fr)); padding-left:1rem; padding-right:1rem; }
        .hc-card-head, .hc-row, .hc-dev, .hc-chart-title, .hc-chart, .hc-empty { padding-left:1rem; padding-right:1rem; }
        .hc-kpi b { font-size:1.1rem; }
    }
</style>
@endsection

@push('scripts')
<script>
    // the "…" menu closes on a click outside it or on one of its items
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.hc-more[open]').forEach(function (d) {
            if (!d.contains(e.target) || e.target.closest('.hc-menu button[type="button"]')) d.removeAttribute('open');
        });
    });
</script>
<script>
    function openShowExpiryModal(expiresAt, status) {
        if (expiresAt) {
            document.getElementById('showModalExpiresAt').value = expiresAt;
        }
        if (status) {
            document.getElementById('showModalStatus').value = status;
        }

        var modalEl = document.getElementById('showExpiryModal');
        if (!modalEl) return;

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            try {
                var bsModal = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(modalEl) : new bootstrap.Modal(modalEl);
                bsModal.show();
                return;
            } catch (err) {
                console.warn('Bootstrap 5 modal show failed, falling back to jQuery:', err);
            }
        }

        if (typeof $ !== 'undefined' && $.fn.modal) {
            $(modalEl).modal('show');
        }
    }

    function formatShowModalDate(date) {
        var y = date.getFullYear();
        var m = String(date.getMonth() + 1).padStart(2, '0');
        var d = String(date.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function setShowModalExpiryDays(days) {
        var target = new Date();
        target.setDate(target.getDate() + days);
        document.getElementById('showModalExpiresAt').value = formatShowModalDate(target);
        document.getElementById('showModalStatus').value = 'active';
    }

    function setShowModalExpiryToday() {
        document.getElementById('showModalExpiresAt').value = formatShowModalDate(new Date());
    }

    function clearShowModalExpiry() {
        document.getElementById('showModalExpiresAt').value = '';
        document.getElementById('showModalStatus').value = 'inactive';
    }
</script>
@endpush

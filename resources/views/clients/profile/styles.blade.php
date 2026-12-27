{{-- Styles of the client profile (clients/show). Plain CSS, included inside a <style> block. --}}
    .client-detail-page { --cp-border:#e5e9f2; --cp-muted:#64748b; --cp-ink:#0f172a; }

    /* ─── Header ─────────────────────────────────────────── */
    .cp-hero {
        background:#fff; border:1px solid var(--cp-border); border-radius:16px;
        padding:16px 18px; margin-bottom:12px; display:flex; gap:16px; align-items:flex-start;
        justify-content:space-between; flex-wrap:wrap; box-shadow:0 1px 3px rgba(15,23,42,.04);
    }
    .cp-hero-top { display:flex; gap:14px; align-items:flex-start; min-width:0; flex:1 1 420px; }
    .cp-back {
        width:36px; height:36px; flex-shrink:0; border-radius:10px; display:inline-flex; align-items:center; justify-content:center;
        border:1px solid var(--cp-border); color:#475569; background:#f8fafc; margin-top:6px;
    }
    .cp-back:hover { background:#eef2f7; color:var(--cp-ink); }
    .cp-avatar {
        width:52px; height:52px; flex-shrink:0; border-radius:16px; display:flex; align-items:center; justify-content:center;
        font-size:1.35rem; font-weight:800; color:#fff; background:linear-gradient(135deg,#E5267B,#C21766);
    }
    .cp-avatar.st-active     { background:linear-gradient(135deg,#10b981,#059669); }
    .cp-avatar.st-expired    { background:linear-gradient(135deg,#f59e0b,#d97706); }
    .cp-avatar.st-closed     { background:linear-gradient(135deg,#94a3b8,#64748b); }
    .cp-who { min-width:0; flex:1; }
    .cp-name-row { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .cp-name { font-size:1.35rem; font-weight:800; color:var(--cp-ink); margin:0; line-height:1.25; word-break:break-word; }
    .cp-state, .cp-isp { font-size:.7rem; font-weight:800; letter-spacing:.03em; padding:3px 9px; border-radius:999px; }
    .cp-state.st-active     { background:#dcfce7; color:#047857; }
    .cp-state.st-expired    { background:#fee2e2; color:#b91c1c; }
    .cp-state.st-closed     { background:#e2e8f0; color:#475569; }
    .cp-state.st-registered { background:#FDECF4; color:#C21766; }
    .cp-isp { background:#f1f5f9; color:#475569; border-radius:6px; }
    .cp-isp-carnival { background:#FDECF4; color:#C21766; }
    .cp-isp-bijoy    { background:#cffafe; color:#0e7490; }
    .cp-facts { display:flex; flex-wrap:wrap; gap:6px 16px; margin-top:8px; font-size:.86rem; color:#334155; }
    .cp-fact { display:inline-flex; align-items:center; gap:6px; }
    .cp-fact > i { color:#94a3b8; font-size:.8rem; }
    .cp-fact a { color:inherit; font-weight:600; }
    .cp-fact a:hover { color:#C21766; }
    .cp-fact.is-bad { color:#b91c1c; font-weight:600; } .cp-fact.is-bad > i { color:#ef4444; }
    .cp-fact.is-warn { color:#b45309; font-weight:600; } .cp-fact.is-warn > i { color:#f59e0b; }
    .cp-fact-sub { font-weight:500; opacity:.85; }
    .cp-mono { font-family:'SFMono-Regular',Consolas,monospace; font-weight:700; }
    .cp-fact a.cp-panel-link { color:#C21766; text-decoration:none; }
    .cp-fact a.cp-panel-link i { font-size:.6rem; opacity:.6; vertical-align:1px; }
    .cp-fact a.cp-panel-link:hover { text-decoration:underline; }
    .cp-copy {
        width:24px; height:24px; border:0; border-radius:6px; background:transparent; color:#94a3b8;
        display:inline-flex; align-items:center; justify-content:center; font-size:.75rem; padding:0; transform:none !important;
    }
    .cp-copy:hover { background:#FEF4F9; color:#C21766; }
    .cp-copy.is-done { background:#dcfce7; color:#16a34a; }
    .cp-address { margin-top:6px; font-size:.84rem; color:var(--cp-muted); }
    .cp-address i { color:#94a3b8; margin-right:4px; }

    .cp-actions { display:flex; gap:8px; flex-wrap:wrap; align-items:center; justify-content:flex-end; }
    .cp-actions .btn { padding:.5rem .9rem; }
    .cp-collect-amount { font-variant-numeric:tabular-nums; background:rgba(255,255,255,.2); padding:1px 7px; border-radius:6px; }
    .cp-menu { border-radius:14px; border:1px solid var(--cp-border); box-shadow:0 18px 40px rgba(15,23,42,.14); padding:6px; min-width:240px; }
    .cp-menu .dropdown-item { border-radius:8px; padding:8px 12px; font-size:.86rem; font-weight:600; display:flex; gap:10px; align-items:center; }
    .cp-menu .dropdown-item i { width:16px; text-align:center; opacity:.8; }

    .cp-alert {
        display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:10px 14px; border-radius:12px; margin-bottom:10px;
        font-size:.86rem; font-weight:600;
    }
    .cp-alert.tone-warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; }
    .cp-alert.tone-dark { background:#f1f5f9; border:1px solid #e2e8f0; color:#334155; }

    /* ─── Money tiles ────────────────────────────────────── */
    .cp-tiles { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; margin-bottom:14px; }
    @media (max-width: 1199.98px) { .cp-tiles { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    @media (max-width: 575.98px)  { .cp-tiles { grid-template-columns:1fr 1fr; gap:8px; } }
    .cp-tile {
        display:flex; gap:12px; align-items:flex-start; text-align:left; width:100%;
        background:#fff; border:1px solid var(--cp-border); border-radius:14px; padding:14px;
        transition:border-color .15s ease, box-shadow .15s ease; cursor:pointer; transform:none !important;
    }
    .cp-tile:hover { border-color:#F8C6DD; box-shadow:0 6px 18px rgba(15,23,42,.06); }
    .cp-tile:focus-visible { outline:none; box-shadow:0 0 0 3px rgba(229, 38, 123,.25); }
    .cp-tile-ico { width:40px; height:40px; flex-shrink:0; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; }
    .cp-tile-body { min-width:0; display:flex; flex-direction:column; }
    .cp-tile-label { font-size:.7rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#94a3b8; }
    .cp-tile-value { font-size:1.3rem; font-weight:800; color:var(--cp-ink); line-height:1.25; font-variant-numeric:tabular-nums; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cp-tile-value small { font-size:.75rem; font-weight:700; color:var(--cp-muted); }
    .cp-tile-hint { font-size:.76rem; color:var(--cp-muted); margin-top:2px; }
    .cp-tile.is-due    .cp-tile-ico { background:#fee2e2; color:#dc2626; }
    .cp-tile.is-due    .cp-tile-value { color:#b91c1c; }
    .cp-tile.is-due    { border-color:#fecaca; background:linear-gradient(180deg,#fff, #fff7f7); }
    .cp-tile.is-clear  .cp-tile-ico { background:#dcfce7; color:#16a34a; }
    .cp-tile.is-clear  .cp-tile-value { color:#047857; }
    .cp-tile.is-month  .cp-tile-ico { background:#FDECF4; color:#C21766; }
    .cp-tile.is-paid   .cp-tile-ico { background:#dcfce7; color:#059669; }
    .cp-tile.is-wallet .cp-tile-ico { background:#e0f2fe; color:#0284c7; }
    @media (max-width: 575.98px) {
        .cp-tile { padding:10px; gap:8px; flex-direction:column; }
        .cp-tile-ico { width:32px; height:32px; font-size:.85rem; }
        .cp-tile-value { font-size:1.05rem; }
    }

    /* ─── Tabs card ──────────────────────────────────────── */
    .cp-card { background:#fff; border:1px solid var(--cp-border); border-radius:16px; box-shadow:0 1px 3px rgba(15,23,42,.04); }
    .cp-tabs-wrap { border-bottom:1px solid var(--cp-border); overflow-x:auto; scrollbar-width:none; }
    .cp-tabs-wrap::-webkit-scrollbar { display:none; }
    .cp-tabs { flex-wrap:nowrap; padding:0 8px; gap:2px; }
    .cp-tabs .nav-link {
        display:flex; align-items:center; gap:7px; white-space:nowrap; border:0; background:none;
        padding:14px 14px 12px; font-weight:700; font-size:.87rem; color:var(--cp-muted);
        border-bottom:2.5px solid transparent; border-radius:0; transition:color .15s ease, border-color .15s ease;
    }
    .cp-tabs .nav-link i { font-size:.85rem; opacity:.8; }
    .cp-tabs .nav-link:hover { color:var(--cp-ink); }
    .cp-tabs .nav-link.active { color:#C21766; border-bottom-color:#C21766; }
    .cp-badge {
        min-width:20px; height:20px; padding:0 6px; border-radius:999px; font-size:.7rem; font-weight:800;
        display:inline-flex; align-items:center; justify-content:center; background:#eef2f7; color:#475569;
    }
    .cp-tabs .nav-link.active .cp-badge { background:#FDECF4; color:#A3125A; }
    .cp-badge.is-alert { background:#fee2e2 !important; color:#b91c1c !important; }
    .cp-pane { padding:16px 18px; }
    @media (max-width: 575.98px) { .cp-pane { padding:12px; } }
    .tab-pane.fade { transition:opacity .12s linear; }

    .cp-pane-head { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px; }
    .cp-pane-actions { display:flex; gap:6px; flex-wrap:wrap; }
    .cp-pane-actions .btn { padding:.4rem .8rem; font-size:.8rem; }
    .cp-pane-stats { display:flex; gap:18px; flex-wrap:wrap; }
    .cp-pane-stats span { display:flex; flex-direction:column; }
    .cp-pane-stats small { font-size:.68rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#94a3b8; }
    .cp-pane-stats b { font-size:1.05rem; color:var(--cp-ink); font-variant-numeric:tabular-nums; }

    .cp-filter { display:flex; gap:6px; flex-wrap:wrap; }
    .cp-chip-btn {
        border:1px solid var(--cp-border); background:#fff; border-radius:999px; padding:5px 12px; font-size:.8rem; font-weight:700;
        color:#475569; display:inline-flex; gap:6px; align-items:center;
    }
    .cp-chip-btn span { font-size:.7rem; background:#eef2f7; border-radius:999px; padding:0 6px; }
    .cp-chip-btn:hover { background:#f8fafc; }
    .cp-chip-btn.is-on { background:var(--cp-ink); color:#fff; border-color:var(--cp-ink); }
    .cp-chip-btn.is-on span { background:rgba(255,255,255,.2); }

    .cp-notice {
        display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:#FEF4F9; border:1px solid #F8C6DD; color:#C21766;
        padding:9px 12px; border-radius:12px; font-size:.85rem; margin-bottom:12px;
    }

    /* ─── Tables ─────────────────────────────────────────── */
    .cp-table-wrap { border:1px solid var(--cp-border); border-radius:12px; overflow:hidden; }
    /* on a tablet the row buttons do not fit: let the list slide instead of cutting them off */
    @media (min-width: 768px) and (max-width: 1199.98px) { .cp-table-wrap { overflow-x:auto; } .cp-table td, .cp-table thead th { padding-left:8px; padding-right:8px; } }
    .cp-table { width:100%; border-collapse:collapse; font-size:.86rem; }
    .cp-table thead th {
        background:#f8fafc; color:var(--cp-muted); font-size:.7rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase;
        padding:10px 12px; border-bottom:1px solid var(--cp-border); white-space:nowrap;
    }
    .cp-table td { padding:10px 12px; border-bottom:1px solid #f1f5f9; vertical-align:middle; color:#334155; }
    .cp-table tbody tr:last-child td { border-bottom:0; }
    .cp-table tbody tr:hover td { background:#fafbff; }
    .cp-table tbody tr.is-overdue td:first-child { box-shadow:inset 3px 0 0 #ef4444; }
    .cp-table tfoot td { background:#f8fafc; border-top:1px solid var(--cp-border); padding:10px 12px; }
    .cp-num { font-variant-numeric:tabular-nums; white-space:nowrap; }
    .cp-bill-period { font-weight:800; color:var(--cp-ink); }
    .cp-bill-period:hover { color:#C21766; }
    .cp-row-actions { white-space:nowrap; }
    .cp-row-actions .btn-xs { padding:4px 10px; font-size:.75rem; border-radius:8px; }
    .cp-icon-btn {
        width:30px; height:30px; border-radius:8px; border:1px solid var(--cp-border); background:#fff; color:#64748b;
        display:inline-flex; align-items:center; justify-content:center; font-size:.78rem; vertical-align:middle;
    }
    .cp-icon-btn:hover { background:#FEF4F9; color:#C21766; border-color:#F8C6DD; }
    .cp-icon-btn:disabled { opacity:.5; }
    .cp-status { font-size:.72rem; font-weight:800; padding:3px 9px; border-radius:999px; white-space:nowrap; display:inline-flex; gap:5px; align-items:center; }
    .cp-status.st-paid    { background:#dcfce7; color:#047857; }
    .cp-status.st-partial { background:#fef3c7; color:#b45309; }
    .cp-status.st-unpaid  { background:#FDECF4; color:#A3125A; }
    .cp-status.st-overdue { background:#fee2e2; color:#b91c1c; }
    .cp-method { font-size:.72rem; font-weight:800; padding:3px 9px; border-radius:6px; background:#f1f5f9; color:#475569; }
    .cp-method.m-cash   { background:#fef3c7; color:#92400e; }
    .cp-method.m-bkash  { background:#fce7f3; color:#be185d; }
    .cp-method.m-nagad  { background:#ffedd5; color:#c2410c; }
    .cp-method.m-bank   { background:#FDECF4; color:#C21766; }
    .cp-method.m-wallet { background:#e0f2fe; color:#0369a1; }
    .cp-note-cell { max-width:260px; }

    .cp-empty { text-align:center; padding:36px 12px; color:#94a3b8; }
    .cp-empty i { font-size:1.8rem; display:block; margin-bottom:8px; color:#cbd5e1; }
    .cp-empty p { margin:0; font-size:.9rem; }

    /* tables become cards on phones */
    @media (max-width: 767.98px) {
        .cp-table thead { display:none; }
        .cp-table, .cp-table tbody, .cp-table tr, .cp-table td, .cp-table tfoot { display:block; width:100%; }
        .cp-table tbody tr { padding:10px 12px; border-bottom:1px solid var(--cp-border); }
        .cp-table td { border:0; padding:3px 0; display:flex; justify-content:space-between; gap:12px; text-align:right !important; }
        .cp-table td[data-label]::before { content:attr(data-label); font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#94a3b8; text-align:left; }
        .cp-table td:first-child { text-align:left !important; }
        .cp-table td.cp-row-actions { justify-content:flex-end; gap:6px; padding-top:8px; }
        .cp-table tbody tr.is-overdue td:first-child { box-shadow:none; }
        .cp-table tbody tr.is-overdue { box-shadow:inset 3px 0 0 #ef4444; }
        .cp-table tfoot tr { display:flex; flex-wrap:wrap; gap:4px 12px; padding:8px 12px; background:#f8fafc; }
        .cp-table tfoot td { display:inline; width:auto; border:0; padding:0; background:none; }
        .cp-note-cell { max-width:none; }
    }

    /* ─── Activity feed ──────────────────────────────────── */
    .cp-feed { list-style:none; margin:0; padding:0; position:relative; }
    .cp-feed-day { font-size:.72rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#94a3b8; padding:12px 0 6px; }
    .cp-feed-day:first-child { padding-top:0; }
    .cp-feed-item { display:flex; align-items:flex-start; gap:12px; padding:8px 0; border-bottom:1px dashed #eef2f7; }
    .cp-feed-ico { width:32px; height:32px; flex-shrink:0; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:.8rem; background:#f1f5f9; color:#475569; }
    .cp-feed-ico.tone-primary { background:#FDECF4; color:#C21766; }
    .cp-feed-ico.tone-info    { background:#e0f2fe; color:#0284c7; }
    .cp-feed-ico.tone-success { background:#dcfce7; color:#059669; }
    .cp-feed-ico.tone-warning { background:#fef3c7; color:#b45309; }
    .cp-feed-ico.tone-dark    { background:#e2e8f0; color:#334155; }
    .cp-feed-body { flex:1; min-width:0; }
    .cp-feed-title { font-weight:700; font-size:.87rem; color:var(--cp-ink); }
    .cp-feed-detail { font-size:.78rem; color:var(--cp-muted); }
    .cp-feed-amount { font-weight:800; font-size:.87rem; font-variant-numeric:tabular-nums; white-space:nowrap; color:#334155; }
    .cp-feed-amount.tone-success { color:#059669; }

    /* ─── Details ────────────────────────────────────────── */
    .cp-details { display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:14px; }
    .cp-detail-wide { grid-column:1 / -1; }
    .cp-detail-card { border:1px solid var(--cp-border); border-radius:12px; padding:14px 16px; }
    .cp-detail-card h6 { font-size:.75rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#6474b8; margin:0 0 10px; display:flex; gap:8px; align-items:center; }
    .cp-detail-card dl { margin:0; }
    .cp-detail-card dl > div { display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px dashed #eef2f7; }
    .cp-detail-card dl > div:last-child { border-bottom:0; }
    .cp-detail-card dt { font-size:.8rem; font-weight:600; color:var(--cp-muted); flex-shrink:0; }
    .cp-detail-card dd { margin:0; font-size:.86rem; font-weight:600; color:var(--cp-ink); text-align:right; word-break:break-word; }
    .cp-yes { color:#059669; } .cp-no { color:#94a3b8; }

    /* section titles still used by the wallet and SMS tabs */
    .section-title-modern {
        font-size:.8rem; font-weight:800; color:#6474b8; text-transform:uppercase; letter-spacing:.05em;
        padding-bottom:8px; border-bottom:2px solid #f1f5f9; display:flex; align-items:center;
    }
    .comment-feed-inline { background:#f8fafc; border-radius:10px; padding:18px 20px; min-height:160px; max-height:420px; overflow-y:auto; }
    .comment-loading-inline { display:flex; align-items:center; color:#94a3b8; font-size:.9rem; justify-content:center; padding:30px 0; }

    @media (max-width: 767.98px) {
        .cp-hero { padding:14px; }
        .cp-actions { width:100%; justify-content:flex-start; }
        .cp-actions .cp-collect-btn { flex:1 1 100%; justify-content:center; }
        .cp-name { font-size:1.15rem; }
        .cp-avatar { width:44px; height:44px; font-size:1.1rem; border-radius:13px; }
        .cp-back { display:none; }
    }

    /* ─── Carnival brand header (navy band like the dashboard). Later rules win over the ones above. ── */
    .client-detail-page .cp-hero {
        position:relative; overflow:visible; background:#13224F; border:0; border-radius:20px; color:#fff;
        padding:20px 22px; box-shadow:0 20px 44px -28px rgba(15,27,61,.75);
        background-image:radial-gradient(420px 240px at 0% 0%, rgba(229,38,123,.38), transparent 70%),
                         radial-gradient(360px 220px at 78% 140%, rgba(247,147,30,.30), transparent 70%);
        animation:cpUp .45s cubic-bezier(.2,.7,.2,1) both;
    }
    @keyframes cpUp { from { opacity:.001; transform:translateY(8px); } to { opacity:1; transform:none; } }
    @media (prefers-reduced-motion:reduce) { .client-detail-page .cp-hero { animation:none; } }
    .client-detail-page .cp-name { color:#fff; font-family:"Outfit","Hind Siliguri",system-ui,sans-serif; letter-spacing:-.01em; }
    .client-detail-page .cp-back { background:rgba(255,255,255,.1); border-color:rgba(255,255,255,.2); color:#fff; }
    .client-detail-page .cp-back:hover { background:rgba(255,255,255,.2); color:#fff; }
    .client-detail-page .cp-avatar { box-shadow:0 0 0 3px rgba(255,255,255,.16); }
    .client-detail-page .cp-facts { color:#DCE1F2; }
    .client-detail-page .cp-fact > i, .client-detail-page .cp-address i { color:#8C96BD; }
    .client-detail-page .cp-fact a { color:#fff; }
    .client-detail-page .cp-fact a:hover, .client-detail-page .cp-fact a.cp-panel-link { color:#FF8CC0; }
    .client-detail-page .cp-fact .text-muted { color:#AEB6D3 !important; }
    .client-detail-page .cp-fact.is-bad { color:#FFB4AE; } .client-detail-page .cp-fact.is-bad > i { color:#FF8A80; }
    .client-detail-page .cp-fact.is-warn { color:#FFD88A; } .client-detail-page .cp-fact.is-warn > i { color:#FFC93C; }
    .client-detail-page .cp-address { color:#C9D0E8; }
    .client-detail-page .cp-address a { color:#FF8CC0; }
    .client-detail-page .cp-copy { color:#AEB6D3; }
    .client-detail-page .cp-copy:hover { background:rgba(255,255,255,.12); color:#fff; }
    .client-detail-page .cp-isp { background:rgba(255,255,255,.12); color:#fff; }
    .client-detail-page .cp-actions .btn-light {
        background:rgba(255,255,255,.1) !important; border:1px solid rgba(255,255,255,.2) !important; color:#fff !important; box-shadow:none !important;
    }
    .client-detail-page .cp-actions .btn-light:hover { background:rgba(255,255,255,.2) !important; }
    .client-detail-page .cp-actions .btn-success { background:#16A36A !important; border-color:#16A36A !important; box-shadow:0 12px 24px -12px rgba(22,163,106,.9) !important; }

    /* tiles and tabs in brand tones */
    .client-detail-page .cp-tile { border-radius:16px; transition:transform .3s cubic-bezier(.2,.7,.2,1), box-shadow .3s, border-color .3s; }
    .client-detail-page .cp-tile:hover { transform:translateY(-3px) !important; border-color:transparent; box-shadow:0 16px 32px -20px rgba(15,27,61,.35); }
    .client-detail-page .cp-tile-value { font-family:"Outfit",system-ui,sans-serif; }
    .client-detail-page .cp-card { border-radius:18px; }

    /* Roles without billing / SMS rights (e.g. office staff): the profile shows bills and payments read-only.
       The routes behind these buttons answer 403 for them anyway; this keeps the page from offering them. */
    .cp-no-billing [data-collect], .cp-no-billing [data-action="new-bill"], .cp-no-billing [data-remind],
    .cp-no-billing [onclick*="walletReceive"], .cp-no-billing [onclick*="walletRefund"], .cp-no-billing [onclick*="walletSettle"],
    .cp-no-billing [onclick*="walletApply"], .cp-no-billing [onclick*="voidWalletTx"],
    .cp-no-billing a[href*="statement-pdf"], .cp-no-billing a[href*="/invoice"], .cp-no-billing a[href*="/edit"][href*="due-bills"],
    .cp-no-billing a[href*="payment-history"], .cp-no-billing a[href*="/receipt"],
    .cp-no-billing .cp-alert .btn,
    .cp-no-sms [onclick*="setSmsId"] { display:none !important; }
    .cp-no-billing a[href*="/due-bills/"], .cp-no-billing a[href*="/due-bill-payments/"] { pointer-events:none; color:inherit !important; text-decoration:none !important; }
    .cp-no-billing .cp-tile { cursor:default; }

    /* new connection waiting for its customer ID */
    .cp-avatar.st-pending { background:linear-gradient(135deg,#F7931E,#E07B0B); }
    .cp-state.st-pending  { background:#FEF1DF; color:#B45309; }
    .client-detail-page .cp-fact.cp-idpend { color:#FFD88A; font-weight:700; flex-wrap:wrap; }
    .cp-idform { display:inline-flex; gap:6px; margin-left:4px; }
    .cp-idform input { height:30px; border-radius:8px; border:1px solid rgba(255,255,255,.3); background:rgba(255,255,255,.12); color:#fff; padding:0 10px; font-size:.84rem; width:170px; }
    .cp-idform input::placeholder { color:#C9D0E8; }
    .cp-idform input:focus { outline:none; border-color:#FF8CC0; background:rgba(255,255,255,.18); }
    .cp-idform button { height:30px; border:0; border-radius:8px; background:#E5267B; color:#fff; font-weight:700; padding:0 12px; font-size:.82rem; }
    .cp-alert.tone-ok { background:#E8F7EF; border:1px solid #BDE8D2; color:#0E6B45; }

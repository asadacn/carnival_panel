{{-- Employees & salary pages. Reuses the Bills list look (db- classes) and adds "hr-" bits.
     Selectors are scoped under .db-page on purpose: the layout's global .btn and
     ".table-responsive table {min-width:800px}" rules would otherwise win. --}}
@include('due_bills.partials.list_styles')
<style>
    .db-page .hr-filters { display:contents; }
    .db-page a.db-chip { border-radius:999px; padding:6px 13px; font-size:.82rem; font-weight:600; line-height:1.2; background:var(--db-soft);
        color:#475569; border:1px solid var(--db-line); display:inline-flex; align-items:center; gap:7px; white-space:nowrap; text-decoration:none; }
    .db-page a.db-chip:hover { background:#eef2f7; color:var(--db-ink); }
    .db-page a.db-chip.is-active { background:var(--db-ink); border-color:var(--db-ink); color:#fff; }
    .db-page a.db-chip.is-active .db-chip-n { background:rgba(255,255,255,.2); color:#fff; }
    .db-page a.db-kpi.is-warn { --db-kpi:#b45309; }

    .db-page button.db-hbtn { cursor:pointer; }
    .db-page button.db-hbtn.is-primary { background:var(--db-blue); border-color:var(--db-blue); color:#fff; box-shadow:0 4px 10px -4px rgba(229, 38, 123,.6); }
    .db-page button.db-hbtn.is-primary:hover { background:#C21766; }
    .db-page button.db-hbtn.is-accent { background:#ecfdf5; border-color:#a7f3d0; color:#047857; }
    .db-page button.db-hbtn.is-accent:hover { background:#d1fae5; }
    .db-page .db-hbtn.is-danger { color:#b91c1c; border-color:#fecaca; background:#fff; }
    .db-page .db-hbtn.is-danger:hover { background:#fef2f2; }

    /* month switcher */
    .hr-month { display:inline-flex; align-items:center; gap:4px; background:#fff; border:1.5px solid #cbd5e1; border-radius:12px; height:44px; padding:0 4px; }
    .hr-month a { width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:9px; color:#475569; text-decoration:none; }
    .hr-month a:hover { background:var(--db-soft); color:var(--db-ink); }
    .hr-month input { border:0; background:transparent; font-weight:700; color:var(--db-ink); height:34px; width:150px; padding:0 4px; outline:none; }

    /* list */
    .hr-col-emp { width:auto; } .hr-col-role { width:150px; } .hr-col-sal { width:150px; } .hr-col-month { width:170px; }
    .hr-col-status { width:110px; } .hr-col-act { width:200px; }
    .hr-col-parts { width:210px; } .hr-col-net { width:240px; }
    .db-page .hr-table .db-money-due { white-space:nowrap; }
    .hr-sub { font-size:.78rem; color:var(--db-muted); }
    .hr-strong { font-weight:800; color:var(--db-ink); font-variant-numeric:tabular-nums; }
    .hr-parts { display:grid; grid-template-columns:auto 1fr; gap:1px 10px; font-size:.78rem; color:var(--db-muted); font-variant-numeric:tabular-nums; }
    .hr-parts b { text-align:right; color:#334155; font-weight:600; }
    .hr-parts .is-plus { color:var(--db-green); } .hr-parts .is-minus { color:var(--db-red); }
    .db-pill.is-inactive { background:#f1f5f9; color:#64748b; }
    .db-pill.is-none { background:#f8fafc; color:#94a3b8; border:1px dashed #cbd5e1; }
    .db-pill.is-none::before { display:none; }

    .hr-banner { display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap; background:#FEF4F9; border:1px solid #F8C6DD;
                 color:#13224F; border-radius:14px; padding:12px 16px; margin-bottom:14px; font-size:.9rem; }
    .hr-banner.is-amber { background:#fffbeb; border-color:#fde68a; color:#78350f; }
    .hr-banner form { margin:0; }

    .hr-card { background:#fff; border:1px solid var(--db-line); border-radius:14px; padding:16px; margin-bottom:14px; }
    .hr-card h2 { font-size:1rem; font-weight:800; color:var(--db-ink); margin:0 0 12px; display:flex; align-items:center; gap:8px; }
    .hr-card h2 i { color:var(--db-blue); }
    .hr-dl { display:grid; grid-template-columns:140px 1fr; gap:8px 12px; margin:0; font-size:.9rem; }
    .hr-dl dt { color:var(--db-muted); font-weight:600; }
    .hr-dl dd { margin:0; color:var(--db-ink); word-break:break-word; }

    .hr-mini { width:100%; border-collapse:collapse; font-size:.86rem; }
    .hr-mini th { font-size:.68rem; text-transform:uppercase; letter-spacing:.06em; color:var(--db-muted); padding:8px; border-bottom:1px solid var(--db-line); text-align:left; white-space:nowrap; }
    .hr-mini td { padding:9px 8px; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
    .hr-mini .n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .hr-mini tfoot td { font-weight:800; border-top:2px solid var(--db-line); }

    /* modals */
    .hr-modal .modal-content { border-radius:16px; border:0; }
    .hr-modal .modal-header { border-bottom:1px solid var(--db-line, #e2e8f0); }
    .hr-modal .form-label { font-weight:600; font-size:.85rem; color:#334155; }
    .hr-modal .form-control, .hr-modal .form-select { border-radius:10px; height:42px; }
    .hr-modal textarea.form-control { height:auto; }
    .hr-due-box { background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:10px 14px; display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap; font-size:.88rem; margin-bottom:14px; }
    .hr-due-box b { font-variant-numeric:tabular-nums; }
    .hr-quick { display:flex; gap:6px; flex-wrap:wrap; margin-top:6px; }
    .hr-modal button.hr-quick-btn { border:1px solid #cbd5e1; background:#fff; border-radius:99px; font-size:.78rem; padding:3px 10px; color:#334155; }
    .hr-modal button.hr-quick-btn:hover { background:#FEF4F9; border-color:#93c5fd; }
    .hr-net-preview { font-size:.9rem; background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; border-radius:10px; padding:8px 12px; margin-top:10px; }
    .hr-net-preview.is-bad { background:#fef2f2; border-color:#fecaca; color:#991b1b; }
    .hr-paylist { list-style:none; padding:0; margin:0 0 12px; font-size:.84rem; }
    .hr-paylist li { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:6px 0; border-bottom:1px dashed #e2e8f0; }
    .hr-paylist form { margin:0; }
    .hr-paylist button { border:0; background:transparent; color:#b91c1c; font-size:.8rem; }

    /* Phones / narrow: each row becomes a card */
    @media (max-width: 767px) {
        .db-page .hr-table thead { display:none; }
        .db-page .hr-table, .db-page .hr-table tbody { display:block; }
        .db-page .hr-table { table-layout:auto; }
        .db-page .hr-table tbody tr { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:8px 10px; padding:12px; border-top:1px solid #f1f5f9; }
        .db-page .hr-table tbody td { display:block; padding:0 !important; border:0; width:auto !important; }
        .db-page .hr-table td.hr-td-main { grid-column:1; }
        .db-page .hr-table td.hr-td-status { grid-column:2; grid-row:1; text-align:right; }
        .db-page .hr-table td.hr-td-wide { grid-column:1 / -1; }
        .db-page .hr-table td[data-label]::before { content:attr(data-label); display:block; font-size:.66rem; font-weight:700; text-transform:uppercase;
                                                    letter-spacing:.06em; color:var(--db-muted); margin-bottom:2px; }
        .db-page .hr-table .db-actions { justify-content:flex-start; flex-wrap:wrap; }
        .db-page .hr-table .db-actions .is-collect { flex:1 1 auto; }
        .db-page .hr-table .db-avatar { display:none; }
        .db-page .hr-table td.hr-empty { grid-column:1 / -1; }
        .db-page .hr-table tfoot { display:none; }
        .hr-dl { grid-template-columns:110px 1fr; }
        .hr-month { width:100%; justify-content:space-between; }
        .hr-month input { flex:1 1 auto; width:auto; min-width:0; text-align:center; }
        .db-page .hr-table .db-actions form { display:inline-flex; }
        .db-page .db-head-actions { width:100%; }
        .db-page .db-head-actions .db-hbtn { flex:1 1 auto; justify-content:center; }
        .db-page .hr-mini-wrap { overflow-x:auto; }
    }
</style>

{{-- Styles for the Bills list (/due-bills). Class prefix "db-". Scoped selectors on purpose: the layout's
     global .btn rules and style.css's ".table-responsive table {min-width:800px}" would otherwise win. --}}
<style>
    .db-page { --db-ink:#0f172a; --db-muted:#64748b; --db-line:#e2e8f0; --db-soft:#f8fafc;
               --db-blue:#E5267B; --db-green:#059669; --db-red:#dc2626; --db-amber:#b45309; }

    /* Header */
    .db-head { display:flex; align-items:flex-end; justify-content:space-between; gap:12px 16px; flex-wrap:wrap; margin-bottom:18px; }
    .db-head h1 { font-size:1.45rem; font-weight:800; color:var(--db-ink); margin:0; display:flex; align-items:center; gap:10px; }
    .db-head h1 i { color:var(--db-blue); }
    .db-head p { margin:4px 0 0; color:var(--db-muted); font-size:.9rem; }
    .db-head-actions { display:flex; gap:8px; flex-wrap:wrap; }
    .db-page a.db-hbtn, .db-page button.db-hbtn {
        display:inline-flex; align-items:center; gap:8px; height:40px; padding:0 14px; border-radius:10px;
        font-weight:600; font-size:.88rem; text-decoration:none; border:1px solid var(--db-line);
        background:#fff; color:#334155; transition:background .15s, border-color .15s, box-shadow .15s; transform:none;
    }
    .db-page a.db-hbtn:hover { background:var(--db-soft); border-color:#cbd5e1; color:var(--db-ink); }
    .db-page a.db-hbtn.is-primary { background:var(--db-blue); border-color:var(--db-blue); color:#fff; box-shadow:0 4px 10px -4px rgba(229, 38, 123,.6); }
    .db-page a.db-hbtn.is-primary:hover { background:#C21766; }
    .db-page a.db-hbtn.is-accent { background:#ecfdf5; border-color:#a7f3d0; color:#047857; }
    .db-page a.db-hbtn.is-accent:hover { background:#d1fae5; }

    /* Summary cards (each one is also a filter) */
    .db-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:14px; margin-bottom:16px; }
    @media (max-width: 1199px) { .db-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    @media (max-width: 575px)  { .db-kpis { gap:8px; } .db-kpi { padding:10px 12px; } .db-kpi-value { font-size:1.15rem; }
                                 .db-kpi-label { font-size:.64rem; } .db-kpi-sub { font-size:.72rem; } .db-head h1 { font-size:1.25rem; } }
    .db-kpi { text-align:left; width:100%; background:#fff; border:1px solid var(--db-line); border-radius:14px; padding:14px 16px;
              display:flex; flex-direction:column; gap:4px; cursor:pointer; position:relative; transition:border-color .15s, box-shadow .15s;
              color:inherit; text-decoration:none; }
    .db-kpi:hover { border-color:#cbd5e1; box-shadow:0 8px 20px -12px rgba(15,23,42,.35); color:inherit; }
    .db-kpi.is-active { border-color:var(--db-kpi, var(--db-blue)); box-shadow:0 0 0 3px color-mix(in srgb, var(--db-kpi, #E5267B) 18%, transparent); }
    .db-kpi-label { font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--db-muted); display:flex; align-items:center; gap:7px; }
    .db-kpi-label i { color:var(--db-kpi, var(--db-blue)); }
    .db-kpi-value { font-size:1.5rem; font-weight:800; color:var(--db-ink); line-height:1.2; font-variant-numeric:tabular-nums; }
    .db-kpi-sub { font-size:.8rem; color:var(--db-muted); }
    .db-kpi-bar { height:6px; background:#eef2f7; border-radius:99px; overflow:hidden; margin-top:4px; }
    .db-kpi-bar span { display:block; height:100%; background:var(--db-green); border-radius:99px; transition:width .4s; }

    /* Search & filter hub */
    .db-hub { background:#fff; border:1px solid var(--db-line); border-radius:14px; padding:14px; margin-bottom:14px; }
    .db-toolbar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
    .db-search { position:relative; flex:1 1 300px; min-width:0; }
    .db-search input { height:44px; width:100%; border-radius:12px; border:1.5px solid #cbd5e1; background:var(--db-soft);
                       padding:0 40px 0 42px; font-size:.92rem; outline:none; transition:border-color .15s, box-shadow .15s, background .15s; }
    .db-search input:focus { background:#fff; border-color:var(--db-blue); box-shadow:0 0 0 4px rgba(229, 38, 123,.14); }
    .db-search > i { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:var(--db-blue); pointer-events:none; }
    .db-search-clear { position:absolute; right:8px; top:50%; transform:translateY(-50%); border:0; background:transparent; color:#94a3b8; padding:6px; border-radius:50%; line-height:1; }
    .db-search-clear:hover { color:#475569; }
    .db-select { position:relative; flex:0 0 auto; }
    .db-select > i { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--db-muted); pointer-events:none; font-size:.85rem; }
    .db-select select { height:44px; border-radius:12px; border:1.5px solid #cbd5e1; padding:0 34px 0 36px; font-size:.88rem; background-color:#fff; min-width:170px; }
    .db-select select:focus { border-color:var(--db-blue); box-shadow:0 0 0 4px rgba(229, 38, 123,.14); outline:none; }
    .db-select select.is-set { border-color:var(--db-blue); background-color:#FEF4F9; color:#C21766; font-weight:600; }
    @media (max-width: 767px) { .db-select { flex:1 1 45%; } .db-select select { width:100%; min-width:0; } }

    .db-chips { display:flex; gap:6px; flex-wrap:wrap; margin-top:12px; }
    .db-page button.db-chip { border-radius:999px; padding:6px 13px; font-size:.82rem; font-weight:600; line-height:1.2; background:var(--db-soft);
               color:#475569; border:1px solid var(--db-line); display:inline-flex; align-items:center; gap:7px; cursor:pointer; white-space:nowrap; transform:none; }
    .db-page button.db-chip:hover { background:#eef2f7; color:var(--db-ink); }
    .db-page button.db-chip.is-active { background:var(--db-ink); border-color:var(--db-ink); color:#fff; }
    @media (max-width: 575px) { .db-chips { flex-wrap:nowrap; overflow-x:auto; margin-left:-14px; margin-right:-14px; padding:0 14px 4px; scrollbar-width:none; }
                                .db-chips::-webkit-scrollbar { display:none; } }
    .db-chip-n { font-size:.72rem; font-weight:700; padding:1px 7px; border-radius:99px; background:#e2e8f0; color:#334155; font-variant-numeric:tabular-nums; }
    .db-chip.is-active .db-chip-n { background:rgba(255,255,255,.2); color:#fff; }
    .db-chip-dot { width:8px; height:8px; border-radius:50%; flex-shrink:0; }

    .db-summary { display:flex; align-items:center; gap:8px 14px; flex-wrap:wrap; margin-top:12px; font-size:.85rem; color:var(--db-muted); }
    .db-summary strong { color:var(--db-ink); }
    .db-page button.db-clear { border:0; background:transparent; color:var(--db-blue); font-weight:600; font-size:.84rem; padding:2px 4px; }
    .db-page button.db-clear:hover { text-decoration:underline; }

    /* Table */
    .db-table-card { background:#fff; border:1px solid var(--db-line); border-radius:14px; overflow:hidden; }
    .db-table-card .table-responsive table { min-width:0; }
    table.db-table { width:100% !important; margin:0 !important; border-collapse:collapse !important; table-layout:fixed; }
    table.db-table thead th { background:var(--db-soft); color:var(--db-muted); font-size:.7rem; font-weight:700; text-transform:uppercase;
                              letter-spacing:.06em; padding:11px 12px !important; border-bottom:1px solid var(--db-line) !important; white-space:nowrap; }
    table.db-table thead th::before, table.db-table thead th::after { display:none !important; }
    table.db-table tbody td { padding:12px !important; border-top:1px solid #f1f5f9; vertical-align:middle; color:#334155; font-size:.9rem; box-sizing:border-box; }
    table.db-table tbody tr:hover td { background:#fbfdff; }
    table.db-table tbody tr.is-selected td { background:#FEF4F9; }
    table.db-table tbody tr.is-flash td { animation:dbFlash 1.6s ease-out; }
    @keyframes dbFlash { from { background:#dcfce7; } to { background:transparent; } }
    table.db-table th, table.db-table td { box-sizing:border-box; }
    .db-col-check { width:44px; } .db-col-client { width:auto; } .db-col-month { width:170px; }
    .db-col-money { width:175px; } .db-col-status { width:118px; } .db-col-actions { width:218px; }
    @media (min-width: 1500px) { .db-col-month { width:200px; } .db-col-money { width:210px; } }

    .db-check { width:18px; height:18px; cursor:pointer; accent-color:var(--db-blue); vertical-align:middle; }

    .db-client { display:flex; gap:10px; align-items:center; min-width:0; }
    .db-avatar { width:36px; height:36px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center;
                 font-weight:700; font-size:.9rem; background:#FDECF4; color:#A3125A; }
    .db-avatar.is-inactive { background:#fee2e2; color:#991b1b; }
    .db-client-body { min-width:0; }
    .db-client-name { font-weight:700; color:var(--db-ink); text-decoration:none; display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .db-client-name:hover { color:var(--db-blue); text-decoration:underline; }
    .db-client-meta { display:flex; gap:4px 10px; flex-wrap:wrap; font-size:.78rem; color:var(--db-muted); margin-top:2px; align-items:center; }
    /* two lines at most; the rest is in the tooltip */
    .db-client-address { font-size:.78rem; line-height:1.35; color:var(--db-muted); margin-top:3px; overflow:hidden; overflow-wrap:anywhere;
                         display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; }
    .db-client-meta a { color:inherit; text-decoration:none; }
    .db-client-meta a:hover { color:var(--db-blue); }
    .db-page button.db-id { border:0; background:#f1f5f9; color:#334155; font-weight:700; font-size:.74rem; border-radius:6px; padding:1px 7px;
                            display:inline-flex; gap:5px; align-items:center; cursor:pointer; transform:none; }
    .db-page button.db-id:hover { background:#e2e8f0; }
    .db-page button.db-id i { font-size:.65rem; opacity:.6; }
    .db-tag { font-size:.7rem; font-weight:700; padding:1px 7px; border-radius:6px; background:#fef3c7; color:#92400e; }

    .db-month { font-weight:700; color:var(--db-ink); }
    .db-due { font-size:.78rem; margin-top:2px; color:var(--db-muted); }
    .db-due.is-late { color:var(--db-red); font-weight:600; }
    .db-due.is-soon { color:var(--db-amber); font-weight:600; }

    .db-money { font-variant-numeric:tabular-nums; }
    .db-money-top { display:flex; justify-content:space-between; gap:8px; align-items:baseline; }
    .db-money-due { font-weight:800; color:var(--db-red); font-size:.98rem; }
    .db-money-due.is-zero { color:var(--db-green); }
    .db-money-of { font-size:.76rem; color:var(--db-muted); white-space:nowrap; }
    .db-bar { height:5px; background:#eef2f7; border-radius:99px; overflow:hidden; margin-top:6px; }
    .db-bar span { display:block; height:100%; background:var(--db-green); border-radius:99px; }

    .db-pill { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; font-weight:700; padding:4px 10px; border-radius:99px; white-space:nowrap; }
    .db-pill::before { content:''; width:7px; height:7px; border-radius:50%; background:currentColor; }
    .db-pill.is-paid { background:#dcfce7; color:#166534; }
    .db-pill.is-partial { background:#fef3c7; color:#92400e; }
    .db-pill.is-unpaid { background:#fee2e2; color:#991b1b; }
    .db-pill.is-overdue { background:#991b1b; color:#fff; }
    .db-reminded { display:block; font-size:.72rem; color:var(--db-muted); margin-top:4px; }

    .db-actions { display:flex; gap:6px; justify-content:flex-end; align-items:center; }
    .db-page .db-actions button.db-act, .db-page .db-actions a.db-act {
        height:34px; min-width:34px; padding:0 10px; border-radius:9px; border:1px solid var(--db-line); background:#fff; color:#475569;
        display:inline-flex; align-items:center; justify-content:center; gap:6px; font-size:.82rem; font-weight:600; text-decoration:none;
        cursor:pointer; transition:background .15s, border-color .15s, color .15s; transform:none; box-shadow:none;
    }
    .db-page .db-actions .db-act:hover { background:var(--db-soft); color:var(--db-ink); border-color:#cbd5e1; }
    .db-page .db-actions button.db-act.is-collect { background:var(--db-green); border-color:var(--db-green); color:#fff; padding:0 12px; width:auto; flex:0 0 auto; }
    .db-page .db-actions button.db-act.is-collect:hover { background:#047857; }
    .db-page .db-actions .db-act:disabled { opacity:.45; cursor:not-allowed; }
    .db-actions .dropdown-menu { font-size:.88rem; border-radius:10px; box-shadow:0 12px 28px -10px rgba(15,23,42,.35); border-color:var(--db-line); }
    .db-actions .dropdown-item { display:flex; gap:10px; align-items:center; padding:7px 14px; }
    .db-actions .dropdown-item i { width:16px; text-align:center; }

    /* DataTables chrome */
    .db-foot { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:12px 14px; border-top:1px solid var(--db-line); }
    .db-foot .dataTables_info { padding:0 !important; font-size:.84rem; color:var(--db-muted); }
    .db-foot .dataTables_length select { border-radius:8px; margin:0 6px; }
    .db-foot .dataTables_paginate { padding:0 !important; }
    .db-foot .pagination { margin:0; gap:4px; flex-wrap:wrap; }
    .db-foot .dataTables_paginate { max-width:100%; }
    @media (max-width: 575px) { .db-foot { justify-content:center; } .db-foot .page-link { min-width:30px; padding:4px 8px; } }
    .db-foot .page-link { border-radius:8px !important; min-width:34px; text-align:center; color:#334155; border-color:var(--db-line); }
    .db-foot .page-item.active .page-link { background:var(--db-blue) !important; border-color:var(--db-blue) !important; color:#fff !important; }
    .db-foot .page-item.disabled .page-link { color:#cbd5e1; }
    .db-table-card .dataTables_processing { top:60px !important; border-radius:10px; box-shadow:0 8px 24px -10px rgba(15,23,42,.4); border:1px solid var(--db-line); }

    .db-empty { text-align:center; padding:46px 16px; color:var(--db-muted); }
    .db-empty i { font-size:2rem; color:#cbd5e1; margin-bottom:10px; display:block; }
    .db-empty strong { display:block; color:var(--db-ink); font-size:1rem; margin-bottom:4px; }

    /* Selection bar */
    .db-bulk { position:fixed; left:50%; bottom:22px; transform:translate(-50%, 140%); z-index:1040; background:var(--db-ink); color:#fff;
               border-radius:14px; padding:10px 12px 10px 18px; display:flex; align-items:center; gap:12px; box-shadow:0 18px 40px -12px rgba(15,23,42,.6);
               transition:transform .25s ease, opacity .2s, visibility .2s; max-width:calc(100vw - 24px); flex-wrap:wrap;
               opacity:0; visibility:hidden; }
    .db-bulk.is-on { transform:translate(-50%, 0); opacity:1; visibility:visible; }
    .db-bulk-text { font-size:.9rem; }
    .db-bulk-text strong { font-variant-numeric:tabular-nums; }
    .db-bulk.db-page button { height:36px; border-radius:9px; border:0; padding:0 14px; font-weight:600; font-size:.85rem; display:inline-flex; gap:8px; align-items:center; transform:none; }
    .db-bulk.db-page .is-remind { background:#f97316; color:#fff; }
    .db-bulk.db-page .is-remind:hover { background:#ea580c; }
    .db-bulk.db-page .is-clear { background:rgba(255,255,255,.12); color:#fff; }

    /* Cards instead of a table when the list is narrow (class set by JS from the card's own width) */
    .db-table-card.is-cards table.db-table thead { display:none; }
    .db-table-card.is-cards table.db-table, .db-table-card.is-cards table.db-table tbody { display:block; }
    .db-table-card.is-cards table.db-table tbody tr { display:grid; grid-template-columns:26px minmax(0,1fr) auto; grid-template-areas:
        "check client status" "check month month" "check money money" "check actions actions"; gap:8px 10px; padding:12px; border-top:1px solid #f1f5f9; }
    .db-table-card.is-cards table.db-table tbody td { display:block; padding:0 !important; border:0; width:auto !important; }
    .db-table-card.is-cards td.db-td-check { grid-area:check; padding-top:8px !important; }
    .db-table-card.is-cards td.db-td-client { grid-area:client; min-width:0; }
    .db-table-card.is-cards td.db-td-status { grid-area:status; text-align:right; }
    .db-table-card.is-cards td.db-td-month { grid-area:month; }
    .db-table-card.is-cards td.db-td-money { grid-area:money; }
    .db-table-card.is-cards td.db-td-actions { grid-area:actions; }
    .db-table-card.is-cards .db-actions { justify-content:flex-start; flex-wrap:wrap; }
    .db-table-card.is-cards .db-actions .is-collect { flex:1 1 auto; }
    .db-table-card.is-cards tr td.dataTables_empty { grid-column:1 / -1; }
    .db-table-card.is-cards .db-reminded { display:none; }
    .db-table-card.is-cards .db-avatar { display:none; }
    /* no tooltip on a phone, so the whole address is shown */
    .db-table-card.is-cards .db-client-address { display:block; }
</style>

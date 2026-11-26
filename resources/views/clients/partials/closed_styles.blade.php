<style>
        :root {
            --crm-navy:   #1e293b;
            --crm-blue:   #E5267B;
            --crm-indigo: #C21766;
            --crm-success:#10b981;
            --crm-warning:#f59e0b;
            --crm-danger: #ef4444;
            --crm-ink:    #0f172a;
            --crm-muted:  #64748b;
            --crm-line:   #e2e8f0;
            --crm-soft:   #f8fafc;
            --crm-radius: 12px;
            --crm-shadow: 0 1px 2px rgba(15,23,42,.04), 0 8px 24px rgba(15,23,42,.06);
        }

        .page-title-heading {
            font-size: 1.55rem;
            font-weight: 700;
            color: var(--crm-ink);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            letter-spacing: -0.01em;
        }
        .page-title-icon {
            width: 40px; height: 40px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #C21766 0%, #E5267B 100%);
            color: #fff;
            font-size: 1rem;
            box-shadow: 0 4px 12px rgba(194, 23, 102,.25);
        }
        .page-subtitle {
            color: var(--crm-muted);
            font-size: 0.85rem;
            margin: 4px 0 0 52px;
        }
        .btn-back {
            background: #fff;
            border: 1px solid var(--crm-line);
            color: var(--crm-ink);
            padding: 8px 14px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .15s ease;
        }
        .btn-back:hover { background: var(--crm-soft); color: var(--crm-blue); border-color: #cbd5e1; }
        .btn-refresh {
            background: #fff;
            border: 1px solid var(--crm-line);
            color: var(--crm-muted);
            width: 38px; height: 38px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all .15s ease;
        }
        .btn-refresh:hover { background: var(--crm-soft); color: var(--crm-blue); }
        .btn-refresh.is-spinning i { animation: crm-spin 0.7s linear; }
        @keyframes crm-spin { to { transform: rotate(360deg); } }
        .pro-modal {
            border: 0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(15,23,42,.20);
        }
        .pro-modal-header {
            padding: 18px 22px;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 14px;
            position: relative;
        }
        .pro-modal-header-info    { background: linear-gradient(135deg, #F0478F 0%, #E5267B 100%); }
        .pro-modal-header-warning { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
        .pro-modal-icon {
            width: 42px; height: 42px;
            border-radius: 10px;
            background: rgba(255,255,255,.18);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }
        .pro-modal-title {
            font-size: 1.05rem;
            font-weight: 700;
            margin: 0;
            letter-spacing: -0.01em;
        }
        .pro-modal-sub { font-size: 0.78rem; margin: 2px 0 0; opacity: .85; }
        .pro-modal-close {
            position: absolute;
            top: 12px; right: 12px;
            background: rgba(255,255,255,.15);
            border: 0;
            color: #fff;
            width: 30px; height: 30px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background .15s ease;
        }
        .pro-modal-close:hover { background: rgba(255,255,255,.28); }
        .pro-modal-body { padding: 22px; }
        .pro-form-group { margin-bottom: 16px; }
        .pro-form-label {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .4px;
            color: var(--crm-muted);
            margin-bottom: 6px;
        }
        .pro-form-control {
            width: 100%;
            background: #fff;
            border: 1px solid var(--crm-line);
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 0.88rem;
            color: var(--crm-ink);
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .pro-form-control:focus {
            border-color: var(--crm-blue);
            box-shadow: 0 0 0 3px rgba(229, 38, 123,.12);
            outline: none;
        }
        .pro-form-control[readonly] {
            background: var(--crm-soft);
            color: var(--crm-ink);
            font-weight: 600;
        }
        .pro-modal-footer {
            padding: 14px 22px;
            background: var(--crm-soft);
            border-top: 1px solid var(--crm-line);
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn-pro-secondary {
            background: #fff;
            border: 1px solid var(--crm-line);
            color: var(--crm-muted);
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all .15s ease;
        }
        .btn-pro-secondary:hover { background: var(--crm-soft); color: var(--crm-ink); }
        .btn-pro-info, .btn-pro-warning {
            color: #fff;
            border: 0;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all .15s ease;
        }
        .btn-pro-info    { background: linear-gradient(135deg,#F0478F,#E5267B); box-shadow: 0 4px 10px rgba(229, 38, 123,.25); }
        .btn-pro-warning { background: linear-gradient(135deg,#f59e0b,#d97706); box-shadow: 0 4px 10px rgba(245,158,11,.25); }
        .btn-pro-info:hover, .btn-pro-warning:hover { transform: translateY(-1px); }

        .mr-1 { margin-right: 6px; }

        /* ───────────── KPI cards: live, and each one is a filter ───────────── */
        .kpi-band {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        .kpi-band .db-kpi-card { cursor: pointer; user-select: none; }
        .kpi-band .db-kpi-card.is-active { border-color: var(--kpi-accent); box-shadow: 0 0 0 3px var(--kpi-soft); }
        .db-kpi-value small { font-size: .9rem; font-weight: 700; color: #94a3b8; }
        .cx-kpi-sub { display: block; font-size: .74rem; font-weight: 600; color: var(--crm-muted); margin-top: 2px; }
        .cx-kpi-bar { display: block; height: 5px; border-radius: 3px; background: rgba(148,163,184,.25); margin-top: 6px; overflow: hidden; }
        .cx-kpi-bar > span { display: block; height: 100%; border-radius: 3px; background: var(--kpi-accent); transition: width .5s ease; }

        /* ───────────── Filter chips: live counts ───────────── */
        .chip-btn .cl-count {
            min-width: 20px;
            padding: 0 7px;
            border-radius: 999px;
            background: rgba(15,23,42,.08);
            font-size: .72rem;
            font-weight: 700;
            line-height: 1.5;
            text-align: center;
        }
        .chip-btn.active .cl-count { background: rgba(255,255,255,.26); }

        /* ───────────── The table ───────────── */
        /* fixed column widths: the Client column takes what is left (>= 240px whenever the table is shown, see is-cards) */
        table.cx-table { table-layout: fixed; }
        table.cx-table th, table.cx-table td { box-sizing: border-box; }
        table.cx-table th.c-select  { width: 40px; }
        table.cx-table th.c-contact { width: 156px; }
        table.cx-table th.c-cable, table.cx-table th.c-onu { width: 160px; }
        table.cx-table th.c-money   { width: 125px; white-space: normal; }
        table.cx-table th.c-closed  { width: 92px; }
        table.cx-table th.c-actions { width: 130px; }
        table.cx-table > thead > tr > th, table.cx-table > tbody > tr > td { padding-left: 10px; padding-right: 10px; }
        table.cx-table th.c-cable i, table.cx-table th.c-onu i, table.cx-table th.c-money i { margin-right: 4px; }
        .cx-table .cl-address { max-width: 125px; }
        #closed-clients > tbody > tr.is-overdue > td:first-child { box-shadow: inset 3px 0 0 #ef4444; }
        #closed-clients > tbody > tr.is-done > td:first-child { box-shadow: inset 3px 0 0 #34d399; }
        #closed-clients_processing { top: 92px !important; }

        /* equipment cell */
        .cx-eq { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; min-width: 0; }
        /* the table header names the column; a card has no header, so the label is shown there */
        .cx-eq-label { display: none; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #94a3b8; }
        .cx-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px 3px 8px;
            border: 0;
            border-radius: 999px;
            font: inherit;
            font-size: .74rem;
            font-weight: 700;
            line-height: 1.4;
            white-space: nowrap;
            cursor: pointer;
            transition: filter .12s;
        }
        .cx-pill:hover { filter: brightness(.96); }
        .cx-pill:focus-visible { outline: 2px solid #E5267B; outline-offset: 2px; }
        .cx-pill-pen { font-size: .6rem; opacity: .35; margin-left: 1px; }
        .cx-pill:hover .cx-pill-pen { opacity: .8; }
        .cx-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .cx-pill-returned { background: #dcfce7; color: #15803d; }
        .cx-pill-pending  { background: #fef3c7; color: #b45309; }
        .cx-pill-overdue  { background: #fee2e2; color: #b91c1c; }
        .cx-pill-own      { background: #f1f5f9; color: #64748b; }
        .cx-eq-note {
            max-width: 125px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: .72rem;
            color: #94a3b8;
        }
        .cx-eq-overdue .cx-eq-note { color: #ef4444; font-weight: 600; }
        .cx-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 8px;
            border: 1px solid #dbe3ec;
            border-radius: 8px;
            background: #ffffff;
            color: #475569;
            font-size: .72rem;
            font-weight: 700;
            line-height: 1.35;
            cursor: pointer;
            white-space: nowrap;
            transition: background .12s, color .12s, border-color .12s;
        }
        .cx-btn:hover { background: #f1f5f9; color: #0f172a; }
        .cx-btn:focus-visible { outline: 2px solid #E5267B; outline-offset: 2px; }
        .cx-btn-ok    { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
        .cx-btn-ok:hover { background: #d1fae5; color: #065f46; }
        .cx-btn-undo  { color: #b45309; border-color: #fde68a; background: #fffbeb; }
        .cx-btn-undo:hover { background: #fef3c7; color: #92400e; }
        .cx-btn-warn  { color: #b45309; border-color: #fcd34d; background: #fffbeb; padding: 1px 8px; }
        .cx-btn-info  { color: #0e7490; border-color: #a5f3fc; background: #ecfeff; padding: 1px 8px; }

        /* money cell */
        .cx-money { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; }
        .cx-money-row { display: flex; align-items: flex-start; flex-direction: column; gap: 3px; }

        /* closed cell */
        .cx-closed { line-height: 1.25; white-space: nowrap; }
        .cx-closed-date { display: block; font-weight: 700; font-size: .84rem; color: #1e293b; font-variant-numeric: tabular-nums; }
        .cx-closed-rel { display: block; font-size: .74rem; color: #94a3b8; }

        /* row actions (the layout's global .btn rules out-rank plain classes: stay under .cl-actions) */
        .cl-actions .cx-restore { color: #047857; border-color: #a7f3d0; background: #ecfdf5; font-weight: 700; border-radius: 9px 0 0 9px !important; }
        .cl-actions .cx-restore:hover { background: #d1fae5; color: #065f46; }

        /* floating bar buttons */
        .cx-selbtn-cable   { background: linear-gradient(135deg, #E5267B, #F0478F); }
        .cx-selbtn-onu     { background: linear-gradient(135deg, #7c3aed, #8b5cf6); }
        .cx-selbtn-restore { background: linear-gradient(135deg, #059669, #10b981); }
        .cx-short { display: none; }

        /* ───────────── Narrow: every client is a card (list_styles.blade.php sets is-cards on the table card) ───────────── */
        .cl-table-card.is-cards #closed-clients > tbody > tr[id^="client-"] {
            grid-template-columns: 36px minmax(0, 1fr) minmax(0, 1fr);
            grid-template-areas:
                "sel   client  client"
                ".     closed  closed"
                ".     contact contact"
                ".     cable   onu"
                ".     money   money"
                ".     actions actions";
        }
        .cl-table-card.is-cards #closed-clients > tbody > tr.is-overdue { border-left: 4px solid #ef4444; }
        .cl-table-card.is-cards #closed-clients > tbody > tr.is-done { border-left: 4px solid #34d399; }
        .cl-table-card.is-cards #closed-clients td.c-closed  { grid-area: closed; }
        .cl-table-card.is-cards #closed-clients td.c-cable   { grid-area: cable; }
        .cl-table-card.is-cards #closed-clients td.c-onu     { grid-area: onu; }
        .cl-table-card.is-cards #closed-clients td.c-money   { grid-area: money; }
        .cl-table-card.is-cards #closed-clients td.c-cable,
        .cl-table-card.is-cards #closed-clients td.c-onu {
            padding: 8px 10px !important;
            border-radius: 10px;
            background: #f8fafc !important;
        }
        .cl-table-card.is-cards #closed-clients td.c-money:has(.cl-none) { display: none; }
        .cl-table-card.is-cards .cx-closed { display: flex; align-items: baseline; flex-wrap: wrap; gap: 4px 8px; white-space: normal; }
        .cl-table-card.is-cards .cx-closed-date, .cl-table-card.is-cards .cx-closed-rel { display: inline; }
        .cl-table-card.is-cards .cx-closed-date::before { content: 'Closed '; font-weight: 600; color: #94a3b8; }
        .cl-table-card.is-cards .cx-eq-note { max-width: none; white-space: normal; }
        .cl-table-card.is-cards .cx-money { flex-direction: row; flex-wrap: wrap; gap: 8px 14px; }
        .cl-table-card.is-cards .cx-money-row { flex-direction: row; align-items: center; gap: 6px; }
        .cl-table-card.is-cards .cx-eq-label { display: block; }

        @media (max-width: 767.98px) {
            /* the five KPI cards must not push the list a screen away on a phone */
            .kpi-band { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
            .kpi-band .db-kpi-card:last-child { grid-column: 1 / -1; }
            .kpi-band .db-kpi-card { padding: 10px 12px; }
            .kpi-band .db-kpi-icon { display: none; }
            .kpi-band .db-kpi-value { font-size: 1.3rem; }
            .kpi-band .db-kpi-label { font-size: .66rem; }
            .cx-kpi-sub { font-size: .68rem; }
            .page-title-heading { font-size: 1.25rem; }
            .cx-long { display: none !important; }
            .cx-short { display: inline !important; }
            .cl-selbar .cl-selbtn { padding: 9px 10px; gap: 5px; font-size: .8rem; }
            .cl-selbar .cl-selbtn span { display: inline; }
            .cl-selbar .cl-selbtn .cx-long { display: none !important; }
            .cl-selbar { gap: 6px; padding: 9px 10px 9px 14px; }
        }

        @media (max-width: 768px) {
            .page-subtitle { margin-left: 0; }
        }
</style>

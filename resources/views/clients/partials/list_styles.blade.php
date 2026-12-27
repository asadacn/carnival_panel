{{-- Styles for the Clients list (/clients): search + filter hub, table, mobile cards, selection bar.
     Class prefix "cl-" = clients list. The row cells themselves come from clients/partials/row/*. --}}
<style>
    /* ───────────── Search & filter hub ───────────── */
    .cl-hub {
        border-radius: 14px;
        background: #ffffff;
        border: 1px solid #e2e8f0 !important;
    }
    .cl-toolbar {
        display: flex;
        gap: 10px;
        align-items: center;
        flex-wrap: wrap;
    }
    .cl-search {
        position: relative;
        flex: 1 1 320px;
        min-width: 0;
    }
    .cl-search .form-control {
        height: 44px;
        border-radius: 12px;
        border: 1.5px solid #cbd5e1;
        padding: 0 78px 0 42px !important;
        font-size: 0.92rem;
        box-shadow: none;
        background: #f8fafc;
        transition: border-color .15s, box-shadow .15s, background .15s;
    }
    .cl-search .form-control:focus {
        background: #ffffff;
        border-color: #E5267B;
        box-shadow: 0 0 0 4px rgba(229, 38, 123, .14);
    }
    .cl-search-icon {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #E5267B;
        pointer-events: none;
    }
    .cl-search-clear {
        position: absolute;
        right: 40px;
        top: 50%;
        transform: translateY(-50%);
        border: 0;
        background: transparent;
        color: #94a3b8;
        padding: 6px;
        line-height: 1;
        border-radius: 50%;
    }
    .cl-search-clear:hover { color: #475569; }
    .cl-kbd {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        font-size: .72rem;
        line-height: 1;
        padding: 4px 7px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #64748b;
        pointer-events: none;
    }
    .cl-search .form-control:focus ~ .cl-kbd { opacity: 0; }

    .cl-sort {
        position: relative;
        flex: 0 0 auto;
    }
    .cl-sort i {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        pointer-events: none;
        font-size: .85rem;
    }
    .cl-sort .form-select {
        height: 44px;
        border-radius: 12px;
        border: 1.5px solid #cbd5e1;
        padding-left: 36px !important;
        font-size: .88rem;
        min-width: 210px;
        background-color: #ffffff;
        box-shadow: none;
    }
    .cl-sort .form-select:focus {
        border-color: #E5267B;
        box-shadow: 0 0 0 4px rgba(229, 38, 123, .14);
    }

    /* Chips, grouped by what they filter */
    .cl-chips {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px 18px;
        margin-top: 12px;
    }
    .cl-chip-group {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .cl-chip-label {
        font-size: .68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: #94a3b8;
        margin-right: 2px;
    }
    .chip-btn {
        border-radius: 999px;
        padding: 5px 13px;
        font-size: .8rem;
        font-weight: 600;
        line-height: 1.25;
        background: #f8fafc;
        color: #475569;
        border: 1px solid #e2e8f0;
        transition: background .15s, color .15s, border-color .15s, box-shadow .15s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        white-space: nowrap;
    }
    .chip-btn:hover {
        background: #eef2f7;
        color: #0f172a;
        border-color: #cbd5e1;
    }
    .chip-btn:focus-visible { outline: 2px solid #E5267B; outline-offset: 2px; }
    .chip-btn.active {
        background: #E5267B;
        color: #ffffff;
        border-color: #E5267B;
        box-shadow: 0 3px 10px rgba(229, 38, 123, .28);
    }
    .chip-btn.active i { color: #ffffff !important; }
    .chip-btn-all.active { background: #0f172a; border-color: #0f172a; box-shadow: 0 3px 10px rgba(15, 23, 42, .25); }

    /* "83 clients · Active × · Has due ×    Clear" line */
    .cl-summary {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px 8px;
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px dashed #e2e8f0;
        font-size: .84rem;
        color: #64748b;
        min-height: 36px;
    }
    .cl-summary-count { color: #0f172a; font-weight: 700; margin-right: 2px; }
    #cl-summary-tokens { display: contents; }
    .cl-token {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 6px 3px 10px;
        border-radius: 999px;
        background: #FEF4F9;
        color: #C21766;
        font-weight: 600;
        font-size: .76rem;
        border: 1px solid #F8C6DD;
    }
    .cl-token button {
        border: 0;
        background: transparent;
        color: inherit;
        padding: 0 4px;
        line-height: 1;
        font-size: .95rem;
        opacity: .7;
    }
    .cl-token button:hover { opacity: 1; }
    .cl-clear-all {
        margin-left: auto;
        border: 0;
        background: transparent;
        color: #dc2626;
        font-weight: 600;
        font-size: .82rem;
        padding: 4px 8px;
        border-radius: 8px;
    }
    .cl-clear-all:hover { background: #fef2f2; }

    /* ───────────── Table card ───────────── */
    .cl-table-card {
        border-radius: 14px;
        border: 1px solid #e2e8f0 !important;
        overflow: hidden;
        position: relative;
    }
    .cl-table-card .card-body { padding: 0 !important; }
    .cl-table-wrap { overflow-x: auto; }

    /* thin loading bar on top of the card while a page / search is being fetched */
    .cl-loadbar {
        position: absolute;
        left: 0; right: 0; top: 0;
        height: 3px;
        background: transparent;
        overflow: hidden;
        z-index: 5;
        opacity: 0;
        transition: opacity .15s;
        pointer-events: none;
    }
    .cl-loadbar::before {
        content: '';
        position: absolute;
        top: 0; bottom: 0; left: -40%;
        width: 40%;
        background: linear-gradient(90deg, transparent, #E5267B, transparent);
        animation: cl-load 1s ease-in-out infinite;
    }
    @keyframes cl-load { to { left: 100%; } }
    .cl-table-card.is-loading .cl-loadbar { opacity: 1; }
    .cl-table-card.is-loading #clients tbody, .cl-table-card.is-loading #closed-clients tbody { opacity: .5; transition: opacity .15s; }
    .cl-table-card.is-loading #clients tbody tr, .cl-table-card.is-loading #closed-clients tbody tr { pointer-events: none; }
    /* the plugin's "Loading…" pill (styled for every table in layouts/app): keep it near the top of the rows,
       so it is on screen even when a long list is being reloaded */
    #clients_processing, #closed-clients_processing { top: 92px !important; }

    table.cl-table {
        margin: 0 !important;
        border-collapse: separate;
        border-spacing: 0;
        color: #1e293b;
    }
    table.cl-table > thead > tr > th {
        background: #f8fafc;
        color: #64748b;
        font-size: .7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        padding: 11px 12px;
        border-top: 0;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    table.cl-table > thead > tr > th.sorting_asc,
    table.cl-table > thead > tr > th.sorting_desc { color: #E5267B; }
    table.cl-table > tbody > tr > td {
        padding: 11px 12px;
        vertical-align: middle;
        border-top: 0;
        border-bottom: 1px solid #eef2f7;
        background: #ffffff;
        --bs-table-bg: transparent;
        --bs-table-accent-bg: transparent;
        box-shadow: none;
    }
    table.cl-table > tbody > tr:hover > td { background: #f8fafc; }
    table.cl-table > tbody > tr.is-selected > td { background: #eef4ff; }
    table.cl-table > tbody > tr.is-expired > td:first-child { box-shadow: inset 3px 0 0 #f87171; }
    table.cl-table > tbody > tr.is-closed > td { color: #64748b; }
    table.cl-table > tbody > tr.is-closed .cl-name { color: #475569; }
    table.cl-table td.c-select, table.cl-table th.c-select { width: 40px; padding: 11px 0 11px 10px; }
    /* narrow columns shrink to their content, so the Client and Contact columns get the room */
    table.cl-table th.c-package, table.cl-table th.c-validity, table.cl-table th.c-status,
    table.cl-table th.c-due, table.cl-table th.c-actions { width: 1%; white-space: nowrap; }
    table.cl-table th.c-actions { text-align: right; }
    table.cl-table td.c-due, table.cl-table th.c-due { text-align: right; }
    table.cl-table td.c-note { max-width: 230px; }

    /* sort arrows: the plugin's own, restyled to be quiet */
    table.cl-table.dataTable > thead > tr > th.sorting:before,
    table.cl-table.dataTable > thead > tr > th.sorting_asc:before,
    table.cl-table.dataTable > thead > tr > th.sorting_desc:before,
    table.cl-table.dataTable > thead > tr > th.sorting:after,
    table.cl-table.dataTable > thead > tr > th.sorting_asc:after,
    table.cl-table.dataTable > thead > tr > th.sorting_desc:after { font-size: .72rem; }
    table.cl-table th.c-select.sorting_disabled,
    table.cl-table th.c-actions.sorting_disabled { background-image: none; }

    /* checkbox: big hit area */
    .cl-check {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        margin: -4px 0;
        cursor: pointer;
        border-radius: 8px;
    }
    .cl-check:hover { background: #eef2f7; }
    .cl-check .form-check-input,
    #cl-select-all {
        width: 1.12rem;
        height: 1.12rem;
        margin: 0;
        cursor: pointer;
        border-color: #94a3b8;
    }

    /* Client cell */
    .cl-client { min-width: 0; line-height: 1.3; }
    .cl-name-row { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 6px; }
    .cl-name {
        font-weight: 700;
        font-size: .93rem;
        color: #0f172a;
        text-decoration: none;
        overflow-wrap: anywhere;
    }
    .cl-name:hover { color: #E5267B; text-decoration: underline; }
    .cl-tag {
        font-size: .64rem;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 999px;
        text-transform: uppercase;
        letter-spacing: .03em;
        white-space: nowrap;
    }
    .cl-tag-info { background: #cffafe; color: #0e7490; }
    .cl-tag-ok { background: #dcfce7; color: #166534; }
    .cl-sub {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 2px 6px;
        margin-top: 2px;
        font-size: .78rem;
        color: #64748b;
    }
    .cl-username { color: #E5267B; text-decoration: none; font-weight: 600; font-variant-numeric: tabular-nums; }
    .cl-username:hover { text-decoration: underline; }
    /* the ID opens the client in the ISP panel (ISP Settings > Client panel link) */
    .cl-username.is-panel-link i { font-size: .58rem; margin-left: 4px; opacity: .5; vertical-align: 1px; transition: opacity .15s ease; }
    .cl-username.is-panel-link:hover i { opacity: 1; }
    .cl-copy {
        border: 0;
        background: transparent;
        color: #94a3b8;
        padding: 2px 5px;
        border-radius: 6px;
        line-height: 1;
        font-size: .78rem;
        transition: color .12s, background .12s;
    }
    .cl-copy:hover { color: #E5267B; background: #FEF4F9; }
    .cl-copy.is-done { color: #16a34a; }
    .cl-isp {
        font-size: .64rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        padding: 1px 7px;
        border-radius: 5px;
        background: #f1f5f9;
        color: #475569;
    }
    .cl-isp-carnival { background: #FDECF4; color: #C21766; }
    .cl-isp-bijoy { background: #cffafe; color: #0e7490; }
    .cl-pkg-inline { display: none; color: #94a3b8; font-weight: 500; }

    /* Contact: the phone number, and where the client lives */
    .cl-contact { min-width: 0; }
    .cl-phone-row { display: flex; align-items: center; gap: 2px; white-space: nowrap; }
    .cl-phone { color: #1e293b; text-decoration: none; font-weight: 600; font-variant-numeric: tabular-nums; font-size: .86rem; }
    .cl-phone i { color: #16a34a; font-size: .68rem; margin-right: 6px; }
    .cl-phone:hover { color: #E5267B; text-decoration: underline; }
    .cl-phone-second { font-weight: 500; font-size: .76rem; color: #64748b; }
    .cl-address {
        margin-top: 2px;
        font-size: .76rem;
        color: #94a3b8;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 180px;
    }
    .cl-address i { font-size: .68rem; margin-right: 5px; }
    .cl-none { color: #cbd5e1; font-size: .8rem; }
    td.c-package { font-size: .85rem; color: #334155; }

    /* Validity */
    .cl-valid { line-height: 1.25; white-space: nowrap; }
    .cl-valid-date { display: block; font-weight: 700; font-size: .86rem; color: #1e293b; font-variant-numeric: tabular-nums; }
    .cl-valid-rel { display: block; font-size: .74rem; color: #94a3b8; }
    .cl-valid-expired .cl-valid-date { color: #dc2626; }
    .cl-valid-expired .cl-valid-rel { color: #ef4444; font-weight: 600; }
    .cl-valid-soon .cl-valid-date { color: #b45309; }
    .cl-valid-soon .cl-valid-rel { color: #d97706; font-weight: 600; }

    /* Status */
    .cl-status {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: .74rem;
        font-weight: 700;
        padding: 3px 10px 3px 8px;
        border-radius: 999px;
        white-space: nowrap;
        background: #f1f5f9;
        color: #475569;
    }
    .cl-status::before {
        content: '';
        width: 6px; height: 6px;
        border-radius: 50%;
        background: currentColor;
    }
    .cl-st-active { background: #dcfce7; color: #15803d; }
    .cl-st-expired { background: #fee2e2; color: #b91c1c; }
    .cl-st-registered { background: #FDECF4; color: #C21766; }
    .cl-st-closed { background: #e2e8f0; color: #334155; margin-top: 3px; }
    td.c-status .cl-status + .cl-status { margin-left: 4px; }

    /* Due */
    .cl-due { display: flex; flex-direction: column; align-items: flex-end; gap: 3px; }
    .cl-due-amt {
        font-weight: 800;
        font-size: .92rem;
        color: #b91c1c;
        background: #fef2f2;
        border: 1px solid #fecaca;
        padding: 2px 9px;
        border-radius: 8px;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }
    .cl-due-ok { color: #16a34a; font-weight: 600; font-size: .84rem; white-space: nowrap; }
    .cl-due-ok i { font-size: .72rem; }
    .cl-adv {
        font-size: .7rem;
        font-weight: 700;
        color: #0e7490;
        background: #cffafe;
        padding: 1px 8px;
        border-radius: 999px;
        white-space: nowrap;
    }

    /* Actions */
    td.c-actions { white-space: nowrap; text-align: right; }
    .cl-actions { position: relative; }
    .cl-actions .cl-btn {
        border: 1px solid #dbe3ec;
        background: #ffffff;
        color: #475569;
        padding: 6px 9px;
        font-size: .82rem;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        line-height: 1.2;
        transition: background .12s, color .12s, border-color .12s;
    }
    .cl-actions .cl-btn:hover { background: #f1f5f9; color: #0f172a; transform: none; }
    .cl-actions .cl-btn-pay { color: #047857; border-color: #a7f3d0; background: #ecfdf5; font-weight: 700; border-radius: 9px 0 0 9px !important; }
    .cl-actions .cl-btn-pay:hover { background: #d1fae5; color: #065f46; }
    .cl-actions .cl-btn-edit { color: #b45309; }
    .cl-actions .cl-btn-edit:hover { background: #fffbeb; color: #92400e; }
    .cl-actions .cl-btn-note { color: #0369a1; position: relative; }
    .cl-actions .cl-btn-note:hover { background: #f0f9ff; }
    .cl-actions .cl-btn-wa { color: #1FA855; }
    .cl-actions .cl-btn-wa i { font-size: 1rem; }
    .cl-actions .cl-btn-wa .cl-btn-text { display: none; }
    .cl-actions .cl-btn-wa:hover { background: #E9FBF0; color: #128C4A; }
    .cl-actions .cl-btn-more { border-radius: 0 9px 9px 0 !important; }
    .cl-actions .cl-btn-edit { display: none; }
    .cl-actions .cl-btn-edit .cl-btn-text { display: none; }
    .cl-badge {
        min-width: 17px;
        height: 17px;
        padding: 0 5px;
        border-radius: 999px;
        background: #E5267B;
        color: #ffffff;
        font-size: .66rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .cl-badge-inline { margin-left: 6px; }
    .cl-menu {
        font-size: .86rem;
        min-width: 210px;
        border-radius: 12px;
        padding: 6px;
        max-height: min(72vh, 560px);
        overflow-y: auto;
        z-index: 1060 !important;
        text-align: left;
    }
    .cl-menu .dropdown-item {
        border-radius: 8px;
        padding: 7px 10px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .cl-menu .dropdown-item i { width: 16px; text-align: center; }
    .cl-menu .dropdown-divider { margin: 5px 4px; }

    /* Footer: info · rows per page · pager */
    .cl-footer {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px 20px;
        padding: 12px 16px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .cl-info { color: #64748b; font-size: .84rem; margin-right: auto; }
    .cl-info .dataTables_info { padding: 0; font-size: inherit; color: inherit; }
    .cl-len .dataTables_length { margin: 0; }
    .cl-len label {
        display: flex; align-items: center; gap: 8px; margin: 0;
        font-size: .82rem; color: #64748b; white-space: nowrap;
    }
    .cl-len select {
        width: auto;
        display: inline-block;
        border-radius: 8px;
        border: 1.5px solid #cbd5e1;
        padding: 3px 26px 3px 10px;
        font-size: .84rem;
    }
    .cl-pager .dataTables_paginate { margin: 0; padding: 0; }
    .cl-pager .pagination { margin: 0; gap: 3px; flex-wrap: wrap; }
    .cl-pager .page-link {
        border-radius: 9px !important;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: .84rem;
        padding: 6px 12px;
    }
    .cl-pager .page-item.active .page-link { background: #E5267B; border-color: #E5267B; color: #ffffff; }
    .cl-pager .page-item.disabled .page-link { color: #cbd5e1; background: #f8fafc; }

    /* Empty state */
    .cl-empty { padding: 44px 16px; text-align: center; color: #64748b; }
    .cl-empty-icon { font-size: 2.2rem; color: #cbd5e1; margin-bottom: 8px; }
    .cl-empty-title { font-weight: 700; font-size: 1rem; color: #334155; margin-bottom: 2px; }
    .cl-empty .js-clear-all { display: none; margin-top: 12px; }
    .cl-has-filters .cl-empty .js-clear-all { display: inline-block; }
    #clients td.dataTables_empty, #closed-clients td.dataTables_empty { padding: 0; border-bottom: 0; background: #fff !important; }

    /* ───────────── Floating selection bar ───────────── */
    .cl-selbar {
        position: fixed;
        left: 50%;
        bottom: 22px;
        transform: translate(-50%, 24px);
        z-index: 1040;
        display: flex;
        align-items: center;
        gap: 8px 14px;
        padding: 9px 12px 9px 18px;
        border-radius: 16px;
        background: #0f172a;
        color: #ffffff;
        box-shadow: 0 18px 40px rgba(15, 23, 42, .38);
        opacity: 0;
        pointer-events: none;
        transition: opacity .18s ease, transform .18s ease;
        max-width: calc(100vw - 24px);
    }
    .cl-selbar.is-visible { opacity: 1; transform: translate(-50%, 0); pointer-events: auto; }
    .cl-selbar-count { font-weight: 700; font-size: .9rem; white-space: nowrap; }
    .cl-selbar-count i { color: #4ade80; margin-right: 6px; }
    .cl-selbar-actions { display: flex; align-items: center; gap: 8px; }
    .cl-selbtn {
        border: 0;
        border-radius: 11px;
        padding: 8px 14px;
        font-weight: 700;
        font-size: .84rem;
        color: #ffffff !important;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
    }
    .cl-selbtn-sms { background: linear-gradient(135deg, #d97706, #f59e0b); }
    .cl-selbtn-bill { background: linear-gradient(135deg, #dc2626, #ef4444); }
    .cl-selbtn:hover { filter: brightness(1.08); }
    .cl-selbar-clear {
        border: 0;
        background: transparent;
        color: #cbd5e1;
        font-size: .84rem;
        font-weight: 600;
        padding: 6px 8px;
        border-radius: 8px;
    }
    .cl-selbar-clear:hover { color: #ffffff; background: rgba(255, 255, 255, .1); }

    /* SMS modal: who is this going to? */
    .cl-sms-to {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 10px 12px;
        margin-bottom: 14px;
        border-radius: 10px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        font-size: .86rem;
    }
    .cl-sms-to i { color: #E5267B; margin-top: 3px; }
    .cl-sms-to-list { color: #64748b; font-size: .78rem; margin-top: 2px; }

    /* ───────────── Layout follows the width of the table card ─────────────
       list_scripts.blade.php sets these classes on .cl-table-card from the card's own width (the sidebar
       takes ~270px, so the window width alone says little):
         is-cards  < 960px   too narrow for a table: every client is a card (phone, tablet, small laptop + sidebar)
         is-wide   >= 1060px room for the Package column
         is-xwide  >= 1380px room for the latest-note column and the inline Edit button */
    th.c-note, td.c-note, th.c-package, td.c-package { display: none; }
    .cl-table-card.is-wide th.c-package, .cl-table-card.is-wide td.c-package { display: table-cell; }
    .cl-table-card.is-xwide th.c-note, .cl-table-card.is-xwide td.c-note { display: table-cell; }
    .cl-table-card:not(.is-wide) .cl-pkg-inline { display: inline; }
    .cl-table-card.is-xwide .cl-actions .cl-btn-edit { display: inline-flex; }

    /* ── cards ── */
    .cl-table-card.is-cards { border: 0 !important; background: transparent; overflow: visible; }
    .cl-table-card.is-cards .cl-table-wrap { overflow: visible; }
    .cl-table-card.is-cards .cl-loadbar { border-radius: 3px; }
    /* style.css gives every table inside .table-responsive a min-width of 800px on a phone; cards need none */
    .cl-table-card.is-cards table.cl-table { min-width: 0 !important; display: block; width: 100%; }
    .cl-table-card.is-cards table.cl-table thead { display: none; }
    .cl-table-card.is-cards table.cl-table > tbody {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
        gap: 10px;
        align-items: start;
    }
    .cl-table-card.is-cards table.cl-table > tbody > tr:not([id^="client-"]) { grid-column: 1 / -1; display: block; }
    .cl-table-card.is-cards table.cl-table > tbody > tr[id^="client-"] {
        display: grid;
        grid-template-columns: 36px minmax(0, 1fr) auto;
        grid-template-areas:
            "sel   client  status"
            ".     contact contact"
            ".     valid   due"
            ".     note    note"
            ".     actions actions";
        align-items: start;
        gap: 6px 6px;
        padding: 12px 12px 12px 8px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
    }
    .cl-table-card.is-cards table.cl-table > tbody > tr[id^="client-"].is-selected { border-color: #93c5fd; background: #f5f9ff; }
    .cl-table-card.is-cards table.cl-table > tbody > tr[id^="client-"].is-expired { border-left: 4px solid #f87171; }
    .cl-table-card.is-cards table.cl-table > tbody > tr[id^="client-"] > td {
        display: block;
        padding: 0;
        border: 0;
        background: transparent !important;
        box-shadow: none !important;
        max-width: none;
    }
    .cl-table-card.is-cards td.c-select { grid-area: sel; }
    .cl-table-card.is-cards td.c-client { grid-area: client; }
    .cl-table-card.is-cards td.c-package { display: none !important; }
    .cl-table-card.is-cards td.c-contact { grid-area: contact; }
    .cl-table-card.is-cards .cl-contact { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .cl-table-card.is-cards .cl-contact .cl-phone-row { padding: 3px 4px 3px 11px; border-radius: 999px; background: #f1f5f9; }
    .cl-table-card.is-cards .cl-contact .cl-address { max-width: none; white-space: normal; flex: 1 1 100%; margin: 0; }
    .cl-table-card.is-cards td.c-status { grid-area: status; display: flex !important; flex-direction: column; align-items: flex-end; gap: 4px; }
    .cl-table-card.is-cards td.c-status .cl-status + .cl-status { margin-left: 0; }
    .cl-table-card.is-cards td.c-validity { grid-area: valid; align-self: center; }
    .cl-table-card.is-cards td.c-due { grid-area: due; align-self: center; }
    .cl-table-card.is-cards td.c-note { grid-area: note; display: block !important; max-width: none; }
    .cl-table-card.is-cards td.c-note .lc-cell { max-width: none; background: #f8fafc; padding: 6px 8px; }
    .cl-table-card.is-cards td.c-note .lc-body { max-width: 100%; }
    .cl-table-card.is-cards td.c-note .cl-none { display: none; }
    .cl-table-card.is-cards td.c-actions { grid-area: actions; text-align: left; margin-top: 4px; }
    .cl-table-card.is-cards .cl-actions { display: flex; width: 100%; }
    .cl-table-card.is-cards .cl-actions .cl-btn { flex: 1 1 auto; justify-content: center; padding: 10px 6px !important; min-width: 0; font-size: .86rem; }
    .cl-table-card.is-cards .cl-actions .cl-btn-more { flex: 0 0 42px; }
    .cl-table-card.is-cards .cl-actions .cl-btn-note,
    .cl-table-card.is-cards .cl-actions .cl-btn-wa { flex: 0 0 46px; }
    .cl-table-card.is-cards .cl-actions .cl-btn-edit { display: inline-flex; border-radius: 0 !important; }
    .cl-table-card.is-cards .cl-actions .cl-btn-edit .cl-btn-text,
    .cl-table-card.is-cards .cl-actions .cl-btn-pay .cl-btn-text { display: inline; }
    .cl-table-card.is-cards .cl-valid-date, .cl-table-card.is-cards .cl-valid-rel { display: inline; }
    .cl-table-card.is-cards .cl-valid-rel { margin-left: 6px; }
    .cl-table-card.is-cards .cl-valid { white-space: normal; }
    .cl-table-card.is-cards .cl-due { flex-direction: row; align-items: center; justify-content: flex-end; flex-wrap: wrap; }
    .cl-table-card.is-cards .cl-footer { border: 1px solid #e2e8f0; border-radius: 14px; background: #ffffff; justify-content: center; }
    .cl-table-card.is-cards .cl-info { margin-right: 0; width: 100%; text-align: center; }
    .cl-table-card.is-cards .cl-len { order: 3; }
    .cl-table-card.is-cards #clients td.dataTables_empty, .cl-table-card.is-cards #closed-clients td.dataTables_empty { display: block; border-radius: 14px; border: 1px solid #e2e8f0; }

    /* ───────────── Phone ───────────── */
    @media (max-width: 767.98px) {
        .cl-hub .card-body { padding: 12px !important; }
        .cl-search { flex-basis: 100%; }
        .cl-sort { flex: 1 1 100%; }
        .cl-sort .form-select { width: 100%; min-width: 0; }
        .cl-chips {
            flex-wrap: nowrap;
            overflow-x: auto;
            margin: 12px -12px 0;
            padding: 2px 12px 6px;
            gap: 14px;
            scrollbar-width: none;
        }
        .cl-chips::-webkit-scrollbar { display: none; }
        .cl-chip-group { flex-wrap: nowrap; }
        .cl-chip-label { display: none; }
        .cl-summary { font-size: .8rem; }

        .cl-selbar { left: 12px; right: 12px; bottom: 12px; transform: translateY(24px); max-width: none; justify-content: space-between; border-radius: 16px; }
        .cl-selbar.is-visible { transform: translateY(0); }
        .cl-selbar-count span.cl-sel-word { display: none; }
        .cl-selbtn span { display: none; }
        .cl-selbtn { padding: 10px 14px; }
    }
    @media (max-width: 991.98px) {
        .cl-sort .form-select { min-width: 0; }
    }
</style>

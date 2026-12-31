<style>
    .tk-wrap { max-width: 1180px; margin: 0 auto; padding: 1.25rem 1rem 3rem; }
    .tk-muted { color: #6c757d; font-size: .85rem; }

    /* top bar */
    .tk-topbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
    .tk-title { display: flex; gap: .75rem; align-items: center; }
    .tk-title-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: #e0ecff; color: #0d6efd; font-size: 1.15rem; }
    .tk-title h4 { margin: 0; font-weight: 800; color: #0f172a; }
    .tk-actions { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
    .tk-notify { display: inline-flex; flex-wrap: wrap; gap: .3rem .9rem; align-items: center; background: #fff; border: 1px solid #e2e8f0; border-radius: 999px; padding: .3rem .95rem; font-size: .82rem; font-weight: 600; color: #475569; }
    .tk-notify .form-check { margin: 0; min-height: 0; display: flex; align-items: center; gap: .4rem; }
    .tk-notify .form-check-input { margin: 0; cursor: pointer; }
    .tk-notify label { cursor: pointer; margin: 0; }

    /* status chips (they are also the filters) */
    .tk-chips { display: flex; gap: .5rem; overflow-x: auto; padding-bottom: .4rem; margin-bottom: .8rem; }
    .tk-chip { border: 1px solid #dbe3ee; background: #fff; color: #475569; border-radius: 999px; padding: .38rem .85rem; font-weight: 600; font-size: .85rem; white-space: nowrap; cursor: pointer; display: inline-flex; gap: .45rem; align-items: center; transition: all .15s; }
    .tk-chip:hover { border-color: #93b4f0; color: #0d6efd; }
    .tk-chip b { background: #eef2f7; border-radius: 999px; padding: .02rem .5rem; font-size: .76rem; color: #334155; }
    .tk-chip.active { background: #0d6efd; border-color: #0d6efd; color: #fff; }
    .tk-chip.active b { background: rgba(255, 255, 255, .25); color: #fff; }
    .tk-chip.warn b { background: #fef3c7; color: #92400e; }
    .tk-chip.danger b { background: #fee2e2; color: #b91c1c; }
    .tk-chip.active.warn b, .tk-chip.active.danger b { background: rgba(255, 255, 255, .25); color: #fff; }

    /* filters */
    .tk-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .8rem; }
    .tk-search { position: relative; flex: 1 1 260px; min-width: 220px; }
    .tk-search i.fa-search { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: .85rem; }
    /* the panel theme styles .form-control with a higher specificity, so this needs !important to keep the icon clear of the text */
    .tk-wrap .tk-search input.form-control { padding-left: 2.4rem !important; padding-right: 2.2rem !important; border-radius: 999px; }
    .tk-search .tk-clear { position: absolute; right: .35rem; top: 50%; transform: translateY(-50%); border: 0; background: transparent; color: #94a3b8; width: 28px; height: 28px; border-radius: 50%; }
    .tk-search .tk-clear:hover { color: #dc3545; background: #f1f5f9; }
    .tk-filters .form-select { width: auto; border-radius: 999px; }
    .tk-count { font-size: .82rem; color: #64748b; margin: 0 0 .6rem .25rem; }

    /* create form */
    .tk-create { background: #fff; border: 1px solid #cfe0ff; border-radius: 16px; box-shadow: 0 8px 28px rgba(13, 110, 253, .08); padding: 1.1rem 1.25rem 1.25rem; margin-bottom: 1.1rem; }
    .tk-create h5 { font-weight: 800; margin: 0; }
    .tk-create .form-label { font-size: .8rem; font-weight: 700; color: #475569; margin-bottom: .25rem; }
    .tk-results { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin-top: .25rem; background: #fff; border: 1px solid #dbe3ee; border-radius: 12px; box-shadow: 0 12px 30px rgba(15, 23, 42, .12); overflow: hidden; max-height: 330px; overflow-y: auto; }
    .tk-result { display: flex; gap: .7rem; align-items: center; width: 100%; text-align: left; border: 0; background: #fff; padding: .55rem .8rem; border-bottom: 1px solid #f1f5f9; }
    .tk-result:hover { background: #f0f6ff; }
    /* complain type: a list you can type in */
    .tk-combo { position: relative; }
    .tk-wrap .tk-combo input.form-control { padding-right: 2.6rem !important; text-overflow: ellipsis; }
    .tk-combo > i { position: absolute; right: 1.1rem; top: 50%; transform: translateY(-50%); color: #64748b; font-size: .75rem; pointer-events: none; }
    .tk-combo.open > i { transform: translateY(-50%) rotate(180deg); }
    .tk-combo [hidden] { display: none !important; }
    .tk-opt { padding: .6rem 1rem; cursor: pointer; color: #1e293b; border-bottom: 1px solid #f1f5f9; }
    .tk-opt.on { background: #eaf2ff; }
    .tk-opt[aria-selected="true"] { font-weight: 700; color: #C21766; }
    .tk-opt mark { padding: 0; background: #fde68a; color: inherit; border-radius: 3px; }
    .tk-avatar { width: 36px; height: 36px; border-radius: 50%; background: #0d6efd; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; flex: 0 0 auto; }
    .tk-picked { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: .65rem .8rem; display: flex; gap: .7rem; align-items: center; }
    .tk-dup { background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: .65rem .85rem; font-size: .85rem; margin-top: .6rem; }
    .tk-dup button { border: 0; background: transparent; padding: 0; color: #b45309; font-weight: 700; text-decoration: underline; }
    .tk-prio { display: inline-flex; border: 1px solid #dbe3ee; border-radius: 999px; overflow: hidden; }
    .tk-prio button { border: 0; background: #fff; padding: .4rem 1.05rem; font-weight: 700; font-size: .85rem; color: #64748b; }
    .tk-prio button + button { border-left: 1px solid #dbe3ee; }
    .tk-prio button.on.low { background: #64748b; color: #fff; }
    .tk-prio button.on.medium { background: #f59e0b; color: #fff; }
    .tk-prio button.on.high { background: #dc3545; color: #fff; }

    /* ticket card */
    .tk-card { position: relative; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: .85rem 1rem .8rem 1.25rem; margin-bottom: .7rem; box-shadow: 0 1px 3px rgba(15, 23, 42, .05); transition: box-shadow .15s, border-color .15s; }
    .tk-card:hover { border-color: #c7d7f0; box-shadow: 0 6px 18px rgba(15, 23, 42, .07); }
    .tk-card::before { content: ''; position: absolute; left: 0; top: 10px; bottom: 10px; width: 4px; border-radius: 0 4px 4px 0; background: #94a3b8; }
    .tk-card.s-pending::before { background: #f59e0b; }
    .tk-card.s-progress::before { background: #E5267B; }
    .tk-card.s-closed::before { background: #10b981; }
    .tk-card.overdue { border-color: #fecaca; background: #fffafa; }
    .tk-card.overdue::before { background: #dc3545; }
    .tk-flash { animation: tkFlash 2.6s ease-out 1; }
    @keyframes tkFlash { 0% { box-shadow: 0 0 0 4px rgba(13, 110, 253, .45); } 100% { box-shadow: 0 1px 3px rgba(15, 23, 42, .05); } }

    .tk-head { display: flex; flex-wrap: wrap; gap: .5rem .75rem; align-items: center; }
    .tk-id { font-weight: 800; color: #0d6efd; font-size: 1.02rem; }
    .tk-client { display: flex; gap: .4rem; align-items: baseline; flex-wrap: wrap; min-width: 0; }
    .tk-client-name { font-weight: 800; color: #1e293b; text-decoration: none; }
    .tk-client-name:hover { color: #0d6efd; }
    .tk-badges { margin-left: auto; display: flex; gap: .35rem; align-items: center; flex-wrap: wrap; }
    .tk-badges .badge { font-weight: 700; padding: .38em .6em; border-radius: .5rem; }
    .tk-st-pending { background: #fef3c7; color: #92400e; }
    .tk-st-progress { background: #FDECF4; color: #A3125A; }
    .tk-st-closed { background: #d1fae5; color: #065f46; }

    .tk-meta { display: flex; flex-wrap: wrap; gap: .25rem 1rem; margin-top: .35rem; font-size: .84rem; color: #64748b; align-items: center; }
    .tk-meta a { color: #475569; text-decoration: none; font-weight: 600; }
    .tk-meta a:hover { color: #0d6efd; }
    .tk-meta i { width: 14px; text-align: center; margin-right: .2rem; color: #94a3b8; }
    .tk-type { background: #eef4ff; color: #C21766; border-radius: 999px; padding: .1rem .65rem; font-weight: 700; font-size: .78rem; }
    .tk-type i { color: #60a5fa; }
    .tk-desc { margin-top: .45rem; font-size: .88rem; color: #475569; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; white-space: pre-line; }

    .tk-foot { display: flex; flex-wrap: wrap; gap: .5rem .75rem; align-items: center; justify-content: space-between; margin-top: .65rem; padding-top: .6rem; border-top: 1px dashed #e2e8f0; }
    .tk-foot-left { display: flex; flex-wrap: wrap; gap: .3rem .7rem; align-items: center; font-size: .86rem; min-width: 0; }
    .tk-foot-right { display: flex; gap: .4rem; align-items: center; flex-wrap: wrap; }
    .tk-tech b { color: #1e293b; }
    .tk-tech a { color: #64748b; text-decoration: none; }
    .tk-ok { color: #047857; font-weight: 600; }
    .tk-link { border: 0; background: transparent; padding: 0; color: #0d6efd; font-weight: 600; font-size: .82rem; }
    .tk-link:hover { text-decoration: underline; }
    .tk-assign { display: flex; gap: .35rem; align-items: center; }
    .tk-assign .form-select { min-width: 190px; border-radius: 999px; }
    .tk-foot .btn { border-radius: 999px; font-weight: 600; }
    .tk-foot .btn .badge { margin-left: .25rem; }

    /* history panel */
    .tk-kind { display: inline-flex; padding: 4px; border-radius: 999px; background: #f6f7fb; border: 1px solid #e6e8f1; margin-bottom: 1rem; flex-wrap: wrap; }
    .tk-kind button { border: 0; background: transparent; border-radius: 999px; padding: .5rem 1rem; font-weight: 700; font-size: .88rem; color: #5a6482; }
    .tk-kind button.on { background: #13224F; color: #fff; }
    .tk-nc-note { background: #fef7fb; border: 1px solid #f8c6dd; color: #7a1b4a; border-radius: 12px; padding: .6rem .8rem; font-size: .86rem; margin-bottom: .9rem; }
    .tk-type-new { background: #fdecf4 !important; color: #C21766 !important; font-weight: 700; }
    .tk-idpend { background: #fef1df; color: #b45309; font-weight: 700; }
    .tk-cid { margin-top: .55rem; display: flex; flex-wrap: wrap; gap: .5rem .8rem; align-items: center; background: #fffaf2; border: 1px dashed #f3c27a; border-radius: 12px; padding: .55rem .75rem; font-size: .86rem; color: #7c4a03; }
    .tk-cid.is-ok { background: #effaf4; border-color: #a9dfc3; color: #0e6b45; }
    .tk-cid-form { display: flex; gap: .4rem; flex: 1 1 260px; }
    .tk-cid-form input { flex: 1; min-width: 0; }
    .tk-supplies { margin-top: .65rem; background: #fef7fb; border: 1px solid #f8c6dd; border-radius: 12px; padding: .75rem .85rem; display: grid; gap: .4rem; }
    .tk-sup-form { display: flex; gap: .4rem; flex-wrap: wrap; }
    .tk-sup-form .form-select { flex: 1 1 260px; min-width: 0; }
    .tk-sup-qty { width: 90px; flex: 0 0 90px; }
    .tk-sup-row { display: flex; gap: .6rem; align-items: center; flex-wrap: wrap; font-size: .87rem; padding: .3rem 0; border-top: 1px solid #f6dbe8; }
    .tk-sup-row b { color: #C21766; min-width: 64px; }
    .tk-sup-row.is-returned { opacity: .55; text-decoration: line-through; }
    .tk-sup-row .tk-link { margin-left: auto; }
    .tk-history { margin-top: .65rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: .75rem .85rem; }
    .tk-note-form { display: flex; gap: .4rem; margin-bottom: .6rem; }
    .tk-note-form input { border-radius: 999px; }
    .tk-line { display: flex; gap: .65rem; padding: .35rem 0; border-top: 1px solid #eef2f7; }
    .tk-line:first-of-type { border-top: 0; }
    .tk-dot { width: 28px; height: 28px; border-radius: 50%; background: #64748b; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: .72rem; font-weight: 700; flex: 0 0 auto; }
    .tk-line .tk-what { font-weight: 700; color: #1e293b; font-size: .86rem; }
    .tk-line .tk-note { font-size: .85rem; color: #475569; white-space: pre-line; }

    .tk-empty { text-align: center; padding: 3rem 1rem; color: #64748b; background: #fff; border: 1px dashed #cbd5e1; border-radius: 16px; }
    .tk-empty i { font-size: 2rem; color: #cbd5e1; margin-bottom: .6rem; }

    /* toasts (added to <body> by the script, so they sit above SweetAlert popups too) */
    #tkToasts { position: fixed; top: 1rem; right: 1rem; z-index: 3000; display: flex; flex-direction: column; gap: .5rem; width: min(420px, calc(100vw - 2rem)); pointer-events: none; }
    .tk-toast { pointer-events: auto; display: flex; gap: .65rem; align-items: flex-start; background: #fff; border: 1px solid #e2e8f0; border-left-width: 5px; border-radius: 12px; box-shadow: 0 10px 30px rgba(15, 23, 42, .18); padding: .7rem .8rem; font-size: .88rem; color: #1e293b; animation: tkToastIn .22s ease-out; }
    .tk-toast.out { opacity: 0; transform: translateX(14px); transition: all .25s; }
    .tk-toast > i { margin-top: .15rem; font-size: 1.05rem; }
    .tk-toast-text { flex: 1; line-height: 1.4; }
    .tk-toast button { border: 0; background: transparent; font-size: 1.25rem; line-height: 1; color: #94a3b8; padding: 0 .1rem; }
    .tk-toast button:hover { color: #475569; }
    .tk-toast-success { border-left-color: #16a34a; } .tk-toast-success > i { color: #16a34a; }
    .tk-toast-info { border-left-color: #0ea5e9; } .tk-toast-info > i { color: #0ea5e9; }
    .tk-toast-warning { border-left-color: #f59e0b; background: #fffdf5; } .tk-toast-warning > i { color: #f59e0b; }
    .tk-toast-error { border-left-color: #dc2626; background: #fff8f8; } .tk-toast-error > i { color: #dc2626; }
    @keyframes tkToastIn { from { opacity: 0; transform: translateX(18px); } to { opacity: 1; transform: none; } }

    @media (max-width: 575px) {
        .tk-badges { margin-left: 0; width: 100%; }
        .tk-assign { width: 100%; }
        .tk-assign .form-select { flex: 1; min-width: 0; }
        .tk-foot-right { width: 100%; }
    }
    /* AI (Claude) helpers */
    .tk-ai-btn { display: inline-flex; align-items: center; gap: 7px; border: 0; border-radius: 999px; padding: 6px 14px; font-size: .8rem; font-weight: 700; color: #fff; background: linear-gradient(90deg, #7A4DE0, #E5267B); box-shadow: 0 10px 20px -12px rgba(229,38,123,.9); transition: transform .2s, opacity .2s; }
    .tk-ai-btn:hover { transform: translateY(-1px); }
    .tk-ai-btn[disabled] { opacity: .7; }
    .tk-ai-pick { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-top: 8px; padding: 9px 14px; border-radius: 14px; background: linear-gradient(90deg, rgba(122,77,224,.08), rgba(229,38,123,.08)); border: 1px solid rgba(122,77,224,.2); font-size: .84rem; animation: tkAiIn .35s ease both; }
    .tk-ai-pick > i { color: #7A4DE0; }
    .tk-ai-prio.is-high { color: #dc3545; } .tk-ai-prio.is-medium { color: #d97706; } .tk-ai-prio.is-low { color: #198754; }
    .tk-ai-sms { display: grid; gap: 6px; text-align: left; margin-top: 12px; }
    .tk-ai-sms label { font-size: .82rem; font-weight: 700; color: #475569; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
    .tk-ai-sms textarea { width: 100%; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px 12px; font-size: .92rem; font-family: "Hind Siliguri", inherit; }
    .tk-ai-sms small { color: #64748b; font-size: .76rem; }
    @keyframes tkAiIn { from { opacity: .001; transform: translateY(4px); } to { opacity: 1; transform: none; } }

    .tk-from-chat { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; padding: 11px 14px; border-radius: 14px; background: #EEF4FF; color: #13224F; }
    .tk-from-chat div { flex: 1; min-width: 0; overflow-wrap: anywhere; font-size: .88rem; }
    .tk-from-chat b, .tk-from-chat span { display: block; }
    .tk-from-chat a { flex: none; font-weight: 700; font-size: .85rem; }

    /* Clients who keep complaining */
    .tk-again { margin: 0 0 14px; border: 1px solid #F3D9A4; border-radius: 16px; background: #FFFAEE; }
    .tk-again summary { padding: 13px 16px; cursor: pointer; color: #6B4A00; font-size: .9rem; }
    .tk-again summary i { margin-right: 4px; }
    .tk-again ul { list-style: none; margin: 0; padding: 0 16px 8px; }
    .tk-again li { display: flex; align-items: flex-start; gap: 12px; padding: 10px 0; border-top: 1px solid #F3E6C8; }
    .tk-again li div { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .tk-again li a { font-weight: 700; color: #13224F; }
    .tk-again small { display: block; color: #6B5B3A; font-size: .8rem; line-height: 1.5; }
    .tk-again-n { flex: none; min-width: 34px; text-align: center; font-weight: 800; color: #B45309; }
    .tk-again button { flex: none; border: 1px solid #F3D9A4; background: #fff; color: #6B4A00; border-radius: 999px; padding: 4px 11px; font-size: .8rem; font-weight: 700; }

    /* Likely line outage banner */
    .tk-outage { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 14px; margin: 0 0 14px; padding: 14px 16px; border-radius: 16px; background: linear-gradient(90deg, #FFF1F0, #FFF7ED); border: 1px solid #FECACA; box-shadow: 0 12px 26px -22px rgba(224,72,63,.8); animation: tkAiIn .35s ease both; }
    .tk-outage-ic { width: 42px; height: 42px; flex: none; border-radius: 13px; display: grid; place-items: center; color: #fff; background: #E0483F; box-shadow: 0 0 0 0 rgba(224,72,63,.5); animation: tkPulse 1.8s infinite; }
    .tk-outage-txt { flex: 1 1 320px; display: grid; gap: 2px; }
    .tk-outage-txt b { color: #B42318; font-size: .98rem; }
    .tk-outage-txt span { color: #7A2E0E; font-size: .84rem; }
    .tk-outage-ids { display: flex; flex-wrap: wrap; gap: 6px; }
    .tk-outage-ids button { border: 1px solid #FECACA; background: #fff; color: #B42318; border-radius: 999px; padding: 4px 11px; font-size: .8rem; font-weight: 700; }
    .tk-outage-ids button:hover { background: #FEE4E2; }
    @keyframes tkPulse { 0% { box-shadow: 0 0 0 0 rgba(224,72,63,.5); } 70% { box-shadow: 0 0 0 12px rgba(224,72,63,0); } 100% { box-shadow: 0 0 0 0 rgba(224,72,63,0); } }
    @media (prefers-reduced-motion: reduce) { .tk-outage-ic { animation: none; } }
</style>

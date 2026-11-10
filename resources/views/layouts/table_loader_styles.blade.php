{{-- Loader for every DataTables list. Plain CSS, included inside the <style> block of layouts/app.blade.php.
     - the "processing" pill: gradient ring + text + a sliding progress line
     - while a table reloads, the rows behind it fade and blur a little
     - on the first load (or an empty table) shimmering skeleton rows fill the body (layouts/table_loader_scripts)
     The Stisla theme hid the pill's text (font-size:0) and painted a black spinner image: everything is reset here. --}}
        div.dataTables_wrapper div.dataTables_processing {
            background: rgba(255, 255, 255, .92) !important;
            background-image: none !important;
            -webkit-backdrop-filter: blur(8px) saturate(160%);
            backdrop-filter: blur(8px) saturate(160%);
            width: auto !important;
            height: auto !important;
            min-width: 0 !important;
            margin: 0 !important;
            padding: 11px 20px 13px 48px !important;
            border: 1px solid rgba(99, 102, 241, .16) !important;
            border-radius: 14px !important;
            box-shadow: 0 18px 40px -14px rgba(79, 70, 229, .35), 0 3px 10px rgba(15, 23, 42, .06) !important;
            color: #1e293b !important;
            font-size: .82rem !important;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: .01em;
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            z-index: 20;
            animation: dtLoaderIn .2s cubic-bezier(.2, .8, .2, 1);
        }

        /* gradient ring */
        div.dataTables_wrapper div.dataTables_processing::before {
            content: '';
            position: absolute;
            left: 17px;
            top: 50%;
            width: 20px;
            height: 20px;
            margin-top: -11px;
            border-radius: 50%;
            background: conic-gradient(from 90deg, rgba(99, 102, 241, 0) 0deg, rgba(99, 102, 241, .35) 120deg, #6366f1 260deg, #a855f7 360deg);
            -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 calc(100% - 2.5px));
            mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 calc(100% - 2.5px));
            animation: dtLoaderSpin .75s linear infinite;
        }

        /* sliding progress line along the bottom edge */
        div.dataTables_wrapper div.dataTables_processing::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            height: 2px;
            width: 40%;
            border-radius: 2px;
            background: linear-gradient(90deg, rgba(99, 102, 241, 0), #6366f1, #a855f7, rgba(168, 85, 247, 0));
            animation: dtLoaderSlide 1.1s ease-in-out infinite;
        }

        /* our ring replaces any spinner icon or dots put inside by a page or a newer DataTables */
        div.dataTables_wrapper div.dataTables_processing > div,
        div.dataTables_wrapper div.dataTables_processing .fa-spinner { display: none !important; }

        /* rows behind the pill while a table reloads */
        .dataTables_wrapper.dt-loading table.dataTable > tbody > tr:not(.dt-skel) {
            opacity: .45;
            filter: blur(.6px) saturate(.6);
            pointer-events: none;
            transition: opacity .15s ease, filter .15s ease;
        }

        /* skeleton rows (first load / empty table) */
        table.dataTable > tbody > tr.dt-skel > td {
            padding: 15px 12px !important;
            border-bottom: 1px solid #f1f5f9 !important;
            background: transparent !important;
            box-shadow: none !important;
            vertical-align: middle;
        }
        table.dataTable > tbody > tr.dt-skel:hover > td { background: transparent !important; }
        .dt-skel-bar {
            display: block;
            height: 11px;
            border-radius: 6px;
            background: linear-gradient(90deg, #e6ebf3 0%, #e6ebf3 35%, #f5f7fb 50%, #e6ebf3 65%, #e6ebf3 100%);
            background-size: 300% 100%;
            animation: dtShimmer 1.4s ease-in-out infinite;
        }
        .dt-skel-bar + .dt-skel-bar { margin-top: 7px; height: 8px; opacity: .8; }
        .dt-skel-dot { width: 16px; height: 16px; border-radius: 5px; }
        /* card-shaped skeleton (lists shown as cards on a phone) */
        table.dataTable > tbody > tr.dt-skel-card { display: block; }
        table.dataTable > tbody > tr.dt-skel-card > td { display: block; padding: 0 !important; border: 0 !important; }
        .dt-skel-box {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 14px 12px;
            display: flex; flex-direction: column; gap: 10px; margin-bottom: 10px;
        }
        .dt-skel-head { display: flex; align-items: flex-start; gap: 10px; }
        .dt-skel-grow { flex: 1; min-width: 0; }
        .dt-skel-pill { width: 56px; height: 18px !important; border-radius: 999px; margin-top: 0 !important; }
        .dt-skel-foot { display: flex; gap: 8px; }
        .dt-skel-foot .dt-skel-bar { flex: 1; height: 32px; border-radius: 10px; margin-top: 0; opacity: 1; }
        /* the clients lists fade their rows while loading: skeleton rows stay crisp */
        .cl-table-card.is-loading tbody:has(> tr.dt-skel) { opacity: 1 !important; }

        @keyframes dtLoaderSpin  { to { transform: rotate(360deg); } }
        @keyframes dtLoaderIn    { from { opacity: 0; } to { opacity: 1; } }
        @keyframes dtLoaderSlide { from { left: -40%; } to { left: 100%; } }
        @keyframes dtShimmer     { from { background-position: 100% 0; } to { background-position: 0 0; } }

        @media (prefers-reduced-motion: reduce) {
            div.dataTables_wrapper div.dataTables_processing::before { animation-duration: 2s; }
            div.dataTables_wrapper div.dataTables_processing::after,
            .dt-skel-bar { animation: none; }
        }

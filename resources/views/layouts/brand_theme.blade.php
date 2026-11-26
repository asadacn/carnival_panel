{{-- Carnival brand theme for the whole panel (same palette and type as the public landing page).
     Included at the END of the <style> block in layouts/app.blade.php, so this file is plain CSS
     and wins over the layout's older indigo defaults. Page-specific styles stay as they are. --}}
        :root {
            --cv-ink: #0F1B3D;
            --cv-navy: #13224F;
            --cv-muted: #5A6482;
            --cv-line: #E6E8F1;
            --cv-soft: #F6F7FB;
            --cv-brand: #E5267B;
            --cv-brand-d: #C21766;
            --cv-brand-soft: #FDECF4;
            --cv-orange: #F7931E;
            --cv-sky: #1E6FD9;
            --navbar-accent: #E5267B;
        }

        body {
            font-family: "Plus Jakarta Sans", "Hind Siliguri", "Segoe UI", system-ui, sans-serif;
            background: var(--cv-soft);
            color: var(--cv-ink);
            -webkit-font-smoothing: antialiased;
        }
        .main-content h1, .main-content h2, .main-content h3, .section-page-header h1 {
            font-family: "Outfit", "Hind Siliguri", "Segoe UI", system-ui, sans-serif;
            letter-spacing: -0.01em;
        }

        /* sidebar */
        .main-sidebar { background: #fff; border-right: 1px solid var(--cv-line); box-shadow: none; }
        .main-sidebar .sidebar-brand { border-bottom: 1px solid var(--cv-line); }
        #sidebar-wrapper .sidebar-menu .menu-header {
            font-family: "Plus Jakarta Sans", sans-serif; font-weight: 800; font-size: 10.5px;
            letter-spacing: .12em; color: #9AA2BD !important;
        }
        #sidebar-wrapper .sidebar-menu .menu-item-featured > a { color: var(--cv-ink); }
        #sidebar-wrapper .sidebar-menu .menu-item-featured > a i { color: #8A92AD; transition: color .2s; }
        #sidebar-wrapper .sidebar-menu .menu-item-featured > a:hover { background: var(--cv-soft); }
        #sidebar-wrapper .sidebar-menu .menu-item-featured > a:hover i { color: var(--cv-brand); }
        #sidebar-wrapper .sidebar-menu .menu-item-featured.active > a {
            background: var(--cv-brand-soft);
            border: 1px solid #F8C6DD;
            box-shadow: none;
            color: var(--cv-brand-d);
        }
        #sidebar-wrapper .sidebar-menu .menu-item-featured.active > a i,
        #sidebar-wrapper .sidebar-menu .menu-item-featured.active > a span { color: var(--cv-brand-d); }
        #sidebar-wrapper .sidebar-menu .menu-item-featured .dropdown-menu li.active > a,
        #sidebar-wrapper .sidebar-menu .menu-item-featured .dropdown-menu li.active > a i { color: var(--cv-brand) !important; font-weight: 700; }
        #sidebar-wrapper .sidebar-menu .menu-item-featured .dropdown-menu li a:hover { background: var(--cv-soft); }

        /* navbar */
        .main-navbar { border-bottom-color: var(--cv-line); }

        /* buttons and links that used the old indigo / blue gradient */
        .btn-primary, .btn-create, .btn-filter {
            background: var(--cv-brand) !important;
            border-color: var(--cv-brand) !important;
            color: #fff !important;
            box-shadow: 0 10px 22px -12px rgba(229, 38, 123, .85) !important;
        }
        .btn-primary:hover, .btn-create:hover, .btn-filter:hover {
            background: var(--cv-brand-d) !important;
            border-color: var(--cv-brand-d) !important;
            color: #fff !important;
        }
        .btn-report {
            background: var(--cv-navy) !important;
            box-shadow: 0 10px 22px -12px rgba(19, 34, 79, .8) !important;
        }
        .btn-report:hover { background: #0a1638 !important; }
        .btn-primary:focus-visible, .btn-create:focus-visible { outline: 3px solid rgba(229, 38, 123, .35); outline-offset: 2px; }
        .hover-primary:hover { color: var(--cv-brand) !important; }

        /* form focus ring in brand colour */
        .form-control:focus, .form-select:focus {
            border-color: var(--cv-brand);
            box-shadow: 0 0 0 .22rem rgba(229, 38, 123, .14);
        }
        .form-check-input:checked { background-color: var(--cv-brand); border-color: var(--cv-brand); }
        .page-item.active .page-link { background-color: var(--cv-brand); border-color: var(--cv-brand); }
        .page-link { color: var(--cv-navy); }
        .nav-pills .nav-link.active { background-color: var(--cv-brand); }

        /* gentle scrollbar */
        * { scrollbar-color: #CDD2E3 transparent; }

        /* ─── Navy page band ─────────────────────────────────────────────────────────
           Add class "cv-band" to a page's header row (title + buttons) to get the same navy
           band as the dashboard. The bills / salary pages' .db-head and .gb-head get it too.
           No overflow clipping here, so dropdowns inside the band are not cut off. */
        .cv-band, .db-page .db-head, .gb-head {
            position: relative;
            background-color: var(--cv-navy) !important;
            background-image: radial-gradient(420px 230px at 0% 0%, rgba(229,38,123,.40), transparent 70%),
                              radial-gradient(380px 220px at 85% 150%, rgba(247,147,30,.30), transparent 70%) !important;
            border: 0 !important;
            border-radius: 20px !important;
            padding: 22px 24px !important;
            margin: 0 0 18px !important;
            color: #fff !important;
            display: flex; flex-wrap: wrap; gap: 14px 18px; align-items: center !important; justify-content: space-between;
            box-shadow: 0 20px 44px -30px rgba(15, 27, 61, .8) !important;
            animation: cvBandUp .45s cubic-bezier(.2,.7,.2,1) both;
        }
        @keyframes cvBandUp { from { opacity: .001; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { .cv-band, .db-page .db-head, .gb-head { animation: none; } }
        .cv-band::before, .cv-band::after { display: none !important; }
        .cv-band h1, .cv-band h2, .cv-band h3, .cv-band h4,
        .db-page .db-head h1, .gb-head h1 {
            color: #fff !important; -webkit-text-fill-color: #fff !important; background: none !important;
            font-family: "Outfit", "Hind Siliguri", system-ui, sans-serif !important; font-weight: 800 !important;
            font-size: clamp(21px, 2vw, 28px) !important; letter-spacing: -.01em; margin: 0 !important;
            display: flex; align-items: center; gap: 12px;
        }
        .cv-band h1 > i:first-child, .cv-band h2 > i:first-child, .cv-band h3 > i:first-child, .cv-band h4 > i:first-child,
        .cv-band h1 > svg:first-child, .cv-band h4 > svg:first-child,
        .db-page .db-head h1 > i:first-child, .gb-head h1 > i:first-child {
            width: 40px !important; height: 40px !important; border-radius: 12px; display: inline-grid !important; place-items: center;
            background: var(--cv-brand); color: #fff !important; stroke: #fff !important; font-size: 16px !important; padding: 0 !important;
            box-shadow: 0 10px 22px -10px rgba(229,38,123,.9); flex: 0 0 auto; margin: 0 !important;
        }
        .cv-band h1 > svg:first-child, .cv-band h4 > svg:first-child { padding: 10px !important; }
        .cv-band p, .cv-band small, .cv-band .text-muted, .cv-band .page-subtitle,
        .db-page .db-head p, .gb-head p { color: #C9D0E8 !important; margin: 6px 0 0 !important; max-width: 80ch; }
        .cv-band .btn, .cv-band .db-hbtn, .cv-band .btn-back, .cv-band .gb-back, .cv-band .btn-refresh,
        .cv-band .btn-outline-secondary, .cv-band .btn-light, .cv-band .btn-secondary, .cv-band .btn-info, .cv-band .btn-success,
        .db-page .db-head .db-hbtn, .gb-head .gb-back {
            background: rgba(255,255,255,.1) !important; border: 1px solid rgba(255,255,255,.22) !important; color: #fff !important;
            box-shadow: none !important; border-radius: 12px !important; height: 42px; padding: 0 15px !important;
            display: inline-flex !important; align-items: center; gap: 8px; font-weight: 700 !important; text-decoration: none !important;
        }
        .cv-band .btn:hover, .cv-band .db-hbtn:hover, .cv-band .btn-back:hover, .cv-band .gb-back:hover,
        .db-page .db-head .db-hbtn:hover, .gb-head .gb-back:hover { background: rgba(255,255,255,.2) !important; transform: translateY(-2px); }
        .cv-band .btn-primary, .cv-band .btn-create, .cv-band .is-primary, .cv-band .btn-cta-primary,
        .db-page .db-head .db-hbtn.is-primary {
            background: var(--cv-brand) !important; border-color: var(--cv-brand) !important;
            box-shadow: 0 12px 24px -12px rgba(229,38,123,.95) !important;
        }
        .cv-band .btn-primary:hover, .cv-band .is-primary:hover, .db-page .db-head .db-hbtn.is-primary:hover { background: var(--cv-brand-d) !important; }
        .db-page .db-head .db-hbtn.is-accent { background: rgba(34,181,115,.18) !important; border-color: rgba(94,224,161,.45) !important; }
        .cv-band .badge { background: rgba(255,255,255,.12) !important; color: #fff !important; border: 1px solid rgba(255,255,255,.18); }
        .cv-band .dropdown-menu { z-index: 1060; }
        .cv-band .breadcrumb, .cv-band .breadcrumb a { color: #C9D0E8 !important; }
        /* bits that live inside some bands */
        .cv-band .tk-muted, .cv-band .sms-page-kicker { color: #C9D0E8 !important; }
        .cv-band .sms-page-kicker i { color: #FFC93C !important; }
        .cv-band .tk-title { display: flex; align-items: center; gap: 12px; }
        .cv-band .tk-title-icon { background: var(--cv-brand) !important; color: #fff !important; box-shadow: 0 10px 22px -10px rgba(229,38,123,.9); }
        .cv-band .tk-notify, .cv-band .sms-live-pill, .cv-band .bc-balance {
            background: rgba(255,255,255,.1) !important; border: 1px solid rgba(255,255,255,.2) !important; color: #fff !important;
        }
        .cv-band .tk-notify label, .cv-band .tk-notify span, .cv-band .bc-balance button { color: #fff !important; }
        .cv-band .form-check-input:not(:checked) { background-color: rgba(255,255,255,.2); border-color: rgba(255,255,255,.35); }
        .cv-band .page-title-heading { color: #fff !important; }
        .cv-band .page-title-icon {
            width: 40px !important; height: 40px !important; border-radius: 12px !important; display: inline-grid !important; place-items: center;
            background: var(--cv-brand) !important; color: #fff !important; box-shadow: 0 10px 22px -10px rgba(229,38,123,.9) !important;
        }
        .cv-band .page-title-icon i { color: #fff !important; }
        /* investments / expenses / settings headers */
        .cv-band .header-content { display: flex; align-items: center; gap: 14px; width: 100%; flex-wrap: wrap; }
        .cv-band .header-icon, .cv-band .settings-title-icon {
            width: 44px !important; height: 44px !important; border-radius: 13px !important; display: inline-grid !important; place-items: center;
            background: var(--cv-brand) !important; color: #fff !important; box-shadow: 0 10px 22px -10px rgba(229,38,123,.9) !important; flex: 0 0 auto;
        }
        .cv-band .header-icon i, .cv-band .settings-title-icon i { color: #fff !important; }
        .cv-band .header-subtitle, .cv-band .settings-subtitle { color: #C9D0E8 !important; }
        .cv-band .settings-title { color: #fff !important; }
        .cv-band .ms-auto { margin-right: 0 !important; }
        .cv-band .btn-report, .cv-band .btn-reset {
            background: rgba(255,255,255,.1) !important; border: 1px solid rgba(255,255,255,.22) !important; color: #fff !important; box-shadow: none !important;
        }
        .cv-band .btn-smooth-vibe {
            background: var(--cv-brand) !important; border: 0 !important; color: #fff !important; font-size: 14px !important; height: 42px;
            box-shadow: 0 12px 24px -12px rgba(229,38,123,.95) !important;
        }
        .cv-band .btn-smooth-vibe:hover { background: var(--cv-brand-d) !important; }
        .cv-band h1 svg, .cv-band h1 [data-lucide] { color: #fff !important; }

{{-- Top navbar: layout, buttons, user menu, quick actions and the quick client search.
     Included inside the <style> block of layouts/app.blade.php, so this file is plain CSS. --}}
        :root {
            --navbar-height: 64px;
            --navbar-bg: linear-gradient(135deg, #f0f4ff 0%, #e8f0ff 50%, #f5f3ff 100%);
            --navbar-accent: #667eea;
            --navbar-text: #1a1a2e;
            --navbar-text-muted: #6b7280;
            --navbar-border: rgba(100, 113, 139, 0.10);
            --navbar-ease: cubic-bezier(0.4, 0, 0.2, 1);
        }

        .navbar-bg {
            height: var(--navbar-height);
            background: var(--navbar-bg);
        }

        /* The navbar stays at the top while the page scrolls, so search and the menu are always one click away */
        .main-navbar {
            position: fixed;
            top: 0;
            left: 250px;
            right: 0;
            min-height: var(--navbar-height);
            height: var(--navbar-height);
            background: rgba(255, 255, 255, 0.86);
            -webkit-backdrop-filter: saturate(160%) blur(12px);
            backdrop-filter: saturate(160%) blur(12px);
            border-bottom: 1px solid var(--navbar-border);
            box-shadow: 0 1px 0 rgba(15, 23, 42, 0.02);
            margin-bottom: 0;
            padding: 0;
            transition: left 0.25s var(--navbar-ease), box-shadow 0.25s ease, background-color 0.25s ease;
        }

        .main-navbar.is-scrolled {
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        body.sidebar-mini .main-navbar { left: 65px; }

        @media (max-width: 1024px) {
            .main-navbar,
            body.sidebar-mini .main-navbar { left: 0; }
        }

        .main-content {
            padding-top: calc(var(--navbar-height) + 6px);
        }

        .navbar-inner {
            height: var(--navbar-height);
            width: 100%;
            padding: 0 1rem !important;
            display: flex !important;
            align-items: center;
            gap: 0.75rem;
        }

        .navbar-left,
        .navbar-right {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-shrink: 0;
        }

        .navbar-left { min-width: 0; flex-shrink: 1; }
        .navbar-right { margin-left: auto; }

        .navbar-center {
            flex: 1 1 auto;
            display: flex;
            justify-content: center;
            min-width: 0;
        }

        /* ─── Icon buttons ───────────────────────────────── */
        .main-navbar .navbar-icon-btn {
            width: 40px;
            height: 40px;
            padding: 0 !important;
            border-radius: 12px;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            background: rgba(106, 102, 235, 0.06);
            color: var(--navbar-text) !important;
            border: 1px solid rgba(106, 102, 235, 0.10);
            font-size: 0.95rem;
            cursor: pointer;
            transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease, transform 0.12s ease;
        }

        .main-navbar .navbar-icon-btn:hover {
            background: rgba(106, 102, 235, 0.14);
            color: var(--navbar-accent) !important;
        }

        .main-navbar .navbar-icon-btn:active { transform: scale(0.94); }

        .main-navbar .navbar-icon-btn:focus-visible,
        .main-navbar .nav-link.nav-link-user:focus-visible {
            outline: none;
            box-shadow: 0 0 0 3px rgba(106, 102, 235, 0.25);
        }

        .main-navbar .navbar-icon-btn.menu-toggle {
            background: var(--navbar-accent);
            color: #fff !important;
            border-color: var(--navbar-accent);
            box-shadow: 0 4px 12px rgba(106, 102, 235, 0.22);
        }

        .main-navbar .navbar-icon-btn.menu-toggle:hover {
            background: #5a6fe0;
            color: #fff !important;
        }

        .main-navbar .navbar-icon-btn.btn-quick-add {
            background: linear-gradient(135deg, #10b981, #059669);
            border-color: transparent;
            color: #fff !important;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.22);
        }

        .main-navbar .navbar-icon-btn.btn-quick-add:hover { color: #fff !important; filter: brightness(1.06); }
        .main-navbar .navbar-icon-btn.btn-quick-add i { transition: transform 0.2s var(--navbar-ease); }
        .main-navbar .navbar-icon-btn.btn-quick-add[aria-expanded="true"] i { transform: rotate(45deg); }

        /* ─── Page title ─────────────────────────────────── */
        .navbar-page-title {
            min-width: 0;
            max-width: 280px;
            padding: 0.38rem 0.75rem 0.38rem 0.42rem;
            border-radius: 12px;
            background: rgba(105, 118, 252, 0.06);
            border: 1px solid rgba(105, 118, 252, 0.08);
            gap: 0.5rem;
        }

        .navbar-page-title-icon {
            width: 28px;
            height: 28px;
            flex-shrink: 0;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: #fff;
            font-size: 12px;
        }

        .navbar-page-title-text {
            font-size: 0.93rem;
            font-weight: 800;
            color: var(--navbar-text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ─── User menu ──────────────────────────────────── */
        .main-navbar .nav-link.nav-link-user {
            height: 42px;
            padding: 4px 10px 4px 4px !important;
            border-radius: 14px;
            background: rgba(106, 102, 235, 0.06);
            border: 1px solid rgba(106, 102, 235, 0.12);
            color: var(--navbar-text);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s ease, box-shadow 0.2s ease;
        }

        .main-navbar .nav-link.nav-link-user::after { display: none; }

        .main-navbar .nav-link.nav-link-user:hover { background: rgba(106, 102, 235, 0.12); }

        .main-navbar .nav-link.nav-link-user .user-name {
            font-weight: 700;
            color: var(--navbar-text);
            font-size: 0.87rem;
            max-width: 140px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .user-avatar,
        .user-avatar-lg {
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            flex-shrink: 0;
        }

        .user-avatar {
            width: 32px !important;
            height: 32px !important;
            font-size: 0.8rem;
        }

        .user-avatar-lg {
            width: 56px !important;
            height: 56px !important;
            font-size: 1.1rem;
            border: 3px solid rgba(106, 102, 235, 0.15);
        }

        .navbar-caret {
            font-size: 10px;
            color: var(--navbar-text-muted);
            transition: transform 0.22s ease;
        }

        .nav-link-user[aria-expanded="true"] .navbar-caret { transform: rotate(180deg); }

        /* ─── Dropdowns (user menu + quick actions) ──────── */
        .navbar-dropdown {
            width: 250px;
            border-radius: 16px;
            padding: 10px;
            margin-top: 10px !important;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.12) !important;
            border: 1px solid rgba(15, 23, 42, 0.06) !important;
            background: #fff;
        }

        .navbar-dropdown.show { animation: navDropIn 0.16s var(--navbar-ease); }

        /* Menus on the right (profile, quick actions) open toward the left, under their button's right edge.
           Bootstrap's .dropdown-menu-end only applies when its own Popper placed the menu; these menus are opened
           through data-toggle, so without this they hung off the right edge of the screen and got cut off. */
        .main-navbar .navbar-right .dropdown-menu {
            left: auto !important;
            right: 0 !important;
            top: 100% !important;
            bottom: auto !important;
            transform: none !important;
            max-width: calc(100vw - 16px);
            max-height: calc(100vh - var(--navbar-height) - 16px);
            overflow-y: auto;
        }

        @keyframes navDropIn {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .navbar-dropdown .dropdown-header {
            padding: 4px 12px 10px;
            border-bottom: 1px solid #f1f1f1;
            margin-bottom: 8px;
            white-space: normal;
        }

        .navbar-dropdown .dropdown-item {
            border-radius: 10px;
            padding: 9px 12px;
            font-weight: 600;
            font-size: 13px;
            line-height: 1.4;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            color: #334155;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .navbar-dropdown .dropdown-item i {
            width: 18px;
            text-align: center;
            margin: 0 !important;
        }

        .navbar-dropdown .dropdown-item:hover,
        .navbar-dropdown .dropdown-item:focus {
            background-color: #f1f3fb;
            color: var(--navbar-accent);
        }

        .navbar-dropdown .dropdown-item.text-danger:hover {
            background-color: #fef2f2;
            color: #dc2626 !important;
        }

        .navbar-dropdown .dropdown-divider {
            border-top-color: #f1f1f1;
            margin: 8px 0;
        }

        .quick-actions-menu { width: 280px; }

        .quick-actions-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }

        .quick-actions-grid .dropdown-item {
            flex-direction: column;
            justify-content: center;
            text-align: center;
            gap: 6px;
            padding: 12px 6px;
            font-size: 12px;
            border: 1px solid #f1f5f9;
            white-space: normal;
        }

        .quick-actions-grid .qa-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .lang-switch-wrapper {
            border-radius: 10px;
            background: #f8f9fa;
            margin: 8px 0 12px;
            padding: 8px 10px;
        }

        .lang-switch-btn {
            border-radius: 8px !important;
            padding: 6px 12px !important;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #e0e0e0;
            color: #495057;
            box-shadow: none;
            background: transparent;
        }

        .lang-switch-btn:hover { transform: none; }

        .lang-switch-btn-active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            border-color: var(--navbar-accent);
        }

        .lang-switch-btn-inactive:hover { background: #e9ecef; color: #333; }

        /* ─── Quick client search ────────────────────────── */
        .nav-search {
            position: relative;
            width: 100%;
            max-width: 520px;
        }

        .nav-search-field {
            position: relative;
            display: flex;
            align-items: center;
            height: 42px;
            border-radius: 13px;
            background: #f4f6fb;
            border: 1px solid #e3e8f2;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        }

        .nav-search-field:hover { border-color: #cfd7e6; }

        .nav-search.is-open .nav-search-field,
        .nav-search-field:focus-within {
            background: #fff;
            border-color: rgba(102, 126, 234, 0.55);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.12);
        }

        .nav-search-icon {
            position: absolute;
            left: 14px;
            color: #94a3b8;
            font-size: 0.85rem;
            pointer-events: none;
            transition: color 0.18s ease;
        }

        .nav-search-field:focus-within .nav-search-icon { color: var(--navbar-accent); }

        .nav-search-input {
            flex: 1;
            min-width: 0;
            height: 100%;
            border: 0;
            outline: 0;
            background: transparent;
            padding: 0 0.5rem 0 2.4rem;
            font-size: 0.88rem;
            font-weight: 500;
            color: #0f172a;
        }

        .nav-search-input::placeholder { color: #94a3b8; font-weight: 500; }
        .nav-search-input::-webkit-search-cancel-button { display: none; }

        .nav-search-kbd {
            margin-right: 10px;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid #dbe1ec;
            background: #fff;
            color: #64748b;
            font-size: 0.7rem;
            font-weight: 700;
            font-family: inherit;
            box-shadow: 0 1px 0 #dbe1ec;
            white-space: nowrap;
        }

        .nav-search-clear {
            display: none;
            width: 26px;
            height: 26px;
            margin-right: 8px;
            border: 0;
            border-radius: 8px;
            background: #e9edf5;
            color: #64748b;
            font-size: 0.75rem;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .nav-search-clear:hover { background: #dfe5f0; color: #0f172a; }
        .nav-search.has-value .nav-search-clear { display: inline-flex; }
        .nav-search.has-value .nav-search-kbd { display: none; }

        .nav-search-spinner {
            display: none;
            width: 16px;
            height: 16px;
            margin-right: 8px;
            border-radius: 50%;
            border: 2px solid rgba(102, 126, 234, 0.25);
            border-top-color: var(--navbar-accent);
            animation: navSpin 0.7s linear infinite;
        }

        .nav-search.is-loading .nav-search-spinner { display: inline-block; }

        @keyframes navSpin { to { transform: rotate(360deg); } }

        .nav-search-back { display: none; }

        .nav-search-panel {
            position: absolute;
            top: calc(100% + 8px);
            left: 0;
            right: 0;
            z-index: 1050;
            max-height: min(70vh, 520px);
            overflow-y: auto;
            overscroll-behavior: contain;
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.07);
            border-radius: 16px;
            box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.22);
            padding: 6px;
            animation: navDropIn 0.14s var(--navbar-ease);
        }

        .nav-search-panel[hidden] { display: none; }

        .nqs-section {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 10px 4px;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #94a3b8;
        }

        .nqs-section button {
            border: 0;
            background: none;
            padding: 0;
            font-size: 0.72rem;
            font-weight: 700;
            color: #94a3b8;
            text-transform: none;
            letter-spacing: 0;
            cursor: pointer;
        }

        .nqs-section button:hover { color: #ef4444; }

        .nqs-row {
            position: relative;
            display: flex;
            align-items: stretch;
            border-radius: 12px;
        }

        .nqs-item {
            flex: 1;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 10px;
            border-radius: 12px;
            color: inherit !important;
            text-decoration: none !important;
        }

        .nqs-row.is-active,
        .nqs-row:hover { background: #f3f5fd; }

        .nqs-row.is-active { box-shadow: inset 3px 0 0 var(--navbar-accent); }

        .nqs-avatar {
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 0.85rem;
            color: #4f46e5;
            background: rgba(99, 102, 241, 0.12);
        }

        .nqs-avatar.is-recent { color: #64748b; background: #f1f5f9; }

        .nqs-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }

        .nqs-name {
            font-weight: 700;
            font-size: 0.88rem;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .nqs-meta {
            font-size: 0.76rem;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .nqs-name-row {
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
        }

        .nqs-isp {
            flex-shrink: 0;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            padding: 1px 6px;
            border-radius: 5px;
            background: #f1f5f9;
            color: #475569;
        }

        .nqs-isp-carnival { background: #dbeafe; color: #1d4ed8; }
        .nqs-isp-bijoy    { background: #cffafe; color: #0e7490; }

        .nqs-id {
            font-family: 'SFMono-Regular', Consolas, monospace;
            font-weight: 700;
            color: #4f46e5;
        }

        /* customer ID that opens the ISP panel */
        .nqs-id.is-link {
            cursor: pointer;
            border-radius: 4px;
            padding: 0 2px;
            margin: 0 -2px;
            transition: background-color .15s ease, color .15s ease;
        }
        .nqs-id.is-link i { font-size: .6rem; opacity: .55; vertical-align: 1px; }
        .nqs-id.is-link:hover { background: #e0e7ff; color: #3730a3; text-decoration: underline; }
        .nqs-id.is-link:hover i { opacity: 1; }

        .nqs-copy {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            margin: 0 2px 0 3px;
            border-radius: 5px;
            vertical-align: -4px;
            color: #94a3b8;
            font-size: 0.72rem;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .nqs-copy:hover { background: #e0e7ff; color: #4f46e5; }
        .nqs-copy.is-done { color: #16a34a; background: #dcfce7; }

        .nqs-item mark {
            padding: 0 1px;
            border-radius: 3px;
            background: rgba(250, 204, 21, 0.35);
            color: inherit;
        }

        .nqs-side {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 3px;
            flex-shrink: 0;
        }

        .nqs-badge {
            font-size: 0.66rem;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 999px;
            letter-spacing: 0.02em;
            background: #f1f5f9;
            color: #475569;
        }

        .nqs-badge.st-active     { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .nqs-badge.st-expired    { background: rgba(239, 68, 68, 0.12);  color: #b91c1c; }
        .nqs-badge.st-closed     { background: #e2e8f0;                 color: #475569; }
        .nqs-badge.st-registered { background: rgba(59, 130, 246, 0.12); color: #1d4ed8; }

        .nqs-due { font-size: 0.72rem; font-weight: 800; color: #dc2626; white-space: nowrap; }
        .nqs-due.is-clear { color: #94a3b8; font-weight: 600; }

        .nqs-bills {
            align-self: center;
            margin-right: 6px;
            padding: 5px 9px;
            border-radius: 8px;
            font-size: 0.72rem;
            font-weight: 700;
            color: #4f46e5 !important;
            background: rgba(99, 102, 241, 0.08);
            text-decoration: none !important;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.15s ease;
        }

        .nqs-row:hover .nqs-bills,
        .nqs-row.is-active .nqs-bills { opacity: 1; }
        .nqs-bills:hover { background: rgba(99, 102, 241, 0.16); }

        .nqs-empty {
            padding: 18px 14px;
            text-align: center;
            color: #64748b;
            font-size: 0.84rem;
        }

        .nqs-empty i { display: block; font-size: 1.4rem; color: #cbd5e1; margin-bottom: 8px; }
        .nqs-empty a { font-weight: 700; }

        .nqs-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 4px;
            padding: 9px 10px 5px;
            border-top: 1px solid #f1f5f9;
            font-size: 0.74rem;
            color: #94a3b8;
        }

        .nqs-footer a { font-weight: 700; color: var(--navbar-accent); text-decoration: none; }
        .nqs-footer a:hover { text-decoration: underline; }
        .nqs-footer kbd {
            padding: 1px 5px;
            border-radius: 4px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #64748b;
            font-size: 0.68rem;
            font-family: inherit;
        }

        /* ─── Small screens ──────────────────────────────── */
        .main-navbar .nav-search-open-btn { display: none !important; }

        @media (max-width: 991.98px) {
            .navbar-page-title { display: none !important; }
            .nav-search { max-width: none; }
        }

        @media (max-width: 767.98px) {
            .navbar-inner { padding: 0 0.6rem !important; gap: 0.4rem; }
            .main-navbar .nav-search-open-btn { display: inline-flex !important; }
            .navbar-center { flex: 0 0 auto; }

            /* the search box becomes a full-width bar over the navbar while it is open */
            .nav-search { display: none; }

            body.nav-search-mobile .nav-search {
                display: flex;
                align-items: center;
                gap: 4px;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                height: var(--navbar-height);
                z-index: 1060;
                padding: 0 0.6rem 0 0.3rem;
                background: #fff;
                border-bottom: 1px solid var(--navbar-border);
                animation: navDropIn 0.14s var(--navbar-ease);
            }

            body.nav-search-mobile .nav-search-field { flex: 1; }

            body.nav-search-mobile .nav-search-back {
                display: inline-flex;
                flex-shrink: 0;
                width: 38px;
                height: 42px;
                align-items: center;
                justify-content: center;
                border: 0;
                border-radius: 10px;
                background: none;
                color: #475569;
            }

            .nav-search-panel {
                position: fixed;
                top: 70px;
                left: 0.6rem;
                right: 0.6rem;
                max-height: calc(100vh - 84px);
            }

            .nav-search-kbd,
            .nqs-footer .nqs-keys { display: none; }
            .nqs-bills { opacity: 1; }
            .main-navbar .navbar-icon-btn.fullscreen-btn { display: none !important; }
        }

        /* team chat: unread count on the navbar button and the menu item */
        .main-navbar .chat-nav-btn { position: relative; }
        .chat-nav-badge {
            position: absolute; top: -5px; right: -5px; min-width: 18px; height: 18px; padding: 0 5px;
            border-radius: 9px; background: #E5267B; color: #fff; font-size: 10.5px; font-weight: 800;
            line-height: 18px; text-align: center; box-shadow: 0 0 0 2px #fff;
        }
        /* the theme stretches every span in the menu to full width and recolours the open item's */
        #sidebar-wrapper .sidebar-menu li > a > .chat-menu-badge {
            flex: none; width: auto; margin: 0 0 0 auto; color: #fff !important; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 10px;
            background: #E5267B; font-size: 11px; font-weight: 800; line-height: 20px; text-align: center;
        }
        .chat-nav-badge[hidden], .chat-menu-badge[hidden] { display: none !important; }
        .chat-push-bar {
            position: fixed; left: 50%; bottom: 18px; transform: translateX(-50%); z-index: 1080;
            width: min(560px, calc(100vw - 20px)); display: flex; align-items: center; gap: 10px;
            background: #13224F; color: #fff; border-radius: 16px; padding: 12px 14px;
            box-shadow: 0 12px 30px rgba(15, 27, 61, .28); font-size: 13px; line-height: 1.35;
        }
        .chat-push-bar > i { color: #F7931E; font-size: 18px; }
        .chat-push-bar span { flex: 1; min-width: 0; }
        .chat-push-bar b { display: block; font-size: 14px; }
        .chat-push-bar button { border: 0; border-radius: 10px; padding: 8px 12px; font-weight: 800; font-size: 13px; white-space: nowrap; }
        .chat-push-bar .is-yes { background: #E5267B; color: #fff; }
        .chat-push-bar .is-no { background: transparent; color: #C9CFE3; padding: 8px 4px; }

{{-- Navbar behaviour: shadow on scroll and the quick client search (resources/views/layouts/header.blade.php). --}}
@php
    $navSearchText = [
        'hint'      => __('messages.quick_search_hint'),
        'recent'    => __('messages.quick_search_recent'),
        'clear'     => __('messages.quick_search_clear'),
        'clients'   => __('messages.quick_search_clients'),
        'found'     => __('messages.quick_search_found'),
        'noResult'  => __('messages.quick_search_no_result'),
        'addClient' => __('messages.quick_search_add_client'),
        'seeAll'    => __('messages.quick_search_see_all'),
        'openList'  => __('messages.quick_search_open_list'),
        'error'     => __('messages.quick_search_error'),
        'keys'      => __('messages.quick_search_keys'),
        'due'       => __('messages.quick_search_due'),
        'noDue'     => __('messages.quick_search_no_due'),
        'bills'     => __('messages.quick_search_bills'),
        'copyId'    => __('messages.quick_search_copy_id'),
        'copied'    => __('messages.quick_search_copied'),
        'openPanel' => __('messages.quick_search_open_panel'),
    ];
@endphp
@include('clients.partials.copy_script')
<script>
(function () {
    'use strict';

    // ── shadow once the page is scrolled ──────────────────────────────
    var navbar = document.querySelector('.main-navbar');
    if (navbar) {
        var onScroll = function () { navbar.classList.toggle('is-scrolled', window.scrollY > 4); };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // ── quick client search ───────────────────────────────────────────
    var root = document.getElementById('navSearch');
    if (!root) return;

    var T = @json($navSearchText);

    var input     = document.getElementById('navSearchInput');
    var panel     = document.getElementById('navSearchPanel');
    var clearBtn  = document.getElementById('navSearchClear');
    var openBtn   = document.getElementById('navSearchOpen');
    var backBtn   = document.getElementById('navSearchBack');
    var searchUrl = root.getAttribute('data-url');
    var listUrl   = root.getAttribute('data-list-url');
    var createUrl = root.getAttribute('data-create-url');
    var currency  = root.getAttribute('data-currency') || '';

    var RECENT_KEY = 'navQuickSearchRecent';
    var RECENT_MAX = 6;
    var MIN_CHARS  = 2;

    var timer = null, controller = null, seq = 0;
    var cache = {};          // term -> response, so typing back and forth does not refetch
    var active = -1;         // index of the highlighted row
    var lastTerm = '';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function fmt(str, vars) {
        return String(str).replace(/:(\w+)/g, function (m, k) { return vars[k] != null ? vars[k] : m; });
    }

    // Escapes the text, then marks the typed words inside it.
    function highlight(text, term) {
        text = String(text == null ? '' : text);
        var words = term.split(/\s+/).filter(function (w) { return w.length > 0; })
            .map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
        if (!words.length || !text) return esc(text);
        var re = new RegExp('(' + words.join('|') + ')', 'ig');
        return text.split(re).map(function (part, i) {
            return i % 2 ? '<mark>' + esc(part) + '</mark>' : esc(part);
        }).join('');
    }

    function money(n) {
        return currency + Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    function initial(name) {
        var s = String(name || '?').trim();
        return esc((s.charAt(0) || '?').toUpperCase());
    }

    function listLink(term) {
        return listUrl + '?q=' + encodeURIComponent(term);
    }

    // ── recent clients (this browser only) ─────────────────────────────
    function readRecent() {
        try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]') || []; } catch (e) { return []; }
    }

    function remember(c) {
        if (!c || !c.id) return;
        try {
            var list = readRecent().filter(function (r) { return r.id !== c.id; });
            list.unshift({ id: c.id, name: c.name, username: c.username, contact: c.contact, isp_code: c.isp_code, url: c.url, bills_url: c.bills_url, panel_url: c.panel_url });
            localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
        } catch (e) { /* storage blocked: recents are only a convenience */ }
    }

    // ── panel ───────────────────────────────────────────────────────────
    var rows = [];   // data behind the rows currently shown

    function open() {
        panel.hidden = false;
        root.classList.add('is-open');
        input.setAttribute('aria-expanded', 'true');
    }

    function close() {
        panel.hidden = true;
        root.classList.remove('is-open');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function ispBadge(code) {
        code = String(code || '').trim();
        if (!code) return '';
        var slug = code.toLowerCase().replace(/[^a-z0-9]+/g, '-');
        return '<span class="nqs-isp nqs-isp-' + esc(slug) + '">' + esc(code.toUpperCase()) + '</span>';
    }

    // Customer ID with a copy button. A <span role="button"> (not a <button>) because it sits inside the row's link.
    // Customer ID: opens the client in the ISP panel (Bijoy self-care / Carnival report panel) in a new tab.
    // A <span role="link"> (not an <a>) because it sits inside the row's own link.
    function idHtml(c, term) {
        if (!c.username) return '';
        var id = c.panel_url
            ? '<span class="nqs-id is-link" role="link" tabindex="-1" data-panel="' + esc(c.panel_url) + '"'
                + ' title="' + esc(T.openPanel) + '">' + highlight(c.username, term)
                + ' <i class="fas fa-external-link-alt"></i></span>'
            : '<span class="nqs-id">' + highlight(c.username, term) + '</span>';
        return id +
            '<span class="nqs-copy" role="button" tabindex="-1" data-copy="' + esc(c.username) + '"' +
            ' title="' + esc(T.copyId) + '" aria-label="' + esc(T.copyId + ' ' + c.username) + '"><i class="far fa-copy"></i></span>';
    }

    function rowHtml(c, i, term, recent) {
        var meta = [c.contact, c.package].filter(Boolean).map(function (m) { return highlight(m, term); });
        var id = idHtml(c, term);
        if (id) meta.unshift(id);
        var side = '';
        if (!recent) {
            var st = String(c.state || '').toLowerCase();
            side = '<span class="nqs-side">' +
                '<span class="nqs-badge st-' + esc(st) + '">' + esc(c.state) + '</span>' +
                (c.due > 0
                    ? '<span class="nqs-due">' + esc(T.due) + ' ' + esc(money(c.due)) + '</span>'
                    : '<span class="nqs-due is-clear">' + esc(T.noDue) + '</span>') +
                '</span>';
        }
        return '<div class="nqs-row" data-index="' + i + '">' +
            '<a class="nqs-item" id="nqs-opt-' + i + '" role="option" href="' + esc(c.url) + '">' +
                '<span class="nqs-avatar' + (recent ? ' is-recent' : '') + '">' + (recent ? '<i class="fas fa-history"></i>' : initial(c.name)) + '</span>' +
                '<span class="nqs-main">' +
                    '<span class="nqs-name-row"><span class="nqs-name">' + highlight(c.name, term) + '</span>' + ispBadge(c.isp_code) + '</span>' +
                    '<span class="nqs-meta">' + meta.join(' · ') +
                        (c.address && !recent ? ' · ' + highlight(c.address, term) : '') + '</span>' +
                '</span>' +
                side +
            '</a>' +
            (c.bills_url ? '<a class="nqs-bills" href="' + esc(c.bills_url) + '" tabindex="-1" title="' + esc(T.bills) + '"><i class="fas fa-file-invoice"></i> ' + esc(T.bills) + '</a>' : '') +
        '</div>';
    }

    function footer(term, total, shown) {
        var link = term.length >= MIN_CHARS
            ? '<a href="' + esc(listLink(term)) + '">' + esc(total > shown ? fmt(T.seeAll, { count: total }) : T.openList) + ' &rarr;</a>'
            : '<span></span>';
        return '<div class="nqs-footer">' + link + '<span class="nqs-keys">' + esc(T.keys) + '</span></div>';
    }

    function renderIdle() {
        rows = readRecent();
        var html = '';
        if (rows.length) {
            html += '<div class="nqs-section"><span>' + esc(T.recent) + '</span><button type="button" data-action="clear-recent">' + esc(T.clear) + '</button></div>';
            html += rows.map(function (c, i) { return rowHtml(c, i, '', true); }).join('');
        }
        html += '<div class="nqs-empty"><i class="fas fa-search"></i>' + esc(T.hint) + '</div>';
        panel.innerHTML = html;
        active = -1;
        open();
    }

    function renderResults(term, data) {
        rows = data.results || [];
        var html;
        if (!rows.length) {
            html = '<div class="nqs-empty"><i class="fas fa-user-slash"></i>' + esc(fmt(T.noResult, { term: term })) +
                '<div class="mt-2"><a href="' + esc(createUrl) + '"><i class="fas fa-user-plus me-1"></i>' + esc(T.addClient) + '</a></div></div>';
        } else {
            html = '<div class="nqs-section"><span>' + esc(T.clients) + '</span><span>' + esc(fmt(T.found, { count: data.total })) + '</span></div>' +
                rows.map(function (c, i) { return rowHtml(c, i, term, false); }).join('');
        }
        panel.innerHTML = html + footer(term, data.total || 0, rows.length);
        setActive(rows.length ? 0 : -1);
        open();
    }

    function renderError() {
        rows = [];
        panel.innerHTML = '<div class="nqs-empty"><i class="fas fa-exclamation-triangle"></i>' + esc(T.error) + '</div>';
        active = -1;
        open();
    }

    function setActive(i) {
        var list = panel.querySelectorAll('.nqs-row');
        if (!list.length) { active = -1; return; }
        if (i < 0) i = list.length - 1;
        if (i >= list.length) i = 0;
        list.forEach(function (el) { el.classList.remove('is-active'); });
        active = i;
        var el = list[i];
        el.classList.add('is-active');
        input.setAttribute('aria-activedescendant', 'nqs-opt-' + i);
        el.scrollIntoView({ block: 'nearest' });
    }

    // ── searching ───────────────────────────────────────────────────────
    function search(term) {
        lastTerm = term;
        if (cache[term]) { renderResults(term, cache[term]); return; }

        if (controller) controller.abort();
        controller = window.AbortController ? new AbortController() : null;
        var mine = ++seq;
        root.classList.add('is-loading');

        fetch(searchUrl + '?q=' + encodeURIComponent(term), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller ? controller.signal : undefined
        })
            .then(function (r) {
                if (r.status === 401 || r.status === 419) { window.location.reload(); throw new Error('auth'); }
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (data) {
                cache[term] = data;
                if (mine === seq && input.value.trim() === term) renderResults(term, data);
            })
            .catch(function (e) {
                if (e && e.name === 'AbortError') return;
                if (mine === seq) renderError();
            })
            .finally(function () {
                if (mine === seq) root.classList.remove('is-loading');
            });
    }

    function onInput() {
        var term = input.value.trim();
        root.classList.toggle('has-value', input.value.length > 0);
        clearTimeout(timer);

        if (term.length < MIN_CHARS) {
            seq++;   // drop any answer still on its way
            if (controller) controller.abort();
            root.classList.remove('is-loading');
            lastTerm = '';
            renderIdle();
            return;
        }
        timer = setTimeout(function () { search(term); }, cache[term] ? 0 : 220);
    }

    function go(url) {
        if (!url) return;
        close();
        window.location.href = url;
    }

    function chooseRow(i, bills) {
        var c = rows[i];
        if (!c) return;
        remember(c);
        go(bills && c.bills_url ? c.bills_url : c.url);
    }

    // ── events ──────────────────────────────────────────────────────────
    input.addEventListener('input', onInput);

    input.addEventListener('focus', function () {
        // already showing (e.g. the copy helper hands focus back to the box): keep the rows as they are
        if (!panel.hidden) return;
        if (input.value.trim().length >= MIN_CHARS) {
            var term = input.value.trim();
            cache[term] ? renderResults(term, cache[term]) : search(term);
        } else {
            renderIdle();
        }
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); if (panel.hidden) onInput(); else setActive(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
        else if (e.key === 'Enter') {
            e.preventDefault();
            var term = input.value.trim();
            if (active >= 0 && rows[active]) chooseRow(active, e.shiftKey);
            else if (term.length >= MIN_CHARS) go(listLink(term));
        }
        else if (e.key === 'Escape') {
            e.preventDefault();
            if (input.value) { input.value = ''; onInput(); }
            else { close(); input.blur(); closeMobile(); }
        }
    });

    clearBtn.addEventListener('click', function () {
        input.value = '';
        onInput();
        input.focus();
    });

    // Copy a customer ID. Uses the shared helper (clients/partials/copy_script), which also works over plain http.
    function copyId(btn) {
        var text = btn && btn.getAttribute('data-copy');
        if (!text) return;
        var done = function (ok) {
            if (!ok) return;
            var icon = btn.querySelector('i');
            btn.classList.add('is-done');
            if (icon) icon.className = 'fas fa-check';
            setTimeout(function () {
                btn.classList.remove('is-done');
                if (icon) icon.className = 'far fa-copy';
            }, 1200);
        };
        if (window.copyWithFeedback) window.copyWithFeedback(text, fmt(T.copied, { id: text })).then(done);
        else if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { done(true); }, function () {});
    }

    // Ctrl+C in an empty selection copies the highlighted client's ID
    input.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || (e.key !== 'c' && e.key !== 'C')) return;
        if (input.selectionStart !== input.selectionEnd || panel.hidden || active < 0) return;
        var btn = panel.querySelector('.nqs-row.is-active .nqs-copy');
        if (!btn) return;
        e.preventDefault();
        copyId(btn);
    });

    panel.addEventListener('mousedown', function (e) {
        // keep focus in the box while clicking inside the panel
        if (e.target.closest('.nqs-copy, [data-panel]') || !e.target.closest('a')) e.preventDefault();
    });

    // The customer ID opens the client in the ISP panel, in a new tab (left or middle click).
    function openPanel(el, e) {
        e.preventDefault();       // it sits inside the row's link: open the ISP panel, not the client profile
        e.stopPropagation();
        var row = el.closest('.nqs-row');
        if (row) remember(rows[+row.getAttribute('data-index')]);
        window.open(el.getAttribute('data-panel'), '_blank', 'noopener');
    }

    panel.addEventListener('auxclick', function (e) {
        var link = e.target.closest('[data-panel]');
        if (link && e.button === 1) openPanel(link, e);
    });

    panel.addEventListener('mousemove', function (e) {
        var row = e.target.closest('.nqs-row');
        if (row && +row.getAttribute('data-index') !== active) setActive(+row.getAttribute('data-index'));
    });

    panel.addEventListener('click', function (e) {
        var copyBtn = e.target.closest('.nqs-copy');
        if (copyBtn) {
            e.preventDefault();       // it sits inside the row's link: copy, do not open the client
            e.stopPropagation();
            copyId(copyBtn);
            return;
        }
        var panelLink = e.target.closest('[data-panel]');
        if (panelLink) {
            openPanel(panelLink, e);
            return;
        }
        if (e.target.closest('[data-action="clear-recent"]')) {
            try { localStorage.removeItem(RECENT_KEY); } catch (err) {}
            renderIdle();
            input.focus();
            return;
        }
        var row = e.target.closest('.nqs-row');
        if (row && e.target.closest('a')) remember(rows[+row.getAttribute('data-index')]);
    });

    document.addEventListener('mousedown', function (e) {
        if (!root.contains(e.target) && (!openBtn || !openBtn.contains(e.target))) {
            close();
            closeMobile();
        }
    });

    // ── small screens: the search opens as a bar over the navbar ─────────
    function openMobile() {
        document.body.classList.add('nav-search-mobile');
        setTimeout(function () { input.focus(); }, 30);
    }

    function closeMobile() {
        document.body.classList.remove('nav-search-mobile');
    }

    if (openBtn) openBtn.addEventListener('click', openMobile);
    if (backBtn) backBtn.addEventListener('click', function () { close(); closeMobile(); });

    // ── keyboard shortcuts: Ctrl+K / ⌘K anywhere, "/" outside text fields ──
    function focusSearch() {
        if (window.matchMedia('(max-width: 767.98px)').matches) openMobile();
        else { input.focus(); input.select(); }
    }

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            focusSearch();
            return;
        }
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
        var t = e.target, tag = (t.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || t.isContentEditable) return;
        if (document.querySelector('.modal.show')) return;
        if (document.getElementById('custom-client-search')) return;   // the Clients list uses "/" for its own search box
        e.preventDefault();
        focusSearch();
    });

    // Mac users see ⌘K
    if (/Mac|iPhone|iPad/.test(navigator.platform || '')) {
        var kbd = root.querySelector('.nav-search-kbd');
        if (kbd) kbd.textContent = '⌘K';
    }
})();
</script>
<script>
// Team chat: unread count on every page, and a pop-up (or a phone/desktop notification when the
// panel is in the background) for a new message. Polling, because the hosted panel has no websockets.
(function () {
    'use strict';
    var btn = document.getElementById('chatNavBtn');
    if (!btn) return;
    var url = btn.getAttribute('data-unread-url'), timer = null;
    var KEY = 'panelChatNotified';

    window.panelChatBadge = function (n) {
        document.querySelectorAll('[data-chat-badge]').forEach(function (b) {
            b.hidden = !n;
            b.textContent = n > 99 ? '99+' : n;
        });
    };

    // ── sound ────────────────────────────────────────────────────────
    // a short two-note "ding" made in the browser (no sound file); browsers only allow it after the
    // person has touched the page once, so the audio is unlocked on the first tap / key.
    var audio = null;
    function unlock() {
        try {
            if (!audio) audio = new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
        } catch (e) { audio = null; }
    }
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, unlock, {passive: true}); });
    window.panelChatSoundOn = function (on) {
        if (on !== undefined) localStorage.setItem('panelChatSound', on ? '1' : '0');
        return localStorage.getItem('panelChatSound') !== '0';
    };
    window.panelChatSound = function () {
        if (window.panelChatQuiet || !window.panelChatSoundOn() || !audio || audio.state !== 'running') return;
        [[880, 0], [1320, 0.14]].forEach(function (n) {
            var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + n[1];
            o.type = 'sine'; o.frequency.value = n[0];
            g.gain.setValueAtTime(0.0001, t);
            g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
            o.connect(g); g.connect(audio.destination);
            o.start(t); o.stop(t + 0.4);
        });
        if (navigator.vibrate) navigator.vibrate(120);
    };

    // ── notifications on the phone even when the panel is closed (web push) ──
    var pushKey = btn.getAttribute('data-push-key'), pushUrl = btn.getAttribute('data-push-url'), me = btn.getAttribute('data-user');
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var pushOn = false;
    function pushPossible() {
        return !!(pushKey && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext);
    }
    function keyBytes(b64) {
        var s = atob((b64 + '==='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(s.length);
        for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i);
        return out;
    }
    function sameKey(buf) {
        if (!buf) return false;
        var a = new Uint8Array(buf), b = keyBytes(pushKey);
        if (a.length !== b.length) return false;
        for (var i = 0; i < a.length; i++) if (a[i] !== b[i]) return false;
        return true;
    }
    function subscribe() {
        return navigator.serviceWorker.ready.then(function (reg) {
            return reg.pushManager.getSubscription().then(function (sub) {
                if (sub && sameKey(sub.options && sub.options.applicationServerKey)) return sub;
                return (sub ? sub.unsubscribe() : Promise.resolve()).then(function () {
                    return reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: keyBytes(pushKey)});
                });
            });
        }).then(function (sub) {
            var json = sub.toJSON(), mark = me + '|' + json.endpoint;
            var out = document.getElementById('logoutPushEndpoint');
            if (out) out.value = json.endpoint;          // signing out stops the notifications here
            pushOn = localStorage.getItem('panelPushSent') === mark;
            if (localStorage.getItem('panelPushSent') === mark) return true;
            return fetch(pushUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({endpoint: json.endpoint, keys: json.keys})})
                .then(function (r) { if (r.ok) { localStorage.setItem('panelPushSent', mark); pushOn = true; } return r.ok; });
        });
    }
    // for the chat page's button and the bar below
    window.panelChatPush = {
        possible: pushPossible,
        state: function () { return pushPossible() ? Notification.permission : 'unsupported'; },
        enable: function () {
            if (!pushPossible()) return Promise.resolve(false);
            return Notification.requestPermission().then(function (p) {
                if (p !== 'granted') return false;
                return subscribe().then(function () { return true; });
            }).catch(function () { return false; });
        }
    };
    if (pushPossible() && Notification.permission === 'granted') subscribe().catch(function () {});

    // ask once on any page (technicians never open the chat page first); "Not now" waits a week
    function offer() {
        if (!pushPossible() || Notification.permission !== 'default') return;
        if (+(localStorage.getItem('panelPushAsked') || 0) > Date.now() - 7 * 864e5) return;
        var bar = document.createElement('div');
        bar.className = 'chat-push-bar';
        bar.innerHTML = '<i class="fas fa-bell"></i><span><b>Chat notifications</b>Get a sound and a notice for new messages, even when the panel is closed.</span>' +
            '<button type="button" class="is-yes">Turn on</button><button type="button" class="is-no" aria-label="Not now">Not now</button>';
        document.body.appendChild(bar);
        bar.querySelector('.is-yes').onclick = function () { bar.remove(); window.panelChatPush.enable(); };
        bar.querySelector('.is-no').onclick = function () { bar.remove(); localStorage.setItem('panelPushAsked', Date.now()); };
    }
    setTimeout(offer, 2500);

    // a push arrived while a panel page is open: look now instead of waiting for the next round
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', function (e) {
            if (e.data && e.data.type === 'panel-chat-push') {
                poll();
                if (window.panelChatPoll) window.panelChatPoll();
            }
        });
    }

    function tell(latest) {
        var last = +(localStorage.getItem(KEY) || 0);
        if (!latest || latest.id <= last) return;
        localStorage.setItem(KEY, latest.id);              // other open tabs do not repeat it
        // already on screen in the open chat (that page plays its own sound)
        if (window.panelChatOpen && !document.hidden && new RegExp('[?&]c=' + window.panelChatOpen + '(&|$)').test(latest.href)) return;
        var title = latest.from + (latest.chat && latest.chat !== latest.from ? ' · ' + latest.chat : '');
        if (!document.hidden) window.panelChatSound();
        if (document.hidden && pushOn) return;              // the service worker shows it (web push)
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            var opts = {body: latest.text, tag: 'panel-chat', renotify: true, icon: '/pwa/icon-192.png', badge: '/pwa/icon-192.png', data: {url: latest.href}};
            var plain = function () {
                try {
                    var n = new Notification(title, opts);
                    n.onclick = function () { window.focus(); location.href = latest.href; };
                } catch (e) { /* the badge still shows */ }
            };
            // phones only allow notifications through the service worker (resources/views/pwa/sw.blade.php)
            if (navigator.serviceWorker && navigator.serviceWorker.controller) {
                navigator.serviceWorker.ready.then(function (reg) { return reg.showNotification(title, opts); }).catch(plain);
            } else {
                plain();
            }
        } else if (!document.hidden && window.iziToast) {
            iziToast.show({
                title: title, message: String(latest.text).replace(/[<>&]/g, ''), position: 'bottomRight', timeout: 6000,
                color: '#fff', icon: 'fas fa-comment-dots', iconColor: '#E5267B',
                buttons: [['<button>Open</button>', function () { location.href = latest.href; }, true]]
            });
        }
    }

    function poll() {
        clearTimeout(timer);
        fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw r; return r.json(); })
            .then(function (j) {
                if (!window.panelChatOpen) window.panelChatBadge(j.unread);   // the chat page counts by itself
                if (localStorage.getItem(KEY) === null && j.latest) localStorage.setItem(KEY, j.latest.id);   // first visit: no flood
                tell(j.latest);
            })
            .catch(function () {})
            .finally(function () { timer = setTimeout(poll, document.hidden ? 60000 : 25000); });
    }
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
    setTimeout(poll, 1200);
})();
</script>

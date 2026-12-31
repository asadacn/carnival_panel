@include('chat._outbox')
<script>
(function () {
    'use strict';
    var B = @json($boot);
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var $ = function (id) { return document.getElementById(id); };
    var items = $('chItems'), box = $('chMsgs'), list = $('chList'), peopleBox = $('chPeople'), find = $('chFind');
    var text = $('chText'), form = $('chForm'), fileIn = $('chFile');
    var seen = {}, lastId = 0, oldestId = null, lastDay = null, lastUser = null, photo = null, seenUpTo = B.seen;
    var shownMax = 0;            // newest message on screen; lastId = newest one the server was asked for (a message of my own can be newer)
    var events = [], lastEvent = 0;
    var showsNames = B.current.type !== 'direct';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; });
    }
    function linkify(s) {
        return esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>');
    }
    // "@Name" of people the server recognised, in already escaped text
    function withNames(html, names) {
        (names || []).slice().sort(function (a, b) { return b.length - a.length; }).forEach(function (n) {
            var re = new RegExp('(^|[\\s(])(@' + esc(n.trim()).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi');
            html = html.replace(re, '$1<span class="ch-at">$2</span>');
        });
        return html;
    }
    function quoteHtml(q) {
        return '<button type="button" class="ch-quote" data-to="' + q.id + '" title="Go to that message"><b>' + esc(q.user) + '</b><span>' + esc(q.text) + '</span></button>';
    }
    function cardHtml(c) {
        var go = (c.tel ? '<a href="tel:' + esc(c.tel) + '">Call</a>' : '') +
            (c.map ? '<a href="' + esc(c.map) + '" target="_blank" rel="noopener">Map</a>' : '') +
            (c.url ? '<a href="' + esc(c.url) + '">Profile</a>' : '') +
            (c.ticket ? '<a href="' + esc(c.ticket.url) + '">Open ticket #' + c.ticket.id + '</a>' : '');
        return '<div class="ch-card"><div class="ch-card-top"><b>' + esc(c.name) + '</b><span class="ch-state' + (c.state === 'Active' ? '' : ' is-bad') + '">' + esc(c.state) + '</span></div>' +
            '<small>' + esc([c.code, c.package, c.isp].filter(Boolean).join(' · ')) + '</small>' +
            (c.address ? '<small>' + esc(c.address) + '</small>' : '') +
            '<div>' + (c.expires ? 'Expires ' + esc(c.expires) : 'No expiry date') +
            (c.due === null ? '' : c.due > 0 ? ' · <span class="ch-due">Due ৳' + c.due.toLocaleString('en-US') + '</span>' : ' · No due') + '</div>' +
            (go ? '<div class="ch-card-go">' + go + '</div>' : '') + '</div>';
    }
    function chipHtml(t) {
        var inner = '<i class="fas fa-ticket-alt"></i> Ticket #' + t.id;
        return t.url ? '<a class="ch-chip" href="' + esc(t.url) + '">' + inner + '</a>' : '<span class="ch-chip">' + inner + '</span>';
    }
    function reactionsHtml(rs) {
        return !rs || !rs.length ? '' : '<div class="ch-reacts">' + rs.map(function (r) {
            return '<button type="button" class="ch-react' + (r.mine ? ' is-mine-too' : '') + '" data-emoji="' + esc(r.emoji) + '" title="' + esc(r.names) + '" aria-label="' + esc(r.emoji + ' ' + r.names) + '">' + esc(r.emoji) + (r.n > 1 ? ' ' + r.n : '') + '</button>';
        }).join('') + '</div>';
    }
    function taskHtml(t, link) {
        return '<div class="ch-task' + (t.done ? ' is-done' : t.late ? ' is-late' : '') + '" data-task="' + t.id + '">' +
            '<input type="checkbox"' + (t.done ? ' checked' : '') + (t.can_finish ? '' : ' disabled') + ' aria-label="Done: ' + esc(t.title) + '">' +
            '<div>' + (link ? '<a href="' + esc(link) + '">' + esc(t.title) + '</a>' : '<b>' + esc(t.title) + '</b>') +
            '<small>' + esc(t.who) + (t.due ? ' · ' + (t.late ? 'was due ' : 'by ') + esc(t.due) : '') + (t.done ? ' · done' : '') + ' · from ' + esc(t.from) + '</small></div>' +
            (t.can_drop ? '<button type="button" class="ch-task-x" title="Remove this task" aria-label="Remove this task"><i class="fas fa-times"></i></button>' : '') + '</div>';
    }
    function act(cls, icon, label) { return '<button type="button" class="ch-act ' + cls + '" title="' + label + '" aria-label="' + label + '"><i class="fas ' + icon + '"></i></button>'; }
    function dayKey(d) { return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate(); }
    function dayLabel(d) {
        var t = new Date(), y = new Date(); y.setDate(t.getDate() - 1);
        if (dayKey(d) === dayKey(t)) return 'Today';
        if (dayKey(d) === dayKey(y)) return 'Yesterday';
        return d.toLocaleDateString('en-GB', {day: 'numeric', month: 'short', year: d.getFullYear() === t.getFullYear() ? undefined : 'numeric'});
    }
    function clock(d) { return d.toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit'}); }
    function shortWhen(iso) {
        if (!iso) return '';
        var d = new Date(iso);
        return dayKey(d) === dayKey(new Date()) ? clock(d) : dayLabel(d);
    }
    function nearBottom() { return box.scrollHeight - box.scrollTop - box.clientHeight < 120; }
    function toBottom() { box.scrollTop = box.scrollHeight; }
    // stays at the newest message when a photo or font loads, the keyboard opens or the answer bar appears
    var atEnd = true;
    box.addEventListener('scroll', function () { atEnd = nearBottom(); }, {passive: true});
    if (window.ResizeObserver) {
        var watch = new ResizeObserver(function () { if (atEnd) toBottom(); });
        watch.observe(box); watch.observe(items);
    }

    // ── voice messages: one plays at a time ──────────────────────────
    var player = new Audio(), playing = null;
    player.preload = 'none';
    function mmss(s) { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
    function voiceHtml(m) {
        return '<div class="ch-voice" data-src="' + esc(m.file) + '" data-seconds="' + (m.voice.seconds || 0) + '">' +
            '<button type="button" aria-label="Play the voice message"><i class="fas fa-play"></i></button>' +
            '<input type="range" min="0" max="1000" value="0" aria-label="Position"><span>' + mmss(m.voice.seconds) + '</span></div>' +
            (m.voice.text == null ? '' : '<div class="ch-said">' + (m.voice.text ? esc(m.voice.text) : '<i>No words could be heard</i>') + '</div>');
    }
    function drawVoice(el, on) {
        el.querySelector('i').className = 'fas ' + (on ? 'fa-pause' : 'fa-play');
        el.querySelector('button').setAttribute('aria-label', on ? 'Pause' : 'Play the voice message');
    }
    function resetVoice(el) { drawVoice(el, false); el.querySelector('input').value = 0; el.querySelector('span').textContent = mmss(+el.dataset.seconds); }
    function startVoice(el) {
        if (playing !== el) {
            if (playing) resetVoice(playing);
            playing = el;
            player.src = el.dataset.src;
        }
        player.play().catch(function (e) {
            if (e.name === 'AbortError') return;
            resetVoice(el);
            alert('This voice message cannot be played here. Check the internet and try again.');
        });
    }
    ['play', 'pause'].forEach(function (ev) { player.addEventListener(ev, function () { if (playing) drawVoice(playing, !player.paused); }); });
    player.addEventListener('timeupdate', function () {
        var len = playing && +playing.dataset.seconds;
        if (!len) return;
        playing.querySelector('input').value = Math.min(1000, player.currentTime / len * 1000);
        playing.querySelector('span').textContent = mmss(player.currentTime);
    });
    player.addEventListener('ended', function () { if (playing) resetVoice(playing); playing = null; });
    items.addEventListener('click', function (e) {
        var b = e.target.closest('.ch-voice button');
        if (!b) return;
        var el = b.closest('.ch-voice');
        if (playing === el && !player.paused) player.pause(); else startVoice(el);
    });
    items.addEventListener('change', function (e) {
        var el = e.target.closest('.ch-voice');
        if (el && el === playing) player.currentTime = e.target.value / 1000 * +el.dataset.seconds;
    });

    // ── messages ─────────────────────────────────────────────────────
    function bubble(m) {
        var el = document.createElement('div');
        el.className = 'ch-msg' + (m.mine ? ' is-mine' : '') + (m.for_me ? ' is-for-me' : '');
        el.dataset.id = m.id;
        var d = new Date(m.at), html = '';
        if (m.deleted) {
            html = '<div class="ch-bubble is-deleted"><i class="fas fa-ban"></i> Message deleted</div>';
        } else {
            html = '<div class="ch-bubble">' + (m.forwarded ? '<div class="ch-fwd"><i class="fas fa-share"></i> Forwarded from ' + esc(m.forwarded) + '</div>' : '') + (m.reply ? quoteHtml(m.reply) : '') +
                (m.voice ? voiceHtml(m) : m.file ? '<a href="' + esc(m.file) + '" target="_blank" rel="noopener"><img src="' + esc(m.file) + '" alt="Photo" loading="lazy"></a>' : '') +
                (m.body ? withNames(linkify(m.body), m.mentions) : '') +
                (m.clients || []).map(cardHtml).join('') + (m.ticket ? chipHtml(m.ticket) : '') +
                (m.task ? taskHtml(m.task) : '') + reactionsHtml(m.reactions) +
                '<div class="ch-meta">' + (B.extras ? act('ch-answer', 'fa-reply', 'Answer this message') : '') +
                (B.tools ? act('ch-smile', 'fa-smile', 'React') : '') +
                (menuFor(m).length ? act('ch-more', 'fa-ellipsis-h', 'More') : '') + (m.pinned ? '<i class="fas fa-thumbtack" title="Pinned"></i>' : '') +
                (m.edited ? '<span>edited</span>' : '') + '<time datetime="' + esc(m.at) + '">' + clock(d) + '</time></div></div>';
        }
        el.innerHTML = html;
        return el;
    }
    function decorate(el, m, prev) {
        // name above the first of a run of someone else's messages (group and ticket chats)
        var first = !prev || prev.user !== m.user || prev.mine !== m.mine || (new Date(m.at) - new Date(prev.at)) > 10 * 60000;
        if (first) el.classList.add('is-first');
        if (first && showsNames && !m.mine) {
            var who = document.createElement('div');
            who.className = 'ch-who';
            who.textContent = m.user;
            el.insertBefore(who, el.firstChild);
        }
    }
    function dayDivider(d) {
        var div = document.createElement('div');
        div.className = 'ch-day';
        div.innerHTML = '<span>' + esc(dayLabel(d)) + '</span>';
        return div;
    }
    var lastMsg = null, lastTime = 0, waiting = [];
    function onScreen() { return Array.prototype.map.call(items.querySelectorAll('.ch-msg'), function (el) { return el._m; }); }
    function drawEmpty() { $('chEmpty').hidden = Object.keys(seen).length > 0 || events.length > 0 || waiting.length > 0; }
    function append(ms) {
        var stick = nearBottom() || !shownMax;
        var fresh = ms.filter(function (m) { return !seen[m.id]; });
        // written before something already on screen (my own message was shown first): in its place, not below
        if (fresh.some(function (m) { return m.id < shownMax; })) rebuild(onScreen().concat(fresh));
        else fresh.forEach(renderOne);
        drawEmpty();
        drawSeen();
        if (stick) toBottom();
    }
    function prepend(ms) {
        var height = box.scrollHeight;
        rebuild(ms.concat(onScreen()));
        box.scrollTop = box.scrollHeight - height;
        drawSeen();
    }
    // everything again, in order, with the ticket's history lines in between
    function rebuild(ms) {
        ms = ms.slice().sort(function (a, b) { return a.id - b.id; });
        items.innerHTML = ''; seen = {}; lastDay = null; lastMsg = null; oldestId = null; lastTime = 0;
        // history older than the oldest loaded message waits until that part is loaded
        var from = ms.length && !$('chOlder').hidden ? new Date(ms[0].at) : 0;
        var lines = events.filter(function (e) { return new Date(e.at) >= from; }), i = 0;
        ms.forEach(function (m) {
            while (i < lines.length && new Date(lines[i].at) < new Date(m.at)) renderEvent(lines[i++]);
            renderOne(m);
        });
        while (i < lines.length) renderEvent(lines[i++]);
    }
    function newDay(at) {
        var d = new Date(at);
        if (lastDay !== dayKey(d)) { items.appendChild(dayDivider(d)); lastDay = dayKey(d); lastMsg = null; }
        lastTime = Math.max(lastTime, +d);
    }

    // ── what happened to the ticket ──────────────────────────────────
    var EVENT = {
        'Assigned': ['fa-user-check', 'is-go'], 'Reassigned': ['fa-people-arrows', 'is-go'], 'Technician arrived': ['fa-map-pin', 'is-go'],
        'Closed': ['fa-check-circle', 'is-good'], 'Client activated': ['fa-check-circle', 'is-good'], 'Reopened': ['fa-redo', 'is-bad'],
        'Comment Added': ['fa-sticky-note', '', 'Note'], 'Ticket Created': ['fa-ticket-alt', '', 'Ticket created'], 'New connection booked': ['fa-ticket-alt', ''],
        'Supplies used': ['fa-boxes', ''], 'Supplies returned': ['fa-boxes', ''], 'Location saved': ['fa-map-marker-alt', ''], 'Location updated': ['fa-map-marker-alt', ''],
        'Customer ID added': ['fa-id-card', ''], 'Client rating': ['fa-star', ''], 'Made from team chat': ['fa-comment-dots', '']
    };
    function renderEvent(e) {
        newDay(e.at);
        var k = EVENT[e.what] || ['fa-info-circle', ''], el = document.createElement('div');
        el.className = 'ch-event ' + k[1];
        el.innerHTML = '<i class="fas ' + k[0] + '"></i><div><b>' + esc(k[2] || e.what) + '</b> <small>' + esc([e.by, clock(new Date(e.at))].filter(Boolean).join(' · ')) + '</small>' +
            (e.note ? '<p>' + esc(e.note) + '</p>' : '') + '</div>';
        items.appendChild(el);
        lastMsg = null;                 // the next message says again who wrote it
    }
    function addEvents(es) {
        es = es.filter(function (e) { return e.id > lastEvent; });
        if (!es.length) return;
        var stick = nearBottom();
        events = events.concat(es);
        lastEvent = es[es.length - 1].id;
        if (+new Date(es[0].at) >= lastTime) es.forEach(renderEvent); else rebuild(onScreen());
        if (es[es.length - 1].what === 'Closed') $('chQuick').hidden = true;
        drawEmpty();
        if (stick) toBottom();
    }

    function renderOne(m) {
        if (seen[m.id]) return;
        seen[m.id] = true;
        newDay(m.at);
        var el = bubble(m);
        el._m = m;
        decorate(el, m, lastMsg);
        items.appendChild(el);
        lastMsg = m;
        if (m.gap) { var gap = document.createElement('div'); gap.className = 'ch-day'; gap.innerHTML = '<span>Messages in between are not shown</span>'; items.appendChild(gap); lastMsg = null; }
        shownMax = Math.max(shownMax, m.id);
        if (oldestId === null || m.id < oldestId) oldestId = m.id;
    }
    function drawSeen() {
        var old = items.querySelector('.ch-seen');
        if (old) old.remove();
        if (B.current.type !== 'direct' || !seenUpTo) return;
        var mine = items.querySelectorAll('.ch-msg.is-mine');
        var last = mine[mine.length - 1];
        if (!last || +last.dataset.id > seenUpTo) return;
        var all = items.querySelectorAll('.ch-msg');
        if (all[all.length - 1] !== last) return;   // only under my newest message, when it is the last one
        var s = document.createElement('div');
        s.className = 'ch-seen';
        s.innerHTML = '<i class="fas fa-check-double"></i> Seen';
        items.appendChild(s);
    }

    function markDeleted(id) {
        var b = items.querySelector('.ch-msg[data-id="' + id + '"] .ch-bubble:not(.is-deleted)');
        if (b) b.outerHTML = '<div class="ch-bubble is-deleted"><i class="fas fa-ban"></i> Message deleted</div>';
        items.querySelectorAll('.ch-quote[data-to="' + id + '"] span').forEach(function (s) { s.textContent = 'Message deleted'; });
        var msg = items.querySelector('.ch-msg[data-id="' + id + '"]');
        if (msg) msg._m = Object.assign({}, msg._m, {deleted: true});      // stays deleted when older ones are loaded
        if (replyTo === +id) setReply(null);
        if (editing === +id) stopEdit();
    }

    // ── answering a message ──────────────────────────────────────────
    var replyTo = null;
    function setReply(m) {
        if (editing) { if (!m) return; stopEdit(); }
        replyTo = m ? m.id : null;
        $('chReply').hidden = !m;
        if (!m) return;
        $('chReplyWho').textContent = m.mine ? 'You' : m.user;
        $('chReplyText').textContent = m.body || (m.voice ? '🎤 Voice message' : 'Photo');
        text.focus();
    }
    $('chReplyDrop').addEventListener('click', function () { if (editing) stopEdit(); else setReply(null); });

    // ── correcting a message of my own: its text goes into the writing box ──
    var editing = null, before = '';
    function startEdit(m) {
        if (editing) stopEdit();
        setReply(null);
        before = text.value;                    // half-written new message: comes back afterwards
        editing = m.id;
        form.classList.add('is-editing');
        $('chReply').classList.add('is-edit');
        $('chReply').hidden = false;
        $('chReplyWho').textContent = 'Edit message';
        $('chReplyText').textContent = m.body;
        text.value = m.body; grow();
        text.focus(); text.setSelectionRange(text.value.length, text.value.length);
    }
    function stopEdit() {
        editing = null;
        form.classList.remove('is-editing');
        $('chReply').classList.remove('is-edit');
        $('chReply').hidden = true;
        text.value = before; before = ''; grow(); drawNames();
    }
    var saving = false;
    function saveEdit() {
        var id = editing, m = message(id), body = text.value.trim();
        if (saving) return;
        if (!body) { alert('Write something, or delete the message.'); return; }
        if (m && m.body === body) { stopEdit(); return; }
        saving = true;
        ask('POST', msgUrl(id, 'edit'), {body: body})
            .then(function () { if (editing === id) stopEdit(); })
            .catch(oops)                        // the text stays in the box
            .finally(function () { saving = false; });
    }
    // the message may be further up than what is loaded: then everything back to it is fetched
    function goTo(id, tried) {
        var el = items.querySelector('.ch-msg[data-id="' + id + '"]');
        if (el) {
            // only the list scrolls, not the page around it
            box.scrollTop += el.getBoundingClientRect().top - box.getBoundingClientRect().top - Math.max(20, (box.clientHeight - el.offsetHeight) / 2);
            el.classList.remove('is-found'); void el.offsetWidth; el.classList.add('is-found');
            atEnd = false;
        } else if (!tried && oldestId && id < oldestId) {
            fetch(B.urls.older + '?before=' + oldestId + '&to=' + id, {headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (j) { if (j.messages.length) prepend(j.messages); goTo(id, true); });
        }
    }

    // ── changing a message: reactions, pins, tasks, text of a voice ──
    function ask(method, url, data) {
        return fetch(url, {method: method, body: data ? JSON.stringify(data) : undefined, headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json'}})
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw j; return j; }); })
            .then(function (j) { if (j.message && j.message.id) redraw(j.message); if (j.pins) drawPins(j.pins); if (j.tasks !== undefined && !Array.isArray(j.tasks)) drawTaskCount(j.tasks); return j; });
    }
    function oops(j) { alert((j && !(j instanceof Error) && (j.errors ? Object.values(j.errors)[0][0] : j.message)) || 'That did not work. Check the internet and try again.'); }
    function redraw(m) {
        var el = items.querySelector('.ch-msg[data-id="' + m.id + '"]');
        if (!el || JSON.stringify(m) === JSON.stringify(el._m)) return;
        if (m.deleted) { markDeleted(m.id); return; }
        if (el._m.gap) m.gap = true;
        if (m.body && m.body !== el._m.body) items.querySelectorAll('.ch-quote[data-to="' + m.id + '"] span').forEach(function (s) { s.textContent = m.body.slice(0, 70); });
        el._m = m;
        var fresh = bubble(m).querySelector('.ch-bubble'), old = el.querySelector('.ch-bubble');
        var v = old.querySelector('.ch-voice'), nv = fresh.querySelector('.ch-voice');
        if (v && nv) nv.parentNode.replaceChild(v, nv);           // a voice that is playing goes on playing
        el.replaceChild(fresh, old);
    }
    var menu = $('chMenu'), menuAt = null;
    function said(m) { return m.body || (m.voice && m.voice.text) || ''; }
    function copy(words) {
        // the old way too: the clipboard is only given to https pages
        var old = function () {
            var t = document.createElement('textarea'), ok = false;
            t.value = words; t.style.cssText = 'position:fixed;top:0;opacity:0';
            document.body.appendChild(t); t.select();
            try { ok = document.execCommand('copy'); } catch (e) { /* said below */ }
            t.remove();
            if (!ok) throw new Error('copy');
        };
        (navigator.clipboard ? navigator.clipboard.writeText(words).catch(old) : new Promise(function (ok) { old(); ok(); }))
            .then(function () { note('Copied'); }, function () { alert('It could not be copied on this device.'); });
    }
    var noteTimer = null;
    function note(words) {
        var n = $('chNote');
        n.textContent = words; n.hidden = false;
        clearTimeout(noteTimer);
        noteTimer = setTimeout(function () { n.hidden = true; }, 1800);
    }    function menuFor(m) {
        return [
            said(m) && ['copy', 'fa-copy', 'Copy text'],
            m.can_edit && ['edit', 'fa-pen', 'Edit'],
            B.edits && ['forward', 'fa-share', 'Forward'],
            B.canTicket && !m.ticket && ['ticket', 'fa-ticket-alt', 'Make a ticket'],
            B.tools && !m.task && ['task', 'fa-tasks', 'Give as a task'],
            B.canPin && ['pin', 'fa-thumbtack', m.pinned ? 'Unpin' : 'Pin to the top'],
            B.tools && B.current.type !== 'direct' && ['readers', 'fa-eye', 'Who has read it'],
            B.canHear && m.voice && ['text', 'fa-align-left', m.voice.text == null ? 'Write it out as text' : 'Write it out again'],
            m.can_del && ['del', 'fa-trash', 'Delete']
        ].filter(Boolean);
    }
    function closeMenu() { menu.hidden = true; menuAt = null; }
    function openMenu(btn, m, emojis) {
        if (menuAt === btn) { closeMenu(); return; }
        menuAt = btn; menu._id = m.id;
        menu.className = 'ch-menu' + (emojis ? ' is-emoji' : '');
        menu.innerHTML = emojis ? B.emoji.map(function (x) { return '<button type="button" role="menuitem" data-emoji="' + x + '">' + x + '</button>'; }).join('')
            : menuFor(m).map(function (a) { return '<button type="button" role="menuitem" data-do="' + a[0] + '"><i class="fas ' + a[1] + '"></i> ' + a[2] + '</button>'; }).join('');
        menu.hidden = false;
        placeMenu();
        menu.querySelector('button').focus({preventScroll: true});
    }
    // stays with its button: on a phone the closing keyboard moves everything just after the tap
    function placeMenu() {
        if (menu.hidden || !menuAt) return;
        var b = menuAt.getBoundingClientRect(), v = box.getBoundingClientRect(), w = menu.offsetWidth, h = menu.offsetHeight;
        if (!menuAt.isConnected || b.bottom < v.top || b.top > v.bottom) { closeMenu(); return; }
        menu.style.left = Math.max(8, Math.min(b.left, innerWidth - w - 8)) + 'px';
        menu.style.top = (b.bottom + h + 8 > innerHeight ? Math.max(8, b.top - h - 4) : b.bottom + 4) + 'px';
    }
    document.addEventListener('click', function (e) { if (!menu.hidden && !menu.contains(e.target) && !e.target.closest('.ch-smile, .ch-more')) closeMenu(); });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (menu.hidden && editing && !dialog.open) stopEdit();
        closeMenu();
    });
    box.addEventListener('scroll', placeMenu, {passive: true});
    window.addEventListener('resize', placeMenu);
    function message(id) { var el = items.querySelector('.ch-msg[data-id="' + id + '"]'); return el && el._m; }
    function msgUrl(id, what) { return B.urls.delete + '/' + id + '/' + what; }
    menu.addEventListener('click', function (e) {
        var b = e.target.closest('button'), id = menu._id, m = message(id);
        if (!b || !m) return;
        closeMenu();
        if (b.dataset.emoji) { ask('POST', msgUrl(id, 'react'), {emoji: b.dataset.emoji}).catch(oops); return; }
        ({
            copy: function () { copy(said(m)); },
            edit: function () { startEdit(m); },
            forward: function () { showForward(m); },
            ticket: function () { location.href = B.urls.ticket + '?from_chat=' + id; },
            task: function () { taskForm(m); },
            pin: function () { ask('POST', msgUrl(id, 'pin'), {on: !m.pinned}).catch(oops); },
            readers: function () { showReaders(id); },
            text: function () { ask('POST', msgUrl(id, 'text'), {again: m.voice.text != null}).catch(oops); },
            del: function () {
                if (confirm('Delete this message for everyone?')) ask('DELETE', B.urls.delete + '/' + id).then(function () { markDeleted(id); }).catch(oops);
            }
        })[b.dataset.do]();
    });

    // ── the dialog: task form, task list, readers, photos ────────────
    var dialog = $('chDialog'), dialogBody = $('chDialogBody');
    function showDialog(title, html) { $('chDialogTitle').textContent = title; dialogBody.innerHTML = html; if (!dialog.open) dialog.showModal(); }
    $('chDialogClose').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
    function localTime(d) { return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); }
    function taskForm(m) {
        var said = (m.body || (m.voice && m.voice.text) || '').replace(/\s+/g, ' ').trim();
        var who = B.assignable.filter(function (p) { return (m.mentions || []).indexOf(p.name) !== -1; })[0] || B.assignable.filter(function (p) { return p.id === B.current.other || (B.current.watch || []).indexOf(p.id) !== -1; })[0];
        showDialog('Give as a task', '<form id="chTaskForm"><label>What has to be done<textarea name="title" rows="3" maxlength="300" required>' + esc(said.slice(0, 300)) + '</textarea></label>' +
            '<label>Who<select name="user_id" required><option value="">Choose…</option>' + B.assignable.map(function (p) { return '<option value="' + p.id + '"' + (who && who.id === p.id ? ' selected' : '') + '>' + esc(p.name) + '</option>'; }).join('') + '</select></label>' +
            '<label>By when (optional)<input type="datetime-local" name="due_at" min="' + localTime(new Date()) + '"></label>' +
            '<div class="ch-quick"><button type="button" data-h="1">In 1 hour</button><button type="button" data-h="3">In 3 hours</button><button type="button" data-t="0">Today 6 PM</button><button type="button" data-t="1">Tomorrow 10 AM</button></div>' +
            '<button class="ch-primary">Give the task</button></form>');
        var f = $('chTaskForm');
        if (new Date().getHours() >= 18) f.querySelector('[data-t="0"]').hidden = true;
        f.querySelector('.ch-quick').addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b) return;
            var d = new Date();
            if (b.dataset.h) d.setHours(d.getHours() + +b.dataset.h);
            else { d.setDate(d.getDate() + +b.dataset.t); d.setHours(+b.dataset.t ? 10 : 18, 0, 0, 0); }
            f.due_at.value = localTime(d);
        });
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var btn = f.querySelector('.ch-primary'); btn.disabled = true;
            ask('POST', msgUrl(m.id, 'task'), {title: f.title.value, user_id: f.user_id.value, due_at: f.due_at.value.replace('T', ' ') || null})
                .then(function () { dialog.close(); }).catch(oops).finally(function () { btn.disabled = false; });
        });
    }
    // chats first (newest on top), then people without a chat yet; each row is sent on its own
    function showForward(m) {
        showDialog('Forward to', '<p class="ch-fwd-what">' + esc(said(m).slice(0, 120) || (m.voice ? '🎤 Voice message' : 'Photo')) + '</p>' +
            '<input type="search" class="ch-find" placeholder="Search chats and people" aria-label="Search chats and people" autocomplete="off"><div class="ch-fwd-list"></div>');
        var rows = B.chats.filter(function (c) { return c.id !== B.current.id; }).map(function (c) { return {to: {chat: c.id}, name: c.title, sub: c.sub}; })
            .concat(B.people.filter(function (p) { return p.id !== B.current.other && !B.chats.some(function (c) { return c.other === p.id; }); })
                .map(function (p) { return {to: {user: p.id}, name: p.name, sub: p.role}; }));
        var into = dialogBody.querySelector('.ch-fwd-list'), search = dialogBody.querySelector('input');
        function draw() {
            var q = search.value.trim().toLowerCase();
            into.innerHTML = rows.map(function (r, i) {
                return (r.name + ' ' + r.sub).toLowerCase().indexOf(q) === -1 ? '' : '<div class="ch-fwd-row"><span><b>' + esc(r.name) + '</b><small>' + esc(r.sub) + '</small></span>' +
                    '<button type="button" data-i="' + i + '"' + (r.state ? ' disabled' : '') + ' aria-label="Send to ' + esc(r.name) + '">' + (r.state || 'Send') + '</button></div>';
            }).join('') || '<p class="ch-none">Nobody found.</p>';
        }
        search.addEventListener('input', draw);
        into.addEventListener('click', function (e) {
            var b = e.target.closest('button'), r = b && rows[+b.dataset.i];
            if (!r || r.state) return;
            r.state = 'Sending…'; draw();
            ask('POST', msgUrl(m.id, 'forward'), r.to).then(function () { r.state = 'Sent ✓'; }, function (j) { r.state = ''; oops(j); }).then(draw);
        });
        draw();
    }
    function showReaders(id) {
        showDialog('Who has read it', '<p class="ch-none">Loading…</p>');
        fetch(msgUrl(id, 'readers'), {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (j) {
            var part = function (t, icon, names) { return '<h4><i class="fas ' + icon + '"></i> ' + t + ' (' + names.length + ')</h4><ul>' + names.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul>'; };
            dialogBody.innerHTML = '<div class="ch-readers">' + part('Read', 'fa-check-double', j.read) + part('Not yet', 'fa-clock', j.waiting) + '</div>';
        }).catch(function () { dialogBody.innerHTML = '<p class="ch-none">Could not load. Try again.</p>'; });
    }
    function showTasks() {
        if (!dialog.open) showDialog('Tasks', '<p class="ch-none">Loading…</p>');
        fetch(B.urls.tasks, {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (j) {
            var part = function (t, rows) { return rows.length ? '<h4>' + t + '</h4>' + rows.map(function (x) { return taskHtml(x, x.url); }).join('') : ''; };
            var open = j.tasks.filter(function (t) { return !t.done; });
            dialogBody.innerHTML = '<div class="ch-tasklist">' + (part('For me', open.filter(function (t) { return t.mine; })) + part('Given by me', open.filter(function (t) { return !t.mine; })) + part('Done today', j.tasks.filter(function (t) { return t.done; })) ||
                '<p class="ch-none">No tasks. Open the ⋯ menu of a message and choose "Give as a task".</p>') + '</div>';
        }).catch(function () { dialogBody.innerHTML = '<p class="ch-none">Could not load. Try again.</p>'; });
    }
    function drawTaskCount(n) { var c = $('chTaskCount'); if (c) { c.hidden = !n; c.textContent = n; } }
    if ($('chTasks')) $('chTasks').addEventListener('click', showTasks);
    // tick or remove a task, in a message or in the list
    function taskEvents(root, after) {
        root.addEventListener('change', function (e) {
            var t = e.target.closest('.ch-task');
            if (t && e.target.type === 'checkbox') ask('POST', B.urls.tasks + '/' + t.dataset.task + '/done', {done: e.target.checked}).then(after).catch(function (j) { e.target.checked = !e.target.checked; oops(j); });
        });
        root.addEventListener('click', function (e) {
            var x = e.target.closest('.ch-task-x');
            if (x && confirm('Remove this task?')) ask('DELETE', B.urls.tasks + '/' + x.closest('.ch-task').dataset.task).then(after).catch(oops);
        });
    }
    taskEvents(items, function () {});
    taskEvents(dialogBody, showTasks);
    var photosBefore = null;
    function morePhotos(first) {
        fetch(B.urls.photos + (photosBefore ? '?before=' + photosBefore : ''), {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (j) {
            if (first) dialogBody.innerHTML = j.photos.length ? '<div class="ch-photos"></div><button type="button" class="ch-older" id="chPhotosMore">Show older photos</button>' : '<p class="ch-none">No photos in this chat yet.</p>';
            if (!j.photos.length) return;
            dialogBody.querySelector('.ch-photos').insertAdjacentHTML('beforeend', j.photos.map(function (p) { return '<a href="' + esc(p.src) + '" target="_blank" rel="noopener"><img src="' + esc(p.src) + '" alt="Photo from ' + esc(p.by) + '" loading="lazy"><small>' + esc(p.by) + ', ' + esc(p.at) + '</small></a>'; }).join(''));
            photosBefore = j.photos[j.photos.length - 1].id;
            $('chPhotosMore').hidden = !j.more;
            $('chPhotosMore').onclick = function () { morePhotos(false); };
        }).catch(function () { if (first) dialogBody.innerHTML = '<p class="ch-none">Could not load. Try again.</p>'; });
    }
    $('chPhotos').addEventListener('click', function () { photosBefore = null; showDialog('Photos in this chat', '<p class="ch-none">Loading…</p>'); morePhotos(true); });

    // ── pinned messages: tap goes to it, the next tap to the one before ──
    var pins = [], pinAt = 0, pinBar = $('chPinned');
    function drawPins(p) {
        if (JSON.stringify(p) !== JSON.stringify(pins)) { pins = p; pinAt = 0; }
        pinBar.hidden = !pins.length;
        if (pins.length) pinBar.innerHTML = '<i class="fas fa-thumbtack"></i><span><b>' + esc(pins[pinAt].user) + '</b> ' + esc(pins[pinAt].text) + '</span>' + (pins.length > 1 ? '<small>' + (pinAt + 1) + '/' + pins.length + '</small>' : '');
    }
    pinBar.addEventListener('click', function () { goTo(pins[pinAt].id); pinAt = (pinAt + 1) % pins.length; drawPins(pins); });
    items.addEventListener('click', function (e) {
        var b = e.target.closest('.ch-answer, .ch-smile, .ch-more, .ch-react, .ch-quote');
        if (!b) return;
        var m = b.closest('.ch-msg')._m;
        if (b.classList.contains('ch-answer')) setReply(m);
        else if (b.classList.contains('ch-quote')) goTo(+b.dataset.to);
        else if (b.classList.contains('ch-react')) ask('POST', msgUrl(m.id, 'react'), {emoji: b.dataset.emoji}).catch(oops);
        else openMenu(b, m, b.classList.contains('ch-smile'));
    });

    // ── @Name: the list above the message box ────────────────────────
    var names = $('chNames'), picks = [], pick = 0;
    function typed() {
        var before = text.value.slice(0, text.selectionStart), m = /(^|[\s(])@([^@\n]{0,40})$/.exec(before);
        return m ? {q: m[2].toLowerCase(), at: before.length - m[2].length - 1} : null;
    }
    function drawNames() {
        var t = B.mentionable.length ? typed() : null;
        picks = t ? B.mentionable.filter(function (p) {
            var n = p.name.toLowerCase();
            return n.indexOf(t.q) === 0 || (t.q && n.indexOf(' ' + t.q) !== -1);
        }).slice(0, 8) : [];
        pick = Math.min(pick, Math.max(picks.length - 1, 0));
        names.hidden = !picks.length;
        names.innerHTML = picks.map(function (p, i) {
            return '<button type="button" role="option" data-i="' + i + '" aria-selected="' + (i === pick) + '" class="' + (i === pick ? 'is-on' : '') + '">' + esc(p.name) + ' <small>' + esc(p.role) + '</small></button>';
        }).join('');
    }
    function choose(i) {
        var t = typed(), p = picks[i];
        if (!t || !p) return;
        var end = text.selectionStart, head = text.value.slice(0, t.at) + '@' + p.name + ' ';
        text.value = head + text.value.slice(end);
        text.focus();
        text.setSelectionRange(head.length, head.length);
        pick = 0; drawNames();
    }
    text.addEventListener('input', function () { pick = 0; drawNames(); });
    text.addEventListener('click', drawNames);
    text.addEventListener('blur', function () { names.hidden = true; });
    names.addEventListener('mousedown', function (e) { e.preventDefault(); });       // keeps the keyboard open
    names.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) choose(+b.dataset.i); });
    text.addEventListener('keydown', function (e) {
        if (names.hidden || e.isComposing) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { pick = (pick + (e.key === 'ArrowDown' ? 1 : -1) + picks.length) % picks.length; drawNames(); }
        else if (e.key === 'Enter' || e.key === 'Tab') choose(pick);
        else if (e.key === 'Escape') names.hidden = true;
        else return;
        e.preventDefault();
        e.stopImmediatePropagation();               // Enter picks the name, it does not send
    });

    function loadOlder() {
        var btn = $('chOlder');
        btn.disabled = true;
        return fetch(B.urls.older + '?before=' + oldestId, {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) { btn.hidden = j.messages.length < 60; if (j.messages.length || btn.hidden) prepend(j.messages); })
            .finally(function () { btn.disabled = false; });
    }
    $('chOlder').addEventListener('click', loadOlder);

    // ── who is online ────────────────────────────────────────────────
    function online(id) { var p = B.presence[id]; return !!(p && p.on); }
    function dot(id) { return online(id) ? '<span class="ch-dot" title="Online"></span>' : ''; }
    function lastSeen(id) {
        var p = B.presence[id];
        if (!p || p.ago == null) return '';
        if (p.on) return 'Online';
        var m = Math.round(p.ago / 60);
        if (m < 60) return 'Last seen ' + Math.max(m, 1) + ' min ago';
        var h = Math.round(m / 60);
        if (h < 24) return 'Last seen ' + h + ' h ago';
        var d = Math.round(h / 24);
        return 'Last seen ' + d + (d === 1 ? ' day' : ' days') + ' ago';
    }
    function seenHtml(id) { return online(id) ? '<span class="ch-on">Online</span>' : esc(lastSeen(id) || 'Not seen yet'); }
    // office group: everybody with how long ago they were here, latest first
    function drawMembers() {
        var ago = function (p) { var x = B.presence[p.id]; return x && x.ago != null ? x.ago : Infinity; };
        dialogBody.innerHTML = '<div class="ch-members">' + B.people.slice().sort(function (a, b) { var x = ago(a), y = ago(b); return x === y ? 0 : x - y; }).map(function (p) {
            return '<a class="ch-item" href="' + B.urls.direct + '/' + p.id + '"><span class="ch-avatar is-direct">' + esc(p.name.charAt(0).toUpperCase()) + dot(p.id) + '</span>' +
                '<span class="ch-item-text"><b>' + esc(p.name) + '</b><p>' + esc(p.role) + ' · ' + seenHtml(p.id) + '</p></span></a>';
        }).join('') + '</div>';
    }
    if ($('chMembers')) $('chMembers').addEventListener('click', function () { showDialog('Who is online', ''); drawMembers(); });
    function drawHeadPresence() {
        var el = $('chHeadPresence'), av = $('chHeadAvatar'), c = B.current, html = '', dotFor = null;
        if (c.type === 'direct') {
            var t = lastSeen(c.other);
            if (t) html = (online(c.other) ? '<span class="ch-on">Online</span>' : esc(t)) + ' · ';
            dotFor = c.other;
        } else if (c.type === 'team') {
            var n = B.people.filter(function (p) { return online(p.id); }).length;
            html = '<span class="ch-on">' + (n + 1) + ' online</span> · ';      // + yourself
        } else if (c.type === 'ticket' && c.watch && c.watch.length) {
            var on = c.watch.some(online);
            var seen = c.watch.map(lastSeen).filter(Boolean)[0];
            if (on) html = '<span class="ch-on">Technician online</span> · ';
            else if (seen) html = 'Technician ' + esc(seen.charAt(0).toLowerCase() + seen.slice(1)) + ' · ';
            dotFor = on ? c.watch.filter(online)[0] : null;
        }
        el.innerHTML = html;
        var old = av.querySelector('.ch-dot');
        if (old) old.remove();
        if (dotFor && online(dotFor)) av.insertAdjacentHTML('beforeend', dot(dotFor));
    }

    // ── list on the left ─────────────────────────────────────────────
    function drawList(chats) {
        B.chats = chats;
        var q = find.value.trim().toLowerCase();
        var rows = chats.filter(function (c) { return !q || (c.title + ' ' + c.sub).toLowerCase().indexOf(q) !== -1; });
        list.innerHTML = rows.length ? rows.map(function (c) {
            var avatar = (c.icon ? '<i class="fas ' + c.icon + '"></i>' : esc(c.initial)) + (c.other ? dot(c.other) : '');
            return '<a role="listitem" class="ch-item' + (c.id === B.current.id ? ' is-on' : '') + (c.unread ? ' has-unread' : '') + '" href="' + B.urls.index + '?c=' + c.id + '">' +
                '<span class="ch-avatar is-' + c.type + '">' + avatar + '</span>' +
                '<span class="ch-item-text"><span class="ch-item-top"><b>' + esc(c.title) + '</b><time>' + esc(shortWhen(c.at)) + '</time></span>' +
                '<p>' + (c.id !== B.current.id && draft(c.id) ? '<span class="ch-draft">Draft:</span> ' + esc(draft(c.id)) : esc(c.last || c.sub)) + '</p>' + (c.other ? '<small class="ch-ago">' + seenHtml(c.other) + '</small>' : '') + '</span>' +
                (c.mention && c.id !== B.current.id ? '<span class="ch-badge ch-you" title="Someone mentioned you">@</span>' : '') +
                (c.unread ? '<span class="ch-badge">' + (c.unread > 99 ? '99+' : c.unread) + '</span>' : '') + '</a>';
        }).join('') : (q.length > 1 ? '' : '<p class="ch-none">No chat found.</p>');
        if (q) drawPeople(q, true);
        if (q && found.q === q) drawFound();
        var total = chats.reduce(function (s, c) { return s + (c.id === B.current.id ? 0 : c.unread); }, 0);
        if (window.panelChatBadge) window.panelChatBadge(total);
    }
    function drawPeople(q, inline) {
        var rows = B.people.filter(function (p) { return !q || (p.name + ' ' + p.role).toLowerCase().indexOf(q) !== -1; });
        // online people first
        rows = rows.slice().sort(function (a, b) { return (online(b.id) ? 1 : 0) - (online(a.id) ? 1 : 0); });
        var html = rows.map(function (p) {
            return '<a role="listitem" class="ch-item" href="' + B.urls.direct + '/' + p.id + '">' +
                '<span class="ch-avatar is-direct">' + esc(p.name.charAt(0).toUpperCase()) + dot(p.id) + '</span>' +
                '<span class="ch-item-text"><span class="ch-item-top"><b>' + esc(p.name) + '</b></span><p>' + esc(p.role) +
                ' · ' + seenHtml(p.id) + '</p></span></a>';
        }).join('');
        if (inline) {
            if (rows.length) list.insertAdjacentHTML('beforeend', '<div class="ch-sep">People</div>' + html);
        } else {
            peopleBox.innerHTML = '<div class="ch-sep">Start a chat with</div>' + (html || '<p class="ch-none">Nobody else can chat yet.</p>');
        }
    }
    $('chNew').addEventListener('click', function () {
        var show = peopleBox.hidden;
        peopleBox.hidden = !show; list.hidden = show;
        this.classList.toggle('is-on', show);
        if (show) drawPeople('', false);
    });
    find.addEventListener('input', function () { peopleBox.hidden = true; list.hidden = false; drawList(B.chats); lookUp(); });
    // messages with these words, from every chat this person can read
    var found = {q: '', rows: []}, findTimer = null;
    function drawFound() {
        list.insertAdjacentHTML('beforeend', '<div class="ch-sep">Messages</div>' + (found.rows.map(function (r) {
            return '<a role="listitem" class="ch-item" href="' + esc(r.url) + '"><span class="ch-item-text"><span class="ch-item-top"><b>' + esc(r.chat) + '</b><time>' + esc(shortWhen(r.at)) + '</time></span><p class="ch-found">' + esc(r.user) + ': ' + esc(r.text) + '</p></span></a>';
        }).join('') || '<p class="ch-none">No message with these words.</p>'));
    }
    function lookUp() {
        clearTimeout(findTimer);
        var q = find.value.trim();
        if (q.length < 2) return;
        findTimer = setTimeout(function () {
            fetch(B.urls.search + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) throw r; return r.json(); })
                .then(function (j) { if (find.value.trim() !== q) return; found = {q: q.toLowerCase(), rows: j.results}; drawList(B.chats); }).catch(function () {});
        }, 350);
    }

    // ── sending ──────────────────────────────────────────────────────
    function grow() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 140) + 'px'; }
    text.addEventListener('input', grow);
    // what is typed but not sent stays, also when another chat is opened or the phone closes the page
    function draftKey(chat) { return 'panelChatDraft.' + B.me + '.' + chat; }
    function draft(chat) { try { return localStorage.getItem(draftKey(chat)) || ''; } catch (e) { return ''; } }
    function saveDraft() {
        if (editing) return;
        try {
            if (text.value.trim()) localStorage.setItem(draftKey(B.current.id), text.value); else localStorage.removeItem(draftKey(B.current.id));
        } catch (e) { /* private window: nothing is kept */ }
    }
    text.addEventListener('input', saveDraft);
    var coarse = matchMedia('(pointer: coarse)').matches;
    text.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !coarse && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', {cancelable: true})); }
    });

    // phone photos are large: shrink to 1600 px JPEG before sending
    function shrink(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) return resolve(file);
            createImageBitmap(file).then(function (img) {
                var scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                if (scale === 1 && file.size < 1500000) return resolve(file);
                var c = document.createElement('canvas');
                c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (b) { resolve(b ? new File([b], (file.name || 'photo').replace(/\.\w+$/, '') + '.jpg', {type: 'image/jpeg'}) : file); }, 'image/jpeg', 0.82);
            }).catch(function () { resolve(file); });
        });
    }
    fileIn.addEventListener('change', function () {
        var f = this.files[0];
        this.value = '';
        if (!f) return;
        if (!/^image\//.test(f.type)) { alert('Only photos can be sent.'); return; }
        shrink(f).then(function (small) {
            photo = small;
            $('chPreviewImg').src = URL.createObjectURL(small);
            $('chPreview').hidden = false;
            text.focus();
        });
    });
    $('chPreviewDrop').addEventListener('click', function () { photo = null; $('chPreview').hidden = true; });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (editing) { saveEdit(); return; }
        var body = text.value.trim();
        if (!body && !photo) return;
        queue({body: body, photo: photo});
        text.value = ''; grow(); saveDraft(); photo = null; $('chPreview').hidden = true; drawNames();
        if (!coarse) text.focus();
    });

    // ── messages on their way (public/js/chat-outbox.js keeps them on the device until they are sent) ──
    var outbox = window.panelChatOutbox, waitBox = $('chWaiting'), pictures = {};
    function queue(m) {
        var to = replyTo && message(replyTo);
        setReply(null);
        atEnd = true;
        return outbox.add(Object.assign({chat: B.current.id, reply: to ? to.id : null, replyText: to ? {user: to.mine ? 'You' : to.user, text: to.body || (to.voice ? '🎤 Voice message' : 'Photo')} : null}, m)).then(toBottom);
    }
    var STATE = {sending: ['fa-clock', 'Sending…'], offline: ['fa-wifi', 'Waiting for internet'], server: ['fa-clock', 'Waiting, trying again'], login: ['fa-sign-in-alt', 'Reload the page to send']};
    function waitingHtml(m) {
        var s = STATE[m.state], pic = '';
        if (m.photo) pic = '<img alt="Photo" src="' + (pictures[m.key] = pictures[m.key] || URL.createObjectURL(m.photo)) + '">';
        return '<div class="ch-msg is-mine is-first ch-sending' + (m.failed ? ' is-failed' : '') + '" data-key="' + esc(m.key) + '"><div class="ch-bubble">' +
            (m.replyText ? '<span class="ch-quote"><b>' + esc(m.replyText.user) + '</b><span>' + esc(m.replyText.text) + '</span></span>' : '') +
            pic + (m.voice ? '🎤 Voice message ' + mmss(m.seconds) : '') + linkify(m.body) + '</div>' +
            '<div class="ch-state-line" role="status">' + (m.failed ? '<i class="fas fa-exclamation-circle"></i> ' + esc(m.failed) + ' <button type="button" data-out="retry">Send again</button>'
                : '<i class="fas ' + s[0] + '"></i> ' + s[1]) +
            (m.state === 'sending' ? '' : ' <button type="button" data-out="drop">Delete</button>') + '</div></div>';
    }
    function drawWaiting() {
        return outbox.list(B.current.id).then(function (ms) {
            waiting = ms;
            var html = ms.map(waitingHtml).join('');
            if (waitBox._html !== html) { waitBox._html = html; waitBox.innerHTML = html; }
            Object.keys(pictures).forEach(function (k) { if (!ms.some(function (m) { return m.key === k; })) { URL.revokeObjectURL(pictures[k]); delete pictures[k]; } });
            drawEmpty();
            if (atEnd) toBottom();
        });
    }
    outbox.on(function (e) {
        if (e.type === 'sent' && e.chat === B.current.id) append([e.message]);
        drawWaiting();
    });
    waitBox.addEventListener('click', function (e) {
        var b = e.target.closest('[data-out]'), key = b && b.closest('.ch-msg').dataset.key;
        if (!b) return;
        if (b.dataset.out === 'retry') outbox.retry(key);
        else if (confirm('Delete this message? It has not been sent.')) outbox.drop(key);
    });

    // ── one-tap answers ──────────────────────────────────────────────
    $('chQuick').addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b || b.disabled) return;
        b.disabled = true;                      // a double tap is one message
        setTimeout(function () { b.disabled = false; }, 1500);
        queue({body: b.textContent});           // what is being typed stays where it is
    });

    // ── recording a voice message ────────────────────────────────────
    var mic = $('chMic'), recBar = $('chRec'), recSend = $('chRecSend'), rec = null, recTimer = null;
    var MAX = {{ \App\Services\TeamChat::MAX_VOICE_SECONDS }};
    mic.hidden = !(window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    // m4a plays everywhere (older iPhones cannot play webm), so it is asked for first
    function recType() {
        return ['audio/mp4;codecs=mp4a.40.2', 'audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'].filter(function (t) { return MediaRecorder.isTypeSupported(t); })[0] || '';
    }
    function recBarShow(on) { recBar.hidden = !on; form.hidden = on; recBar.classList.remove('is-ready'); $('chRecText').textContent = 'Recording…'; $('chRecTime').textContent = '0:00'; }
    function recClose() {
        clearInterval(recTimer);
        var r = rec; rec = null;
        window.panelChatQuiet = false;
        if (r) {
            if (r.mr.state !== 'inactive') r.mr.stop();
            r.stream.getTracks().forEach(function (t) { t.stop(); });
        }
        recBarShow(false);
    }
    mic.addEventListener('click', function () {
        if (rec) return;
        mic.disabled = true;
        navigator.mediaDevices.getUserMedia({audio: {echoCancellation: true, noiseSuppression: true}}).then(function (stream) {
            player.pause();
            var type = recType(), opts = {audioBitsPerSecond: 32000};
            if (type) opts.mimeType = type;
            var r = {stream: stream, chunks: [], start: Date.now(), seconds: 0};
            try { r.mr = new MediaRecorder(stream, opts); r.mr.ondataavailable = function (e) { if (e.data.size) r.chunks.push(e.data); }; }
            catch (e) { stream.getTracks().forEach(function (t) { t.stop(); }); throw e; }
            r.done = new Promise(function (ok) {
                r.mr.onstop = function () {              // sent, 5 minutes reached, or the phone took the microphone away
                    r.seconds = Math.max(1, Math.min(MAX, Math.round((Date.now() - r.start) / 1000)));
                    r.blob = new Blob(r.chunks, {type: r.mr.mimeType || type});
                    clearInterval(recTimer);
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    window.panelChatQuiet = false;
                    if (rec === r) { recBar.classList.add('is-ready'); $('chRecTime').textContent = mmss(r.seconds); $('chRecText').textContent = 'Ready to send'; }
                    ok();
                };
            });
            r.mr.start();
            rec = r;
            window.panelChatQuiet = true;                 // no "ding" in the recording
            recBarShow(true);
            recTimer = setInterval(function () {
                var s = (Date.now() - r.start) / 1000;
                $('chRecTime').textContent = mmss(Math.floor(s));
                if (s >= MAX && r.mr.state !== 'inactive') r.mr.stop();
            }, 250);
        }).catch(function (e) {
            alert(e.name === 'NotAllowedError' ? 'The microphone is blocked for this site. Allow it in the browser settings (the lock icon next to the address).'
                : e.name === 'NotFoundError' ? 'No microphone found on this device.' : 'The microphone could not be started. Another app may be using it.');
        }).finally(function () { mic.disabled = false; });
    });
    $('chRecDrop').addEventListener('click', recClose);
    recSend.addEventListener('click', function () {
        var r = rec;
        if (!r || recSend.disabled) return;
        recSend.disabled = $('chRecDrop').disabled = true;
        if (r.mr.state !== 'inactive') r.mr.stop();
        r.done.then(function () { return queue({voice: r.blob, seconds: r.seconds}); })
            .then(recClose)
            .finally(function () { recSend.disabled = $('chRecDrop').disabled = false; });
    });
    window.addEventListener('beforeunload', function (e) { if (rec) { e.preventDefault(); e.returnValue = ''; } });

    // ── news every few seconds (no websockets on the hosted panel) ───
    var timer = null, failures = 0, since = B.now;
    function poll() {
        clearTimeout(timer);
        var url = B.urls.feed + '?c=' + B.current.id + '&after=' + lastId + '&since=' + since + '&read=' + (document.hidden ? 0 : 1) + (B.current.type === 'ticket' ? '&events=' + lastEvent : '');
        fetch(url, {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) throw r; return r.json(); })
            .then(function (j) {
                failures = 0;
                if (j.messages.length) {
                    var fresh = j.messages.some(function (m) { return !m.mine && !seen[m.id]; });
                    j.messages.forEach(function (m) { if (seen[m.id]) redraw(m); });      // my own, shown when it was sent
                    append(j.messages);
                    lastId = Math.max(lastId, j.messages[j.messages.length - 1].id);
                    if (fresh && window.panelChatSound) window.panelChatSound();
                }
                addEvents(j.events || []);
                (j.deleted || []).forEach(markDeleted);
                (j.changed || []).forEach(redraw);
                since = j.now;
                drawPins(j.pins || []);
                drawTaskCount(j.tasks);
                if (j.seen !== seenUpTo) { seenUpTo = j.seen; drawSeen(); }
                B.presence = j.presence || {};
                drawHeadPresence();
                if (dialog.open && dialogBody.querySelector('.ch-members')) drawMembers();
                if (!list.hidden || find.value) drawList(j.chats); else { B.chats = j.chats; drawPeople('', false); }
            })
            .catch(function () { failures++; })
            .finally(function () {
                var wait = document.hidden ? 15000 : 4000;
                timer = setTimeout(poll, Math.min(wait * Math.pow(2, Math.min(failures, 3)), 60000));
            });
    }
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

    // ── alerts and sound (window.panelChatPush / panelChatSound live in layouts/navbar_scripts) ──
    var alertsBtn = $('chAlerts'), soundBtn = $('chSound');
    window.addEventListener('load', function () {
        var P = window.panelChatPush;
        function showAlerts() {
            var s = P ? P.state() : 'unsupported';
            alertsBtn.hidden = s === 'granted' || s === 'unsupported';
            if (s === 'denied') {
                alertsBtn.hidden = false;
                alertsBtn.disabled = true;
                alertsBtn.querySelector('span').textContent = 'Notifications are blocked for this site. Allow them in the browser settings (the lock icon next to the address).';
            }
        }
        if (P) {
            showAlerts();
            alertsBtn.addEventListener('click', function () { P.enable().then(showAlerts); });
        }
        function showSound() {
            var on = window.panelChatSoundOn ? window.panelChatSoundOn() : true;
            soundBtn.innerHTML = '<i class="fas ' + (on ? 'fa-volume-up' : 'fa-volume-mute') + '"></i>';
            soundBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            soundBtn.title = on ? 'Message sound is on (tap to turn off)' : 'Message sound is off (tap to turn on)';
        }
        showSound();
        soundBtn.addEventListener('click', function () {
            if (!window.panelChatSoundOn) return;
            window.panelChatSoundOn(!window.panelChatSoundOn());
            showSound();
            if (window.panelChatSoundOn() && window.panelChatSound) window.panelChatSound();
        });
    });

    // ── start ────────────────────────────────────────────────────────
    window.panelChatPoll = poll;          // a web push arrived: ask now
    window.panelChatOpen = B.current.id;   // the navbar does not pop up messages of the chat on screen
    $('chOlder').hidden = B.messages.length < 60;
    events = B.events; lastEvent = events.length ? events[events.length - 1].id : 0;
    lastId = B.messages.length ? B.messages[B.messages.length - 1].id : 0;
    rebuild(B.messages);
    drawEmpty();
    drawSeen();
    drawWaiting();
    if (draft(B.current.id)) { text.value = draft(B.current.id); grow(); }
    drawList(B.chats);
    drawHeadPresence();
    drawPins(B.pins);
    drawTaskCount(B.taskCount);
    toBottom();
    if (B.target) goTo(B.target);
    if (!coarse) text.focus();
    setTimeout(poll, 1500);
})();
</script>

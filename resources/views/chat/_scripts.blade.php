<script>
(function () {
    'use strict';
    var B = @json($boot);
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var $ = function (id) { return document.getElementById(id); };
    var items = $('chItems'), box = $('chMsgs'), list = $('chList'), peopleBox = $('chPeople'), find = $('chFind');
    var text = $('chText'), form = $('chForm'), sendBtn = $('chSend'), fileIn = $('chFile');
    var seen = {}, lastId = 0, oldestId = null, lastDay = null, lastUser = null, photo = null, seenUpTo = B.seen, busy = false;
    var showsNames = B.current.type !== 'direct';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; });
    }
    function linkify(s) {
        return esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>');
    }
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

    // ── voice messages: one plays at a time ──────────────────────────
    var player = new Audio(), playing = null;
    player.preload = 'none';
    function mmss(s) { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
    function voiceHtml(m) {
        return '<div class="ch-voice" data-src="' + esc(m.file) + '" data-seconds="' + (m.voice.seconds || 0) + '">' +
            '<button type="button" aria-label="Play the voice message"><i class="fas fa-play"></i></button>' +
            '<input type="range" min="0" max="1000" value="0" aria-label="Position"><span>' + mmss(m.voice.seconds) + '</span></div>';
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
        el.className = 'ch-msg' + (m.mine ? ' is-mine' : '');
        el.dataset.id = m.id;
        var d = new Date(m.at), html = '';
        if (m.deleted) {
            html = '<div class="ch-bubble is-deleted"><i class="fas fa-ban"></i> Message deleted</div>';
        } else {
            html = '<div class="ch-bubble">' +
                (m.voice ? voiceHtml(m) : m.file ? '<a href="' + esc(m.file) + '" target="_blank" rel="noopener"><img src="' + esc(m.file) + '" alt="Photo" loading="lazy"></a>' : '') +
                (m.body ? linkify(m.body) : '') +
                '<div class="ch-meta">' + (m.can_del ? '<button type="button" class="ch-del" title="Delete" aria-label="Delete this message"><i class="fas fa-trash"></i></button>' : '') +
                '<time datetime="' + esc(m.at) + '">' + clock(d) + '</time></div></div>';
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
    var lastMsg = null;
    function append(ms) {
        var stick = nearBottom() || !lastId;
        ms.forEach(renderOne);
        $('chEmpty').hidden = Object.keys(seen).length > 0;
        drawSeen();
        if (stick) toBottom();
    }
    function prepend(ms) {
        // simplest correct way: rebuild with the older page in front
        var all = ms.concat(Array.prototype.map.call(items.querySelectorAll('.ch-msg'), function (el) { return el._m; }));
        var height = box.scrollHeight;
        items.innerHTML = ''; seen = {}; lastDay = null; lastMsg = null; oldestId = null;
        var keep = lastId; lastId = 0;
        all.forEach(function (m) { renderOne(m); });
        lastId = Math.max(lastId, keep);
        box.scrollTop = box.scrollHeight - height;
        drawSeen();
    }
    function renderOne(m) {
        if (seen[m.id]) return;
        seen[m.id] = true;
        var d = new Date(m.at);
        if (lastDay !== dayKey(d)) { items.appendChild(dayDivider(d)); lastDay = dayKey(d); lastMsg = null; }
        var el = bubble(m);
        el._m = m;
        decorate(el, m, lastMsg);
        items.appendChild(el);
        lastMsg = m;
        lastId = Math.max(lastId, m.id);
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

    items.addEventListener('click', function (e) {
        var del = e.target.closest('.ch-del');
        if (!del) return;
        var el = del.closest('.ch-msg');
        if (!confirm('Delete this message for everyone?')) return;
        fetch(B.urls.delete + '/' + el.dataset.id, {method: 'DELETE', headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) throw r; el.querySelector('.ch-bubble').outerHTML = '<div class="ch-bubble is-deleted"><i class="fas fa-ban"></i> Message deleted</div>'; })
            .catch(function () { alert('Could not delete it. Try again.'); });
    });

    $('chOlder').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        fetch(B.urls.older + '?before=' + oldestId, {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) { if (j.messages.length) prepend(j.messages); btn.hidden = j.messages.length < 60; })
            .finally(function () { btn.disabled = false; });
    });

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
    function drawHeadPresence() {
        var el = $('chHeadPresence'), av = $('chHeadAvatar'), c = B.current, html = '', dotFor = null;
        if (c.type === 'direct') {
            var t = lastSeen(c.other);
            if (t) html = ' · ' + (online(c.other) ? '<span class="ch-on">Online</span>' : esc(t));
            dotFor = c.other;
        } else if (c.type === 'team') {
            var n = B.people.filter(function (p) { return online(p.id); }).length;
            html = ' · <span class="ch-on">' + (n + 1) + ' online</span>';      // + yourself
        } else if (c.type === 'ticket' && c.watch && c.watch.length) {
            var on = c.watch.some(online);
            var seen = c.watch.map(lastSeen).filter(Boolean)[0];
            if (on) html = ' · <span class="ch-on">Technician online</span>';
            else if (seen) html = ' · Technician ' + esc(seen.charAt(0).toLowerCase() + seen.slice(1));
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
                '<p>' + esc(c.last || c.sub) + '</p></span>' +
                (c.unread ? '<span class="ch-badge">' + (c.unread > 99 ? '99+' : c.unread) + '</span>' : '') + '</a>';
        }).join('') : '<p class="ch-none">No chat found.</p>';
        if (q) drawPeople(q, true);
        var total = chats.reduce(function (s, c) { return s + (c.id === B.current.id ? 0 : c.unread); }, 0);
        if (window.panelChatBadge) window.panelChatBadge(total);
    }
    function drawPeople(q, inline) {
        var rows = B.people.filter(function (p) { return !q || (p.name + ' ' + p.role).toLowerCase().indexOf(q) !== -1; });
        // online people first
        rows = rows.slice().sort(function (a, b) { return (online(b.id) ? 1 : 0) - (online(a.id) ? 1 : 0); });
        var html = rows.map(function (p) {
            var seen = lastSeen(p.id);
            return '<a role="listitem" class="ch-item" href="' + B.urls.direct + '/' + p.id + '">' +
                '<span class="ch-avatar is-direct">' + esc(p.name.charAt(0).toUpperCase()) + dot(p.id) + '</span>' +
                '<span class="ch-item-text"><span class="ch-item-top"><b>' + esc(p.name) + '</b></span><p>' + esc(p.role) +
                (seen ? ' · ' + (online(p.id) ? '<span class="ch-on">Online</span>' : esc(seen)) : '') + '</p></span></a>';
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
    find.addEventListener('input', function () { peopleBox.hidden = true; list.hidden = false; drawList(B.chats); });

    // ── sending ──────────────────────────────────────────────────────
    function grow() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 140) + 'px'; }
    text.addEventListener('input', grow);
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
        var body = text.value.trim();
        if ((!body && !photo) || busy) return;
        busy = true; sendBtn.disabled = true;
        var fd = new FormData();
        fd.append('body', body);
        if (photo) fd.append('photo', photo);
        fetch(B.urls.send, {method: 'POST', body: fd, headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}})
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); })
            .then(function (j) {
                text.value = ''; grow(); photo = null; $('chPreview').hidden = true;
                append([j.message]); toBottom();
            })
            .catch(function (j) {
                var msg = (j && (j.errors ? Object.values(j.errors)[0][0] : j.message)) || 'Not sent. Check the internet and try again.';
                alert(msg);
            })
            .finally(function () { busy = false; sendBtn.disabled = false; if (!coarse) text.focus(); });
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
        if (rec || busy) return;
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
        r.done.then(function () {
            $('chRecText').textContent = 'Sending…';
            var fd = new FormData();
            fd.append('voice', r.blob, 'voice');
            fd.append('seconds', r.seconds);
            return fetch(B.urls.send, {method: 'POST', body: fd, headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}});
        }).then(function (x) { return x.json().then(function (j) { if (!x.ok) throw j; return j; }); })
            .then(function (j) { recClose(); append([j.message]); toBottom(); })
            .catch(function (j) {
                // the recording is kept: tap send again
                $('chRecText').textContent = 'Not sent, tap to try again';
                if (j && !(j instanceof Error)) alert(j.errors ? Object.values(j.errors)[0][0] : (j.message || 'Not sent.'));
            })
            .finally(function () { recSend.disabled = $('chRecDrop').disabled = false; });
    });
    window.addEventListener('beforeunload', function (e) { if (rec) { e.preventDefault(); e.returnValue = ''; } });

    // ── news every few seconds (no websockets on the hosted panel) ───
    var timer = null, failures = 0;
    function poll() {
        clearTimeout(timer);
        var url = B.urls.feed + '?c=' + B.current.id + '&after=' + lastId + '&read=' + (document.hidden ? 0 : 1);
        fetch(url, {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) throw r; return r.json(); })
            .then(function (j) {
                failures = 0;
                if (j.messages.length) {
                    var fresh = j.messages.some(function (m) { return !m.mine && !seen[m.id]; });
                    append(j.messages);
                    if (fresh && window.panelChatSound) window.panelChatSound();
                }
                (j.deleted || []).forEach(function (id) {
                    var b = items.querySelector('.ch-msg[data-id="' + id + '"] .ch-bubble:not(.is-deleted)');
                    if (b) b.outerHTML = '<div class="ch-bubble is-deleted"><i class="fas fa-ban"></i> Message deleted</div>';
                });
                if (j.seen !== seenUpTo) { seenUpTo = j.seen; drawSeen(); }
                B.presence = j.presence || {};
                drawHeadPresence();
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
    append(B.messages);
    $('chOlder').hidden = B.messages.length < 60;
    drawList(B.chats);
    drawHeadPresence();
    toBottom();
    if (!coarse) text.focus();
    setTimeout(poll, 1500);
})();
</script>

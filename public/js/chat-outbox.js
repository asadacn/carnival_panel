/*
 * Team chat outbox: every message goes in here first and leaves when the server has it.
 *
 * Without internet it waits on the device (IndexedDB, photos and recordings too) and is sent by
 * itself from whichever panel page is open when the connection is back. Each message carries a key,
 * so trying again after a lost answer never makes a double (ChatController::send).
 * Messages belong to the user who wrote them: someone else signing in on this device never sends them.
 */
(function () {
    'use strict';
    if (window.panelChatOutbox) return;
    var tag = document.currentScript, me = +tag.dataset.user, url = tag.dataset.url;
    var DAY = 864e5;
    var memory = {};            // what the device would not store (private window, no space): kept while the page lives
    var listeners = [], running = false, again = false, timer = null, tries = 0, sending = null, why = null;
    var channel = window.BroadcastChannel ? new BroadcastChannel('panel-chat-outbox') : null;

    // ── storage ──────────────────────────────────────────────────────
    var db = new Promise(function (ok) {
        try {
            var r = indexedDB.open('panel-chat', 1);
            r.onupgradeneeded = function () { r.result.createObjectStore('outbox', {keyPath: 'key'}); };
            r.onsuccess = function () { ok(r.result); };
            r.onerror = r.onblocked = function () { ok(null); };
        } catch (e) { ok(null); }
    });
    function store(mode, work) {
        return db.then(function (d) {
            if (!d) return null;
            return new Promise(function (ok, no) {
                var t = d.transaction('outbox', mode), r = work(t.objectStore('outbox'));
                t.oncomplete = function () { ok(r.result); };
                t.onerror = t.onabort = function () { no(t.error); };
            });
        });
    }
    function save(m) {
        return db.then(function (d) {
            if (!d) throw new Error('no storage');
            return store('readwrite', function (s) { return s.put(m); });
        }).then(function () { delete memory[m.key]; }, function () { memory[m.key] = m; });
    }
    function remove(key) {
        delete memory[key];
        return store('readwrite', function (s) { return s.delete(key); }).catch(function () {});
    }
    function all() {
        return store('readonly', function (s) { return s.getAll(); }).catch(function () { return []; }).then(function (rows) {
            return (rows || []).filter(function (m) { return !memory[m.key]; }).concat(Object.values(memory))
                .filter(function (m) { return m.user === me; })
                .sort(function (a, b) { return a.at - b.at || (a.key < b.key ? -1 : 1); });
        });
    }

    // ── telling the pages ────────────────────────────────────────────
    function tell(event) { listeners.forEach(function (fn) { fn(event); }); }
    function changed() { tell({type: 'changed'}); if (channel) channel.postMessage('changed'); }
    if (channel) channel.onmessage = function () { tell({type: 'changed'}); };

    // ── sending, oldest first, one at a time ─────────────────────────
    function post(m) {
        var fd = new FormData();
        fd.append('key', m.key);
        fd.append('body', m.body || '');
        if (m.photo) fd.append('photo', m.photo, m.photo.name || 'photo.jpg');
        if (m.voice) { fd.append('voice', m.voice, 'voice'); fd.append('seconds', m.seconds); }
        if (m.reply) fd.append('reply_to', m.reply);
        // sent from another page: what others wrote in that chat meanwhile has not been read
        if (document.hidden || window.panelChatOpen !== m.chat) fd.append('later', 1);
        var stop = window.AbortController ? new AbortController() : null;
        var limit = setTimeout(function () { if (stop) stop.abort(); }, m.photo || m.voice ? 120000 : 30000);
        return fetch(url + '/' + m.chat + '/messages', {
            method: 'POST', body: fd, credentials: 'same-origin', signal: stop ? stop.signal : undefined,
            headers: {'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content, 'Accept': 'application/json'}
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { return {status: r.status, json: j}; });
        }).finally(function () { clearTimeout(limit); });
    }

    // true = go on with the next one, false = stop, try again later
    function sendOne(m) {
        if (Date.now() - m.at > DAY && !m.anyway) {
            m.failed = 'Waited more than a day. Still send it?';
            return save(m).then(changed).then(function () { return true; });
        }
        if (navigator.onLine === false) { why = 'offline'; return Promise.resolve(false); }
        sending = m.key; why = null; tell({type: 'changed'});
        return post(m).then(function (a) {
            // a sign-in page of a public wifi also answers "200": only a real message counts
            if (a.status === 200 && a.json.message && a.json.message.id) {
                tries = 0;
                return remove(m.key).then(function () {
                    sending = null;
                    tell({type: 'sent', key: m.key, chat: m.chat, message: a.json.message});
                    changed();
                    return true;
                });
            }
            if ([403, 404, 413, 422].indexOf(a.status) !== -1) {      // trying again would not help
                m.failed = a.status === 422 ? (a.json.errors ? Object.values(a.json.errors)[0][0] : a.json.message) || 'Not sent.'
                    : a.status === 413 ? 'The file is too big.' : 'You can no longer write in this chat.';
                return save(m).then(function () { sending = null; changed(); return true; });
            }
            why = a.status === 401 || a.status === 419 ? 'login' : 'server';
            return false;
        }, function () { why = 'offline'; return false; });
    }

    function round() {
        return all().then(function (rows) {
            rows = rows.filter(function (m) { return !m.failed; });
            return rows.reduce(function (before, m) {
                return before.then(function (go) { return go && sendOne(m); });
            }, Promise.resolve(true));
        });
    }
    // one tab at a time, where the browser can say so
    function alone(work) {
        if (!navigator.locks) return work();
        return navigator.locks.request('panel-chat-outbox', {ifAvailable: true}, function (lock) { return lock ? work() : 'busy'; });
    }
    function flush() {
        if (running) { again = true; return; }
        running = true; again = false;
        clearTimeout(timer);
        alone(round).catch(function () { return false; }).then(function (done) {
            running = false; sending = null;
            tell({type: 'changed'});
            if (done === true) { if (again) flush(); return; }
            // 3, 6, 12, 24, 48, 60 s ...; at once when the phone says it is online again
            timer = setTimeout(flush, done === 'busy' ? 3000 : Math.min(3000 * Math.pow(2, tries++), 60000));
        });
    }
    function now() { tries = 0; flush(); }
    window.addEventListener('online', now);
    window.addEventListener('offline', function () { why = 'offline'; tell({type: 'changed'}); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) now(); });

    var lastAt = 0;
    function newKey() {
        var b = crypto.getRandomValues(new Uint8Array(16));
        return Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    }

    window.panelChatOutbox = {
        /** @param m {chat, body, reply, replyText, photo: File, voice: Blob, seconds} */
        add: function (m) {
            lastAt = Math.max(Date.now(), lastAt + 1);
            var row = Object.assign({}, m, {key: newKey(), user: me, at: lastAt});
            return save(row).then(changed).then(now);
        },
        /** Messages of one chat still on this device, with what is happening to each. */
        list: function (chat) {
            return all().then(function (rows) {
                return rows.filter(function (m) { return m.chat === chat; }).map(function (m) {
                    return Object.assign({}, m, {state: m.failed ? 'failed' : m.key === sending ? 'sending' : why || 'sending'});
                });
            });
        },
        drop: function (key) { return key === sending ? Promise.resolve() : remove(key).then(changed); },
        retry: function (key) {
            return all().then(function (rows) {
                var m = rows.filter(function (x) { return x.key === key; })[0];
                if (!m) return;
                delete m.failed; m.anyway = true;
                return save(m).then(changed).then(now);
            });
        },
        on: function (fn) { listeners.push(fn); }
    };
    flush();
})();

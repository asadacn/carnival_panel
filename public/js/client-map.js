// Clients → Map (resources/views/clients/map.blade.php). window.CLIENT_MAP carries the clients, boxes and addresses.
(function () {
    var D = window.CLIENT_MAP, $ = function (id) { return document.getElementById(id); };
    if (!window.L) { $('cmMap').textContent = 'The map could not be loaded. Check the internet connection.'; return; }
    var points = D.points, boxes = D.boxes || [], may = D.may, mode = 'status', frame = document.querySelector('.cm-box');
    // what a tap on the map means right now: {what: 'client'|'box'|'connect', ...}, or null
    var task = null, pin = null, busy = false;

    var map = L.map('cmMap', {preferCanvas: true});
    var streets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    // roofs are easier to recognise than streets in a village
    var photo = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 19, maxNativeZoom: 18, attribution: 'Imagery &copy; Esri, Maxar, Earthstar Geographics'});
    L.control.layers({'Map': streets, 'Satellite': photo}, null, {collapsed: false}).addTo(map);
    map.setView([23.8, 90.3], 7);   // all of Bangladesh, until there are pins to look at
    var lines = L.layerGroup().addTo(map), layer = L.layerGroup().addTo(map), nodes = L.layerGroup().addTo(map), ruler = L.layerGroup().addTo(map);

    // ── small helpers ──
    function el(tag, text, cls) { var e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }
    function link(text, href, out) { var a = el('a', text); a.href = href; if (out) { a.target = '_blank'; a.rel = 'noopener'; } return a; }
    function button(text, go, cls) { var b = el('button', text, cls); b.type = 'button'; b.onclick = go; return b; }
    function add(to) { [].slice.call(arguments, 1).forEach(function (x) { if (x) to.appendChild(x); }); return to; }
    function money(n) { return '৳' + (Math.round(n * 100) / 100).toLocaleString('en-IN'); }
    function count(n, one, many) { return n.toLocaleString('en-IN') + ' ' + (n === 1 ? one : many || one + 's'); }
    function far(a, b) { return map.distance([a.lat, a.lng], [b.lat, b.lng]); }
    function metres(m) { return m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(1) + ' km'; }
    function box(id) { return boxes.filter(function (b) { return b.id === id; })[0]; }
    function byName(a, b) { return a.name.localeCompare(b.name, 'en', {numeric: true}); }
    function directions(p) { return link('Directions', 'https://www.google.com/maps/dir/?api=1&destination=' + p.lat + ',' + p.lng, true); }
    // answers {ok, d}; never rejects
    function send(url, body, method) {
        return fetch(url, {
            method: method || 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': D.token}, body: JSON.stringify(body || {})
        }).then(function (r) {
            if (r.ok) return r.json().then(function (d) { return {ok: true, d: d}; });
            if (r.status !== 422) return {ok: false, d: {message: r.status === 404 ? 'It is not there any more. Reload the page.' : 'Not saved. Reload the page and try again.'}};
            return r.json().then(function (d) { var first = d.errors && Object.keys(d.errors)[0]; return {ok: false, d: {message: first ? d.errors[first][0] : d.message}}; });
        }).catch(function () { return {ok: false, d: {message: 'No connection, not saved. Try again.'}}; });
    }

    // ── what is drawn ──
    var STATUS = {down: '#D92D20', ticket: '#E98A15', expired: '#7A849E', ok: '#1E9E5A'}, DUE = {one: '#E98A15', more: '#D92D20'}, HANG = {on: '#1E9E5A', off: '#fff'};
    function color(p) {
        if (task && task.what === 'connect') return task.ids[p.id] ? '#E5267B' : (p.box ? '#7A849E' : '#fff');
        if (mode === 'check') return '#A3ABBF';   // only there to find the way
        if (mode === 'due') return p.bills > 1 ? DUE.more : DUE.one;
        if (mode === 'boxes') return p.ticket && p.ticket.down ? STATUS.down : (p.box ? HANG.on : HANG.off);
        return p.ticket ? (p.ticket.down ? STATUS.down : STATUS.ticket) : (p.expired ? STATUS.expired : STATUS.ok);
    }
    function wanted() {
        var q = $('cmSearch').value.trim().toLowerCase(), isp = $('cmIsp').value, show = $('cmShow').value;
        return points.filter(function (p) {
            return (mode !== 'due' || p.due > 0 || (task && task.what === 'client')) && (!isp || p.isp === isp) &&
                (!q || (p.name + ' ' + p.code + ' ' + p.phone + ' ' + p.address).toLowerCase().indexOf(q) > -1) &&
                (!show || (show === 'ticket' && p.ticket) || (show === 'down' && p.ticket && p.ticket.down) || (show === 'expired' && p.expired));
        });
    }
    function inView(list) { var b = map.getBounds(); return list.filter(function (p) { return b.contains([p.lat, p.lng]); }); }
    function openAt(p, content) { L.popup({offset: [0, -4]}).setLatLng([p.lat, p.lng]).setContent(content).openOn(map); }

    function drawClients() {
        var all = wanted(), wide = map.getBounds().pad(.25), zoom = map.getZoom(), connecting = task && task.what === 'connect';
        var here = all.filter(function (p) { return wide.contains([p.lat, p.lng]) && !(task && task.what === 'client' && task.p.id === p.id); });
        layer.clearLayers();
        // close together on the screen = one circle with a number; from zoom 17 on only what lies on the same spot
        var cells = {}, size = zoom >= 17 ? 6 : 58;
        here.forEach(function (p) {
            var xy = map.project([p.lat, p.lng], zoom), key = connecting ? p.id : Math.floor(xy.x / size) + ':' + Math.floor(xy.y / size);
            (cells[key] = cells[key] || []).push(p);
        });
        var labels = mode === 'due' && zoom >= 15 && here.length <= 200;
        // problems last, so they lie on top of the others
        Object.keys(cells).map(function (k) { return cells[k]; }).sort(function (a, b) { return !!a[0].ticket - !!b[0].ticket; }).forEach(function (g) { g.length > 1 ? drawGroup(g) : drawDot(g[0], labels); });
        $('cmCount').textContent = count(all.length, 'client');
        return all;
    }
    function drawDot(p, label) {
        var fill = color(p), dot = L.circleMarker([p.lat, p.lng], {radius: p.ticket ? 10 : 8, color: fill === '#fff' ? '#5D6784' : '#fff', weight: 2, fillColor: fill, fillOpacity: task && task.what !== 'connect' ? .55 : 1}).addTo(layer);
        if (label) dot.bindTooltip(money(p.due), {permanent: true, direction: 'top', offset: [0, -7], className: 'cm-tag'});
        dot.on('click', function (e) {
            if (task && task.what === 'connect') { L.DomEvent.stop(e); toggle(p); return; }
            // while a place is being picked a tap on a neighbour means "here", so it goes on to the map
            if (task || mode === 'check') return;
            L.DomEvent.stop(e); openAt(p, popup(p));
        });
    }
    function drawGroup(g) {
        var lat = 0, lng = 0, sum = 0, worst = g.slice().sort(function (a, b) { return rank(b) - rank(a); })[0];
        g.forEach(function (p) { lat += p.lat / g.length; lng += p.lng / g.length; sum += p.due; });
        var size = g.length < 10 ? 36 : (g.length < 100 ? 42 : 50), fill = color(worst);
        // "2/10": two of these ten have no internet
        var down = mode === 'due' || mode === 'check' ? 0 : g.filter(function (p) { return p.ticket && p.ticket.down; }).length;
        var icon = el('div', mode === 'due' ? short(sum) : (down ? down + '/' : '') + g.length.toLocaleString('en-IN'), 'cm-group');
        if (mode === 'due' || down) size = Math.max(size, 50);
        icon.style.cssText = 'width:' + size + 'px;height:' + size + 'px;background:' + (fill === '#fff' ? '#5D6784' : fill);
        icon.title = count(g.length, 'client') + (down ? ', ' + down + ' without internet' : '');
        L.marker([lat, lng], {icon: L.divIcon({className: '', html: icon, iconSize: [size, size]})}).on('click', function (e) {
            if (task || mode === 'check') { map.fire('click', {latlng: e.latlng}); return; }
            L.DomEvent.stop(e);
            if (map.getZoom() < 17) { map.fitBounds(g.map(function (p) { return [p.lat, p.lng]; }), {padding: [50, 50], maxZoom: Math.max(17, map.getZoom() + 2)}); return; }
            var d = el('div', '', 'cm-pop');   // one building
            add(d, el('b', count(g.length, 'client') + ' here'));
            g.forEach(function (p) { add(d, add(el('p'), button(p.name + (mode === 'due' ? ', ' + money(p.due) : ''), function () { openAt(p, popup(p)); }))); });
            openAt({lat: lat, lng: lng}, d);
        }).addTo(layer);
    }
    function rank(p) { return mode === 'due' ? p.bills : (p.ticket ? (p.ticket.down ? 3 : 2) : (p.expired ? 1 : 0)); }
    function short(n) { return '৳' + (n >= 100000 ? (n / 100000).toFixed(1) + 'L' : (n >= 1000 ? (n / 1000).toFixed(n < 10000 ? 1 : 0) + 'k' : Math.round(n))); }

    function drawBoxes() {
        nodes.clearLayers(); lines.clearLayers();
        if (mode !== 'boxes' && mode !== 'check') return;
        var zoom = map.getZoom(), moving = task && task.what === 'box' && task.b ? task.b.id : 0;
        boxes.forEach(function (b) {
            var up = box(b.parent);
            if (up) L.polyline([[b.lat, b.lng], [up.lat, up.lng]], {color: b.alert ? '#D92D20' : '#13224F', weight: 3, opacity: .7, interactive: false}).addTo(lines);
            if (b.id === moving) return;
            var s = b.type === 'pole' ? 16 : 28, icon = el('div', {splitter: 'S', joint: 'J', olt: 'OLT'}[b.type] || '', 'cm-node is-' + b.type + (b.alert ? ' is-alert' : '') + (chosen === b.id ? ' is-on' : ''));
            icon.style.cssText = 'width:' + s + 'px;height:' + s + 'px';
            var m = L.marker([b.lat, b.lng], {icon: L.divIcon({className: '', html: icon, iconSize: [s, s]}), title: b.kind + ' ' + b.name, zIndexOffset: 500}).addTo(nodes);
            if (zoom >= 16) m.bindTooltip(b.name, {permanent: true, direction: 'bottom', offset: [0, s / 2], className: 'cm-tag'});
            m.on('click', function (e) {
                L.DomEvent.stop(e);
                if (task && task.what === 'connect') return;
                if (task || mode === 'check') { map.fire('click', {latlng: L.latLng(b.lat, b.lng)}); return; }
                choose(b.id);
            });
        });
        if (mode === 'boxes' && zoom >= 15) points.forEach(function (p) {
            var b = p.box && box(p.box);
            if (b) L.polyline([[p.lat, p.lng], [b.lat, b.lng]], {color: p.ticket && p.ticket.down ? '#D92D20' : '#1E9E5A', weight: 1.5, opacity: .65, dashArray: '4 4', interactive: false}).addTo(lines);
        });
    }
    function draw(fit) {
        var all = drawClients();
        if (fit && all.length) map.fitBounds(all.map(function (p) { return [p.lat, p.lng]; }), {padding: [40, 40], maxZoom: 17});
        drawBoxes();
        if (mode === 'due') drawDue();
    }
    function popup(p) {
        var d = el('div', '', 'cm-pop'), row = el('p'), b = p.box && box(p.box);
        add(d, el('b', p.name), el('span', [p.code, p.package].filter(Boolean).join(' · ')), p.address && el('span', p.address),
            p.due > 0 && el('span', money(p.due) + ' unpaid (' + count(p.bills, 'bill') + ')', 'bad'),
            p.ticket && el('span', 'Ticket #' + p.ticket.id + ': ' + p.ticket.type, 'bad'),
            b && el('span', b.kind + ' ' + b.name + ', ' + metres(far(p, b)) + ' away'),
            p.with && D.people[p.with] && el('span', 'Collector: ' + D.people[p.with]));
        add(row, directions(p), p.phone && link('Call', 'tel:' + p.phone.replace(/[^\d+]/g, '')), link('Profile', D.url.client + '/' + p.id),
            p.ticket && D.mayTicket && link('Ticket', D.url.ticket + '?status=all&q=' + p.ticket.id),
            may && button('Move pin', function () { map.closePopup(); placeClient(p); }));
        return add(d, row);
    }

    // ── placing something with a tap ──
    function bar(title, how, save) { $('cmWho').textContent = title; $('cmHow').textContent = how; $('cmPut').hidden = false; $('cmSave').textContent = save || 'Save here'; }
    function start(t) {
        stop(); task = t;
        frame.classList.add('is-putting'); if (t.what !== 'connect') frame.classList.add('is-tapping');
        $('cmSave').hidden = true;
        var top = frame.getBoundingClientRect().top;
        if (top < 0 || top > innerHeight / 2) frame.scrollIntoView({block: 'start'});
    }
    function stop() {
        task = null; busy = false;
        if (pin) { pin.remove(); pin = null; }
        $('cmPut').hidden = true; $('cmSave').disabled = $('cmCancel').disabled = false;
        frame.classList.remove('is-putting'); if (mode !== 'check') frame.classList.remove('is-tapping');
    }
    function put(at) {
        if (!pin) pin = L.marker(at, {draggable: true, autoPan: true, zIndexOffset: 1000, icon: L.divIcon({className: 'cm-pin', html: '<i class="fas fa-map-marker-alt"></i>', iconSize: [40, 40], iconAnchor: [20, 40]})}).addTo(map);
        pin.setLatLng(at);
        $('cmHow').textContent = 'Drag the pin until its tip is on the right spot, then save.';
        $('cmSave').hidden = false;
    }
    function wait(on, text) {
        busy = on; $('cmSave').disabled = $('cmCancel').disabled = on;
        if (pin) pin.dragging[on ? 'disable' : 'enable']();
        if (text) $('cmHow').textContent = text;
    }
    map.on('click', function (e) {
        if (mode === 'check' && !task) { check(e.latlng); return; }
        if (!task || busy || task.what === 'connect') return;
        put(e.latlng);
        if (map.getZoom() < 17) map.setView(e.latlng, 17);
    });
    $('cmCancel').addEventListener('click', function () { cancel(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && task && !busy) cancel(); });
    function cancel() { stop(); draw(false); mark(); if (mode === 'boxes') boxPanel(); }
    $('cmSave').addEventListener('click', function () {
        if (busy) return;
        var t = task, at = pin && pin.getLatLng().wrap();
        wait(true, 'Saving…');
        if (t.what === 'client') {
            send(D.url.client + '/' + t.p.id + '/location', {lat: at.lat, lng: at.lng}).then(function (r) { r.ok ? clientPlaced(t.p, r.d.point) : wait(false, r.d.message); });
        } else if (t.what === 'box') {
            var body = Object.assign({}, t.facts, {lat: at.lat, lng: at.lng});
            send(D.url.points + (t.b ? '/' + t.b.id + '/move' : ''), body).then(function (r) {
                if (!r.ok) { wait(false, r.d.message); return; }
                boxes = r.d.boxes; stop(); choose(r.d.id, true);
            });
        } else {
            var now = Object.keys(t.ids).map(Number), was = Object.keys(t.was).map(Number);
            var plus = now.filter(function (id) { return !t.was[id]; }), minus = was.filter(function (id) { return !t.ids[id]; });
            hang(t.b, plus, minus).then(function (r) { if (r.ok) { stop(); choose(t.b.id, true); } else wait(false, r.d.message); });
        }
    });

    // ── clients without a location ──
    var list = $('cmList'), rows = [], left = 0, asked = 0;
    function mark() { if (list) list.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(!!task && task.what === 'client' && +b.dataset.id === task.p.id)); }); }
    function placeClient(p) {
        start({what: 'client', p: p});
        bar(p.name + (p.code ? ' (' + p.code + ')' : ''), 'Tap the house on the map.' + (p.address ? ' Address: ' + p.address : ''));
        if (p.lat) { map.setView([p.lat, p.lng], Math.max(map.getZoom(), 17)); put([p.lat, p.lng]); }
        draw(false); mark();
    }
    function clientPlaced(p, point) {
        points = points.filter(function (x) { return x.id !== p.id; }).concat([point]);
        if (rows.some(function (x) { return x.id === p.id; })) { rows = rows.filter(function (x) { return x.id !== p.id; }); left--; }
        stop(); draw(false); show(p.name + ' is on the map.');
        var share = 100 * points.length / D.total;
        document.querySelector('.cm-page .cv-ph-chip').lastChild.textContent = points.length + ' of ' + D.total + ' clients on the map (' + +share.toFixed(share < 10 ? 1 : 0) + '%)';
        if (!rows.length && left) load();
    }
    function row(p, more) {
        var b = el('button'); b.type = 'button'; b.dataset.id = p.id;
        return add(b, el('b', p.name), el('span', [p.code, p.phone].filter(Boolean).join(' · ')), p.address && el('span', p.address), more);
    }
    function show(note) {
        list.textContent = '';
        rows.forEach(function (p) {
            var b = row(p, p.ticket && el('span', 'Open ticket #' + p.ticket.id + ': ' + p.ticket.type, 'bad'));
            b.onclick = function () { if (!busy) placeClient(p); };
            list.appendChild(add(el('li'), b));
        });
        mark();
        $('cmLeft').textContent = '(' + left.toLocaleString('en-IN') + ')';
        $('cmNote').textContent = note || (!left ? ($('cmFind').value.trim() ? 'Nobody found. They may be on the map already.' : 'Every client is on the map.') : (left > rows.length ? 'Showing ' + rows.length + ' of ' + left.toLocaleString('en-IN') + '. Search to find the others.' : ''));
    }
    function load() {
        var n = ++asked;
        fetch(D.url.missing + '?q=' + encodeURIComponent($('cmFind').value.trim()) + '&isp=' + encodeURIComponent($('cmIsp').value), {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw 0; return r.json(); })
            .then(function (d) { if (n === asked) { rows = d.rows; left = d.count; show(); } })
            .catch(function () { if (n === asked) $('cmNote').textContent = 'The list could not be loaded. Check the connection and reload.'; });
    }

    // ── unpaid bills of what is on the screen ──
    var due = [];
    function drawDue() {
        due = inView(wanted()).filter(function (p) { return p.due > 0; }).sort(function (a, b) { return b.due - a.due; });
        var sum = due.reduce(function (s, p) { return s + p.due; }, 0), box = $('cmDueSum'), ul = $('cmDueList');
        box.textContent = ''; add(box, el('b', money(sum)), document.createTextNode(due.length ? 'unpaid by ' + count(due.length, 'client') + '. Move or zoom the map to change the part.' : 'Nobody here has an unpaid bill.'));
        ul.textContent = '';
        due.slice(0, 100).forEach(function (p) {
            var b = row(p, p.with && D.people[p.with] && el('span', 'Collector: ' + D.people[p.with]));
            b.firstChild.textContent = p.name + ', ' + money(p.due);
            b.onclick = function () { map.setView([p.lat, p.lng], Math.max(map.getZoom(), 17)); openAt(p, popup(p)); };
            ul.appendChild(add(el('li'), b));
        });
        if (due.length > 100) ul.appendChild(add(el('li'), el('span', 'and ' + (due.length - 100) + ' more')));
    }
    if ($('cmGive')) $('cmGive').addEventListener('click', function () {
        var to = +$('cmWhoGets').value, who = D.people[to], note = $('cmGiveNote'), some = due.slice(), b = $('cmGive');
        if (!to || !some.length) { note.textContent = to ? 'Nobody here has an unpaid bill.' : 'Pick a collector first.'; return; }
        if (some.length > 200) { note.textContent = 'At most 200 at once. Zoom in a little.'; return; }
        var others = some.filter(function (p) { return p.with && p.with !== to; }).length;
        if (!confirm('Give ' + count(some.length, 'client') + ' in this part of the map to ' + who + '?' + (others ? '\n' + others + ' of them now belong to another collector and will be moved.' : ''))) return;
        b.disabled = true; note.textContent = 'Saving…';
        send(D.url.assign, {to: to, ids: some.map(function (p) { return p.id; })}).then(function (r) {
            b.disabled = false; note.textContent = r.ok ? count(r.d.count, 'client') + ' given to ' + who + '.' : r.d.message;
            if (r.ok) { some.forEach(function (p) { p.with = to; }); drawDue(); }
        });
    });

    // ── boxes and poles ──
    var chosen = 0, people = null, peopleOf = 0;
    function choose(id, quiet) {
        chosen = id; people = null;
        var b = box(id);
        if (!b) { chosen = 0; draw(false); boxPanel(); return; }
        if (!quiet || map.getZoom() < 16) map.setView([b.lat, b.lng], Math.max(map.getZoom(), 17));
        draw(false); boxPanel(); loadPeople();
    }
    function loadPeople() {
        var id = peopleOf = chosen;
        fetch(D.url.box + '/' + id, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { if (!r.ok) throw 0; return r.json(); })
            .then(function (d) { if (id === chosen && peopleOf === id) { people = d.rows; boxPanel(); } })
            .catch(function () { if (id === chosen) { people = false; boxPanel(); } });
    }
    function hang(b, plus, minus) {
        return send(D.url.points + '/' + b.id + '/clients', {add: plus, remove: minus}).then(function (r) {
            if (r.ok) {
                boxes = r.d.boxes;
                points.forEach(function (p) { if (plus.indexOf(p.id) > -1) p.box = b.id; else if (minus.indexOf(p.id) > -1 && p.box === b.id) p.box = null; });
            }
            return r;
        });
    }
    function full(b) { return b.ports && b.used >= b.ports; }
    function state(b) { return (b.ports ? b.used + ' of ' + b.ports + ' ports used' : count(b.clients, 'client')) + (b.ports && full(b) ? ', full' : ''); }
    var typed = '';
    function boxPanel(form) {
        var to = $('cmBoxes'), b = box(chosen);
        if (!to) return;
        to.textContent = '';
        if (form) { to.appendChild(form); return; }
        if (b) { oneBox(to, b); return; }
        add(to, el('h2', 'Boxes and poles (' + boxes.length + ')'));
        if (may) add(to, button('Add a box or pole', function () { boxForm(null); }, 'cm-btn is-main'));
        if (!boxes.length) { add(to, el('p', 'Put your splitter boxes, joints and OLT on the map, then connect the clients that hang on each one. When several of them lose internet, the panel names the box to look at. Technicians can save a box from their own phone page too.')); return; }
        var find = el('input'), ul = el('ul');
        find.type = 'search'; find.placeholder = 'Name, type or note'; find.setAttribute('aria-label', 'Search boxes'); find.value = typed;
        function fill() {
            typed = find.value; ul.textContent = '';
            var q = typed.trim().toLowerCase();
            boxes.filter(function (x) { return !q || (x.name + ' ' + x.kind + ' ' + x.note).toLowerCase().indexOf(q) > -1; }).sort(function (x, y) { return (y.alert - x.alert) || byName(x, y); }).forEach(function (x) {
                var k = add(el('button'), el('b', x.name), el('span', x.kind + (x.type === 'pole' ? '' : ', ' + state(x))), x.down > 0 && el('span', x.down + ' of ' + count(x.clients, 'client') + ' without internet', 'bad'));
                k.type = 'button'; k.onclick = function () { if (!busy) choose(x.id); };
                ul.appendChild(add(el('li'), k));
            });
            if (!ul.firstChild) ul.appendChild(add(el('li'), el('span', 'No box found.')));
        }
        find.oninput = fill; fill();
        add(to, find, ul);
    }
    function oneBox(to, b) {
        var up = box(b.parent), note = el('p'), acts = el('div', '', 'cm-acts');
        var way = directions(b); way.className = 'cm-btn';
        note.setAttribute('role', 'status');
        add(to, button('All boxes', function () { if (!busy) { stop(); choose(0); } }, 'cm-btn'), el('h2', b.kind + ' ' + b.name),
            b.type !== 'pole' && el('p', state(b) + '.'), b.down > 0 && el('p', b.down + ' of ' + count(b.clients, 'client') + ' without internet' + (b.alert ? '. Look at this box first.' : '.'), 'bad'),
            up && add(el('p', 'Gets its line from '), button(up.name, function () { choose(up.id); }, 'cm-btn')), b.note && el('p', b.note));
        add(acts, may && b.type !== 'pole' && button('Connect clients', function () { connect(b); }, 'cm-btn is-main'), way,
            may && button('Edit', function () { boxForm(b); }, 'cm-btn'),
            may && button('Move', function () { start({what: 'box', b: b, facts: {}}); bar(b.kind + ' ' + b.name, ''); map.setView([b.lat, b.lng], Math.max(map.getZoom(), 17)); put([b.lat, b.lng]); draw(false); }, 'cm-btn'),
            may && button('Delete', function () {
                if (!confirm('Delete ' + b.kind + ' ' + b.name + ' from the map?')) return;
                send(D.url.points + '/' + b.id, {}, 'DELETE').then(function (r) { if (r.ok) { boxes = r.d.boxes; choose(0); } else note.textContent = r.d.message; });
            }, 'cm-btn is-bad'));
        add(to, acts, note);
        if (b.type === 'pole') return;
        if (may) add(to, finder(b, note));
        if (people === null) { add(to, el('p', 'Loading the clients…')); return; }
        if (people === false) { add(to, el('p', 'The clients could not be loaded. Check the connection.')); return; }
        var ul = el('ul');
        people.forEach(function (p) {
            var on = points.filter(function (x) { return x.id === p.id; })[0];
            var text = add(el('div'), on ? button(p.name, function () { map.setView([on.lat, on.lng], Math.max(map.getZoom(), 17)); openAt(on, popup(on)); }, 'cm-btn') : el('b', p.name),
                el('span', [p.code, p.phone, on ? metres(far(on, b)) : 'no location'].filter(Boolean).join(' · ')), p.ticket && el('span', 'Ticket #' + p.ticket.id + ': ' + p.ticket.type, 'bad'));
            ul.appendChild(add(el('li', '', 'cm-two'), text, may && button('Take off', function () {
                this.disabled = true;
                hang(b, [], [p.id]).then(function (r) { if (r.ok) choose(b.id, true); else { note.textContent = r.d.message; boxPanel(); } });
            }, 'cm-btn')));
        });
        add(to, el('p', people.length ? 'Clients on this box:' : 'No client is connected yet.'), ul);
    }
    /** By name: also for clients that have no location yet. */
    function finder(b, note) {
        var wrap = el('div'), input = el('input'), ul = el('ul'), n = 0, timer;
        input.type = 'search'; input.placeholder = 'Add a client by name, ID or phone'; input.setAttribute('aria-label', input.placeholder);
        input.oninput = function () {
            clearTimeout(timer); var q = input.value.trim(), mine = ++n;
            if (q.length < 2) { ul.textContent = ''; return; }
            timer = setTimeout(function () {
                fetch(D.url.search + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
                    if (mine !== n) return;
                    ul.textContent = '';
                    var found = d.results.filter(function (p) { return p.state !== 'Closed'; });
                    found.forEach(function (p) {
                        var here = people && people.some(function (x) { return x.id === p.id; });
                        ul.appendChild(add(el('li', '', 'cm-two'), add(el('div'), el('b', p.name), el('span', [p.username, p.contact].filter(Boolean).join(' · ')), p.address && el('span', p.address)),
                            here ? el('span', 'on it') : button('Add', function () { this.disabled = true; hang(b, [p.id], []).then(function (r) { if (r.ok) choose(b.id, true); else note.textContent = r.d.message; }); }, 'cm-btn')));
                    });
                    if (!found.length) ul.appendChild(add(el('li'), el('span', 'Nobody found.')));
                }).catch(function () { if (mine === n) note.textContent = 'The search did not work. Check the connection.'; });
            }, 300);
        };
        return add(wrap, input, ul);
    }
    function boxForm(b) {
        stop();
        var f = el('form'), note = el('p', '', 'bad'), v = b || {type: 'splitter', name: '', parent: null, ports: '', note: ''};
        function field(label, input) { return add(el('label', label), input); }
        function choice(pairs, value) { var s = el('select'); pairs.forEach(function (p) { var o = el('option', p[1]); o.value = p[0]; s.appendChild(o); }); s.value = value || ''; return s; }
        var type = choice(Object.keys(D.types).map(function (k) { return [k, D.types[k]]; }), v.type), name = el('input'), ports = el('input'), text = el('input');
        var from = choice([['', 'Not known']].concat(boxes.filter(function (x) { return !b || x.id !== b.id; }).sort(byName).map(function (x) { return [x.id, x.name + ' (' + x.kind + ')']; })), v.parent);
        name.maxLength = 80; name.required = true; name.value = v.name; name.placeholder = 'e.g. SP-12';
        ports.type = 'number'; ports.min = 1; ports.max = 4096; ports.value = v.ports || ''; ports.placeholder = 'e.g. 8';
        text.maxLength = 255; text.value = v.note;
        var portsRow = field('How many ports', ports);
        type.onchange = function () { portsRow.hidden = type.value === 'pole'; }; type.onchange();
        note.setAttribute('role', 'alert'); f.style.cssText = 'display:grid;gap:10px';
        var go = el('button', b ? 'Save' : 'Next: tap its place', 'cm-btn is-main');
        add(f, el('h2', b ? 'Edit ' + b.name : 'New box or pole'), field('What is it', type), field('Name or number', name), field('Gets its line from', from), portsRow, field('Note', text), note,
            add(el('div', '', 'cm-acts'), go, button('Cancel', function () { boxPanel(); }, 'cm-btn')));
        f.onsubmit = function (e) {
            e.preventDefault();
            var facts = {type: type.value, name: name.value.trim(), parent_id: from.value || null, ports: type.value === 'pole' ? null : (ports.value || null), note: text.value.trim() || null};
            if (!facts.name) { note.textContent = 'Give it a name or number.'; return; }
            if (!b) {
                if (boxes.some(function (x) { return x.name.toLowerCase() === facts.name.toLowerCase(); })) { note.textContent = 'Another box or pole already has this name.'; return; }
                start({what: 'box', facts: facts}); bar(D.types[facts.type] + ' ' + facts.name, 'Tap the place where it is.'); draw(false); return;
            }
            go.disabled = true;
            send(D.url.points + '/' + b.id, facts).then(function (r) { go.disabled = false; if (r.ok) { boxes = r.d.boxes; choose(b.id, true); } else note.textContent = r.d.message; });
        };
        boxPanel(f); name.focus();
    }
    function connect(b) {
        var ids = {}, was = {};
        points.forEach(function (p) { if (p.box === b.id) ids[p.id] = was[p.id] = true; });
        start({what: 'connect', b: b, ids: ids, was: was});
        map.setView([b.lat, b.lng], Math.max(map.getZoom(), 17));
        said(); draw(false);
    }
    function said() {
        var n = Object.keys(task.ids).length;
        bar(b4(task.b) + ': ' + count(n, 'client') + (task.b.ports ? ' of ' + task.b.ports + ' ports' : ''), 'Tap every client that hangs on this box. Tap again to take off.', 'Save');
        $('cmSave').hidden = false;
    }
    function b4(b) { return b.kind + ' ' + b.name; }
    function toggle(p) { if (busy) return; if (task.ids[p.id]) delete task.ids[p.id]; else task.ids[p.id] = true; said(); drawClients(); }

    // ── how far is a new client from the nearest box ──
    var spot = null;
    function check(at) {
        spot = at; ruler.clearLayers();
        frame.classList.add('is-putting');
        var to = $('cmCheck'), near = boxes.filter(function (b) { return b.type !== 'pole'; }).map(function (b) { return {b: b, m: map.distance(at, [b.lat, b.lng])}; }).sort(function (x, y) { return x.m - y.m; });
        L.circleMarker(at, {radius: 9, color: '#fff', weight: 3, fillColor: '#E5267B', fillOpacity: 1, interactive: false}).addTo(ruler);
        to.textContent = '';
        if (!near.length) { add(to, el('p', 'No box is on the map yet. Add your boxes first, under "Boxes and poles".')); $('cmPut').hidden = true; return; }
        var free = near.filter(function (x) { return !full(x.b); })[0], best = free || near[0], ul = el('ul');
        L.polyline([at, [best.b.lat, best.b.lng]], {color: '#E5267B', weight: 4, interactive: false}).addTo(ruler);
        var head = el('p', '', 'cm-sum');
        add(head, el('b', 'About ' + cable(best.m) + ' of cable'), document.createTextNode('to ' + b4(best.b) + (free ? '.' : '. All boxes nearby are full.')));
        near.slice(0, 5).forEach(function (x) {
            var k = add(el('button'), el('b', x.b.name + ', ' + metres(x.m)), el('span', x.b.kind + ', ' + state(x.b) + ', about ' + cable(x.m) + ' of cable'));
            k.type = 'button'; k.onclick = function () { map.fitBounds([at, [x.b.lat, x.b.lng]], {padding: [60, 60], maxZoom: 18}); };
            ul.appendChild(add(el('li'), k));
        });
        add(to, head, el('p', 'Straight line plus 30% for bends and slack. Measure on the spot before promising a price.'), ul);
        bar('About ' + cable(best.m) + ' of cable', 'To ' + b4(best.b) + ', ' + metres(best.m) + ' away. Tap another place to check again.'); $('cmSave').hidden = $('cmCancel').hidden = true;
    }
    function cable(m) { var c = Math.max(5, Math.ceil(m * 1.3 / 5) * 5); return c < 1000 ? c + ' m' : (c / 1000).toFixed(1) + ' km'; }

    // ── the four views ──
    var KEYS = {
        status: [['No internet (2/10 = two of ten)', STATUS.down], ['Other open ticket', STATUS.ticket], ['Expired', STATUS.expired], ['OK', STATUS.ok]],
        due: [['One unpaid bill', DUE.one], ['Two or more', DUE.more]],
        boxes: [['Client on a box', HANG.on], ['Box not known', '#fff', 'box-shadow:inset 0 0 0 2px #5D6784'], ['No internet', STATUS.down], ['Box or joint', '#13224F', '', 1], ['OLT', '#6D28D9', '', 1], ['Pole', '#6B7280'], ['Look here first', '#D92D20', '', 1]],
        check: [['Box or joint', '#13224F', '', 1], ['Client', '#A3ABBF'], ['New place', '#E5267B']]
    };
    function setMode(m) {
        stop(); map.closePopup(); mode = m; spot = null; ruler.clearLayers();
        $('cmCancel').hidden = false;
        document.querySelectorAll('.cm-modes button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.mode === m)); });
        var any = false;
        document.querySelectorAll('[data-side]').forEach(function (s) { s.hidden = s.dataset.side !== m; any = any || !s.hidden; });
        $('cmSide').hidden = !any; $('cmMain').classList.toggle('has-side', any);
        frame.classList.toggle('is-tapping', m === 'check');
        $('cmKey').textContent = '';
        KEYS[m].forEach(function (k) { var i = el('i', '', k[3] ? 'sq' : ''); i.style.cssText = 'background:' + k[1] + ';' + (k[2] || ''); var li = el('li'); add(li, i); li.appendChild(document.createTextNode(' ' + k[0])); $('cmKey').appendChild(li); });
        if (m === 'boxes') boxPanel();
        if (m === 'check') { $('cmCheck').textContent = ''; }
        mark(); map.invalidateSize(); draw(false);
    }
    document.querySelectorAll('.cm-modes button').forEach(function (b) { b.addEventListener('click', function () { if (!busy) setMode(b.dataset.mode); }); });
    document.querySelectorAll('.cm-out [data-box]').forEach(function (b) { b.addEventListener('click', function () { if (!busy) { setMode('boxes'); choose(+b.dataset.box); frame.scrollIntoView({block: 'center'}); } }); });

    var timer;
    $('cmSearch').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { draw(true); }, 250); });
    ['cmIsp', 'cmShow'].forEach(function (id) { $(id).addEventListener('change', function () { draw(true); }); });
    map.on('moveend', function () { draw(false); });
    var me;
    $('cmMe').addEventListener('click', function () { map.locate({setView: true, maxZoom: 17, enableHighAccuracy: true}); });
    map.on('locationfound', function (e) {
        if (me) me.remove();
        me = L.circle(e.latlng, {radius: Math.min(e.accuracy, 300), color: '#1E6FD9', interactive: false}).addTo(map);
        if (mode === 'check') check(e.latlng);
    });
    map.on('locationerror', function () { alert('Your location was not found. Allow location for this site and turn GPS on.'); });

    setMode('status'); draw(true);
    if (list) {
        var later;
        $('cmFind').addEventListener('input', function () { clearTimeout(later); later = setTimeout(load, 300); });
        $('cmIsp').addEventListener('change', load);
        load();
    }
    if (D.openBox && box(D.openBox)) { setMode('boxes'); choose(D.openBox); }
})();

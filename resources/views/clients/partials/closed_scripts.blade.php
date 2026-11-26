{{-- Behaviour of the Closed Clients page (/clients/closed).

     - the DataTable (server side) and its look-up of filters / search / sort / page; the address bar mirrors it
       (?q=&focus=&isp=&sort=&page=&len=), so Back from a client's profile lands on the same list
     - live counters: every draw brings fresh numbers for the KPI cards and the chip counts
     - one-click "Mark returned" with an Undo toast, "Undo" (asks why), the detail dialogs, restore, settle / refund
     - row selection that survives paging, and the floating bar for bulk "returned" / restore
     - one delegated listener for every [data-closed-action] button (cells: clients/partials/closed_row/*)

     walletSettleDeposit / walletRefund come from clients/partials/wallet_scripts.blade.php. --}}
@include('partials.fit_dropdown')
<script>
(function () {
    'use strict';

    // CSRF token for every AJAX call below
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    // ───────────────────────── constants ─────────────────────────
    var URLS = {
        list:   @json(route('clients.closed')),
        bulk:   @json(route('clients.closed.bulk')),
        client: @json(url('clients'))
    };
    var DEFAULT_SORT = 'recent';
    var DEFAULT_LEN  = 25;
    var LENGTHS      = [10, 25, 50, 100];
    var BULK_LIMIT   = 200;
    var FILTERS      = ['focus', 'isp'];

    var COL = { select: 0, client: 1, contact: 2, cable: 3, onu: 4, money: 5, closed: 6, actions: 7 };
    var SORTS = {
        recent: [COL.closed, 'desc'],
        oldest: [COL.closed, 'asc'],
        name:   [COL.client, 'asc'],
        money:  [COL.money, 'desc']
    };
    var SORTABLE_COLS = [COL.client, COL.money, COL.closed];

    // ───────────────────────── small helpers ─────────────────────────
    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function toast(icon, title) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: esc(title), showConfirmButton: false, timer: 2200 });   // title is HTML: escape
    }

    // today in the browser's own time zone (toISOString() is UTC: before 6am in Dhaka it gives yesterday)
    function localToday() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function money(n) {
        n = Number(n) || 0;
        return n % 1 === 0 ? n.toLocaleString('en-US') : n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function errorText(xhr) {
        var j = xhr && xhr.responseJSON;
        if (j && j.errors) return $.map(j.errors, function (list) { return list.map(esc).join('<br>'); }).join('<br>');
        if (j && j.message) return esc(j.message);
        if (xhr && xhr.status === 419) return 'Your session has ended. Reload the page and sign in again.';
        return 'Server error. Please try again.';
    }

    function showError(xhr) {
        Swal.close();
        Swal.fire({ icon: 'error', title: 'Could not save', html: errorText(xhr) });
    }

    // chips that exist on the page tell us which values are valid and how to name them
    var chipLabels = {};
    var chipValid  = {};
    $('.chip-btn[data-filter-type][data-filter-value]').each(function () {
        var t = this.getAttribute('data-filter-type');
        var v = this.getAttribute('data-filter-value');
        (chipLabels[t] = chipLabels[t] || {})[v] = $.trim($(this).clone().children('.cl-count').remove().end().text());
        (chipValid[t]  = chipValid[t]  || {})[v] = true;
    });

    // ───────────────────────── state (mirrors the URL) ─────────────────────────
    function readUrlState() {
        var p  = new URLSearchParams(window.location.search);
        var st = {
            q:    (p.get('q') || '').substring(0, 120),
            sort: p.get('sort') || DEFAULT_SORT,
            page: parseInt(p.get('page'), 10) || 1,
            len:  parseInt(p.get('len'), 10) || DEFAULT_LEN
        };
        FILTERS.forEach(function (k) {
            var v = p.get(k) || '';
            st[k] = (chipValid[k] && chipValid[k][v]) ? v : '';
        });

        var custom = /^c(\d+)([ad])$/.exec(st.sort);
        if (custom && SORTABLE_COLS.indexOf(parseInt(custom[1], 10)) < 0) st.sort = DEFAULT_SORT;
        else if (!custom && !SORTS[st.sort]) st.sort = DEFAULT_SORT;

        if (LENGTHS.indexOf(st.len) < 0) st.len = DEFAULT_LEN;
        if (st.page < 1 || st.page > 100000) st.page = 1;
        return st;
    }

    function orderFor(sortKey) {
        if (SORTS[sortKey]) return SORTS[sortKey];
        var m = /^c(\d+)([ad])$/.exec(sortKey);
        return m ? [parseInt(m[1], 10), m[2] === 'a' ? 'asc' : 'desc'] : SORTS[DEFAULT_SORT];
    }

    function sortKeyFor(order) {
        if (!order || !order.length) return DEFAULT_SORT;
        var col = order[0][0], dir = order[0][1];
        var keys = Object.keys(SORTS);
        for (var i = 0; i < keys.length; i++) {
            if (SORTS[keys[i]][0] === col && SORTS[keys[i]][1] === dir) return keys[i];
        }
        return 'c' + col + (dir === 'asc' ? 'a' : 'd');
    }

    var state = readUrlState();

    // ───────────────────────── how much room the table has ─────────────────────────
    // Narrower than ~1100px the table does not fit: every client becomes a card (CSS: is-cards).
    var $card = $('#closed-card');
    var lastCardWidth = -1;

    function fitLayout() {
        var w = $card[0].clientWidth;
        if (w === lastCardWidth) return;
        lastCardWidth = w;
        $card.toggleClass('is-cards', w < 1100);
    }

    fitLayout();
    if (window.ResizeObserver) {
        new ResizeObserver(function () { window.requestAnimationFrame(fitLayout); }).observe($card[0]);
    } else {
        $(window).on('resize', fitLayout);
    }

    // ───────────────────────── the table ─────────────────────────
    var emptyHtml =
        '<div class="cl-empty">' +
            '<div class="cl-empty-icon"><i class="fas fa-box-open"></i></div>' +
            '<div class="cl-empty-title">No closed clients found</div>' +
            '<div>Try another word, or take some filters off.</div>' +
            '<button type="button" class="btn btn-sm btn-primary js-clear-all"><i class="fas fa-undo me-1"></i> Clear search &amp; filters</button>' +
        '</div>';

    var pendingXhr = null;
    var drawsPending = 0;

    var table = $('#closed-clients').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        searching: true,            // the search box is our own (#custom-closed-search)
        pageLength: state.len,
        displayStart: (state.page - 1) * state.len,
        lengthMenu: [LENGTHS, LENGTHS],
        pagingType: window.matchMedia('(max-width: 767.98px)').matches ? 'simple' : 'simple_numbers',
        order: [orderFor(state.sort)],
        search: { search: state.q },
        dom: "<'cl-table-body'tr><'cl-footer'<'cl-info'i><'cl-len'l><'cl-pager'p>>",
        language: {
            processing: 'Loading closed clients…',
            info: 'Showing _START_–_END_ of _TOTAL_ closed clients',
            infoEmpty: 'No closed clients to show',
            infoFiltered: '',
            lengthMenu: 'Rows per page _MENU_',
            zeroRecords: emptyHtml,
            emptyTable: emptyHtml,
            paginate: { previous: '‹ Prev', next: 'Next ›' }
        },
        ajax: {
            url: URLS.list,
            data: function (d) {
                d.focus      = state.focus;
                d.isp_filter = state.isp;
            },
            beforeSend: function (xhr) {
                // Only the newest draw matters: cancel the previous request so a late answer cannot re-render rows under the user.
                if (pendingXhr && pendingXhr.readyState !== 4) pendingXhr.abort();
                pendingXhr = xhr;
                drawsPending++;
            },
            complete: function (xhr) {
                drawsPending = Math.max(0, drawsPending - 1);
                if (pendingXhr === xhr) pendingXhr = null;
            },
            error: function (xhr, textStatus) {
                if (textStatus === 'abort') return;   // superseded by a newer request: not a failure

                try { table.processing(false); } catch (e) {}
                var offline = !navigator.onLine || xhr.status === 0;
                var message = offline
                    ? 'No internet connection. Please check your network and try again.'
                    : (xhr.status === 419 || xhr.status === 401
                        ? 'Your session has ended. Reload the page and sign in again.'
                        : 'Unable to load closed clients. The server may be unreachable.');
                $('#closed-clients tbody').html(
                    '<tr class="text-center"><td colspan="100" style="padding:40px 20px;color:#64748b;">' +
                    '<div style="font-size:2.2rem;margin-bottom:8px;opacity:.7;">' + (offline ? '&#x1F4F6;' : '&#x26A0;&#xFE0F;') + '</div>' +
                    '<div style="font-weight:600;margin-bottom:4px;">' + esc(message) + '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary mt-2" id="cl-retry">Try again</button>' +
                    '</td></tr>'
                );
            }
        },
        columns: [
            { data: 'select_cell',  orderable: false, searchable: false, className: 'c-select' },
            { data: 'client_cell',  name: 'name',      className: 'c-client' },
            { data: 'contact_cell', name: 'contact',   orderable: false, className: 'c-contact' },
            { data: 'cable_cell',   orderable: false,  searchable: false, className: 'c-cable' },
            { data: 'onu_cell',     orderable: false,  searchable: false, className: 'c-onu' },
            { data: 'wallet',       name: 'wallet',    searchable: false, className: 'c-money' },
            { data: 'closed_cell',  name: 'closed_at', searchable: false, className: 'c-closed' },
            { data: 'action',       orderable: false,  searchable: false, className: 'c-actions' }
        ],
        drawCallback: function () {
            syncRowChecks();
            syncUi();
        }
    });

    window.closedTable = table;

    function reload() { table.ajax.reload(null, false); }

    // ───────────────────────── live counters ─────────────────────────
    function applyStats(s) {
        if (!s) return;

        var cableAll = (s.cable_returned || 0) + (s.cable_pending || 0);
        var onuAll   = (s.onu_returned || 0) + (s.onu_pending || 0);
        var values = {
            total: s.total, overdue: s.overdue, both_pending: s.both_pending, nothing_pending: s.nothing_pending,
            money_clients: s.money_clients,
            cable_returned: s.cable_returned, cable_pending: s.cable_pending, cable_expected: cableAll,
            onu_returned: s.onu_returned, onu_pending: s.onu_pending, onu_expected: onuAll,
            deposit_sum: money(s.deposit_sum), advance_sum: money(s.advance_sum), money_total: money((s.deposit_sum || 0) + (s.advance_sum || 0))
        };

        $('[data-stat], [data-count]').each(function () {
            var k = this.getAttribute('data-stat') || this.getAttribute('data-count');
            if (!(k in values)) return;
            var v = values[k];
            $(this).text(typeof v === 'number' ? v.toLocaleString('en-US') : v);
        });

        $('[data-bar="cable"]').css('width', (cableAll > 0 ? Math.round(s.cable_returned / cableAll * 100) : 0) + '%');
        $('[data-bar="onu"]').css('width', (onuAll > 0 ? Math.round(s.onu_returned / onuAll * 100) : 0) + '%');
    }

    table.on('xhr.dt', function (e, settings, json) {
        if (!json) return;
        applyStats(json.stats);

        // a stale ?page=9 (or a list that shrank): fall back to the first page instead of showing nothing
        if (json.recordsFiltered > 0 && (!json.data || json.data.length === 0) && settings._iDisplayStart > 0) {
            setTimeout(function () { table.page('first').draw('page'); }, 0);
        }
    });

    // ───────────────────────── address bar ─────────────────────────
    function writeUrl() {
        if (!window.history || !history.replaceState) return;

        var info = table.page.info();
        var p = new URLSearchParams();
        if (state.q) p.set('q', state.q);
        FILTERS.forEach(function (k) { if (state[k]) p.set(k, state[k]); });
        var key = sortKeyFor(table.order());
        if (key !== DEFAULT_SORT) p.set('sort', key);
        if (info.page > 0) p.set('page', info.page + 1);
        if (info.length !== DEFAULT_LEN) p.set('len', info.length);

        var qs = p.toString();
        try {
            history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
        } catch (e) { /* sandboxed preview: the list still works, it just cannot remember its place */ }
    }

    // ───────────────────────── UI that follows the state ─────────────────────────
    function anyFilter() {
        return !!(state.q || FILTERS.some(function (k) { return state[k]; }));
    }

    function syncChips() {
        $('.chip-btn[data-filter-type]').each(function () {
            var t = this.getAttribute('data-filter-type');
            var v = this.getAttribute('data-filter-value');
            var on = t === 'all' ? !FILTERS.some(function (k) { return state[k]; }) : state[t] === v;
            $(this).toggleClass('active', on).attr('aria-pressed', on ? 'true' : 'false');
        });
        $('#closed-kpis .db-kpi-card').each(function () {
            var f = this.getAttribute('data-kpi-focus');
            $(this).toggleClass('is-active', !!f && state.focus === f);
        });
    }

    function syncSort() {
        var key = sortKeyFor(table.order());
        $('#cl-sort-select').val(SORTS[key] ? key : 'custom');
    }

    function syncSummary() {
        var info  = table.page.info();
        var total = info.recordsDisplay;
        var $tokens = $('#cl-summary-tokens').empty();

        $('#cl-summary-count').text(total === 1 ? '1 closed client' : total.toLocaleString('en-US') + ' closed clients');

        if (state.q) {
            $tokens.append('<span class="cl-token">Search: “' + esc(state.q) + '” <button type="button" data-clear="q" aria-label="Remove search">&times;</button></span>');
        }
        FILTERS.forEach(function (k) {
            if (!state[k]) return;
            var label = (chipLabels[k] && chipLabels[k][state[k]]) || state[k];
            $tokens.append('<span class="cl-token">' + esc(label) + ' <button type="button" data-clear="' + k + '" aria-label="Remove filter ' + esc(label) + '">&times;</button></span>');
        });

        var active = anyFilter();
        $('#reset-filters-btn').toggleClass('d-none', !active);
        $('#cl-hub, #closed-card').toggleClass('cl-has-filters', active);
        $('#clear-search-btn').toggleClass('d-none', !$('#custom-closed-search').val());
    }

    function syncUi() {
        syncChips();
        syncSort();
        syncSummary();
        syncSelectAll();
        updateSelectionBar();
        writeUrl();
    }

    // ───────────────────────── search ─────────────────────────
    var $search = $('#custom-closed-search');
    var searchTimer = null;
    $search.val(state.q);

    function applySearch(value) {
        clearTimeout(searchTimer);
        value = $.trim(value);
        if (value === state.q) return;
        state.q = value;
        table.search(value).draw();
    }

    $search.on('input', function () {
        var val = this.value;
        $('#clear-search-btn').toggleClass('d-none', !val);
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { applySearch(val); }, 280);
    });

    $search.on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            applySearch(this.value);
        } else if (e.key === 'Escape') {
            if (this.value) {
                e.preventDefault();
                this.value = '';
                $('#clear-search-btn').addClass('d-none');
                applySearch('');
            } else {
                this.blur();
            }
        }
    });

    $('#clear-search-btn').on('click', function () {
        $search.val('').trigger('focus');
        $(this).addClass('d-none');
        applySearch('');
    });

    // "/" jumps to the search box from anywhere on the page
    $(document).on('keydown', function (e) {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
        var tag = (e.target.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
        if ($('.modal.show').length || $('.swal2-container').length) return;
        e.preventDefault();
        $search.trigger('focus').select();
    });

    // ───────────────────────── filters ─────────────────────────
    function clearAll() {
        clearTimeout(searchTimer);
        $search.val('');
        state.q = '';
        FILTERS.forEach(function (k) { state[k] = ''; });
        table.search('').draw();
    }

    $(document).on('click', '.chip-btn[data-filter-type]', function () {
        var type = this.getAttribute('data-filter-type');
        var val  = this.getAttribute('data-filter-value') || '';

        if (type === 'all') {
            FILTERS.forEach(function (k) { state[k] = ''; });
        } else {
            state[type] = state[type] === val ? '' : val;   // click again to switch it off
        }
        clearTimeout(searchTimer);
        table.draw();
    });

    // the KPI cards are filters too
    $(document).on('click', '#closed-kpis .db-kpi-card', function () {
        var f = this.getAttribute('data-kpi-focus') || '';
        if (!f) {
            clearAll();
        } else {
            state.focus = state.focus === f ? '' : f;
            table.draw();
        }
        var hub = document.getElementById('cl-hub');
        if (hub) hub.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });

    $(document).on('click', '.js-clear-all', clearAll);

    $(document).on('click', '#cl-summary-tokens [data-clear]', function () {
        var k = this.getAttribute('data-clear');
        if (k === 'q') {
            $search.val('');
            state.q = '';
            table.search('');
        } else {
            state[k] = '';
        }
        table.draw();
    });

    $(document).on('click', '#cl-retry', function () { table.ajax.reload(); });

    $('#cl-sort-select').on('change', function () {
        if (SORTS[this.value]) table.order(SORTS[this.value]).draw();
    });

    $('#btn-refresh-page').on('click', function () {
        var $btn = $(this).addClass('is-spinning');
        table.ajax.reload(function () { setTimeout(function () { $btn.removeClass('is-spinning'); }, 400); }, false);
    });

    table.on('page.dt', function () {
        // after "Next" the user is looking at the bottom of the old page: bring them to the top of the new one
        var card = document.getElementById('closed-card');
        if (card && card.getBoundingClientRect().top < 0) card.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });

    table.on('processing.dt', function (e, settings, processing) {
        $('#closed-card').toggleClass('is-loading', !!processing);
    });

    // ───────────────────────── selection ─────────────────────────
    // id -> {id, name}. Kept outside the table so it survives paging and searching.
    var selection = new Map();

    function selectionList() { return Array.from(selection.values()); }

    function setSelected(el, on) {
        var d = el.dataset;
        if (on) selection.set(d.id, { id: d.id, name: d.name || '' });
        else selection.delete(d.id);
        $(el).closest('tr').toggleClass('is-selected', on);
    }

    function syncRowChecks() {
        $('#closed-clients tbody .js-row-check').each(function () {
            var on = selection.has(this.dataset.id);
            this.checked = on;
            $(this).closest('tr').toggleClass('is-selected', on);
        });
    }

    function syncSelectAll() {
        var $boxes = $('#closed-clients tbody .js-row-check');
        var picked = $boxes.filter(':checked').length;
        var all = $('#cl-select-all')[0];
        if (!all) return;
        all.checked = $boxes.length > 0 && picked === $boxes.length;
        all.indeterminate = picked > 0 && picked < $boxes.length;
        all.disabled = $boxes.length === 0;
    }

    function updateSelectionBar() {
        var n = selection.size;
        $('#cl-sel-count').text(n);
        $('#cl-selection-bar').toggleClass('is-visible', n > 0).attr('aria-hidden', n > 0 ? 'false' : 'true');
        $('#cl-selection-bar button').prop('tabindex', n > 0 ? 0 : -1);
    }

    function clearSelection() {
        selection.clear();
        syncRowChecks();
        syncSelectAll();
        updateSelectionBar();
    }

    $(document).on('change', '#closed-clients .js-row-check', function () {
        setSelected(this, this.checked);
        syncSelectAll();
        updateSelectionBar();
    });

    $(document).on('change', '#cl-select-all', function () {
        var on = this.checked;
        $('#closed-clients tbody .js-row-check').each(function () {
            this.checked = on;
            setSelected(this, on);
        });
        this.indeterminate = false;
        updateSelectionBar();
    });

    $('#cl-sel-clear').on('click', clearSelection);

    // ───────────────────────── returned / not returned ─────────────────────────
    var busy = false;

    function postReturn(kind, id, opts) {
        var data = {};
        data[kind + '_returned']      = opts.returned ? 1 : 0;
        data[kind + '_return_reason'] = opts.reason || '';
        data[kind + '_returned_at']   = opts.date || '';

        return $.ajax({
            url: URLS.client + '/' + encodeURIComponent(id) + '/' + (kind === 'cable' ? 'cable-return' : 'onu-return'),
            type: 'POST',
            dataType: 'json',
            data: data
        });
    }

    function equipmentName(kind) { return kind === 'cable' ? 'Cable' : 'ONU'; }

    // One click: returned today. A toast offers Undo for a few seconds instead of asking "are you sure?" first.
    function quickReturn(d) {
        if (busy) return;
        busy = true;

        postReturn(d.kind, d.id, { returned: true, reason: d.reason, date: '' }).done(function () {
            reload();
            Swal.fire({
                toast: true, position: 'top-end', icon: 'success',
                title: esc(equipmentName(d.kind) + ' returned: ' + d.name),
                showConfirmButton: true, confirmButtonText: 'Undo', timer: 7000, timerProgressBar: true
            }).then(function (r) {
                if (!r.isConfirmed) return;
                postReturn(d.kind, d.id, { returned: false, reason: d.reason, date: '' })
                    .done(function () { reload(); toast('info', equipmentName(d.kind) + ' is pending again'); })
                    .fail(showError);
            });
        }).fail(showError).always(function () { busy = false; });
    }

    // Marking something as NOT returned always asks why (it is the exception worth a note).
    function quickUnreturn(d) {
        Swal.fire({
            title: 'Not returned after all?',
            html: '<p class="mb-1">Why is the ' + equipmentName(d.kind) + ' not back for</p>' +
                  '<p class="fw-bold mb-3 text-primary">' + esc(d.name) + '?</p>' +
                  '<textarea id="swal-reason" class="form-control" rows="3" placeholder="e.g. Client unreachable, equipment damaged, still pending..."></textarea>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Mark as not returned',
            reverseButtons: true,
            // start empty: the note on a returned item is about the return, not about why it did not come back
            didOpen: function () { var t = document.getElementById('swal-reason'); if (t) t.focus(); },
            preConfirm: function () {
                var r = (document.getElementById('swal-reason').value || '').trim();
                if (!r) { Swal.showValidationMessage('A reason is required'); return false; }
                return r;
            }
        }).then(function (res) {
            if (!res.isConfirmed) return;
            postReturn(d.kind, d.id, { returned: false, reason: res.value, date: '' })
                .done(function () { reload(); toast('success', equipmentName(d.kind) + ' marked as not returned'); })
                .fail(showError);
        });
    }

    // the two detail dialogs (cable / ONU) are filled from the button's data-* attributes
    function openReturnModal(kind, d) {
        var p = kind === 'cable' ? 'cable' : 'onu';
        $('#' + p + '_client_id').val(d.id);
        $('#' + p + '_client_name').val(d.name);
        $('#' + p + '_returned').val(d.state === 'returned' ? '1' : '0');
        $('#' + p + '_return_reason').val(d.reason || '');
        $('#' + p + '_returned_at').val(d.date || localToday());
        bootstrap.Modal.getOrCreateInstance(document.getElementById(p === 'cable' ? 'cableReturnModal' : 'onuReturnModal')).show();
    }

    function saveReturnModal(kind) {
        var p = kind === 'cable' ? 'cable' : 'onu';
        var modalEl = document.getElementById(p === 'cable' ? 'cableReturnModal' : 'onuReturnModal');
        var returned = $('#' + p + '_returned').val() === '1';

        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        postReturn(kind, $('#' + p + '_client_id').val(), {
            returned: returned,
            reason: $('#' + p + '_return_reason').val(),
            date: returned ? $('#' + p + '_returned_at').val() : ''
        }).done(function (res) {
            reload();
            toast('success', (res && res.message) || (equipmentName(kind) + ' updated'));
        }).fail(showError);
    }

    window.saveCableReturn = function () { saveReturnModal('cable'); };
    window.saveOnuReturn   = function () { saveReturnModal('onu'); };

    // ───────────────────────── restore (take off the closed list) ─────────────────────────
    function restoreClient(id, name) {
        Swal.fire({
            title: 'Restore this client?',
            html: '<b>' + esc(name) + '</b> goes back to the active clients list.<br><span class="text-muted small">A deposit or advance they hold stays with them.</span>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, restore',
            confirmButtonColor: '#059669',
            reverseButtons: true
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({ url: URLS.client + '/' + encodeURIComponent(id) + '/unclose', type: 'POST', dataType: 'json' })
                .done(function (res) {
                    reload();
                    toast('success', (res && res.message) || 'Client restored');
                })
                .fail(showError);
        });
    }

    // ───────────────────────── bulk actions ─────────────────────────
    function bulkAction(action) {
        var list = selectionList();
        if (list.length === 0) return;
        if (list.length > BULK_LIMIT) {
            Swal.fire({ icon: 'error', title: 'Too many clients', text: 'Select ' + BULK_LIMIT + ' or fewer at a time.' });
            return;
        }

        var names = list.slice(0, 4).map(function (c) { return esc(c.name); }).join(', ') + (list.length > 4 ? ' and ' + (list.length - 4) + ' more' : '');
        var isReturn = action !== 'restore';
        var what = action === 'cable_returned' ? 'cable' : 'ONU';
        var form;

        if (isReturn) {
            form = '<div class="text-start">' +
                '<p class="mb-2"><b>' + list.length + ' client' + (list.length === 1 ? '' : 's') + '</b><br><span class="text-muted small">' + names + '</span></p>' +
                '<p class="small text-muted mb-2">Equipment that is already back keeps its own date.</p>' +
                '<label class="form-label small fw-bold mb-1" for="bulk-date">Return date</label>' +
                '<input type="date" id="bulk-date" class="form-control mb-2" value="' + localToday() + '">' +
                '<label class="form-label small fw-bold mb-1" for="bulk-note">Note (optional)</label>' +
                '<textarea id="bulk-note" class="form-control" rows="2" placeholder="e.g. Collected by technician Rafiq"></textarea>' +
                '</div>';
        } else {
            form = '<div class="text-start"><p class="mb-2"><b>' + list.length + ' client' + (list.length === 1 ? '' : 's') + '</b><br><span class="text-muted small">' + names + '</span></p>' +
                '<p class="small text-muted mb-0">They go back to the active clients list. A deposit or advance they hold stays with them.</p></div>';
        }

        Swal.fire({
            title: isReturn ? 'Mark ' + what + ' as returned?' : 'Restore ' + (list.length === 1 ? 'this client' : 'these clients') + '?',
            html: form,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: isReturn ? 'Mark as returned' : 'Yes, restore',
            confirmButtonColor: isReturn ? '#E5267B' : '#059669',
            reverseButtons: true,
            preConfirm: function () {
                return isReturn
                    ? { date: (document.getElementById('bulk-date').value || ''), note: (document.getElementById('bulk-note').value || '').trim() }
                    : {};
            }
        }).then(function (r) {
            if (!r.isConfirmed) return;

            var data = { action: action, ids: list.map(function (c) { return c.id; }) };
            if (isReturn) { data.date = r.value.date; data.note = r.value.note; }

            $.ajax({ url: URLS.bulk, type: 'POST', dataType: 'json', data: data })
                .done(function (res) {
                    clearSelection();
                    reload();
                    Swal.fire({ toast: true, position: 'top-end', icon: res.updated > 0 ? 'success' : 'info', title: res.message, showConfirmButton: false, timer: 4000 });
                })
                .fail(showError);
        });
    }

    $('#cl-bulk-cable').on('click', function () { bulkAction('cable_returned'); });
    $('#cl-bulk-onu').on('click', function () { bulkAction('onu_returned'); });
    $('#cl-bulk-restore').on('click', function () { bulkAction('restore'); });

    // ───────────────────────── copy details for the technician ─────────────────────────
    // (the little copy buttons next to an ID / phone number: clients/partials/copy_script.blade.php)
    window.copyClientDetails = function (clientId) {
        $.ajax({ url: URLS.client + '/' + encodeURIComponent(clientId) + '/details', type: 'GET', dataType: 'json' })
            .done(function (res) {
                if (!res || !res.success || !res.data) { toast('error', 'Could not load client details.'); return; }
                var d = res.data;
                var text = [
                    '— CLIENT DETAILS —',
                    'Name     : ' + (d.name || '-'),
                    'Username : ' + (d.username || '-'),
                    'Contact  : ' + (d.contact || '-'),
                    'Alt Ph.  : ' + (d.secondary_contact || '-'),
                    'Email    : ' + (d.email || '-'),
                    'Address  : ' + (d.address || '-'),
                    'GPS      : ' + (d.gps_location || '-'),
                    'ISP      : ' + (d.isp || '-'),
                    'Package  : ' + (d.package || '-'),
                    '',
                    '— EQUIPMENT —',
                    'ONU Brand : ' + (d.onu_brand || '-'),
                    'ONU Serial: ' + (d.onu_serial || '-'),
                    'ONU MAC   : ' + (d.onu_mac || '-'),
                    'ONU Owner : ' + (d.onu_owner || '-'),
                    'Cable Owner: ' + (d.cable_owner || '-'),
                    '',
                    '— RETURN STATUS —',
                    'Cable    : ' + (d.cable_status || '-'),
                    'ONU      : ' + (d.onu_status || '-'),
                    'Closed   : ' + (d.closed_at || '-')
                ].join('\n');

                window.copyWithFeedback(text, 'Copied: paste it into WhatsApp, SMS or email');
            })
            .fail(function () { toast('error', 'Could not load client details.'); });
    };

    // ───────────────────────── row buttons ─────────────────────────
    $(document).on('click', '[data-closed-action]', function (e) {
        var d = this.dataset;

        switch (d.closedAction) {
            case 'quick-return':   quickReturn(d); break;
            case 'quick-unreturn': quickUnreturn(d); break;
            case 'manage':         openReturnModal(d.kind, d); break;
            case 'restore':        restoreClient(d.id, d.name); break;
            case 'settle-deposit': walletSettleDeposit(parseInt(d.id, 10), d.name); break;
            case 'refund-advance': walletRefund(parseInt(d.id, 10), d.name, 'advance'); break;
            case 'copy-details':   window.copyClientDetails(d.id); break;
            default: return;
        }
        e.preventDefault();
    });

    // ───────────────────────── first paint ─────────────────────────
    syncChips();
    $('#cl-sort-select').val(SORTS[state.sort] ? state.sort : 'custom');
    $('#clear-search-btn').toggleClass('d-none', !state.q);

    // typing straight away is what people do on this page; on a phone it would only pop the keyboard up
    if (window.matchMedia('(min-width: 992px)').matches) $search.trigger('focus');
})();
</script>

{{-- Behaviour of the Clients list (/clients).

     What lives here:
       - the DataTable (server side), its columns and its look-up of filters / search / sort / page
       - filter chips, search box, sort box, "clear" buttons, the summary line
       - the address bar mirrors the list (?q=&status=&due=&isp=&sort=&page=&len=), so Back from a client's
         profile lands on the same list, and a filtered list can be sent to a colleague as a link
       - row selection that survives paging, and the floating bar with the bulk actions
       - one delegated listener for every [data-row-action] button of the row menu
       - the SMS dialog always says who it will message (single client vs the selected clients)

     Functions it calls and that live in clients/index.blade.php: openCommentModal, showQuickBillModal,
     createQuickBillForSelected, copyClientDetails, showQr, deleteClient, addToClosedList, removeFromClosedList;
     walletReceive comes from clients/partials/wallet_scripts.blade.php. --}}
@include('partials.fit_dropdown')
<script>
(function () {
    'use strict';

    // ───────────────────────── constants ─────────────────────────
    var DEFAULT_SORT = 'newest';
    var DEFAULT_LEN  = 25;
    var LENGTHS      = [10, 25, 50, 100];
    var SMS_LIMIT    = 50;
    var FILTERS      = ['status', 'due', 'isp', 'onu', 'cable'];

    // column positions in the table (see the <thead> in clients/index.blade.php)
    var COL = { select: 0, id: 1, client: 2, contact: 3, pkg: 4, validity: 5, status: 6, due: 7, note: 8, actions: 9 };
    var SORTS = {
        newest:      [COL.id, 'desc'],
        oldest:      [COL.id, 'asc'],
        name:        [COL.client, 'asc'],
        expiry:      [COL.validity, 'asc'],
        expiry_desc: [COL.validity, 'desc'],
        due:         [COL.due, 'desc']
    };
    var SORTABLE_COLS = [COL.client, COL.pkg, COL.validity, COL.status, COL.due];

    // ───────────────────────── small helpers ─────────────────────────
    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function toast(icon, title) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: esc(title), showConfirmButton: false, timer: 1600 });   // title is HTML: escape
    }

    // chips that exist on the page tell us which values are valid and how to name them
    var chipLabels = {};   // chipLabels.status.Active = 'Active'
    var chipValid  = {};
    $('.chip-btn[data-filter-type][data-filter-value]').each(function () {
        var t = this.getAttribute('data-filter-type');
        var v = this.getAttribute('data-filter-value');
        (chipLabels[t] = chipLabels[t] || {})[v] = $.trim($(this).text());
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

        // a sort is either a preset (?sort=due) or a clicked column header (?sort=c4a = column 4 ascending)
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
    // The card tells the CSS: is-cards (< 960px: every client is a card), is-wide (>= 1060px: Package column),
    // is-xwide (>= 1380px: latest-note column). The sidebar takes ~270px, so the window width alone says little.
    var $card = $('.cl-table-card');
    var lastCardWidth = -1;

    function fitLayout() {
        var w = $card[0].clientWidth;
        if (w === lastCardWidth) return;
        lastCardWidth = w;
        $card.toggleClass('is-cards', w < 960).toggleClass('is-wide', w >= 1060).toggleClass('is-xwide', w >= 1380);
    }

    fitLayout();
    if (window.ResizeObserver) {
        // re-fit on the next frame: changing the layout inside the callback would loop the observer
        new ResizeObserver(function () { window.requestAnimationFrame(fitLayout); }).observe($card[0]);
    } else {
        $(window).on('resize', fitLayout);
    }

    // ───────────────────────── the table ─────────────────────────
    var emptyHtml =
        '<div class="cl-empty">' +
            '<div class="cl-empty-icon"><i class="fas fa-user-slash"></i></div>' +
            '<div class="cl-empty-title">No clients found</div>' +
            '<div>Try another word, or take some filters off.</div>' +
            '<button type="button" class="btn btn-sm btn-primary js-clear-all"><i class="fas fa-undo me-1"></i> Clear search &amp; filters</button>' +
        '</div>';

    var table = $('#clients').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        searching: true,            // the search box is our own (#custom-client-search); the plugin's box is not drawn
        pageLength: state.len,
        displayStart: (state.page - 1) * state.len,
        lengthMenu: [LENGTHS, LENGTHS],
        pagingType: window.matchMedia('(max-width: 767.98px)').matches ? 'simple' : 'simple_numbers',
        order: [orderFor(state.sort)],
        search: { search: state.q },
        dom: "<'cl-table-body'tr><'cl-footer'<'cl-info'i><'cl-len'l><'cl-pager'p>>",
        language: {
            processing: 'Loading clients…',
            info: 'Showing _START_–_END_ of _TOTAL_ clients',
            infoEmpty: 'No clients to show',
            infoFiltered: '',
            lengthMenu: 'Rows per page _MENU_',
            zeroRecords: emptyHtml,
            emptyTable: emptyHtml,
            paginate: { previous: '‹ Prev', next: 'Next ›' }
        },
        ajax: {
            url: @json(route('clients.index')),
            data: function (d) {
                d.status_filter = state.status;
                d.isp_filter    = state.isp;
                d.due_filter    = state.due;
                d.onu_filter    = state.onu;
                d.cable_filter  = state.cable;
            },
            beforeSend: function (xhr) {
                // Only the newest draw matters. Cancel the previous request so an
                // out-of-order response cannot re-render rows under the user.
                if (window._clientsPendingXhr && window._clientsPendingXhr.readyState !== 4) {
                    window._clientsPendingXhr.abort();
                }
                window._clientsPendingXhr = xhr;
                window._clientsDrawPending = (window._clientsDrawPending || 0) + 1;
            },
            complete: function (xhr) {
                window._clientsDrawPending = Math.max(0, (window._clientsDrawPending || 0) - 1);
                if (window._clientsPendingXhr === xhr) window._clientsPendingXhr = null;
                setTimeout(function () { if (window.clientsAfterRedraw) window.clientsAfterRedraw(); }, 0);
            },
            error: function (xhr, textStatus) {
                if (textStatus === 'abort') return;   // superseded by a newer request: not a failure

                try { table.processing(false); } catch (e) {}
                var offline = !navigator.onLine || xhr.status === 0;
                var message = offline
                    ? 'No internet connection. Please check your network and try again.'
                    : (xhr.status === 419 || xhr.status === 401
                        ? 'Your session has ended. Reload the page and sign in again.'
                        : 'Unable to load clients. The server may be unreachable.');
                $('#clients tbody').html(
                    '<tr class="text-center"><td colspan="100" style="padding:40px 20px;color:#64748b;">' +
                    '<div style="font-size:2.2rem;margin-bottom:8px;opacity:.7;">' + (offline ? '&#x1F4F6;' : '&#x26A0;&#xFE0F;') + '</div>' +
                    '<div style="font-weight:600;margin-bottom:4px;">' + esc(message) + '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary mt-2" id="cl-retry">Try again</button>' +
                    '</td></tr>'
                );
            }
        },
        columns: [
            { data: 'select_cell',    orderable: false, searchable: false, className: 'c-select' },
            { data: 'id',             name: 'id', visible: false, searchable: false },
            { data: 'client_cell',    name: 'name',     className: 'c-client' },
            { data: 'contact_cell',   name: 'contact',  orderable: false, className: 'c-contact' },
            { data: 'package',        name: 'package',  className: 'c-package' },
            { data: 'expiration',     name: 'expiration', className: 'c-validity' },
            { data: 'status_cell',    name: 'status',   className: 'c-status' },
            { data: 'total_due',      name: 'total_due', className: 'c-due' },
            { data: 'latest_comment', name: 'latest_comment', orderable: false, searchable: false, className: 'c-note' },
            { data: 'action',         name: 'action',   orderable: false, searchable: false, className: 'c-actions' }
        ],
        drawCallback: function () {
            syncRowChecks();
            syncUi();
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
    }

    function syncSort() {
        var key = sortKeyFor(table.order());
        $('#cl-sort-select').val(SORTS[key] ? key : 'custom');
    }

    function syncSummary() {
        var info  = table.page.info();
        var total = info.recordsDisplay;
        var $tokens = $('#cl-summary-tokens').empty();

        $('#cl-summary-count').text(total === 1 ? '1 client' : total.toLocaleString('en-US') + ' clients');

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
        $('#cl-hub, .cl-table-card').toggleClass('cl-has-filters', active);
        $('#clear-search-btn').toggleClass('d-none', !$('#custom-client-search').val());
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
    var $search = $('#custom-client-search');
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
        if ($('.modal.show').length) return;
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

    // the "Filter" button on an ISP card up in the overview switches the ISP chip
    $(document).on('click', '.filter-by-isp', function () {
        var isp = String($(this).data('isp') || '').toLowerCase();
        var $chip = $('.chip-btn[data-filter-type="isp"][data-filter-value="' + isp + '"]');
        if ($chip.length && state.isp !== isp) $chip.trigger('click');
        $('html, body').animate({ scrollTop: $('#cl-hub').offset().top - 80 }, 200);
    });

    // ───────────────────────── sorting ─────────────────────────
    $('#cl-sort-select').on('change', function () {
        if (SORTS[this.value]) table.order(SORTS[this.value]).draw();
    });

    // ───────────────────────── paging ─────────────────────────
    table.on('page.dt', function () {
        // after "Next" the user is looking at the bottom of the old page: bring them to the top of the new one
        var card = document.querySelector('.cl-table-card');
        if (card && card.getBoundingClientRect().top < 0) {
            card.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });

    // a stale ?page=9 (or a list that shrank): fall back to the first page instead of showing nothing
    table.on('xhr.dt', function (e, settings, json) {
        if (json && json.recordsFiltered > 0 && (!json.data || json.data.length === 0) && settings._iDisplayStart > 0) {
            setTimeout(function () { table.page('first').draw('page'); }, 0);
        }
    });

    table.on('processing.dt', function (e, settings, processing) {
        $('.cl-table-card').toggleClass('is-loading', !!processing);
    });

    // ───────────────────────── selection ─────────────────────────
    // id -> {id, name, contact, address}. Kept outside the table so it survives paging and searching.
    var selection = new Map();

    function selectionList() { return Array.from(selection.values()); }

    function setSelected(el, on) {
        var d = el.dataset;
        if (on) {
            selection.set(d.id, { id: d.id, name: d.name || '', contact: d.contact || '', address: d.address || '' });
        } else {
            selection.delete(d.id);
        }
        $(el).closest('tr').toggleClass('is-selected', on);
    }

    function syncRowChecks() {
        $('#clients tbody .js-row-check').each(function () {
            var on = selection.has(this.dataset.id);
            this.checked = on;
            $(this).closest('tr').toggleClass('is-selected', on);
        });
    }

    function syncSelectAll() {
        var $boxes = $('#clients tbody .js-row-check');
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

    $(document).on('change', '#clients .js-row-check', function () {
        setSelected(this, this.checked);
        syncSelectAll();
        updateSelectionBar();
    });

    $(document).on('change', '#cl-select-all', function () {
        var on = this.checked;
        $('#clients tbody .js-row-check').each(function () {
            this.checked = on;
            setSelected(this, on);
        });
        this.indeterminate = false;
        updateSelectionBar();
    });

    $('#cl-sel-clear').on('click', clearSelection);
    $('#cl-bulk-sms').on('click', function () { window.openSmsModal({ mode: 'selected' }); });

    // read by sendSMS() / createQuickBillForSelected() further down the page
    window.clientSelection = { list: selectionList, count: function () { return selection.size; }, clear: clearSelection };

    // ───────────────────────── row buttons ─────────────────────────
    $(document).on('click', '[data-row-action]', function (e) {
        var d = this.dataset;
        var id = d.id;

        switch (d.rowAction) {
            case 'pay':
                if (!window.DbCollect) { return; } // no dialog on the page: follow the link
                collectFromClient(this, id, d); break;
            case 'notes':        openCommentModal(id, d.name); break;
            case 'quick-bill':   showQuickBillModal(id, d.name, d.contact || '', d.address || ''); break;
            case 'wallet':       walletReceive(parseInt(id, 10), d.name, d.wallet); break;
            case 'sms':          window.openSmsModal({ mode: 'single', id: id, name: d.name, contact: d.contact || '' }); break;
            case 'copy-details': copyClientDetails(id); break;
            case 'qr':           showQr(id, d.name, d.contact || ''); break;
            case 'close-list':   addToClosedList(id, d.name); break;
            case 'open-list':    removeFromClosedList(id, d.name); break;
            case 'delete':       deleteClient(id); break;
            default: return;
        }
        e.preventDefault();
    });

    // "Pay": the same Collect payment dialog as /due-bills, on the client's oldest unpaid bill.
    function collectFromClient(btn, id, d) {
        if (btn.dataset.busy) { return; }
        btn.dataset.busy = '1';
        btn.classList.add('is-loading');
        var icon = btn.querySelector('i');
        var iconClass = icon ? icon.className : '';
        if (icon && btn.classList.contains('cl-btn')) { icon.className = 'fas fa-spinner fa-spin'; }

        DbCollect.openForClient(id, {
            onDone: function () { $('#clients').DataTable().ajax.reload(null, false); },
            onNoBill: function () {
                Swal.fire({
                    icon: 'info',
                    title: 'No unpaid bill',
                    html: '<strong>' + $('<div>').text(d.name || 'This client').html() + '</strong> owes nothing right now.<br>Take the money as advance, or make this month\'s bill first.',
                    showCancelButton: true, showDenyButton: true,
                    confirmButtonText: '<i class="fas fa-piggy-bank me-1"></i> Receive advance',
                    denyButtonText: '<i class="fas fa-receipt me-1"></i> Quick bill',
                    cancelButtonText: 'Close',
                    confirmButtonColor: '#059669', denyButtonColor: '#d97706'
                }).then(function (r) {
                    if (r.isConfirmed) { walletReceive(parseInt(id, 10), d.name, 'advance'); }
                    else if (r.isDenied) { showQuickBillModal(id, d.name, d.contact || '', d.address || ''); }
                });
            }
        }).finally(function () {
            delete btn.dataset.busy;
            btn.classList.remove('is-loading');
            if (icon) { icon.className = iconClass; }
        });
    }

    // the latest-note cell opens the notes dialog
    $(document).on('click', '.js-open-notes', function () { openCommentModal(this.dataset.id, this.dataset.name); });
    $(document).on('keydown', '.js-open-notes', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openCommentModal(this.dataset.id, this.dataset.name); }
    });

    // the little copy buttons (customer ID, phone number) are handled by clients/partials/copy_script.blade.php

    // ───────────────────────── SMS dialog ─────────────────────────
    // Whoever opens the dialog says who it is for. Before, a ticked row anywhere on the list silently turned
    // "Send SMS" on ANOTHER client's menu into a bulk message to all the ticked clients.
    window._smsTarget = null;

    window.openSmsModal = function (target) {
        var html;

        if (target.mode === 'single') {
            html = '<i class="fas fa-user"></i><div><div><strong>' + esc(target.name) + '</strong></div>' +
                   '<div class="cl-sms-to-list">' + (target.contact ? esc(target.contact) : 'No phone number saved for this client') + '</div></div>';
            $('#client_id').val(target.id);
        } else {
            var list = selectionList();
            if (list.length === 0) {
                toast('info', 'Tick the clients you want to message first.');
                return;
            }
            var names = list.slice(0, 3).map(function (c) { return esc(c.name); }).join(', ');
            var more = list.length > 3 ? ' and ' + (list.length - 3) + ' more' : '';
            html = '<i class="fas fa-users"></i><div><div><strong>' + list.length + ' selected client' + (list.length === 1 ? '' : 's') + '</strong></div>' +
                   '<div class="cl-sms-to-list">' + names + more + (list.length > SMS_LIMIT ? ' — send to ' + SMS_LIMIT + ' or fewer at a time' : '') + '</div></div>';
            $('#client_id').val('');
        }

        window._smsTarget = target;
        $('#sms-recipient').html(html);
        $('#smsModalLabel').text(target.mode === 'single' ? 'Send SMS' : 'Bulk SMS');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('smsModal')).show();
    };

    window.SMS_LIMIT = SMS_LIMIT;

    // ───────────────────────── first paint ─────────────────────────
    syncChips();
    $('#cl-sort-select').val(SORTS[state.sort] ? state.sort : 'custom');
    $('#clear-search-btn').toggleClass('d-none', !state.q);

    // typing straight away is what people do on this page; on a phone it would only pop the keyboard up
    if (window.matchMedia('(min-width: 992px)').matches) $search.trigger('focus');
})();
</script>

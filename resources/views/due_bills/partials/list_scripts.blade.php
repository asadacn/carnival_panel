{{-- Behaviour of the Bills list (/due-bills). Rows, chip counts and summary cards all come from one
     server call (DueBillController::billsTable + DueBillListQuery), so they always agree.
     Filter state lives in the URL (?status=overdue&period=2026-11&q=rahim), so a filtered list can be bookmarked or shared. --}}
@include('clients.partials.copy_script')
@include('partials.fit_dropdown')
<script>
$(function () {
    var CUR = @json($currency);
    var FILTER_CLIENT = @json($filterClient);
    var URLS = {
        list: @json(route('due-bills.index')),
        show: @json(route('due-bills.show', ['due_bill' => '__ID__'])),
        edit: @json(route('due-bills.edit', ['due_bill' => '__ID__'])),
        destroy: @json(route('due-bills.destroy', ['due_bill' => '__ID__'])),
        invoice: @json(route('due-bills.invoice', ['id' => '__ID__'])),
        remind: @json(route('due-bills.send-reminder', ['id' => '__ID__'])),
        bulkRemind: @json(route('due-bills.send-bulk-reminders')),
        clientBills: @json(route('due-bills.index')) + '?status=all&client_id=__ID__',
        payments: @json(route('clients.payment-history', ['id' => '__ID__']))
    };
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var STATUS_LABELS = { open: 'to collect', overdue: 'overdue', unpaid: 'with nothing paid', partial: 'partly paid', paid: 'paid', all: '' };

    // ── helpers ───────────────────────────────────────────────────────────
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) {
        n = Math.round((Number(n) || 0) * 100) / 100;
        return CUR + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
    }
    function url(name, id) { return URLS[name].replace('__ID__', id); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : (many || one + 's')); }
    function toast(icon, text) {
        Swal.fire({ toast: true, position: 'top-end', icon: icon, text: text, showConfirmButton: false, timer: icon === 'error' ? 6000 : 3200, timerProgressBar: true });
    }

    // ── state (from / to the URL) ─────────────────────────────────────────
    var params = new URLSearchParams(window.location.search);
    var state = {
        status: params.get('status') || 'open',
        period: params.get('period') || '',
        isp: params.get('isp') || '',
        sort: params.get('sort') || 'newest',
        q: params.get('q') || '',
        client_id: params.get('client_id') || ''
    };
    if (['open', 'overdue', 'unpaid', 'partial', 'paid', 'all'].indexOf(state.status) === -1) { state.status = 'open'; }

    function syncUrl() {
        var p = new URLSearchParams();
        if (state.status !== 'open') { p.set('status', state.status); }
        if (state.period) { p.set('period', state.period); }
        if (state.isp) { p.set('isp', state.isp); }
        if (state.sort !== 'newest') { p.set('sort', state.sort); }
        if (state.q) { p.set('q', state.q); }
        if (state.client_id) { p.set('client_id', state.client_id); }
        var qs = p.toString();
        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
    }

    function ensureOption($sel, value) {
        if (value && !$sel.find('option').filter(function () { return this.value === value; }).length) {
            // a month with no bills yet (e.g. from a link): still selectable
            var label = value;
            var m = /^(\d{4})-(\d{2})$/.exec(value);
            if (m) { label = new Date(+m[1], +m[2] - 1, 1).toLocaleString('en-US', { month: 'long', year: 'numeric' }); }
            $sel.append($('<option>').val(value).text(label));
        }
    }

    function paintControls() {
        $('#db-search').val(state.q);
        $('#db-search-clear').toggleClass('d-none', !state.q);
        ensureOption($('#db-period'), state.period);
        $('#db-period').val(state.period).toggleClass('is-set', !!state.period);
        $('#db-isp').val(state.isp).toggleClass('is-set', !!state.isp);
        $('#db-sort').val(state.sort);
        $('#db-chips .db-chip').each(function () {
            var on = this.dataset.status === state.status;
            $(this).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
        });
        $('.db-kpi[data-kpi-status]').each(function () {
            $(this).toggleClass('is-active', this.dataset.kpiStatus === state.status && state.status !== 'open');
        });
        var filtered = state.q || state.period || state.isp || state.client_id || state.status !== 'open';
        $('#db-clear-all').toggleClass('d-none', !filtered);
        // "New bill" / "Monthly bills" open on the month being looked at
        if (state.period) {
            $('#db-new-link').attr('href', @json(route('due-bills.create')) + '?period=' + state.period);
            $('#db-generate-link').attr('href', @json(route('due-bills.generate')) + '?period=' + state.period);
        }
    }

    // ── selection (kept across pages and filters) ──────────────────────────
    var selected = new Map();   // bill id -> { remaining }
    // The bar is position:fixed; under <body> no transformed page container can pin it to the content instead.
    // It keeps the .db-page variables by carrying the class itself.
    $('#db-bulk').addClass('db-page').appendTo(document.body);

    function paintSelection() {
        var n = selected.size, due = 0;
        selected.forEach(function (v) { due += v.remaining; });
        $('#db-bulk-count').text(n);
        $('#db-bulk-due').text(money(due));
        $('#db-bulk').toggleClass('is-on', n > 0);
        var $boxes = $('#bills-table tbody .db-row-check:not(:disabled)');
        var checked = $boxes.filter(':checked').length;
        $('#db-check-page').prop('checked', $boxes.length > 0 && checked === $boxes.length)
            .prop('indeterminate', checked > 0 && checked < $boxes.length);
    }

    // ── table ─────────────────────────────────────────────────────────────
    function statusOf(r) {
        if (!r.is_open) { return ['is-paid', 'Paid']; }
        if (r.due_in_days !== null && r.due_in_days < 0) { return ['is-overdue', 'Overdue']; }
        if (r.paid_amount > 0) { return ['is-partial', 'Partly paid']; }
        return ['is-unpaid', 'Unpaid'];
    }

    function dueLine(r) {
        if (!r.due_label) { return ''; }
        if (!r.is_open) { return '<div class="db-due">Was due ' + esc(r.due_label) + '</div>'; }
        var d = r.due_in_days;
        if (d < 0) { return '<div class="db-due is-late"><i class="fas fa-exclamation-circle me-1"></i>' + plural(-d, 'day') + ' late · due ' + esc(r.due_label) + '</div>'; }
        if (d === 0) { return '<div class="db-due is-soon"><i class="far fa-clock me-1"></i>Due today</div>'; }
        if (d <= 3) { return '<div class="db-due is-soon"><i class="far fa-clock me-1"></i>Due in ' + plural(d, 'day') + '</div>'; }
        return '<div class="db-due">Due ' + esc(r.due_label) + '</div>';
    }

    var cells = {
        check: function (r) {
            var on = selected.has(r.id);
            return '<input type="checkbox" class="db-check db-row-check" value="' + r.id + '"' + (on ? ' checked' : '')
                + (r.is_open ? '' : ' disabled title="Paid — nothing to remind"') + ' aria-label="Select bill">';
        },
        client: function (r) {
            var name = r.client_name || 'Deleted client';
            var initial = esc((name.trim()[0] || '?').toUpperCase());
            var inactive = r.client_status && r.client_status !== 'Active';
            var meta = [];
            if (r.client_username) {
                meta.push('<button type="button" class="db-id cl-copy" data-copy="' + esc(r.client_username) + '" title="Copy customer ID">'
                    + esc(r.client_username) + ' <i class="far fa-copy"></i></button>');
            }
            if (r.client_contact) {
                meta.push('<a href="tel:' + esc(r.client_contact) + '" title="Call"><i class="fas fa-phone-alt me-1"></i>' + esc(r.client_contact) + '</a>');
            }
            if (inactive) { meta.push('<span class="db-tag">' + esc(r.client_status) + '</span>'); }
            if (r.client_deleted_at) { meta.push('<span class="db-tag">Deleted</span>'); }
            return '<div class="db-client"><div class="db-avatar' + (inactive ? ' is-inactive' : '') + '">' + initial + '</div>'
                + '<div class="db-client-body"><a class="db-client-name" href="' + url('clientBills', r.client_id) + '" title="Show only the bills of ' + esc(name) + '">' + esc(name) + '</a>'
                + '<div class="db-client-meta">' + meta.join('') + '</div>'
                + (r.client_address && !/^\s*(n\/?a|-+)?\s*$/i.test(r.client_address) ? '<div class="db-client-address" title="' + esc(r.client_address) + '"><i class="fas fa-map-marker-alt me-1"></i>' + esc(r.client_address) + '</div>' : '')
                + '</div></div>';
        },
        month: function (r) {
            return '<div class="db-month">' + esc(r.period) + '</div>' + dueLine(r);
        },
        money: function (r) {
            var pct = r.amount > 0 ? Math.min(100, Math.round(r.paid_amount / r.amount * 100)) : 0;
            var due = r.is_open
                ? '<span class="db-money-due">' + money(r.remaining) + '</span>'
                : '<span class="db-money-due is-zero"><i class="fas fa-check-circle me-1"></i>Paid</span>';
            return '<div class="db-money"><div class="db-money-top">' + due
                + '<span class="db-money-of">' + (r.paid_amount > 0 && r.is_open ? money(r.paid_amount) + ' of ' : '') + money(r.amount) + '</span></div>'
                + '<div class="db-bar" title="' + pct + '% paid"><span style="width:' + pct + '%"></span></div></div>';
        },
        status: function (r) {
            var s = statusOf(r);
            return '<span class="db-pill ' + s[0] + '">' + s[1] + '</span>'
                + (r.reminded_label && r.is_open ? '<span class="db-reminded" title="Last reminder SMS"><i class="far fa-bell me-1"></i>' + esc(r.reminded_label) + '</span>' : '');
        },
        actions: function (r) {
            var html = '<div class="db-actions">';
            if (r.is_open) {
                html += '<button type="button" class="db-act is-collect" data-act="collect" data-id="' + r.id + '" title="Take a payment for this bill">'
                    + '<i class="fas fa-hand-holding-usd"></i><span>Collect</span></button>';
                html += '<button type="button" class="db-act" data-act="remind" data-id="' + r.id + '"'
                    + (r.reminded_today ? ' disabled title="Already reminded today"' : (r.client_contact ? ' title="Send reminder SMS"' : ' disabled title="No phone number"'))
                    + ' aria-label="Send reminder SMS"><i class="fas fa-bell"></i></button>';
            }
            html += '<a class="db-act" href="' + url('invoice', r.id) + '" title="Invoice / receipt" aria-label="Invoice"><i class="fas fa-print"></i></a>';
            html += '<div class="dropdown"><button type="button" class="db-act" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' data-fit-menu aria-expanded="false" title="More" aria-label="More actions"><i class="fas fa-ellipsis-v"></i></button>'
                + '<ul class="dropdown-menu dropdown-menu-end">'
                + '<li><a class="dropdown-item" href="' + url('show', r.id) + '"><i class="fas fa-eye text-primary"></i> Bill details</a></li>'
                + '<li><a class="dropdown-item" href="' + url('clientBills', r.client_id) + '"><i class="fas fa-list text-secondary"></i> All bills of this client</a></li>'
                + '<li><a class="dropdown-item" href="' + url('payments', r.client_id) + '"><i class="fas fa-history text-secondary"></i> Payment history</a></li>'
                + '<li><a class="dropdown-item" href="' + url('edit', r.id) + '"><i class="fas fa-pen text-warning"></i> Edit bill</a></li>'
                + '<li><hr class="dropdown-divider"></li>'
                + '<li><button type="button" class="dropdown-item text-danger" data-act="delete" data-id="' + r.id + '"><i class="fas fa-trash"></i> Delete bill</button></li>'
                + '</ul></div>';
            return html + '</div>';
        }
    };

    var rowsById = {};

    var table = $('#bills-table').DataTable({
        processing: true,
        serverSide: true,
        ordering: false,
        searching: true,
        autoWidth: false,
        pageLength: 25,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        dom: 'rt<"db-foot"<"d-flex align-items-center gap-3 flex-wrap"li>p>',
        search: { search: state.q },
        ajax: {
            url: URLS.list,
            data: function (d) {
                d.status = state.status;
                d.period = state.period;
                d.isp = state.isp;
                d.sort = state.sort;
                d.client_id = state.client_id;
            }
        },
        language: {
            processing: '<i class="fas fa-spinner fa-spin me-2"></i>Loading…',
            info: '_START_–_END_ of _TOTAL_',
            infoEmpty: '',
            infoFiltered: '',
            lengthMenu: 'Show _MENU_',
            zeroRecords: ' ',
            emptyTable: ' ',
            paginate: { previous: '‹', next: '›' }
        },
        columns: [
            { data: null, className: 'db-td-check', render: function (d, t, r) { return cells.check(r); } },
            { data: null, className: 'db-td-client', render: function (d, t, r) { return cells.client(r); } },
            { data: null, className: 'db-td-month', render: function (d, t, r) { return cells.month(r); } },
            { data: null, className: 'db-td-money', render: function (d, t, r) { return cells.money(r); } },
            { data: null, className: 'db-td-status', render: function (d, t, r) { return cells.status(r); } },
            { data: null, className: 'db-td-actions', render: function (d, t, r) { return cells.actions(r); } }
        ],
        drawCallback: function (settings) {
            var json = settings.json || {};
            rowsById = {};
            (json.data || []).forEach(function (r) { rowsById[r.id] = r; });
            if (json.stats) { paintStats(json.stats, json.collections || {}, json.recordsFiltered); }
            if (!(json.data || []).length) { paintEmpty(json.stats); }
            paintSelection();
            if (flashId) {
                $('#bill-' + flashId).addClass('is-flash');
                flashId = null;
            }
        }
    });

    var flashId = null;

    function periodLabel() {
        var $o = $('#db-period option:selected');
        return state.period ? $o.text() : '';
    }

    function paintStats(s, c, total) {
        var counts = s.counts || {};
        $('#db-chips [data-count]').each(function () {
            var n = counts[this.dataset.count];
            $(this).text(n == null ? '·' : n.toLocaleString('en-IN'));
        });

        $('#kpi-open-due').text(money(s.open_due));
        $('#kpi-open-sub').text(plural(counts.open || 0, 'bill') + ' not fully paid');
        $('#kpi-overdue-due').text(money(s.overdue_due));
        $('#kpi-overdue-sub').text(counts.overdue ? plural(counts.overdue, 'bill') + ' past the due date' : 'Nothing past its due date');
        $('#kpi-billed-label').text(state.period ? 'Billed · ' + periodLabel() : 'Billed · all months');
        $('#kpi-billed').text(money(s.billed));
        $('#kpi-billed-bar').css('width', Math.min(100, s.collected_pct) + '%');
        $('#kpi-billed-sub').text(money(s.collected) + ' collected (' + s.collected_pct + '%)');
        $('#kpi-today').text(money(c.today || 0));
        $('#kpi-today-sub').text(plural(c.today_count || 0, 'payment') + ' · this month ' + money(c.month || 0));

        var parts = ['<strong>' + plural(total || 0, 'bill') + '</strong>'];
        if (STATUS_LABELS[state.status]) { parts.push(STATUS_LABELS[state.status]); }
        if (state.period) { parts.push('for <strong>' + esc(periodLabel()) + '</strong>'); }
        if (state.isp) { parts.push('· ' + esc(state.isp.charAt(0).toUpperCase() + state.isp.slice(1))); }
        if (state.q) { parts.push('matching “' + esc(state.q) + '”'); }
        if (state.client_id) {
            var any = (settingsRows()[0] || {});
            var who = (FILTER_CLIENT && String(FILTER_CLIENT.id) === String(state.client_id)) ? FILTER_CLIENT.name : (any.client_name || ('#' + state.client_id));
            parts.push('of <strong>' + esc(who) + '</strong>');
        }
        if (['open', 'overdue', 'unpaid', 'partial'].indexOf(state.status) !== -1 && total) {
            var due = state.status === 'overdue' ? s.overdue_due : null;
            if (due !== null) { parts.push('· ' + money(due) + ' due'); }
            else if (state.status === 'open') { parts.push('· ' + money(s.open_due) + ' due'); }
        }
        $('#db-summary-text').html(parts.join(' '));
    }

    function settingsRows() { return Object.keys(rowsById).map(function (k) { return rowsById[k]; }); }

    function paintEmpty(stats) {
        var filtered = state.q || state.period || state.isp || state.client_id;
        var title, text, extra = '';
        if (state.status === 'overdue' && !state.q) {
            title = 'Nothing overdue'; text = 'Every open bill is still within its due date.';
        } else if (state.status === 'open' && !state.q) {
            title = state.period ? 'Every bill for this month is paid' : 'Nothing left to collect';
            text = 'Good work — no open bills' + (filtered ? ' for this filter.' : '.');
            if (state.period && $('#db-generate-link').length) { // the link is only there for roles that may make monthly bills
                extra = '<div class="mt-3"><a class="btn btn-sm btn-outline-success" href="' + $('#db-generate-link').attr('href') + '"><i class="fas fa-layer-group me-1"></i>Create this month’s bills</a></div>';
            }
        } else {
            title = 'No bills found'; text = filtered || state.status !== 'all' ? 'Try another search, month or status.' : 'No bills have been created yet.';
            if (filtered || state.status !== 'open') {
                extra = '<div class="mt-3"><button type="button" class="btn btn-sm btn-outline-primary js-db-clear">Clear search &amp; filters</button></div>';
            }
        }
        $('#bills-table tbody').html('<tr><td colspan="6" class="dataTables_empty"><div class="db-empty"><i class="far fa-folder-open"></i><strong>'
            + esc(title) + '</strong>' + esc(text) + extra + '</div></td></tr>');
    }

    function reload(resetPaging) {
        syncUrl();
        paintControls();
        table.ajax.reload(null, resetPaging !== false);
    }

    // ── controls ──────────────────────────────────────────────────────────
    $('#db-chips').on('click', '.db-chip', function () {
        state.status = this.dataset.status; reload();
    });
    $('.db-kpi[data-kpi-status]').on('click', function () {
        state.status = this.dataset.kpiStatus; reload();
        document.getElementById('db-chips').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    $('#db-period').on('change', function () { state.period = this.value; reload(); });
    $('#db-isp').on('change', function () { state.isp = this.value; reload(); });
    $('#db-sort').on('change', function () { state.sort = this.value; reload(); });

    var searchTimer = null;
    $('#db-search').on('input', function () {
        var v = this.value;
        $('#db-search-clear').toggleClass('d-none', !v);
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            state.q = v.trim();
            syncUrl(); paintControls();
            table.search(state.q).draw();
        }, 300);
    }).on('keydown', function (e) {
        if (e.key === 'Escape') { this.value = ''; $(this).trigger('input'); }
        if (e.key === 'Enter') { e.preventDefault(); clearTimeout(searchTimer); state.q = this.value.trim(); syncUrl(); paintControls(); table.search(state.q).draw(); }
    });
    $('#db-search-clear').on('click', function () { $('#db-search').val('').trigger('input').focus(); });

    function clearAll() {
        state = { status: 'open', period: '', isp: '', sort: state.sort, q: '', client_id: '' };
        $('#db-search').val('');
        table.search('');
        reload();
    }
    $('#db-clear-all').on('click', clearAll);
    $(document).on('click', '.js-db-clear', clearAll);

    // "/" jumps to the search box
    $(document).on('keydown', function (e) {
        if (e.key === '/' && !$(e.target).is('input, textarea, select, [contenteditable]') && !document.querySelector('.modal.show')) {
            e.preventDefault(); $('#db-search').focus().select();
        }
    });

    // ── selection ─────────────────────────────────────────────────────────
    $('#bills-table').on('change', '.db-row-check', function () {
        var id = Number(this.value), r = rowsById[id];
        if (this.checked && r) { selected.set(id, { remaining: r.remaining }); } else { selected.delete(id); }
        $(this).closest('tr').toggleClass('is-selected', this.checked);
        paintSelection();
    });
    $('#db-check-page').on('change', function () {
        var on = this.checked;
        $('#bills-table tbody .db-row-check:not(:disabled)').each(function () {
            if (this.checked !== on) { this.checked = on; $(this).trigger('change'); }
        });
    });
    $('#db-bulk-clear').on('click', function () {
        selected.clear();
        $('#bills-table tbody .db-row-check').prop('checked', false).closest('tr').removeClass('is-selected');
        paintSelection();
    });

    $('#db-bulk-remind').on('click', function () {
        var ids = Array.from(selected.keys());
        if (!ids.length) { return; }
        Swal.fire({
            title: 'Send reminder SMS?',
            html: 'A payment reminder goes to the clients of <b>' + plural(ids.length, 'selected bill') + '</b>.<br>'
                + '<small class="text-muted">Bills already reminded today, paid bills and clients without a phone number are skipped.</small>',
            icon: 'question', showCancelButton: true, confirmButtonText: 'Send ' + ids.length + ' SMS', confirmButtonColor: '#ea580c'
        }).then(function (res) {
            if (!res.isConfirmed) { return; }
            var $b = $('#db-bulk-remind').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Sending…');
            $.ajax({ url: URLS.bulkRemind, type: 'POST', data: { _token: CSRF, bill_ids: ids } })
                .done(function (r) { toast('success', r.message); $('#db-bulk-clear').trigger('click'); table.ajax.reload(null, false); })
                .fail(function (x) { toast('warning', (x.responseJSON && x.responseJSON.message) || 'No reminders were sent.'); })
                .always(function () { $b.prop('disabled', false).html('<i class="fas fa-bell"></i> Send reminder SMS'); });
        });
    });

    // ── row actions ───────────────────────────────────────────────────────
    $('#bills-table').on('click', '[data-act]', function (e) {
        var id = Number(this.dataset.id), r = rowsById[id], act = this.dataset.act, btn = this;
        if (!r) { return; }
        e.preventDefault();

        if (act === 'collect') {
            DbCollect.open(id, function (data) {
                flashId = id;
                if (data.bill && data.bill.remaining <= 0) { selected.delete(id); }
                table.ajax.reload(null, false);
            });
        }

        if (act === 'remind') {
            Swal.fire({
                title: 'Send reminder SMS?',
                html: 'To <b>' + esc(r.client_name) + '</b> (' + esc(r.client_contact) + ')<br>' + esc(r.period) + ' · <b>' + esc(money(r.remaining)) + '</b> due',
                icon: 'question', showCancelButton: true, confirmButtonText: 'Send SMS', confirmButtonColor: '#ea580c'
            }).then(function (res) {
                if (!res.isConfirmed) { return; }
                btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                $.ajax({ url: url('remind', id), type: 'POST', data: { _token: CSRF }, headers: { Accept: 'application/json' } })
                    .done(function () { toast('success', 'Reminder sent to ' + r.client_name + '.'); table.ajax.reload(null, false); })
                    .fail(function (x) {
                        toast('error', (x.responseJSON && x.responseJSON.message) || 'Reminder could not be sent.');
                        btn.disabled = false; btn.innerHTML = '<i class="fas fa-bell"></i>';
                    });
            });
        }

        if (act === 'delete') {
            var warn = r.payments_count > 0
                ? '<div class="alert alert-warning text-start small mb-0 mt-2"><b>' + plural(r.payments_count, 'payment') + ' (' + esc(money(r.paid_amount)) + ')</b> recorded on this bill will be deleted too. '
                  + 'Money taken from advance or security deposit goes back to the client.</div>'
                : '';
            Swal.fire({
                title: 'Delete this bill?',
                html: '<b>' + esc(r.client_name) + '</b> · ' + esc(r.period) + ' · ' + esc(money(r.amount)) + warn
                    + '<div class="small text-muted mt-2">This cannot be undone.</div>',
                icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete bill', confirmButtonColor: '#dc2626', focusCancel: true
            }).then(function (res) {
                if (!res.isConfirmed) { return; }
                $.ajax({ url: url('destroy', id), type: 'POST', data: { _token: CSRF, _method: 'DELETE' } })
                    .done(function (x) { toast('success', x.message || 'Bill deleted.'); selected.delete(id); table.ajax.reload(null, false); })
                    .fail(function () { toast('error', 'The bill could not be deleted.'); });
            });
        }
    });

    // ── table or cards, by the list's own width (the sidebar changes it, not just the window) ──
    var card = document.getElementById('db-table-card');
    function layout() { card.classList.toggle('is-cards', card.clientWidth < 960); }
    if (window.ResizeObserver) { new ResizeObserver(layout).observe(card); } else { $(window).on('resize', layout); }
    layout();

    paintControls();
});
</script>

/*
 * On a phone, turns wide lists into cards (one card per row, "label: value" lines) so nobody
 * has to drag a table sideways. The look is in public/css/mobile.css (.m-cards).
 *
 * Every table in the page or in a dialog with a normal header row and 3+ columns is converted,
 * and 2 column tables when they do not fit. Left alone:
 *   - tables whose own page already turns them into cards on a phone
 *   - tables inside [data-mobile-table="scroll"], e.g. pivot tables that only make sense as a grid
 */
(function () {
    'use strict';

    var phone = window.matchMedia('(max-width: 767.98px)');
    // these pages have their own phone cards (clients, client profile, bills, employees / salary)
    var OWN_CARDS = '.cl-table, .cp-table, .hr-table, .db-table-card .db-table';
    var ACTIONS = /^(actions?|options?|manage|অ্যাকশন|#|)$/i;

    // the element that holds the list on screen; DataTables wraps the table in extra rows
    function holder(table) { return table.closest('.dataTables_wrapper') || table.parentElement; }

    // lists drawn edge to edge inside a white panel need a little room once they are cards
    function pad(table) {
        var box = holder(table), panel = box.parentElement && box.parentElement.closest('.card, .cs-card, [class*="-card"], [class*="-panel"]');
        if (!panel || box.classList.contains('m-flush')) return;
        var gap = table.getBoundingClientRect().left - panel.getBoundingClientRect().left;
        if (gap >= 0 && gap < 6 && table.offsetWidth) box.classList.add('m-flush');
    }

    // the word "Search" beside the box is dropped on a phone, so it goes inside the box
    function hints() {
        [].forEach.call(document.querySelectorAll('.dataTables_filter input:not([placeholder]), .dataTables_filter input[placeholder=""]'), function (input) {
            input.placeholder = text(input.parentElement).replace(/[:\s]+$/, '') || 'Search';
        });
    }

    function text(el) { return (el.textContent || '').replace(/\s+/g, ' ').trim(); }

    function isEmpty(cell) {
        return text(cell) === '' && !cell.querySelector('img, svg, i, input, button, a, canvas, select');
    }

    function headers(table) {
        var rows = table.tHead ? table.tHead.rows : [];
        if (rows.length !== 1) return null;
        var cells = Array.prototype.slice.call(rows[0].cells);
        var names = [];
        cells.forEach(function (c, i) {
            if (c.colSpan > 1 && i !== cells.length - 1) names = null; // a grouped header: not a plain list
            for (var n = 0; names && n < c.colSpan; n++) names.push(text(c));
        });
        return names;
    }

    function wants(table, heads) {
        if (table.closest('[data-mobile-table="scroll"], .m-nav, .sidebar-menu')) return false;
        if (table.matches(OWN_CARDS)) return false;
        if (heads.length >= 3) return true;
        var box = table.parentElement;
        return heads.length > 1 && box.clientWidth > 0 && table.scrollWidth > box.clientWidth + 4;
    }

    function label(table, heads) {
        Array.prototype.forEach.call(table.tBodies, function (body) {
            Array.prototype.forEach.call(body.rows, function (row) { labelRow(row, heads, true); });
        });
        if (table.tFoot) Array.prototype.forEach.call(table.tFoot.rows, function (row) { labelRow(row, heads, false); });
    }

    function labelRow(row, heads, isBody) {
        if (row.classList.contains('dt-skel')) return;
        var col = 0, titled = false;
        Array.prototype.forEach.call(row.cells, function (cell) {
            var head = heads[col] || '', wide = cell.colSpan > 1;
            col += cell.colSpan;
            cell.classList.remove('m-title', 'm-wide', 'm-hide', 'm-check');
            cell.removeAttribute('data-label');
            if (wide) { cell.classList.add('m-wide'); return; }
            if (isEmpty(cell) || (isBody && /^(#|sl\.?|no\.?)$/i.test(head))) { cell.classList.add('m-hide'); return; }
            if (text(cell) === '' && cell.querySelector('input[type=checkbox]') && !cell.querySelector('button, a')) { cell.classList.add('m-check'); return; }
            if (ACTIONS.test(head)) { cell.classList.add('m-wide'); return; }
            if (isBody && !titled) { titled = true; cell.classList.add('m-title'); return; }
            cell.setAttribute('data-label', head);
        });
    }

    function run() {
        Array.prototype.forEach.call(document.querySelectorAll('.main-content table, .modal table, .swal2-popup table'), function (table) {
            var on = table.classList.contains('m-cards');
            if (!phone.matches) {
                if (on) {
                    table.classList.remove('m-cards');
                    if (table.parentElement) table.parentElement.classList.remove('m-cards-wrap');
                    if (table.parentElement) holder(table).classList.remove('m-flush');
                }
                return;
            }
            var heads = headers(table);
            if (!heads) return;
            if (!on) {
                if (!wants(table, heads)) return;
                table.classList.add('m-cards');
                table.parentElement.classList.add('m-cards-wrap');
            }
            label(table, heads);
            // the header row is hidden, so an empty list would be a blank box
            table.classList.toggle('m-none', !table.querySelector('tbody tr'));
            pad(table);
        });
        if (phone.matches) hints();
    }

    var queued = false;
    function queue() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; run(); });
    }

    run();
    // DataTables pages, filters and dialogs filled by AJAX all arrive as new nodes
    new MutationObserver(function (changes) {
        if (phone.matches && changes.some(function (c) { return c.addedNodes.length; })) queue();
    }).observe(document.body, { childList: true, subtree: true });
    if (phone.addEventListener) phone.addEventListener('change', queue);
})();

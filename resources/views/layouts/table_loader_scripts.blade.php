{{-- Loader behaviour for every DataTables list (styles: layouts/table_loader_styles).
     DataTables fires "processing.dt" on the table when a request starts / ends, and the event bubbles to document:
     - the wrapper gets .dt-loading (rows behind the pill fade)
     - when the table has no rows yet (first load, or it was empty) skeleton rows are shown until the data arrives --}}
<script>
(function ($) {
    'use strict';
    if (!$) return;

    var SKELETON_ROWS = 6;
    var WIDTHS = ['72%', '58%', '84%', '46%', '66%', '52%'];

    function hasDataRows($tbody) {
        return $tbody.children('tr').filter(function () {
            return !$(this).hasClass('dt-skel') && !$(this).find('td.dataTables_empty').length;
        }).length > 0;
    }

    // A list shown as cards (e.g. the clients list on a phone) hides its header: show card-shaped skeletons there.
    function cardSkeleton(cols) {
        var rows = '';
        for (var r = 0; r < 4; r++) {
            rows += '<tr class="dt-skel dt-skel-card" aria-hidden="true"><td colspan="' + cols + '"><div class="dt-skel-box">'
                + '<div class="dt-skel-head"><span class="dt-skel-bar dt-skel-dot"></span>'
                + '<div class="dt-skel-grow"><span class="dt-skel-bar" style="width:' + WIDTHS[r] + '"></span><span class="dt-skel-bar" style="width:38%"></span></div>'
                + '<span class="dt-skel-bar dt-skel-pill"></span></div>'
                + '<span class="dt-skel-bar" style="width:62%"></span>'
                + '<div class="dt-skel-foot"><span class="dt-skel-bar"></span><span class="dt-skel-bar"></span><span class="dt-skel-bar"></span></div>'
                + '</div></td></tr>';
        }
        return rows;
    }

    function skeleton($table) {
        var allCols = $table.find('thead tr:last-child > th').length || 1;
        if ($table.children('thead').css('display') === 'none') return cardSkeleton(allCols);

        var cols = $table.find('thead tr:last-child > th').filter(function () {
            return $(this).css('display') !== 'none';
        }).length || 1;

        var rows = '';
        for (var r = 0; r < SKELETON_ROWS; r++) {
            rows += '<tr class="dt-skel" aria-hidden="true">';
            for (var c = 0; c < cols; c++) {
                var w = WIDTHS[(r + c) % WIDTHS.length];
                if (c === 0 && cols > 3) {
                    // first column: a checkbox / small cell in most lists
                    rows += '<td><span class="dt-skel-bar dt-skel-dot"></span></td>';
                } else if (c === 1 || cols <= 3) {
                    // the main column: a name and a line under it
                    rows += '<td><span class="dt-skel-bar" style="width:' + w + '"></span><span class="dt-skel-bar" style="width:40%"></span></td>';
                } else {
                    rows += '<td><span class="dt-skel-bar" style="width:' + w + '"></span></td>';
                }
            }
            rows += '</tr>';
        }
        return rows;
    }

    $(document).on('processing.dt', function (e, settings, on) {
        if (!settings || !settings.nTable) return;
        var $table = $(settings.nTable);
        var $tbody = $table.children('tbody');
        $table.closest('.dataTables_wrapper').toggleClass('dt-loading', !!on);

        if (on) {
            if (!hasDataRows($tbody) && !$tbody.children('tr.dt-skel').length) {
                // hide the "No data" / "Loading..." placeholder row while the skeleton is up
                $tbody.children('tr').attr('data-dt-hidden', '1').hide();
                $tbody.append(skeleton($table));
            }
        } else {
            // normally the redraw has already replaced the body; this covers a request that failed
            $tbody.children('tr.dt-skel').remove();
            $tbody.children('tr[data-dt-hidden]').removeAttr('data-dt-hidden').show();
        }
    });
})(window.jQuery);
</script>

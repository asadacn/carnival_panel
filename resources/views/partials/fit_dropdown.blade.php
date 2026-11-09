{{-- Row "More" menus that always fit on screen.

     Put data-fit-menu on the dropdown toggle (together with data-bs-popper-config='{"strategy":"fixed"}', so the menu is not
     clipped by .table-responsive / an overflow:hidden card). Just before the menu opens it:
       - opens downwards or upwards, whichever side of the button has more room, and
       - gets a max-height of that room, so a long menu scrolls inside itself instead of running off the bottom of the
         window (where its last items - Delete, Closed list ... - could not be reached at all) or under the top navbar.
     Used by the clients list, the closed clients list and the bills list. --}}
@once
<script>
(function () {
    var GAP = 10, MIN = 180, MAX = 560;

    function topLimit() {
        var nav = document.querySelector('.main-navbar');
        var bottom = nav ? nav.getBoundingClientRect().bottom : 0;
        return Math.max(GAP, bottom + GAP);
    }

    // Height the menu wants, measured while it is still hidden.
    function naturalHeight(menu) {
        var s = menu.style, prev = [s.display, s.visibility, s.position, s.maxHeight];
        s.visibility = 'hidden'; s.display = 'block'; s.position = 'fixed'; s.maxHeight = 'none';
        var h = menu.scrollHeight;
        s.display = prev[0]; s.visibility = prev[1]; s.position = prev[2]; s.maxHeight = prev[3];
        return Math.min(h || MAX, MAX);
    }

    document.addEventListener('show.bs.dropdown', function (e) {
        var toggle = e.target;
        if (!toggle || !toggle.matches || !toggle.matches('[data-fit-menu]')) { return; }
        var group = toggle.parentElement;
        var menu = group && group.querySelector('.dropdown-menu');
        if (!menu) { return; }

        var r = toggle.getBoundingClientRect();
        var below = window.innerHeight - r.bottom - GAP;
        var above = r.top - topLimit();
        var want = naturalHeight(menu);
        var up = below < want && above > below;

        // Bootstrap reads .dropup on the parent when it places the menu, which happens right after this event.
        group.classList.toggle('dropup', up);
        menu.style.maxHeight = Math.max(MIN, Math.min(MAX, up ? above : below)) + 'px';
        menu.style.overflowY = 'auto';
    });

    // The page can scroll (or the window resize) while a menu is open; the fixed menu follows its button,
    // so keep its height inside the window on the side it opened to.
    var raf = null;
    function refit() {
        raf = null;
        document.querySelectorAll('[data-fit-menu][aria-expanded="true"]').forEach(function (toggle) {
            var group = toggle.parentElement, menu = group.querySelector('.dropdown-menu');
            if (!menu) { return; }
            var r = toggle.getBoundingClientRect();
            var room = group.classList.contains('dropup') ? r.top - topLimit() : window.innerHeight - r.bottom - GAP;
            menu.style.maxHeight = Math.max(MIN, Math.min(MAX, room)) + 'px';
        });
    }
    function schedule() { if (!raf) { raf = window.requestAnimationFrame(refit); } }
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
})();
</script>
@endonce

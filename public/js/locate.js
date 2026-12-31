// Asks the phone where it is for up to 12 seconds and keeps the most accurate answer.
// done(coords) or fail(reason): 'insecure' (no https or no GPS), 'blocked' (not allowed), 'none' (nothing found)
window.locateMe = function (done, fail) {
    if (!navigator.geolocation || !window.isSecureContext) { fail('insecure'); return; }
    var best = null, over = false, watch;
    function finish(err) {
        if (over) return;
        over = true;
        navigator.geolocation.clearWatch(watch);
        if (best) done(best); else fail(err && err.code === 1 ? 'blocked' : 'none');
    }
    watch = navigator.geolocation.watchPosition(function (p) {
        if (!best || p.coords.accuracy < best.accuracy) best = p.coords;
        if (best.accuracy <= 15) finish();
    }, finish, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    setTimeout(finish, 12000);
};

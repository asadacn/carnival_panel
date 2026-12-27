/*
 * Registers the service worker and runs the "Install app" buttons.
 *
 * Any element with [data-pwa-install] starts hidden. It appears only when it can do something:
 * the browser offered an install, or this is an iPhone / iPad (where the user has to do it
 * from the Share menu, so the button opens a short how-to).
 */
(function () {
    'use strict';

    // Browsers only allow this on https:// or localhost; elsewhere the panel works as before.
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }

    var defaultLang = (document.currentScript && document.currentScript.dataset.lang) || 'en';
    var offer = null; // the browser's saved install prompt

    var installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPad says it is a Mac

    var text = {
        en: {
            title: 'Add Carnival to your Home Screen',
            share: 'Tap the <b>Share</b> button {icon} in your browser. In newer Safari it is inside the <b>•••</b> menu.',
            add: 'Choose <b>Add to Home Screen</b>, then tap <b>Add</b>.',
            close: 'Got it'
        },
        bn: {
            title: 'হোম স্ক্রিনে Carnival যোগ করুন',
            share: 'ব্রাউজারের <b>Share</b> বাটনে {icon} চাপুন। নতুন Safari-তে এটি <b>•••</b> মেনুর ভেতরে থাকে।',
            add: '<b>Add to Home Screen</b> বেছে নিয়ে <b>Add</b> চাপুন।',
            close: 'ঠিক আছে'
        }
    };
    var shareIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1E6FD9" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-3px" aria-hidden="true"><path d="M12 15V3M8 7l4-4 4 4M7 11H5v10h14V11h-2"/></svg>';

    function refresh() {
        var show = !installed && (offer !== null || isIos);
        document.querySelectorAll('[data-pwa-install]').forEach(function (el) { el.hidden = !show; });
    }

    function showIosHelp(opener) {
        // the login page switches language in the browser, the panel does it on the server
        var t = text[document.documentElement.getAttribute('data-lang') || defaultLang] || text.en;
        var box = document.createElement('div');
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-label', t.title);
        box.style.cssText = 'position:fixed;inset:0;z-index:20000;background:rgba(15,27,61,.5);display:flex;align-items:flex-end;justify-content:center;padding:16px';
        box.innerHTML =
            '<div style="background:#fff;color:#0F1B3D;border-radius:20px;padding:24px;max-width:420px;width:100%;font-size:15.5px;line-height:1.55;margin-bottom:env(safe-area-inset-bottom,0px)">' +
                '<div style="display:flex;align-items:center;gap:12px;margin-bottom:12px">' +
                    '<img src="/pwa/apple-touch-icon.png" width="44" height="44" alt="" style="border-radius:10px;border:1px solid #E3E6F0">' +
                    '<strong style="font-size:17px;line-height:1.3">' + t.title + '</strong>' +
                '</div>' +
                '<ol style="margin:0 0 18px;padding-left:22px">' +
                    '<li style="margin-bottom:8px">' + t.share.replace('{icon}', shareIcon) + '</li>' +
                    '<li>' + t.add + '</li>' +
                '</ol>' +
                '<button type="button" style="width:100%;min-height:48px;border:0;border-radius:12px;background:#E5267B;color:#fff;font-weight:700;font-size:16px;font-family:inherit">' + t.close + '</button>' +
            '</div>';

        function close() {
            box.remove();
            document.removeEventListener('keydown', onKey);
            if (opener && opener.offsetParent) opener.focus();
        }
        function onKey(e) { if (e.key === 'Escape') close(); }

        box.addEventListener('click', function (e) {
            if (e.target === box || e.target.closest('button')) close();
        });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(box);
        box.querySelector('button').focus();
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault(); // no pop-up over the work; the button is there when wanted
        offer = e;
        refresh();
    });

    window.addEventListener('appinstalled', function () {
        installed = true;
        offer = null;
        refresh();
    });

    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('[data-pwa-install]') : null;
        if (!button) return;
        e.preventDefault();
        if (offer) {
            var prompt = offer;
            offer = null; // a prompt can be shown only once
            prompt.prompt();
            prompt.userChoice.then(refresh, refresh);
        } else if (isIos) {
            showIosHelp(button);
        }
    });

    refresh();
})();

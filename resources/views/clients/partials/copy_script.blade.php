{{-- Copy to the clipboard, for /clients and /clients/closed.

     - the little copy buttons next to a customer ID and a phone number:  <button class="cl-copy" data-copy="...">
     - window.copyToClipboard(text)             -> Promise (resolves when the text is on the clipboard)
     - window.copyWithFeedback(text, message)   -> copies, then shows a toast; when the browser refuses, a small dialog
                                                   with the text already selected, so nobody is left empty-handed

     Why not simply navigator.clipboard: it only exists on https:// and on localhost. This panel is often opened over plain
     http (a LAN address, a *.test name) and there it is undefined. The older document.execCommand('copy') works there, but
     only while the click still counts as a user gesture, so it is tried FIRST and synchronously; the async API is the fallback.
     (The copy buttons of the closed-clients page had no click handler at all.) --}}
@once
<script>
(function () {
    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Select the text in a hidden field and run the browser's own "copy". Returns true when it worked.
    function selectionCopy(text) {
        // inside an open Bootstrap modal the focus trap refuses a field that lives outside the modal
        var host   = document.querySelector('.modal.show') || document.body;
        var active = document.activeElement;
        var ta     = document.createElement('textarea');
        var ok     = false;

        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.setAttribute('aria-hidden', 'true');
        ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;padding:0;border:0;opacity:0;pointer-events:none';
        host.appendChild(ta);

        try {
            ta.focus({ preventScroll: true });
            ta.select();
            ta.setSelectionRange(0, text.length);   // iOS ignores select() alone
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }

        host.removeChild(ta);
        if (active && typeof active.focus === 'function') {
            try { active.focus({ preventScroll: true }); } catch (e) { /* the element may be gone */ }
        }

        return ok;
    }

    window.copyToClipboard = function (text) {
        text = String(text == null ? '' : text);
        if (text === '') return Promise.reject(new Error('nothing to copy'));

        if (selectionCopy(text)) return Promise.resolve();
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);

        return Promise.reject(new Error('copy is not available in this browser'));
    };

    function toast(icon, title) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: esc(title), showConfirmButton: false, timer: 1800 });   // title is HTML: escape
    }

    // The browser said no (some lock the clipboard down): show the text selected, one Ctrl+C away.
    function manualCopy(text) {
        if (typeof Swal === 'undefined') { window.prompt('Copy this (Ctrl+C):', text); return; }

        var multiline = text.indexOf('\n') !== -1;
        Swal.fire({
            title: 'Copy it by hand',
            text: 'Your browser did not allow copying. Press Ctrl+C (on a phone: hold the text and tap Copy).',
            input: multiline ? 'textarea' : 'text',
            inputValue: text,
            inputAttributes: { readonly: 'readonly' },
            showConfirmButton: false,
            showCloseButton: true,
            didOpen: function () {
                var field = Swal.getInput();
                if (field) { field.focus(); field.select(); }
            }
        });
    }

    window.copyWithFeedback = function (text, message) {
        return window.copyToClipboard(text).then(function () {
            toast('success', message || 'Copied');
            return true;
        }, function () {
            manualCopy(text);
            return false;
        });
    };

    // the little copy buttons (customer ID, phone number)
    $(document).on('click', '.cl-copy', function (e) {
        e.preventDefault();

        var btn  = this;
        var text = btn.getAttribute('data-copy') || '';
        if (!text) return;

        // called straight from the click, so the browser still sees a user gesture
        window.copyWithFeedback(text, 'Copied ' + text).then(function (ok) {
            if (!ok) return;
            var $icon = $(btn).addClass('is-done').find('i');
            $icon.attr('class', 'fas fa-check');
            setTimeout(function () { $(btn).removeClass('is-done'); $icon.attr('class', 'far fa-copy'); }, 1200);
        });
    });
})();
</script>
@endonce

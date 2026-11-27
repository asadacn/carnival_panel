<script>
(function () {
    // Livewire re-renders this component often; everything below must be set up only once.
    if (window.__tkReady) { return; }
    window.__tkReady = true;

    // the page title is empty for this screen (the layout expects a section the component cannot set)
    if (/^\s*\|/.test(document.title)) { document.title = 'Tickets ' + document.title.trim(); }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function component() {
        return @this;
    }

    function cardData(id) {
        var card = document.getElementById('ticket-' + id);
        try { return card ? JSON.parse(card.getAttribute('data-share') || '{}') : {}; } catch (e) { return {}; }
    }

    // ── toasts ──────────────────────────────────────────────────────────────
    // Plain DOM toasts, not SweetAlert: a SweetAlert toast would be replaced by the next
    // SweetAlert popup (e.g. the share popup right after a ticket is created), hiding the
    // very warnings the toast is there to show.
    var TOAST_ICONS = { success: 'fa-check-circle', info: 'fa-info-circle', warning: 'fa-exclamation-triangle', error: 'fa-times-circle' };

    function toast(type, message) {
        type = TOAST_ICONS[type] ? type : 'info';

        var box = document.getElementById('tkToasts');
        if (!box) {
            box = document.createElement('div');
            box.id = 'tkToasts';
            document.body.appendChild(box);
        }

        var el = document.createElement('div');
        el.className = 'tk-toast tk-toast-' + type;
        el.setAttribute('role', type === 'success' || type === 'info' ? 'status' : 'alert');
        el.innerHTML = '<i class="fas ' + TOAST_ICONS[type] + '"></i><div class="tk-toast-text">' + esc(message) + '</div>' +
            '<button type="button" aria-label="Dismiss">&times;</button>';
        box.appendChild(el);

        var remove = function () {
            el.classList.add('out');
            setTimeout(function () { if (el.parentNode) { el.parentNode.removeChild(el); } }, 250);
        };
        el.querySelector('button').addEventListener('click', remove);
        // good news disappears quickly; warnings stay long enough to read
        setTimeout(remove, type === 'success' || type === 'info' ? 3500 : 9000);
    }

    window.addEventListener('tk-toast', function (e) {
        var d = e.detail || {};
        toast(d.type, d.message || '');
    });

    window.addEventListener('tk-focus', function (e) {
        var id = e.detail && e.detail.id;
        setTimeout(function () {
            var el = document.getElementById(id);
            if (el) { el.focus(); el.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        }, 120);
    });

    // opened from "Open Ticket" on a client row: the form is already open
    document.addEventListener('livewire:load', function () {
        var form = document.getElementById('tkCreate');
        if (form) {
            var type = document.getElementById('tkType');
            if (type) { type.focus(); }
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // ── confirmations ───────────────────────────────────────────────────────
    // Close dialog: the technician's note, and (when SMS is on) the text the client gets.
    // An empty SMS box sends the standard text; "AI" drafts one from the note (Claude, see App\Services\TicketAi).
    var tkAiOn = {{ $aiEnabled ? 'true' : 'false' }};

    window.tkClose = function (id) {
        var smsBox = document.getElementById('tkSms');
        var smsOn = !smsBox || smsBox.checked;
        var html = '<p class="mb-2" style="font-size:.92rem;color:#475569">Add a short note about what was done (optional).</p>'
            + '<textarea id="tkCloseNote" class="swal2-textarea" style="margin:0;width:100%" maxlength="500" placeholder="e.g. Replaced the patch cord, speed normal"></textarea>';
        if (smsOn) {
            html += '<div class="tk-ai-sms"><label for="tkCloseSms"><span>SMS to the client</span>'
                + (tkAiOn ? '<button type="button" class="tk-ai-btn" id="tkCloseAi"><i class="fas fa-magic"></i> Write with AI</button>' : '')
                + '</label><textarea id="tkCloseSms" rows="3" maxlength="300" placeholder="Leave empty to send the standard SMS: আপনার টিকেট (#' + id + ') সমাধান সম্পন্ন হয়েছে। ধন্যবাদ!"></textarea>'
                + '<small id="tkCloseSmsHint">' + (tkAiOn ? 'Write the note first, then let AI turn it into a short Bangla SMS. You can edit it.' : 'Optional.') + '</small></div>';
        }

        Swal.fire({
            title: 'Close ticket #' + id + '?',
            html: html,
            showCancelButton: true,
            confirmButtonText: 'Close ticket',
            confirmButtonColor: '#198754',
            focusConfirm: false,
            didOpen: function () {
                var note = document.getElementById('tkCloseNote');
                if (note) { note.focus(); }
                var ai = document.getElementById('tkCloseAi');
                if (!ai) { return; }
                ai.addEventListener('click', function () {
                    var hint = document.getElementById('tkCloseSmsHint');
                    var label = ai.innerHTML;
                    ai.disabled = true;
                    ai.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Writing…';
                    component().call('aiCloseSms', id, note ? note.value : '').then(function (text) {
                        if (text) {
                            document.getElementById('tkCloseSms').value = text;
                            hint.textContent = 'Written by AI. Read it once before closing; you can edit it.';
                        } else {
                            hint.textContent = 'AI could not write it right now. The standard SMS will be sent if you leave it empty.';
                        }
                    }).catch(function () {
                        hint.textContent = 'AI could not write it right now.';
                    }).finally(function () {
                        ai.disabled = false;
                        ai.innerHTML = label;
                    });
                });
            },
            preConfirm: function () {
                var sms = document.getElementById('tkCloseSms');
                return {
                    note: (document.getElementById('tkCloseNote') || {}).value || '',
                    sms: sms ? sms.value : ''
                };
            }
        }).then(function (r) {
            if (r.isConfirmed) { component().call('closeTicket', id, r.value.note, r.value.sms); }
        });
    };

    window.tkReopen = function (id) {
        Swal.fire({
            title: 'Reopen ticket #' + id + '?',
            text: 'It goes back to the active list.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Reopen'
        }).then(function (r) {
            if (r.isConfirmed) { component().call('reopenTicket', id); }
        });
    };

    window.tkDelete = function (id) {
        Swal.fire({
            title: 'Delete ticket #' + id + '?',
            text: 'This removes the ticket and its history for good.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            confirmButtonColor: '#dc3545'
        }).then(function (r) {
            if (r.isConfirmed) { component().call('deleteTicket', id); }
        });
    };

    // ── sharing ─────────────────────────────────────────────────────────────
    function shareText(d, html, heading) {
        var b = function (s) { return html ? '<b>' + esc(s) + '</b>' : '*' + s + '*'; };
        var v = function (s) { return html ? esc(s) : s; };
        var lines = [
            heading,
            '-----------------------------',
            '🎫 ' + b('Ticket ID:') + ' #' + d.id,
            '👤 ' + b('Client:') + ' ' + v(d.client) + (d.username ? ' (' + v(d.username) + ')' : ''),
            '📞 ' + b('Contact:') + ' ' + v(d.contact || 'N/A'),
            '🏠 ' + b('Address:') + ' ' + v(d.address || 'N/A'),
            '⚙️ ' + b('Type:') + ' ' + v(d.type),
            '🔥 ' + b('Priority:') + ' ' + v(d.priority),
            '📌 ' + b('Status:') + ' ' + v(d.status)
        ];
        if (d.technician) { lines.push('👨‍🔧 ' + b('Technician:') + ' ' + v(d.technician)); }
        lines.push('📝 ' + b('Description:') + ' ' + v(d.description || 'N/A'), '-----------------------------');
        return lines.join('\n');
    }

    function heading(html, created) {
        var text = created ? 'নতুন টিকেট তৈরি হয়েছে' : 'টিকেট বিবরণ';
        return html ? '🔔 <b>' + text + '</b> 🔔' : '🔔 *' + text + '* 🔔';
    }

    function copyText(text) {
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).catch(fallback);
        } else {
            fallback();
        }
        toast('success', 'Ticket details copied to the clipboard.');
    }

    function sendTelegram(btn, html) {
        var original = btn ? btn.innerHTML : '';
        if (btn) { btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending…'; btn.disabled = true; }

        fetch(@json(route('tickets.send-telegram')), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({ message: html })
        })
            .then(function (r) { return r.json(); })
            .then(function (resp) {
                if (btn) { btn.innerHTML = original; btn.disabled = false; }
                if (resp.success) {
                    toast('success', 'Posted to the Telegram group.');
                } else {
                    toast('error', resp.message || 'Could not send to Telegram.');
                }
            })
            .catch(function () {
                if (btn) { btn.innerHTML = original; btn.disabled = false; }
                toast('error', 'Could not reach Telegram. Please try again.');
            });
    }

    function sharePopup(d, created) {
        var plain = shareText(d, false, heading(false, created));
        var html = shareText(d, true, heading(true, created));

        window.__tkShare = {
            copy: function () { copyText(plain); },
            whatsapp: function () { window.open('https://api.whatsapp.com/send?text=' + encodeURIComponent(plain), '_blank'); },
            telegram: function (btn) { sendTelegram(btn, html); }
        };

        Swal.fire({
            icon: created ? 'success' : undefined,
            title: created ? 'Ticket #' + d.id + ' created' : 'Ticket #' + d.id,
            html:
                '<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;text-align:left;margin-bottom:14px;font-size:.85rem;line-height:1.8;color:#374151;">' +
                '<div style="font-weight:700;color:#166534;">' + esc(d.client) + (d.username ? ' (' + esc(d.username) + ')' : '') + '</div>' +
                '<div><i class="fas fa-phone-alt" style="width:16px;color:#6b7280;"></i> ' + esc(d.contact || 'N/A') + '</div>' +
                '<div><i class="fas fa-map-marker-alt" style="width:16px;color:#6b7280;"></i> ' + esc(d.address || 'N/A') + '</div>' +
                '<div><i class="fas fa-tag" style="width:16px;color:#6b7280;"></i> ' + esc(d.type) + ' — ' + esc(d.priority) + ' priority</div>' +
                (d.technician ? '<div><i class="fas fa-user-cog" style="width:16px;color:#6b7280;"></i> ' + esc(d.technician) + '</div>' : '') +
                '</div>' +
                '<div style="display:flex;flex-direction:column;gap:8px;">' +
                '<button type="button" class="btn btn-primary w-100" style="font-weight:600;border-radius:8px;" onclick="window.__tkShare.copy()"><i class="fas fa-copy"></i> Copy ticket details</button>' +
                '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">' +
                '<button type="button" class="btn btn-success" style="font-weight:600;border-radius:8px;background:#25d366;border-color:#25d366;" onclick="window.__tkShare.whatsapp()"><i class="fab fa-whatsapp"></i> WhatsApp</button>' +
                '<button type="button" class="btn btn-info text-white" style="font-weight:600;border-radius:8px;background:#0088cc;border-color:#0088cc;" onclick="window.__tkShare.telegram(this)"><i class="fab fa-telegram-plane"></i> Telegram</button>' +
                '</div></div>',
            showConfirmButton: false,
            showCancelButton: true,
            cancelButtonText: 'Close',
            cancelButtonColor: '#6b7280'
        });
    }

    // shown right after a ticket is created
    window.addEventListener('ticket-created', function (e) { sharePopup(e.detail || {}, true); });

    // "Share / copy details" in a ticket's menu
    window.tkShare = function (id) { sharePopup(cardData(id), false); };

    // Bangladesh numbers: 017XXXXXXXX -> 88017XXXXXXXX
    function waNumber(raw) {
        var n = String(raw || '').replace(/\D/g, '');
        if (n.indexOf('880') === 0) { return n; }
        if (n.indexOf('0') === 0) { return '88' + n; }
        if (n.length === 10) { return '880' + n; }
        return n;
    }

    window.tkWhatsAppTech = function (id) {
        var d = cardData(id);
        var text = shareText(d, false, '🛠 *নতুন টিকেট*');
        var phone = waNumber(d.techPhone);
        window.open('https://api.whatsapp.com/send?' + (phone ? 'phone=' + phone + '&' : '') + 'text=' + encodeURIComponent(text), '_blank');
    };
})();
</script>

{{-- The sending flow of the bulk page (Bulk SMS and Voice Broadcast tabs).

     What it does:
       - a live count of who will be messaged (each number once) as soon as the group / filters change
       - Send -> one confirmation with the real numbers (unique, duplicates removed, bad numbers skipped, SMS parts,
         balance, cost when a price is set), then the campaign is queued and sent in small batches with a progress bar
       - Pause / Resume / Retry failed / Cancel; an unfinished campaign is offered again next time the page opens
       - the gateway's real reason when something is refused (empty balance ...), instead of "failed"
       - a test SMS to any number, and the SMS balance at the top
       - voice: saved voice messages (no ids written into the page), campaign started without leaving the page,
         recent campaigns that can be checked again with one click --}}
<style>
    .bc-balance { display: inline-flex; align-items: center; gap: 8px; padding: 7px 14px; border-radius: 999px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; font-weight: 700; font-size: .85rem; }
    .bc-balance.is-low { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
    .bc-balance.is-unknown { background: #f1f5f9; border-color: #e2e8f0; color: #64748b; }
    .bc-balance button { border: 0; background: transparent; color: inherit; padding: 0 2px; line-height: 1; opacity: .7; cursor: pointer; }
    .bc-balance button:hover { opacity: 1; }

    #unfinished-banner .alert { border-radius: 12px; border: 1px solid #fde68a; background: #fffbeb; color: #92400e; display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    #unfinished-banner .alert .bc-grow { flex: 1 1 260px; min-width: 0; }

    .bc-audience { display: none; margin-top: 10px; padding: 10px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: .86rem; color: #334155; }
    .bc-audience.is-warn { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    .bc-audience.is-bad { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
    .bc-audience b { color: #0f172a; }
    .bc-audience small { display: block; color: #64748b; margin-top: 2px; }

    .bc-test { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: -8px 0 18px; padding: 10px 12px; border-radius: 10px; background: #f8fafc; border: 1px dashed #cbd5e1; }
    .bc-test label { margin: 0; font-size: .8rem; color: #475569; font-weight: 600; }
    .bc-test input { max-width: 190px; border-radius: 8px; }
    .bc-unit-note { font-size: .76rem; color: #64748b; margin-top: 4px; }

    /* preview / confirmation */
    .bc-preview { text-align: left; }
    .bc-preview .bc-row { display: flex; justify-content: space-between; gap: 16px; padding: 7px 0; border-bottom: 1px solid #eef2f7; font-size: .9rem; }
    .bc-preview .bc-row span:first-child { color: #64748b; flex: 0 0 auto; white-space: nowrap; }
    .bc-preview .bc-row span:last-child { font-weight: 600; color: #0f172a; text-align: right; overflow-wrap: anywhere; }
    .bc-preview .bc-big span:last-child { font-size: 1.2rem; }
    .bc-sample { margin: 10px 0 0; padding: 8px 12px; border-radius: 10px; background: #f8fafc; font-size: .82rem; color: #475569; }
    .bc-sample div { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
    .bc-msg { margin: 10px 0 0; padding: 10px 12px; border-radius: 10px; background: #eff6ff; color: #1e3a8a; font-size: .86rem; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 120px; overflow: auto; }
    .bc-warn { margin-top: 10px; padding: 8px 12px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: .84rem; }

    /* progress */
    .swal2-popup.bc-progress { padding: 1.6rem 1.6rem 1.2rem; border-radius: 18px; }
    .cp { text-align: left; }
    .cp-title { font-weight: 700; color: #0f172a; overflow-wrap: anywhere; }
    .cp-sub { color: #64748b; font-size: .82rem; margin-bottom: 12px; }
    .cp-bar { height: 14px; border-radius: 8px; background: #e2e8f0; overflow: hidden; }
    .cp-bar-fill { height: 100%; width: 0; border-radius: 8px; background: linear-gradient(90deg, #22c55e, #16a34a); transition: width .35s ease; }
    .cp-bar-fill.is-bad { background: linear-gradient(90deg, #f59e0b, #d97706); }
    .cp-numbers { display: flex; justify-content: space-between; margin: 6px 0 14px; font-size: .86rem; color: #475569; }
    .cp-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 14px; }
    .cp-stat { border-radius: 12px; padding: 10px 6px; text-align: center; background: #f8fafc; border: 1px solid #e2e8f0; }
    .cp-stat span { display: block; font-size: 1.5rem; font-weight: 800; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .cp-stat small { color: #64748b; font-weight: 600; text-transform: uppercase; font-size: .68rem; letter-spacing: .05em; }
    .cp-stat.ok span { color: #16a34a; } .cp-stat.bad span { color: #dc2626; } .cp-stat.wait span { color: #d97706; }
    .cp-status { min-height: 24px; font-size: .92rem; color: #334155; font-weight: 600; }
    .cp-error { margin-top: 10px; padding: 10px 12px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: .86rem; }
    .cp-error[hidden] { display: none; }
    .cp-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; margin-top: 16px; }
    .cp-actions .btn { border-radius: 999px; }

    /* voice */
    .vh-list { margin: 0; padding: 0; list-style: none; max-height: 240px; overflow: auto; }
    .vh-item { width: 100%; text-align: left; border: 1px solid #e2e8f0; background: #ffffff; border-radius: 10px; padding: 8px 10px; margin-bottom: 6px; cursor: pointer; transition: border-color .12s, background .12s; }
    .vh-item:hover { border-color: #11cdef; background: #f0fdff; }
    .vh-item b { color: #0f172a; font-size: .86rem; }
    .vh-item small { display: block; color: #64748b; font-size: .74rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>

<script>
(function () {
    'use strict';

    var URLS = {
        preview:        @json(route('bulk_sms.preview')),
        start:          @json(route('bulk_sms.start')),
        batch:          @json(route('bulk_sms.batch', ':id')),
        campaign:       @json(route('bulk_sms.campaign', ':id')),
        retry:          @json(route('bulk_sms.retry', ':id')),
        cancel:         @json(route('bulk_sms.cancel', ':id')),
        unfinished:     @json(route('bulk_sms.unfinished')),
        test:           @json(route('sms.test')),
        balance:        @json(route('sms.balance')),
        log:            @json(route('sms_log')),
        voice:          @json(route('bulk_voice_campaign')),
        broadcastStore: @json(route('voice.broadcasts.store')),
        broadcastDrop:  @json(route('voice.broadcasts.destroy', ':id'))
    };
    var CSRF = @json(csrf_token());
    var RATE = @json($ratePerPart);          // BDT per SMS part, or null when no price is set
    var BATCH_PAUSE_AFTER_FAILS = 2;         // stop after this many batches in a row that sent nothing

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

    // ───────────────────────── helpers ─────────────────────────
    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function num(n) { return Number(n || 0).toLocaleString('en-US'); }
    function url(template, id) { return template.replace(':id', encodeURIComponent(id)); }

    function toast(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: esc(title), showConfirmButton: false, timer: 3200 });   // title is HTML: escape
    }

    /** The message a person can read from a failed request. */
    function failText(xhr, fallback) {
        var j = xhr && xhr.responseJSON;
        if (j && j.errors) { return $.map(j.errors, function (l) { return l.join(' '); }).join(' '); }
        if (j && j.message) { return j.message; }
        if (xhr && xhr.status === 419) { return 'Your session has ended. Reload the page and sign in again.'; }
        if (xhr && xhr.status === 0) { return 'No connection to the server. Check the network and try again.'; }
        return fallback || 'Something went wrong. Please try again.';
    }

    /** SMS parts one message costs: every message goes out as unicode, 70 characters for one part, 67 per part after that. */
    function smsParts(text) {
        var len = String(text || '').length;
        return len === 0 ? 0 : (len <= 70 ? 1 : Math.ceil(len / 67));
    }

    function money(n) { return '৳' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    // ───────────────────────── balance ─────────────────────────
    var balance = { value: null, low: false };

    function paintBalance(res) {
        var $chip = $('#sms-balance-chip');
        var n = parseFloat(res.balance);
        balance.value = isNaN(n) ? null : n;
        balance.low = !!res.low;

        $chip.removeClass('is-low is-unknown');
        if (balance.value === null) {
            $chip.addClass('is-unknown').find('.bc-balance-text').text('SMS balance: unknown');
        } else {
            if (balance.low) $chip.addClass('is-low');
            $chip.find('.bc-balance-text').text('SMS balance: ' + money(balance.value) + (balance.low ? ' (low)' : ''));
        }
    }

    function loadBalance(fresh) {
        var $icon = $('#sms-balance-chip button i').addClass('fa-spin');
        return $.getJSON(URLS.balance, fresh ? { fresh: 1 } : {})
            .done(paintBalance)
            .fail(function () { paintBalance({ balance: 'N/A', low: false }); })
            .always(function () { $icon.removeClass('fa-spin'); });
    }

    // ───────────────────────── who gets it ─────────────────────────
    function audience(tab) {
        var p = tab === 'sms' ? 'sms' : 'voice';
        return {
            client_status:   $('#' + p + '_client_status').val(),
            custom_contacts: $('#' + p + '_custom_numbers').val(),
            isp_code:        $('#' + p + '_isp_code input[type="checkbox"]:checked').map(function () { return this.value; }).get(),
            area:            $('#' + p + '_area_code').val() || [],
            months:          selectedMonths(p),
            years:           selectedYears(p)
        };
    }

    function fetchAudience(tab) {
        return $.ajax({ url: URLS.preview, method: 'GET', data: audience(tab), dataType: 'json' });
    }

    var lastAudience = {};
    var audienceTimer = {};
    var audienceSeq = {};   // an answer that arrives after a newer question was asked is ignored

    function skippedText(res) {
        var parts = [];
        if (res.duplicates) parts.push(num(res.duplicates) + ' duplicate' + (res.duplicates === 1 ? '' : 's') + ' removed');
        if (res.invalid) parts.push(num(res.invalid) + ' not a mobile number');
        return parts.join(' · ');
    }

    function paintAudience(tab, res) {
        var $box = $('#' + tab + '_preview_result');
        lastAudience[tab] = res;

        if (!res) { $box.hide(); return; }

        $box.removeClass('is-warn is-bad').show();

        if (res.error) {
            $box.addClass('is-bad').html('<b>' + esc(res.error) + '</b>');
            return;
        }

        if (!res.unique) {
            $box.addClass('is-warn').html('<b>No one to send to</b> (' + esc(res.label) + ')' + (res.warning ? '<small>' + esc(res.warning) + '</small>' : ''));
            return;
        }

        var html = '<b>' + num(res.unique) + ' number' + (res.unique === 1 ? '' : 's') + '</b> will be ' + (tab === 'sms' ? 'messaged' : 'called')
            + ' <span class="text-muted">(' + esc((res.isp || 'All ISPs') + ' — ' + res.label) + ')</span>';

        var skipped = skippedText(res);
        var small = [];
        if (skipped) small.push(skipped);

        if (tab === 'sms') {
            var parts = smsParts($('#sms-body').val());
            if (parts > 0) {
                var total = res.unique * parts;
                var line = num(res.unique) + ' × ' + parts + ' SMS = <b>' + num(total) + ' SMS</b>';
                if (RATE) {
                    var cost = total * RATE;
                    line += ' ≈ ' + money(cost);
                    if (balance.value !== null && cost > balance.value) {
                        $box.addClass('is-warn');
                        line += ' — more than the balance (' + money(balance.value) + ')';
                    }
                }
                small.push(line);
            }
        }

        if (res.warning) small.push(esc(res.warning));
        $box.html(html + (small.length ? '<small>' + small.join('<br>') + '</small>' : ''));
    }

    function refreshAudience(tab) {
        clearTimeout(audienceTimer[tab]);
        audienceTimer[tab] = setTimeout(function () {
            var seq = audienceSeq[tab] = (audienceSeq[tab] || 0) + 1;   // any answer still on its way is now out of date
            var a = audience(tab);
            if (!a.client_status) { paintAudience(tab, null); return; }
            if (a.client_status === 'expired_selected_months' && !a.months.length) { paintAudience(tab, { error: 'Choose at least one expired month.' }); return; }
            if (a.client_status === 'custom' && !String(a.custom_contacts || '').trim()) { paintAudience(tab, null); return; }

            fetchAudience(tab).done(function (res) { if (seq === audienceSeq[tab]) paintAudience(tab, res); })
                .fail(function () { if (seq === audienceSeq[tab]) paintAudience(tab, { error: 'Could not count the contacts. Check the connection.' }); });
        }, 350);
    }

    function wireAudienceRefresh() {
        ['sms', 'voice'].forEach(function (tab) {
            $('#' + tab + '_client_status, #' + tab + '_area_code').on('change', function () { refreshAudience(tab); });
            $('#' + tab + '_isp_code').on('change', 'input', function () { refreshAudience(tab); });
            $('#' + tab + '_custom_numbers').on('input', function () { refreshAudience(tab); });
            $(document).on('change', '#' + tab + '_months_div input', function () { refreshAudience(tab); });
        });
        $('#sms_client_status').on('change', syncSendState);
        // "input" too: pasting, dictation and phone keyboards change the text without a keyup
        $('#sms-body').on('keyup input', function () { if (lastAudience.sms && !lastAudience.sms.error) paintAudience('sms', lastAudience.sms); syncSendState(); });
        $('#temp').on('change', function () { setTimeout(function () { if (lastAudience.sms && !lastAudience.sms.error) paintAudience('sms', lastAudience.sms); syncSendState(); }, 0); });
    }

    function syncSendState() {
        var ready = !!$('#sms_client_status').val() && $.trim($('#sms-body').val()) !== '';
        $('#btn_send_sms').prop('disabled', !ready).attr('title', ready ? '' : 'Choose who gets it and write the message first');
    }

    // ───────────────────────── the confirmation ─────────────────────────
    /** mode: 'confirm' (Send was pressed) or 'info' (Preview was pressed: nothing is sent from it). */
    window.previewContacts = function (tab, showModal, mode) {
        tab = tab === 'sms' ? 'sms' : 'voice';
        mode = mode || (showModal ? 'confirm' : 'info');
        var a = audience(tab);

        if (!a.client_status) { return; }

        if (a.client_status === 'expired_selected_months' && a.months.length === 0) {
            Swal.fire({ title: 'Month required', text: 'Choose at least one expired month before previewing or sending.', icon: 'warning' });
            return;
        }

        Swal.fire({ title: 'Counting contacts…', allowOutsideClick: false, showConfirmButton: false, didOpen: function () { Swal.showLoading(); } });

        fetchAudience(tab).done(function (res) {
            paintAudience(tab, res);

            if (res.error) { Swal.fire({ icon: 'warning', title: 'Cannot send yet', text: res.error }); return; }

            var empty = !res.unique;
            var months = (res.months && res.months.length) ? res.months.map(function (m) { return MONTH_NAMES[parseInt(m, 10)] || ('Month ' + m); }).join(', ') : null;
            var rows = '';
            var row = function (label, value, cls) { rows += '<div class="bc-row ' + (cls || '') + '"><span>' + esc(label) + '</span><span>' + value + '</span></div>'; };

            row('Who', esc((res.isp || 'All ISPs') + ' — ' + res.label));
            if (months) row('Expired in', esc(months) + (res.years && res.years.length ? ' (' + esc(res.years.join(', ')) + ')' : ''));
            if (res.areas && res.areas.length) row('Addresses', esc(res.areas.join(', ')));
            row(tab === 'sms' ? 'Numbers to message' : 'Numbers to call', num(res.unique), 'bc-big');

            var skipped = skippedText(res);
            if (skipped) row('Skipped', esc(skipped));

            var message = '';
            if (tab === 'sms') {
                var body = $.trim($('#sms-body').val());
                var parts = smsParts(body);
                var total = res.unique * parts;
                row('SMS parts each', parts + ' (' + String(body).length + ' characters)');
                row('Total SMS', num(total), 'bc-big');
                if (RATE) row('Estimated cost', money(total * RATE));
                if (balance.value !== null) row('Balance now', money(balance.value));
                message = '<div class="bc-msg">' + esc(body) + '</div>';
            } else {
                var broadcast = $('#broadcast_id option:selected').text();
                var typedName = $.trim($('#custom_broadcast_name').val());
                row('Voice message', esc($('#broadcast_id').val() === 'custom_id' ? ('#' + $.trim($('#custom_broadcast_input').val()) + (typedName ? ' — ' + typedName : '')) : broadcast));
                row('Caller ID', esc($('#sender').val()));
            }

            var sample = '';
            if (res.sample && res.sample.length) {
                sample = '<div class="bc-sample"><b>First recipients</b>' + res.sample.map(function (s) {
                    return '<div><span>' + esc(s.name) + '</span><span>' + esc(s.contact) + '</span></div>';
                }).join('') + '</div>';
            }

            var warn = '';
            if (tab === 'sms' && RATE && balance.value !== null && res.unique * smsParts($('#sms-body').val()) * RATE > balance.value) {
                warn = '<div class="bc-warn"><i class="fas fa-exclamation-triangle"></i> The SMS balance may not cover all of it. It will stop when the balance runs out, and you can continue after topping up.</div>';
            } else if (tab === 'sms' && balance.low) {
                warn = '<div class="bc-warn"><i class="fas fa-exclamation-triangle"></i> The SMS balance is low. If it runs out, sending stops and can be continued after topping up.</div>';
            }
            if (res.warning) warn += '<div class="bc-warn">' + esc(res.warning) + '</div>';

            var send = tab === 'sms' ? 'Send SMS' : 'Start voice campaign';
            Swal.fire({
                title: empty ? 'No contacts matched' : (mode === 'confirm' ? 'Ready to send?' : 'Who would get it'),
                html: '<div class="bc-preview">' + rows + sample + message + warn + '</div>',
                icon: empty ? 'warning' : 'question',
                showCancelButton: !empty && mode === 'confirm',
                showConfirmButton: true,
                confirmButtonText: empty || mode !== 'confirm' ? 'Close' : send,
                cancelButtonText: 'Not yet',
                confirmButtonColor: tab === 'sms' ? '#16a34a' : '#0891b2',
                reverseButtons: true,
                allowOutsideClick: false,
                width: 560
            }).then(function (r) {
                if (!r.isConfirmed || empty || mode !== 'confirm') return;
                if (tab === 'sms') startSmsCampaign(); else startVoiceCampaign();
            });
        }).fail(function (xhr) {
            Swal.fire({ icon: 'error', title: 'Could not count the contacts', text: failText(xhr) });
        });
    };

    window.confirmAndSend = function (tab) {
        var status = tab === 'sms' ? $('#sms_client_status').val() : $('#voice_client_status').val();

        if (!status) {
            Swal.fire({ title: 'Target group required', text: 'Select a client group before sending.', icon: 'warning' });
            return;
        }

        if (tab === 'sms' && $.trim($('#sms-body').val()) === '') {
            Swal.fire({ title: 'Message is empty', text: 'Write the SMS first.', icon: 'warning' });
            return;
        }

        if (tab === 'voice') {
            var broadcast = $('#broadcast_id').val();
            if (!broadcast) { Swal.fire({ title: 'Voice message required', text: 'Choose the voice message to play.', icon: 'warning' }); return; }
            if (broadcast === 'custom_id' && !/^\d+$/.test($('#custom_broadcast_input').val() || '')) {
                Swal.fire({ title: 'Voice message ID needed', text: 'Type the approved voice message ID from the Elit Call dashboard (numbers only).', icon: 'warning' });
                $('#custom_broadcast_input').trigger('focus');
                return;
            }
        }

        window.previewContacts(tab, true, 'confirm');
    };

    // ───────────────────────── the campaign ─────────────────────────
    var CP = { id: null, running: false, stop: false, fails: 0, title: '', total: 0, last: null };

    function progressHtml() {
        return '<div class="cp">'
            + '<div class="cp-title" id="cp-title"></div><div class="cp-sub" id="cp-sub"></div>'
            + '<div class="cp-bar"><div class="cp-bar-fill" id="cp-bar"></div></div>'
            + '<div class="cp-numbers"><b id="cp-pct">0%</b><span id="cp-done"></span></div>'
            + '<div class="cp-stats">'
            +   '<div class="cp-stat ok"><span id="cp-sent">0</span><small>Sent</small></div>'
            +   '<div class="cp-stat bad"><span id="cp-failed">0</span><small>Failed</small></div>'
            +   '<div class="cp-stat wait"><span id="cp-wait">0</span><small>Waiting</small></div>'
            + '</div>'
            + '<div class="cp-status" id="cp-status"></div>'
            + '<div class="cp-error" id="cp-error" hidden></div>'
            + '<div class="cp-actions" id="cp-actions"></div>'
            + '</div>';
    }

    function openProgress(campaign) {
        CP.id = campaign.id;
        CP.title = campaign.title;
        Swal.fire({
            title: 'Bulk SMS',
            html: progressHtml(),
            showConfirmButton: false,
            allowOutsideClick: false,
            allowEscapeKey: false,
            width: 560,
            customClass: { popup: 'bc-progress' },
            didOpen: function () { paintCounts(campaign); }
        });
    }

    function paintCounts(c) {
        CP.last = c;
        $('#cp-title').text(c.title);
        $('#cp-sub').text(c.parts + ' SMS part' + (c.parts === 1 ? '' : 's') + ' each · ' + num(c.total) + ' number' + (c.total === 1 ? '' : 's'));
        $('#cp-bar').css('width', c.percent + '%').toggleClass('is-bad', c.failed > 0);
        $('#cp-pct').text(c.percent + '%');
        $('#cp-done').text(num(c.done) + ' of ' + num(c.total) + ' done');
        $('#cp-sent').text(num(c.sent));
        $('#cp-failed').text(num(c.failed));
        $('#cp-wait').text(num(c.pending));
    }

    function button(act, label, cls) { return '<button type="button" class="btn ' + cls + '" data-cp="' + act + '">' + label + '</button>'; }

    /** state: running | halted | paused | done */
    function paintState(state, message) {
        var c = CP.last || {};
        var $status = $('#cp-status'), $error = $('#cp-error'), $actions = $('#cp-actions');

        $error.prop('hidden', !message || state === 'running').text(message || '');
        window.onbeforeunload = state === 'running' ? function () { return 'The SMS is still being sent.'; } : null;

        if (state === 'running') {
            $status.html('<span class="spinner-border spinner-border-sm text-success me-2"></span> Sending… keep this window open');
            $actions.html(button('pause', '<i class="fas fa-pause"></i> Pause', 'btn-outline-secondary'));
        } else if (state === 'halted') {
            $status.html('<i class="fas fa-hand-paper text-warning"></i> Stopped. The numbers that were not sent are still waiting.');
            $actions.html(button('cancel', 'Cancel the rest', 'btn-outline-danger') + button('close', 'Close', 'btn-light') + button('resume', '<i class="fas fa-play"></i> Resume', 'btn-success'));
        } else if (state === 'paused') {
            $status.html('<i class="fas fa-pause-circle text-secondary"></i> Paused.');
            $actions.html(button('cancel', 'Cancel the rest', 'btn-outline-danger') + button('close', 'Close', 'btn-light') + button('resume', '<i class="fas fa-play"></i> Resume', 'btn-success'));
        } else {
            var ok = c.failed === 0;
            $status.html(ok ? '<i class="fas fa-check-circle text-success"></i> All done.' : '<i class="fas fa-exclamation-circle text-warning"></i> Finished, but some did not go through.');
            $actions.html(
                (c.failed > 0 ? button('retry', '<i class="fas fa-redo"></i> Retry ' + num(c.failed) + ' failed', 'btn-warning') : '')
                + '<a class="btn btn-outline-primary" target="_blank" rel="noopener" href="' + esc(URLS.log + '?campaign_id=' + CP.id) + '">SMS log</a>'
                + button('close', 'Done', 'btn-success')
            );
            if (c.failed > 0) {
                $.getJSON(url(URLS.campaign, CP.id)).done(function (res) { if (res.last_error) $('#cp-error').prop('hidden', false).text('Why: ' + res.last_error); });
            }
        }
    }

    async function runCampaign() {
        CP.running = true;
        CP.stop = false;
        CP.fails = 0;
        paintState('running');

        while (!CP.stop) {
            var res;
            try {
                res = await $.ajax({ url: url(URLS.batch, CP.id), method: 'POST', dataType: 'json', timeout: 120000 });
            } catch (xhr) {
                CP.running = false;
                paintState('paused', failText(xhr, 'The server did not answer. Nothing is lost: press Resume to continue.'));
                return;
            }

            paintCounts(res.campaign);

            if (res.halted) {
                CP.running = false;
                paintState('halted', res.error);
                loadBalance(true);   // the chip behind the dialog should show what is really left
                return;
            }

            if (res.pending === 0) {
                CP.running = false;
                paintState('done');
                loadBalance(true);
                return;
            }

            // batches that keep failing: stop instead of grinding through the whole list
            if (res.sent === 0 && res.failed > 0) { CP.fails++; } else if (res.sent > 0) { CP.fails = 0; }
            if (CP.fails >= BATCH_PAUSE_AFTER_FAILS) {
                CP.running = false;
                paintState('paused', 'Stopped after ' + BATCH_PAUSE_AFTER_FAILS + ' failed batches in a row. ' + (res.error || '') + ' Resume to try again.');
                return;
            }
        }

        CP.running = false;
        paintState('paused');
    }

    $(document).on('click', '#cp-actions [data-cp]', function () {
        var act = this.getAttribute('data-cp');

        if (act === 'pause') {
            CP.stop = true;
            $('#cp-status').text('Pausing after this batch…');
        } else if (act === 'resume') {
            runCampaign();
        } else if (act === 'close') {
            Swal.close();
        } else if (act === 'retry') {
            $.ajax({ url: url(URLS.retry, CP.id), method: 'POST', dataType: 'json' })
                .done(function (res) { paintCounts(res.campaign); runCampaign(); })
                .fail(function (xhr) { toast('error', failText(xhr)); });
        } else if (act === 'cancel') {
            $.ajax({ url: url(URLS.cancel, CP.id), method: 'POST', dataType: 'json' })
                .done(function (res) { paintCounts(res.campaign); paintState('done'); loadBalance(true); })
                .fail(function (xhr) { toast('error', failText(xhr)); });
        }
    });

    async function startSmsCampaign() {
        var $btn = $('#btn_send_sms').prop('disabled', true);
        var data = $.extend({}, audience('sms'), { sms_body: $('#sms-body').val() });

        try {
            var res = await $.ajax({ url: URLS.start, method: 'POST', data: data, dataType: 'json' });
        } catch (xhr) {
            Swal.fire({ icon: 'error', title: 'Could not start', text: failText(xhr) });
            syncSendState();
            return;
        }

        syncSendState();
        openProgress(res.campaign);
        runCampaign();
    }

    // an unfinished campaign (closed tab, empty balance) is offered again
    function showBanner(c) {
        $('#unfinished-banner').html(
            '<div class="alert mb-4"><i class="fas fa-hourglass-half fa-lg"></i>'
            + '<div class="bc-grow"><b>A bulk SMS is not finished:</b> ' + esc(c.title)
            + '<br><small>' + num(c.sent) + ' sent · ' + num(c.failed) + ' failed · <b>' + num(c.pending) + ' still waiting</b> of ' + num(c.total) + '</small></div>'
            + '<button type="button" class="btn btn-success rounded-pill" id="ub-resume"><i class="fas fa-play"></i> Resume</button>'
            + '<button type="button" class="btn btn-outline-danger rounded-pill" id="ub-cancel">Cancel the rest</button></div>'
        ).data('campaign', c);
    }

    $(document).on('click', '#ub-resume', function () {
        var c = $('#unfinished-banner').data('campaign');
        $('#unfinished-banner').empty();
        openProgress(c);
        runCampaign();
    });

    $(document).on('click', '#ub-cancel', function () {
        var c = $('#unfinished-banner').data('campaign');
        Swal.fire({ title: 'Cancel the rest?', text: num(c.pending) + ' number(s) that were not sent will be marked as failed.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, cancel them', confirmButtonColor: '#dc2626', reverseButtons: true })
            .then(function (r) {
                if (!r.isConfirmed) return;
                $.ajax({ url: url(URLS.cancel, c.id), method: 'POST', dataType: 'json' }).done(function () { $('#unfinished-banner').empty(); toast('success', 'The rest was cancelled.'); });
            });
    });

    // opened from the SMS log: ?resume=ID (continue) and ?resume=ID&retry=1 (send the failed ones again)
    function openFromLink() {
        var q = new URLSearchParams(window.location.search);
        var id = q.get('resume');
        if (!id) return false;

        // handled once: a reload of the page must not run it again
        try { window.history.replaceState({}, '', window.location.pathname); } catch (e) { /* very old browser */ }

        $.getJSON(url(URLS.campaign, id)).done(function (res) {
            openProgress(res.campaign);
            if (q.get('retry') === '1' && res.campaign.failed > 0) {
                $.ajax({ url: url(URLS.retry, id), method: 'POST', dataType: 'json' }).done(function (r) { paintCounts(r.campaign); runCampaign(); });
            } else if (res.campaign.pending > 0) {
                paintState('paused', res.last_error ? 'Last problem: ' + res.last_error : '');
            } else {
                paintState('done');
            }
        }).fail(function (xhr) { toast('error', failText(xhr, 'That campaign was not found.')); });

        return true;
    }

    // ───────────────────────── test SMS ─────────────────────────
    $(document).on('click', '#btn_send_test', function () {
        var number = $.trim($('#test_number').val());
        var body = $.trim($('#sms-body').val());

        if (!/^(\+?88)?0?1\d{9}$/.test(number.replace(/[\s-]/g, ''))) { toast('warning', 'Type a mobile number like 01XXXXXXXXX.'); $('#test_number').trigger('focus'); return; }
        if (!body) { toast('warning', 'Write the SMS first.'); return; }

        try { localStorage.setItem('bulk_test_number', number); } catch (e) { /* private window */ }

        var $btn = $(this).prop('disabled', true);
        $btn.find('i').attr('class', 'fas fa-spinner fa-spin');

        $.ajax({ url: URLS.test, method: 'POST', data: { number: number, sms: body }, dataType: 'json' })
            .done(function (res) { toast(res.success ? 'success' : 'error', res.message); if (res.success) loadBalance(true); })
            .fail(function (xhr) { toast('error', failText(xhr)); })
            .always(function () { $btn.prop('disabled', false).find('i').attr('class', 'fas fa-vial'); });
    });

    // ───────────────────────── voice ─────────────────────────
    function broadcastOptions(list) {
        var selected = $('#broadcast_id').val();
        var html = '<option value="">Select a saved voice message…</option>';
        list.forEach(function (b) { html += '<option value="' + esc(b.id) + '" data-saved="1">#' + esc(b.id) + ' — ' + esc(b.name) + '</option>'; });
        html += '<option value="custom_id">➕ Use another voice message ID…</option>';
        $('#broadcast_id').html(html).val(selected && $('#broadcast_id option[value="' + selected + '"]').length ? selected : '');
        syncBroadcastTools();
    }

    function syncBroadcastTools() {
        var saved = $('#broadcast_id option:selected').data('saved');
        $('#btn_drop_broadcast').toggle(!!saved);
    }

    $(document).on('change', '#broadcast_id', syncBroadcastTools);

    $(document).on('click', '#btn_drop_broadcast', function () {
        var id = $('#broadcast_id').val();
        var name = $('#broadcast_id option:selected').text();
        Swal.fire({ title: 'Remove this voice message?', text: name + ' will be removed from the list (it stays on Elit Call).', icon: 'question', showCancelButton: true, confirmButtonText: 'Remove', confirmButtonColor: '#dc2626', reverseButtons: true })
            .then(function (r) {
                if (!r.isConfirmed) return;
                $.ajax({ url: url(URLS.broadcastDrop, id), method: 'DELETE', dataType: 'json' })
                    .done(function (res) { $('#broadcast_id').val(''); broadcastOptions(res.broadcasts); toast('success', 'Removed.'); })
                    .fail(function (xhr) { toast('error', failText(xhr)); });
            });
    });

    function renderHistory(list) {
        var $list = $('#voice_history');
        if (!list || !list.length) { $list.html('<li class="text-muted small">No campaign started yet.</li>'); return; }

        $list.html(list.map(function (h) {
            var when = h.at ? new Date(h.at).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
            return '<li><button type="button" class="vh-item" data-id="' + esc(h.campaign_id) + '">'
                + '<b>#' + esc(h.campaign_id) + '</b> · ' + num(h.count) + ' numbers · ' + esc(when)
                + '<small>' + esc(h.title) + (h.broadcast_name ? ' · ' + esc(h.broadcast_name) : '') + '</small></button></li>';
        }).join(''));
    }

    $(document).on('click', '.vh-item', function () {
        $('#check_campaign_id').val(this.getAttribute('data-id'));
        checkCampaignStatus();
    });

    async function startVoiceCampaign() {
        var custom = $('#broadcast_id').val() === 'custom_id';
        var id = custom ? $.trim($('#custom_broadcast_input').val()) : $('#broadcast_id').val();
        var $btn = $('#btn_send_voice').prop('disabled', true);

        try {
            if (custom && $('#custom_broadcast_save').is(':checked')) {
                var saved = await $.ajax({ url: URLS.broadcastStore, method: 'POST', data: { broadcast_id: id, name: $('#custom_broadcast_name').val() }, dataType: 'json' });
                broadcastOptions(saved.broadcasts);
                $('#broadcast_id').val(id);
                $('#custom_broadcast_div').hide();
                $('#custom_broadcast_input, #custom_broadcast_name').val('');
            }

            var data = $.extend({}, audience('voice'), {
                broadcast_id: id, campaign_title: $('#campaign_title').val(), sender: $('#sender').val()
            });
            var res = await $.ajax({ url: URLS.voice, method: 'POST', data: data, dataType: 'json', headers: { Accept: 'application/json' } });

            Swal.fire({ icon: 'success', title: 'Voice campaign started', text: res.message, confirmButtonText: 'OK' });
            renderHistory(res.history);
            $('#check_campaign_id').val(res.campaign_id);
            $('#auto_refresh_toggle').prop('checked', true).trigger('change');
            checkCampaignStatus();
            $('html, body').animate({ scrollTop: $('.tracker-card').offset().top - 30 }, 400);
        } catch (xhr) {
            Swal.fire({ icon: 'error', title: 'Voice campaign not started', text: failText(xhr) });
        } finally {
            $btn.prop('disabled', false);
        }
    }

    // ───────────────────────── start ─────────────────────────
    $(function () {
        try { $('#test_number').val(localStorage.getItem('bulk_test_number') || ''); } catch (e) { /* private window */ }

        wireAudienceRefresh();
        syncSendState();
        syncBroadcastTools();
        renderHistory(@json($voiceHistory));

        $(document).on('click', '#sms-balance-chip button', function () { loadBalance(true); });
        loadBalance(false);

        if (!openFromLink()) {
            $.getJSON(URLS.unfinished).done(function (res) { if (res.campaign) showBanner(res.campaign); });
        }
    });
})();
</script>

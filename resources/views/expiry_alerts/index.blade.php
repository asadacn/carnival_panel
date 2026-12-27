@extends('layouts.app')

@section('title', 'Expiry alerts')

@section('content')
@php
    $redo = $errors->any() && old('_ea');           // the form came back with a mistake: keep what was typed
    $on = $redo ? (bool) old('on') : $settings->enabled();
    [$fromHour, $toHour] = $settings->hours();
    $hour = fn ($h) => \Carbon\Carbon::createFromTime($h % 24)->format('g A');
    $skipped = $settings->skippedIsps();
    $pill = ['sent' => ['Sent', 'ok'], 'failed' => ['Failed', 'bad'], 'skipped' => ['No valid number', 'none'], 'waiting' => ['Waiting', 'warn'], 'sending' => ['Sending', 'warn']];
    $live = $settings->enabled() && $ready;
    $halted = !empty($state['halted_until']) && now()->lt(\Carbon\Carbon::parse($state['halted_until']));
@endphp
<div class="ea-page">

    <x-cv-hero title="Expiry alerts" bn="মেয়াদ শেষের এসএমএস" icon="fa-bell"
        subtitle="Automatic SMS to ISP clients before, on or after their expiry date. Each message goes once per expiry.">
        <a href="{{ route('sms_log', ['message_type' => 'expiry']) }}" class="cv-hbtn"><i class="fas fa-list"></i> SMS log</a>
    </x-cv-hero>

    @if (session('ea_ok'))<div class="ea-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('ea_ok') }}</div>@endif
    @if ($errors->any())<div class="ea-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>@endif
    @if (!$ready)<div class="ea-flash is-bad" role="alert"><i class="fas fa-database"></i> The database table is not there yet, so nothing is sent. Run <code>php artisan migrate --path=database/migrations/2026_12_27_000004_create_client_expiry_alerts_table.php</code> once.</div>@endif
    @if (!$smsReady)<div class="ea-flash is-bad"><i class="fas fa-key"></i> The SMS gateway key or sender ID is missing in .env, so no SMS can go out.</div>@endif
    @if (!$alive)<div class="ea-flash is-bad"><i class="fas fa-power-off"></i> <span>The scheduler is not running, so nothing goes out by itself. <a href="{{ route('scheduled-tasks.index') }}#setup">Switch it on</a></span></div>@endif
    @if ($live && $halted)<div class="ea-flash is-bad"><i class="fas fa-pause-circle"></i> Paused until {{ \Carbon\Carbon::parse($state['halted_until'])->format('g:i A') }}: {{ $state['note'] }}</div>@endif

    <form method="POST" action="{{ route('expiry-alerts.update') }}" id="eaForm">
        @csrf
        <input type="hidden" name="_ea" value="1">

        <label class="ea-master">
            <span class="ea-sw"><input type="checkbox" name="on" value="1" id="eaOn" {{ ($on) ? 'checked' : '' }}><i></i></span>
            <span><b>Send expiry SMS automatically</b><small id="eaCost"></small></span>
        </label>

        <div class="ea-rules">
            @foreach ($rules as $key => $r)
                @php
                    $rOn = $redo ? (bool) old("rules.$key.on") : $r['on'];
                    $rDays = $redo ? old("rules.$key.days") : $r['days'];
                @endphp
                <section class="ea-card ea-rule" data-rule="{{ $key }}" style="--c:{{ $r['meta']['color'] }}">
                    <header>
                        <span class="ea-ic"><i class="fas {{ $r['meta']['icon'] }}"></i></span>
                        <div>
                            <h2>{{ $r['meta']['label'] }}</h2>
                            <small>About {{ $r['per_day'] }} clients a day</small>
                        </div>
                        <label class="ea-sw"><input type="checkbox" name="rules[{{ $key }}][on]" value="1" data-on {{ ($rOn) ? 'checked' : '' }} aria-label="{{ $r['meta']['label'] }} on or off"><i></i></label>
                    </header>
                    @if ($r['meta']['max'])
                        <label class="ea-days">
                            <input type="number" inputmode="numeric" name="rules[{{ $key }}][days]" value="{{ $rDays }}" min="{{ $r['meta']['min'] }}" max="{{ $r['meta']['max'] }}" data-days required>
                            days {{ $key === 'after' ? 'after' : 'before' }} the expiry date
                        </label>
                    @else
                        <p class="ea-days">On the expiry date itself</p>
                    @endif
                    <textarea name="rules[{{ $key }}][text]" rows="4" maxlength="{{ \App\Services\ExpiryAlertSettings::TEXT_MAX }}" data-text required aria-label="{{ $r['meta']['label'] }} text">{{ $redo ? old("rules.$key.text") : $r['text'] }}</textarea>
                    <div class="ea-tags">
                        @foreach (\App\Services\ExpiryAlertSettings::PLACEHOLDERS as $tag => $what)
                            <button type="button" data-tag="{{ $tag }}" title="{{ $what }}">{{ $tag }}</button>
                        @endforeach
                        <button type="button" class="is-reset" data-default="{{ $r['meta']['text'] }}">Default text</button>
                    </div>
                    <div class="ea-bubble" data-preview></div>
                    <small class="ea-count" data-count></small>
                    @if ($key === 'after')<small class="ea-muted">Waits until that ISP's client list was imported after the expiry date, so clients who already renewed do not get it.</small>@endif
                </section>
            @endforeach
        </div>

        <section class="ea-card">
            <h2><i class="fas fa-sliders-h"></i> When and to whom</h2>
            <div class="ea-opts">
                <div class="ea-f">
                    <span>Send between</span>
                    <div class="ea-hours">
                        <select name="from_hour" aria-label="From hour">@for ($h = 0; $h < 24; $h++)<option value="{{ $h }}" {{ ((int) old('from_hour', $fromHour) === $h) ? 'selected' : '' }}>{{ $hour($h) }}</option>@endfor</select>
                        <span>and</span>
                        <select name="to_hour" aria-label="To hour">@for ($h = 1; $h <= 24; $h++)<option value="{{ $h }}" {{ ((int) old('to_hour', $toHour) === $h) ? 'selected' : '' }}>{{ $h === 24 ? 'midnight' : $hour($h) }}</option>@endfor</select>
                    </div>
                </div>
                <label class="ea-f">
                    <span>At most this many messages a day</span>
                    <input type="number" inputmode="numeric" name="daily_limit" min="1" max="2000" value="{{ old('daily_limit', $settings->dailyLimit()) }}" required>
                </label>
            </div>
            <div class="ea-f">
                <span>ISPs</span>
                <div class="ea-isps">
                    @foreach ($isps as $code => $name)
                        <label><input type="checkbox" name="isps[]" value="{{ $code }}" {{ ($redo ? in_array($code, (array) old('isps', [])) : !in_array($code, $skipped)) ? 'checked' : '' }}>
                            <span><b>{{ $name }}</b><small>{{ isset($fresh[$code]) ? 'List updated ' . \Carbon\Carbon::parse($fresh[$code])->format('d M') : 'No clients' }}</small></span></label>
                    @endforeach
                </div>
            </div>
            <label class="ea-line"><span class="ea-sw"><input type="checkbox" name="skip_paid" value="1" {{ ($redo ? old('skip_paid') : $settings->skipPaid()) ? 'checked' : '' }}><i></i></span>
                <span>Skip clients who paid a bill here in the {{ \App\Services\ExpiryAlerts::PAID_WITHIN_DAYS }} days before expiry, or later</span></label>
            <label class="ea-line"><span class="ea-sw"><input type="checkbox" name="telegram" value="1" {{ ($redo ? old('telegram') : $settings->telegramOn()) ? 'checked' : '' }}><i></i></span>
                <span>Tell the office on Telegram how many went out{{ $telegramReady ? '' : ' (Telegram is not set up in .env yet)' }}</span></label>
            <div class="ea-actions"><button type="submit" class="ea-btn is-primary"><i class="fas fa-check"></i> Save</button></div>
        </section>
    </form>

    <section class="ea-card" id="test">
        <h2><i class="fas fa-mobile-alt"></i> Test on your own phone</h2>
        <form method="POST" action="{{ route('expiry-alerts.test') }}" class="ea-test">
            @csrf
            <input type="tel" name="phone" placeholder="01XXXXXXXXX" value="{{ old('phone') }}" required aria-label="Mobile number">
            <select name="rule" aria-label="Which message">@foreach ($rules as $key => $r)<option value="{{ $key }}" {{ (old('rule') === $key) ? 'selected' : '' }}>{{ $r['meta']['label'] }}</option>@endforeach</select>
            <button type="submit" class="ea-btn"><i class="fas fa-paper-plane"></i> Send test</button>
        </form>
        <small class="ea-muted">Sends the saved text with a sample name. It costs a normal SMS.</small>
    </section>

    <section class="ea-card" id="today">
        <div class="ea-h">
            <h2><i class="fas fa-calendar-check"></i> Today <small>{{ $due }} to send, {{ $sentToday }} sent</small></h2>
            @if ($live && $due)
                <form method="POST" action="{{ route('expiry-alerts.run') }}" onsubmit="return confirm('Send up to {{ min($due, max(0, $settings->dailyLimit() - $sentToday)) }} SMS now?')">
                    @csrf<button type="submit" class="ea-btn"><i class="fas fa-paper-plane"></i> Send now</button>
                </form>
            @endif
        </div>
        @if ($today->isEmpty())
            <p class="ea-muted">Nobody is due today with the saved settings.</p>
        @else
            @unless ($live)<p class="ea-muted">Alerts are off. These clients would get an SMS today.</p>@endunless
            <div class="table-responsive"><table class="table ea-table">
                <thead><tr><th>Client</th><th>ISP</th><th>Expiry</th><th>Message</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($today as $row)
                    @php [$label, $tone] = $row['alert'] ? ($pill[$row['alert']->status] ?? [$row['alert']->status, 'none']) : ['To send', 'none']; @endphp
                    <tr>
                        <td><a href="{{ route('clients.show', $row['client']->id) }}">{{ $row['client']->name }}</a><small>{{ $row['client']->username }} · {{ $row['client']->contact ?: 'no number' }}</small></td>
                        <td>{{ $isps[$row['client']->isp_code] ?? $row['client']->isp_code }}</td>
                        <td>{{ $row['client']->expiration->format('d M Y') }}</td>
                        <td>{{ $rules[$row['rule']]['meta']['label'] }}</td>
                        <td><span class="ea-pill is-{{ $tone }}">{{ $label }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @if ($todayAll > $today->count())<small class="ea-muted">and {{ $todayAll - $today->count() }} more</small>@endif
        @endif
    </section>

    @if ($log && $log->total())
        <section class="ea-card" id="log">
            <h2><i class="fas fa-history"></i> Messages so far</h2>
            <div class="table-responsive"><table class="table ea-table">
                <thead><tr><th>Time</th><th>Client</th><th>Message</th><th>Expiry</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($log as $a)
                    @php [$label, $tone] = $pill[$a->status] ?? [$a->status, 'none']; @endphp
                    <tr>
                        <td>{{ $a->updated_at->format('d M, g:i A') }}</td>
                        <td>{{ optional($a->client)->name ?: 'Deleted client' }}<small>{{ $a->recipient }}</small></td>
                        <td title="{{ $a->message }}">{{ $rules[$a->rule]['meta']['label'] ?? $a->rule }}</td>
                        <td>{{ $a->expires_on->format('d M Y') }}</td>
                        <td><span class="ea-pill is-{{ $tone }}">{{ $label }}</span>@if ($a->error)<small>{{ $a->error }}</small>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            {{ $log->links() }}
        </section>
    @endif

    <p class="ea-muted"><i class="fas fa-wifi"></i> Hotspot clients have their own expiry SMS, now {{ $hotspotOn ? 'ON' : 'OFF' }}: <a href="{{ route('hotspot.settings') }}#sms">Hotspot settings</a></p>
</div>

<style>
    .ea-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;--soft:#F5F7FC;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .ea-page small{font-size:12.5px}
    .ea-page h2{font-size:16px;font-weight:800;margin:0;color:var(--navy)}.ea-page h2 small{color:var(--muted);font-weight:600;margin-left:6px}
    .ea-page form{margin:0}
    .ea-flash{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:12px 16px;border-radius:14px;margin-bottom:14px;font-weight:600;background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5}
    .ea-flash.is-bad{background:#FFF4E5;color:#8A4A00;border-color:#FFD9A8}.ea-flash a{color:inherit;text-decoration:underline}.ea-flash code{overflow-wrap:anywhere}
    .ea-card,.ea-master{background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px;margin-bottom:16px}
    .ea-card{display:grid;gap:14px;align-content:start;min-width:0}
    .ea-master{display:flex;gap:14px;align-items:center;cursor:pointer}
    .ea-master b{display:block;font-size:16px;color:var(--navy)}.ea-master small{color:var(--muted)}
    .ea-sw{position:relative;display:inline-block;width:46px;height:26px;flex:none;margin:0;cursor:pointer}
    .ea-sw input{position:absolute;inset:0;width:100%;height:100%;opacity:0;margin:0;cursor:pointer;z-index:1}
    .ea-sw i{position:absolute;inset:0;border-radius:99px;background:#C6CCDC;transition:background .2s}
    .ea-sw i::after{content:"";position:absolute;width:20px;height:20px;border-radius:50%;background:#fff;left:3px;top:3px;transition:transform .2s}
    .ea-sw input:checked + i{background:#16A36A}.ea-sw input:checked + i::after{transform:translateX(20px)}
    .ea-sw input:focus-visible + i{outline:3px solid rgba(229,38,123,.4);outline-offset:2px}
    .ea-rules{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
    .ea-rule{margin:0}
    .ea-rule header{display:flex;gap:12px;align-items:center}.ea-rule header > div{flex:1;min-width:0}.ea-rule header small{color:var(--muted)}
    .ea-ic{width:38px;height:38px;border-radius:11px;display:grid;place-items:center;flex:none;background:color-mix(in srgb,var(--c) 12%,#fff);color:var(--c)}
    .ea-rule.is-off > :not(header){opacity:.55}
    .ea-days{margin:0;display:flex;gap:10px;align-items:center;font-weight:600;min-height:42px}
    .ea-page input[type=number],.ea-page input[type=tel],.ea-page select,.ea-page textarea{border:1px solid var(--line);border-radius:11px;padding:8px 12px;min-height:42px;font-size:15px;background:#fff;color:var(--ink);outline:none;max-width:100%}
    .ea-days input{width:76px}
    .ea-page textarea{width:100%;font-family:"Hind Siliguri",sans-serif;background:var(--soft);resize:vertical;line-height:1.55}
    .ea-page input:focus,.ea-page select:focus,.ea-page textarea:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(229,38,123,.14)}
    .ea-tags{display:flex;flex-wrap:wrap;gap:6px}
    .ea-tags button{border:1px solid var(--line);background:#fff;border-radius:8px;padding:5px 9px;font-size:12.5px;color:var(--navy);font-weight:600}
    .ea-tags button:hover{border-color:var(--brand)}.ea-tags .is-reset{color:var(--muted);margin-left:auto}
    .ea-bubble{background:#EEF1F8;border-radius:14px 14px 14px 4px;padding:12px 14px;font-family:"Hind Siliguri",sans-serif;font-size:14.5px;line-height:1.55;white-space:pre-line;overflow-wrap:anywhere}
    .ea-count,.ea-muted{color:var(--muted)}.ea-count.is-long{color:#C9362D;font-weight:700}
    .ea-opts{display:flex;flex-wrap:wrap;gap:16px 32px}
    .ea-f{display:grid;gap:7px;margin:0;font-weight:600}.ea-f > input{width:140px}
    .ea-hours{display:flex;gap:8px;align-items:center}
    .ea-isps{display:flex;flex-wrap:wrap;gap:10px}
    .ea-isps label{display:flex;gap:10px;align-items:center;border:1px solid var(--line);border-radius:12px;padding:9px 14px;margin:0;cursor:pointer}
    .ea-isps input{width:18px;height:18px;accent-color:var(--brand)}.ea-isps b,.ea-isps small{display:block}.ea-isps small{color:var(--muted);font-weight:500}
    .ea-line{display:flex;gap:12px;align-items:center;margin:0;font-weight:600}
    .ea-actions{display:flex;justify-content:flex-end}
    .ea-btn{min-height:42px;padding:0 18px;border-radius:12px;border:1px solid var(--line);background:#fff;color:var(--navy);font-weight:700;display:inline-flex;gap:8px;align-items:center}
    .ea-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff}
    .ea-test{display:flex;flex-wrap:wrap;gap:10px}
    .ea-h{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center}
    .ea-table{margin:0}.ea-table td{vertical-align:middle}.ea-table td small{display:block;color:var(--muted)}
    .ea-pill{display:inline-block;border-radius:99px;padding:3px 10px;font-size:12.5px;font-weight:700;background:#EDF0F7;color:#4B5570;white-space:nowrap}
    .ea-pill.is-ok{background:#E3F6EC;color:#0E7A4D}.ea-pill.is-bad{background:#FDE9E7;color:#B42A22}.ea-pill.is-warn{background:#FFF1DC;color:#8A4A00}
    @media (max-width:991px){.ea-rules{grid-template-columns:minmax(0,1fr)}}
    @media (max-width:640px){.ea-tags button{min-height:36px}.ea-card,.ea-master{padding:14px}.ea-actions .ea-btn,.ea-test > *{width:100%;justify-content:center}}
</style>
@endsection

@push('scripts')
<script>
(function () {
    var values = {!! json_encode($values, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    var perDay = {!! json_encode(array_map(fn ($r) => $r['per_day'], $rules)) !!};
    var limit = document.querySelector('[name=daily_limit]');
    var cards = [].slice.call(document.querySelectorAll('.ea-rule'));

    // the days in the box, not the saved ones
    function sample(key, days) {
        var v = Object.assign({}, values[key]);
        if (days !== null) {
            var d = new Date();
            d.setDate(d.getDate() + (key === 'after' ? -days : days));
            v['{days}'] = String(days);
            v['{date}'] = ('0' + d.getDate()).slice(-2) + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + d.getFullYear();
        }
        return v;
    }

    function refresh() {
        var clients = 0, sms = 0;
        cards.forEach(function (card) {
            var key = card.dataset.rule, on = card.querySelector('[data-on]').checked, box = card.querySelector('[data-days]');
            var v = sample(key, box ? (parseInt(box.value, 10) || 0) : null);
            var text = card.querySelector('[data-text]').value.replace(/\{[a-z]+\}/g, function (t) { return t in v ? v[t] : t; }).trim();
            var parts = text.length <= 70 ? 1 : Math.ceil(text.length / 67);   // same rule as SmsGateway::parts
            card.querySelector('[data-preview]').textContent = text;
            var c = card.querySelector('[data-count]');
            c.textContent = text.length + ' letters = ' + parts + ' SMS per client';
            c.classList.toggle('is-long', parts > 3);
            card.classList.toggle('is-off', !on);
            if (on) { clients += perDay[key]; sms += perDay[key] * parts; }
        });
        var max = parseInt(limit.value, 10) || 0;
        document.getElementById('eaCost').textContent = clients
            ? 'About ' + clients + ' messages a day, counted as ' + sms + ' SMS by the gateway.' + (max && clients > max ? ' Your daily limit is ' + max + ', so some will not get one.' : '')
            : 'No message is switched on below.';
    }

    cards.forEach(function (card) {
        var text = card.querySelector('[data-text]');
        card.querySelectorAll('[data-tag]').forEach(function (b) {
            b.addEventListener('click', function () {
                text.setRangeText(b.dataset.tag, text.selectionStart, text.selectionEnd, 'end');
                text.focus();
                refresh();
            });
        });
        card.querySelector('[data-default]').addEventListener('click', function () { text.value = this.dataset.default; refresh(); });
    });
    document.getElementById('eaForm').addEventListener('input', refresh);
    refresh();
})();
</script>
@endpush

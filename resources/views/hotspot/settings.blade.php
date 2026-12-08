@extends('layouts.app')
@section('title')
    Hotspot Settings
@endsection
@section('content')
@php
    $prices = $settings->prices();
    [$fromHour, $toHour] = $settings->smsHours();
    $smsMeta = [
        'expiring' => ['icon' => 'fa-hourglass-half', 'tone' => 'amber', 'title' => 'Before the package ends', 'when' => 'Goes ' . $settings->daysBefore() . ' day(s) before the expiry date, once.'],
        'blocked'  => ['icon' => 'fa-ban',            'tone' => 'red',   'title' => 'When the internet goes off', 'when' => 'Goes when the router blocks the client (auto block must be on), once per expiry.'],
        'renewed'  => ['icon' => 'fa-check-circle',  'tone' => 'green', 'title' => 'After a renewal',            'when' => 'Goes right after Renew. The Renew dialog has a tick box to skip it.'],
    ];
    $alertIcons = ['router' => 'fa-server', 'wan' => 'fa-globe-asia', 'backup' => 'fa-save', 'new_device' => 'fa-user-lock', 'summary' => 'fa-clipboard-list'];
    $statusTone = ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'secondary', 'pending' => 'warning'];
    $taskCmd = $taskFile ? 'schtasks /create /tn "Carnival panel hotspot checks" /sc minute /mo 5 /tr "wscript.exe \"' . $taskFile . '\"" /f' : null;
    $taskRunning = $lastFrom === 'task' && $lastTick && $lastTick->greaterThan(now()->subMinutes(15));
@endphp
<section class="section hs-set">
    <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 cv-band">
        <h1 class="page-title-heading"><span class="page-title-icon"><i class="fas fa-cog"></i></span> Hotspot Settings</h1>
        <form method="POST" action="{{ route('hotspot.settings.run') }}" class="m-0">
            @csrf
            <button type="submit" class="btn btn-light border shadow-sm" @if(!$ready) disabled @endif><i class="fas fa-sync-alt me-1 text-primary"></i> Check &amp; send now</button>
        </form>
    </div>

    @if(!$ready)
        <div class="alert alert-warning d-flex gap-3 align-items-center">
            <i class="fas fa-database fa-lg"></i>
            <div><b>One database step is missing.</b> Automatic SMS and alerts need the <code>hotspot_notifications</code> table (migration <code>2026_11_25_000001</code>). Prices can be saved already; nothing is sent until the migration has run.</div>
        </div>
    @endif

    {{-- status strip --}}
    <div class="hs-strip">
        <div class="hs-strip-item">
            <span class="hs-dot {{ $lastTick && $lastTick->greaterThan(now()->subMinutes(30)) ? 'ok' : 'wait' }}"></span>
            <div><b>Last check</b><small>{{ $lastTick ? $lastTick->diffForHumans() . ' · started by ' . ($lastFrom ?: '—') : 'not yet' }}</small></div>
        </div>
        <div class="hs-strip-item">
            <span class="hs-dot {{ $settings->telegramReady() ? 'ok' : 'bad' }}"></span>
            <div><b>Telegram</b><small>{{ $settings->telegramReady() ? 'ready · chat ' . $settings->telegramChat() : ($botSet ? 'no chat id' : 'bot token missing in .env') }}</small></div>
        </div>
        <div class="hs-strip-item">
            <span class="hs-dot {{ $taskRunning ? 'ok' : 'wait' }}"></span>
            <div><b>Task Scheduler</b><small>{{ $taskRunning ? 'running every 5 min' : 'not set up (optional)' }}</small></div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            {{-- Client SMS --}}
            <form method="POST" action="{{ route('hotspot.settings.sms') }}" class="hs-card" id="sms">
                @csrf
                <div class="hs-card-head">
                    <div>
                        <h2>Automatic SMS to clients</h2>
                        <p>Each SMS goes once. Nothing is sent between {{ $toHour }}:00 and {{ $fromHour }}:00; those wait for the morning.</p>
                    </div>
                </div>

                @foreach(\App\Services\HotspotSettings::SMS_KINDS as $kind)
                    @php $m = $smsMeta[$kind]; $text = old($kind . '_text', $settings->template($kind)); @endphp
                    <div class="hs-sms {{ $settings->smsOn($kind) ? 'is-on' : '' }}" data-kind="{{ $kind }}">
                        <div class="hs-sms-head">
                            <span class="hs-ico hs-tone-{{ $m['tone'] }}"><i class="fas {{ $m['icon'] }}"></i></span>
                            <div class="flex-grow-1">
                                <b>{{ $m['title'] }}</b>
                                <small>{{ $m['when'] }}</small>
                            </div>
                            <label class="hs-switch" title="Send this SMS automatically">
                                <input type="hidden" name="{{ $kind }}_on" value="0">
                                <input type="checkbox" name="{{ $kind }}_on" value="1" {{ old($kind . '_on', $settings->smsOn($kind)) ? 'checked' : '' }} onchange="this.closest('.hs-sms').classList.toggle('is-on', this.checked)">
                                <span></span>
                            </label>
                        </div>
                        <textarea name="{{ $kind }}_text" rows="3" class="form-control hs-text{{ $errors->has($kind . '_text') ? ' is-invalid' : '' }}" maxlength="480" data-default="{{ \App\Services\HotspotSettings::DEFAULT_TEMPLATES[$kind] }}">{{ $text }}</textarea>
                        <div class="hs-sms-foot">
                            <div class="hs-chips">
                                @foreach(\App\Services\HotspotSettings::PLACEHOLDERS as $ph => $hint)
                                    <button type="button" class="hs-chip" data-insert="{{ $ph }}" title="{{ $hint }}">{{ $ph }}</button>
                                @endforeach
                                <button type="button" class="hs-chip hs-chip-reset" title="Back to the default text">reset</button>
                            </div>
                            <span class="hs-count"></span>
                        </div>
                        <div class="hs-preview"><i class="fas fa-mobile-alt"></i> <span>{{ $previews[$kind] }}</span></div>
                    </div>
                @endforeach

                <div class="row g-3 mt-1">
                    <div class="col-sm-4">
                        <label class="form-label fw-bold small" for="hsDays">"Before" SMS, days ahead</label>
                        <select name="days_before" id="hsDays" class="form-select">
                            @foreach([1, 2, 3, 5, 7] as $d)<option value="{{ $d }}" {{ $settings->daysBefore() == $d ? 'selected' : '' }}>{{ $d }} day{{ $d > 1 ? 's' : '' }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label fw-bold small" for="hsFrom">Send from</label>
                        <select name="from_hour" id="hsFrom" class="form-select">
                            @for($h = 6; $h <= 12; $h++)<option value="{{ $h }}" {{ $fromHour == $h ? 'selected' : '' }}>{{ \Carbon\Carbon::createFromTime($h)->format('g A') }}</option>@endfor
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label fw-bold small" for="hsTo">until</label>
                        <select name="to_hour" id="hsTo" class="form-select{{ $errors->has('to_hour') ? ' is-invalid' : '' }}">
                            @for($h = 17; $h <= 23; $h++)<option value="{{ $h }}" {{ $toHour == $h ? 'selected' : '' }}>{{ \Carbon\Carbon::createFromTime($h)->format('g A') }}</option>@endfor
                        </select>
                        @error('to_hour')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                    <small class="text-muted">Bangla SMS: 70 letters per SMS part. Payment number / methods come from ISP Settings.</small>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save SMS settings</button>
                </div>
            </form>

            {{-- Message log --}}
            <div class="hs-card mt-4" id="log">
                <div class="hs-card-head">
                    <div><h2>Sent messages</h2><p>Every automatic SMS and alert, newest first.</p></div>
                    @if(!$log->isEmpty())<span class="small text-muted text-nowrap">{{ number_format($log->total()) }} in total</span>@endif
                </div>
                @if($log->isEmpty())
                    <div class="hs-empty"><i class="fas fa-inbox"></i> Nothing sent yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 hs-log">
                            <thead><tr><th>When</th><th>What</th><th>To</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach($log as $n)
                                <tr>
                                    <td class="text-nowrap small">{{ $n->created_at->format('d M, h:i A') }}</td>
                                    <td>
                                        <div class="fw-bold small">{{ $n->kindLabel() }}</div>
                                        <div class="small text-muted hs-log-msg" title="{{ $n->message }}">{{ \Illuminate\Support\Str::limit($n->message, 90) }}</div>
                                    </td>
                                    <td class="small">
                                        @if($n->client)<a href="{{ route('hotspotClients.show', $n->hotspot_client_id) }}">{{ $n->client->name }}</a><br>@endif
                                        <span class="text-muted"><i class="fas {{ $n->channel === 'telegram' ? 'fa-paper-plane' : 'fa-sms' }}"></i> {{ $n->recipient }}</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-{{ $statusTone[$n->status] ?? 'secondary' }}">{{ $n->status }}</span>
                                        @if($n->error)<div class="small text-danger hs-log-err" title="{{ $n->error }}">{{ \Illuminate\Support\Str::limit($n->error, 60) }}</div>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($log->hasPages())
                        <div class="pt-3 hs-log-pager">{{ $log->onEachSide(1)->links() }}</div>
                    @endif
                @endif
            </div>
        </div>

        <div class="col-xl-4">
            {{-- Prices --}}
            <form method="POST" action="{{ route('hotspot.settings.prices') }}" class="hs-card" id="prices">
                @csrf
                <div class="hs-card-head"><div><h2>Package prices</h2><p>Monthly price per speed. Used when a client has no own fee: Renew dialog, SMS {fee}, new client form.</p></div></div>
                @foreach(array_merge(\App\Models\HotspotClient::SPEED_OPTIONS, [0]) as $speed)
                    <div class="hs-price">
                        <span class="hs-price-label"><i class="fas fa-tachometer-alt"></i> {{ $speed ? $speed . ' Mbps' : 'Unlimited' }}</span>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">৳</span>
                            <input type="number" min="0" step="1" name="price[{{ $speed }}]" class="form-control" value="{{ old('price.' . $speed, $prices[$speed] !== null ? (int) $prices[$speed] : '') }}" placeholder="—">
                            <span class="input-group-text">/ month</span>
                        </div>
                    </div>
                @endforeach
                <button type="submit" class="btn btn-primary w-100 mt-2"><i class="fas fa-save me-1"></i> Save prices</button>
            </form>

            {{-- Owner alerts --}}
            <form method="POST" action="{{ route('hotspot.settings.alerts') }}" class="hs-card mt-4" id="alerts">
                @csrf
                <div class="hs-card-head"><div><h2>Alerts to you</h2><p>On Telegram. Router and line alerts also go by SMS to the owner's phone, if set.</p></div></div>
                @foreach(\App\Services\HotspotSettings::ALERT_KINDS as $kind => $label)
                    <label class="hs-alert">
                        <span class="hs-ico hs-tone-indigo"><i class="fas {{ $alertIcons[$kind] }}"></i></span>
                        <span class="flex-grow-1">{{ $label }}
                            @if($kind === 'summary')<small>every day at {{ \Carbon\Carbon::createFromTime($settings->summaryHour())->format('g A') }}</small>@endif
                            @if($kind === 'wan')<small>while the line is down this PC has no internet either: you get it when the line is back</small>@endif
                        </span>
                        <span class="hs-switch">
                            <input type="hidden" name="{{ $kind }}_on" value="0">
                            <input type="checkbox" name="{{ $kind }}_on" value="1" {{ $settings->alertOn($kind) ? 'checked' : '' }}>
                            <span></span>
                        </span>
                    </label>
                @endforeach
                <div class="row g-2 mt-1">
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="hsChat">Telegram chat id</label>
                        <input type="text" name="telegram_chat" id="hsChat" class="form-control form-control-sm{{ $errors->has('telegram_chat') ? ' is-invalid' : '' }}" value="{{ old('telegram_chat', \App\Models\IspSetting::get('hotspot_alert_telegram_chat', '')) }}" placeholder="{{ $envChat ? $envChat . ' (from .env)' : '-100…' }}">
                        @error('telegram_chat')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="hsOwner">Owner phone (SMS)</label>
                        <input type="text" name="owner_phone" id="hsOwner" class="form-control form-control-sm{{ $errors->has('owner_phone') ? ' is-invalid' : '' }}" value="{{ old('owner_phone', $settings->ownerPhone()) }}" placeholder="01XXXXXXXXX">
                        @error('owner_phone')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="hsSilent">Router silent after</label>
                        <select name="silent_minutes" id="hsSilent" class="form-select form-select-sm">
                            @foreach([15, 20, 30, 45, 60, 90] as $m)<option value="{{ $m }}" {{ $settings->silentMinutes() == $m ? 'selected' : '' }}>{{ $m }} min</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="hsSummary">Summary at</label>
                        <select name="summary_hour" id="hsSummary" class="form-select form-select-sm">
                            @for($h = 17; $h <= 23; $h++)<option value="{{ $h }}" {{ $settings->summaryHour() == $h ? 'selected' : '' }}>{{ \Carbon\Carbon::createFromTime($h)->format('g A') }}</option>@endfor
                        </select>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="fas fa-save me-1"></i> Save alerts</button>
                </div>
            </form>
            <form method="POST" action="{{ route('hotspot.settings.testAlert') }}" class="mt-2">
                @csrf
                <button type="submit" class="btn btn-light border w-100" @if(!$ready) disabled @endif><i class="fas fa-paper-plane me-1 text-primary"></i> Send a test alert (with today's summary)</button>
            </form>

            {{-- Test SMS --}}
            <form method="POST" action="{{ route('hotspot.settings.testSms') }}" class="hs-card mt-4">
                @csrf
                <div class="hs-card-head"><div><h2>Test an SMS</h2><p>Sends one SMS to your own phone with the saved text.</p></div></div>
                <div class="d-flex gap-2">
                    <input type="text" name="phone" class="form-control form-control-sm{{ $errors->has('phone') ? ' is-invalid' : '' }}" placeholder="01XXXXXXXXX" value="{{ old('phone') }}" required>
                    <select name="kind" class="form-select form-select-sm" style="max-width: 130px;">
                        <option value="expiring">Before</option><option value="blocked">Off</option><option value="renewed">Renewed</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-success text-nowrap" @if(!$ready) disabled @endif><i class="fas fa-sms"></i> Send</button>
                </div>
                @error('phone')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </form>

            {{-- Task Scheduler --}}
            <div class="hs-card mt-4" id="task">
                <div class="hs-card-head"><div><h2>Checks when nobody is around</h2></div></div>
                <p class="small text-muted mb-2">The panel already checks on every router check-in and whenever a hotspot page is opened. To notice a <b>silent router</b> too, let Windows run the check every 5 minutes. Paste this once into <b>Command Prompt</b> on this PC:</p>
                @if($taskCmd)
                    <div class="hs-code"><code id="hsTaskCmd">{{ $taskCmd }}</code><button type="button" class="btn btn-sm btn-light hs-copy" data-copy="#hsTaskCmd"><i class="fas fa-copy"></i></button></div>
                    <p class="small text-muted mt-2 mb-0">It runs only the hotspot check, with no window. It does not start the other scheduled jobs (such as the daily due-bill SMS to every ISP client). Remove it with <code>schtasks /delete /tn "Carnival panel hotspot checks" /f</code>.</p>
                @else
                    <p class="small mb-0">On Linux add a cron line: <code>*/5 * * * * php {{ base_path('artisan') }} hotspot:tick --from=task</code></p>
                @endif
            </div>
        </div>
    </div>
</section>

<style>
    .hs-set { --ink:#0f172a; --muted:#64748b; --line:#eef1f6; }
    .hs-strip { display:grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap:1rem; margin-bottom:1.2rem; }
    @media (max-width: 767px) { .hs-strip { grid-template-columns: 1fr; } }
    .hs-strip-item { background:#fff; border:1px solid var(--line); border-radius:16px; padding:.8rem 1rem; display:flex; gap:.75rem; align-items:center; }
    .hs-strip-item b { display:block; font-size:.85rem; color:var(--ink); }
    .hs-strip-item small { color:var(--muted); font-size:.78rem; }
    .hs-dot { width:10px; height:10px; border-radius:50%; flex:none; background:#cbd5e1; }
    .hs-dot.ok { background:#10b981; box-shadow:0 0 0 4px rgba(16,185,129,.15); }
    .hs-dot.bad { background:#ef4444; box-shadow:0 0 0 4px rgba(239,68,68,.15); }
    .hs-dot.wait { background:#f59e0b; box-shadow:0 0 0 4px rgba(245,158,11,.15); }
    .hs-card { background:#fff; border:1px solid var(--line); border-radius:20px; padding:1.25rem 1.35rem; display:block; }
    .hs-card-head { display:flex; justify-content:space-between; gap:1rem; margin-bottom:.9rem; }
    .hs-card-head h2 { font-size:1.02rem; font-weight:800; color:var(--ink); margin:0; }
    .hs-card-head p { font-size:.8rem; color:var(--muted); margin:.2rem 0 0; }
    .hs-ico { width:36px; height:36px; border-radius:11px; display:inline-flex; align-items:center; justify-content:center; flex:none; font-size:.9rem; }
    .hs-tone-amber { background:#fef3c7; color:#b45309; } .hs-tone-red { background:#fee2e2; color:#dc2626; }
    .hs-tone-green { background:#dcfce7; color:#15803d; } .hs-tone-indigo { background:#FEF4F9; color:#C21766; }
    .hs-sms { border:1px solid var(--line); border-radius:16px; padding:.9rem 1rem; margin-bottom:.9rem; transition: border-color .25s, box-shadow .25s, background .25s; background:#fcfcfd; }
    .hs-sms.is-on { border-color:#F8C6DD; background:#fff; box-shadow:0 6px 18px rgba(194, 23, 102,.06); }
    .hs-sms-head { display:flex; align-items:center; gap:.75rem; margin-bottom:.6rem; }
    .hs-sms-head b { display:block; color:var(--ink); }
    .hs-sms-head small { color:var(--muted); font-size:.78rem; }
    .hs-text { border-radius:12px; font-size:.92rem; resize:vertical; }
    .hs-sms-foot { display:flex; justify-content:space-between; align-items:center; gap:.5rem; margin-top:.45rem; flex-wrap:wrap; }
    .hs-chips { display:flex; gap:.3rem; flex-wrap:wrap; }
    .hs-chip { border:1px solid #e2e8f0; background:#f8fafc; color:#475569; border-radius:999px; font-size:.72rem; padding:.15rem .55rem; font-family:ui-monospace, monospace; transition: background .2s, color .2s; }
    .hs-chip:hover { background:#FEF4F9; color:#A3125A; border-color:#F8C6DD; }
    .hs-chip-reset { font-family:inherit; color:#94a3b8; }
    .hs-count { font-size:.75rem; color:var(--muted); font-variant-numeric: tabular-nums; }
    .hs-count.warn { color:#b45309; font-weight:700; }
    .hs-preview { margin-top:.6rem; background:#f1f5f9; border-radius:14px 14px 14px 4px; padding:.6rem .8rem; font-size:.86rem; color:#334155; display:flex; gap:.5rem; }
    .hs-preview i { color:#94a3b8; margin-top:.2rem; }
    .hs-switch { position:relative; display:inline-block; width:44px; height:24px; flex:none; cursor:pointer; margin:0; }
    .hs-switch input[type=checkbox] { opacity:0; width:0; height:0; position:absolute; }
    .hs-switch span { position:absolute; inset:0; background:#cbd5e1; border-radius:999px; transition: background .25s; }
    .hs-switch span::before { content:''; position:absolute; width:18px; height:18px; left:3px; top:3px; border-radius:50%; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,.2); transition: transform .25s cubic-bezier(.22,1,.36,1); }
    .hs-switch input:checked + span { background:#C21766; }
    .hs-switch input:checked + span::before { transform: translateX(20px); }
    .hs-switch input:focus-visible + span { box-shadow:0 0 0 3px rgba(194, 23, 102,.3); }
    .hs-price { display:flex; align-items:center; gap:.75rem; margin-bottom:.55rem; }
    .hs-price-label { width:110px; flex:none; font-weight:700; font-size:.85rem; color:var(--ink); }
    .hs-price-label i { color:#E5267B; font-size:.75rem; margin-right:.2rem; }
    .hs-alert { display:flex; align-items:center; gap:.75rem; padding:.5rem 0; border-bottom:1px solid #f4f6fa; margin:0; cursor:pointer; font-size:.88rem; color:var(--ink); font-weight:600; }
    .hs-alert small { display:block; font-weight:400; color:var(--muted); font-size:.74rem; }
    .hs-code { position:relative; background:#0f172a; border-radius:12px; padding:.75rem 3rem .75rem .9rem; }
    .hs-code code { color:#e2e8f0; font-size:.75rem; word-break:break-all; }
    .hs-copy { position:absolute; top:.45rem; right:.45rem; }
    .hs-log td { padding-top:.55rem; padding-bottom:.55rem; }
    #log { scroll-margin-top:160px; }   /* below the sticky top bar and hotspot tabs */
    .hs-log-pager .pagination { margin-bottom:0; }
    .hs-log-msg, .hs-log-err { max-width:340px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .hs-empty { color:var(--muted); padding:1rem 0; } .hs-empty i { margin-right:.4rem; }
</style>
@endsection

@push('scripts')
<script>
    // a page link of "Sent messages" (…?log_page=2#log): open with the list in view
    (function () {
        if (location.hash !== '#log') return;
        var go = function () { var el = document.getElementById('log'); if (el) el.scrollIntoView({ block: 'start', behavior: 'instant' }); };
        if (document.readyState === 'complete') go(); else window.addEventListener('load', go);
    })();
</script>
<script>
    (function () {
        var values = @json($values);

        function parts(text) {
            var unicode = /[^\x00-\x7F]/.test(text), len = Array.from(text).length;
            var one = unicode ? 70 : 160, many = unicode ? 67 : 153;
            return { len: len, parts: len === 0 ? 0 : (len <= one ? 1 : Math.ceil(len / many)) };
        }
        function render(text) {
            Object.keys(values).forEach(function (k) { text = text.split(k).join(values[k]); });
            return text.replace(/[ \t]{2,}/g, ' ').trim();
        }

        document.querySelectorAll('.hs-sms').forEach(function (box) {
            var ta = box.querySelector('textarea'), count = box.querySelector('.hs-count'), preview = box.querySelector('.hs-preview span');
            function refresh() {
                var out = render(ta.value), p = parts(out);
                preview.textContent = out;
                count.textContent = p.len + ' letters · ' + p.parts + ' SMS';
                count.classList.toggle('warn', p.parts > 3);
            }
            ta.addEventListener('input', refresh);
            box.querySelectorAll('.hs-chip[data-insert]').forEach(function (chip) {
                chip.addEventListener('click', function () {
                    var s = ta.selectionStart || ta.value.length, e = ta.selectionEnd || s, ins = chip.getAttribute('data-insert');
                    ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e);
                    ta.focus();
                    ta.selectionStart = ta.selectionEnd = s + ins.length;
                    refresh();
                });
            });
            box.querySelector('.hs-chip-reset').addEventListener('click', function () { ta.value = ta.getAttribute('data-default'); refresh(); });
            refresh();
        });

        document.querySelectorAll('.hs-copy').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var text = document.querySelector(btn.getAttribute('data-copy')).textContent;
                (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () {
                    btn.innerHTML = '<i class="fas fa-check text-success"></i>';
                    setTimeout(function () { btn.innerHTML = '<i class="fas fa-copy"></i>'; }, 1500);
                }).catch(function () {
                    var r = document.createRange(); r.selectNodeContents(document.querySelector(btn.getAttribute('data-copy')));
                    var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
                });
            });
        });
    })();
</script>
@endpush

@extends('layouts.app')

@section('title', 'Scheduled tasks')

@section('content')
@php
    $tones = ['brand' => ['#E5267B', 'rgba(229,38,123,.10)'], 'sky' => ['#1E6FD9', 'rgba(30,111,217,.10)'], 'navy' => ['#13224F', 'rgba(19,34,79,.08)']];
    // Windows PowerShell 5.1 drops quotes nested inside a native argument, so only nest them when the path needs it
    $vbsHasSpace = strpos($vbs, ' ') !== false;
    $setupCmd = $vbsHasSpace
        ? 'schtasks /Create /TN "' . $taskName . '" /SC MINUTE /MO 1 /TR "wscript.exe \"' . $vbs . '\"" /F'
        : 'schtasks /Create /TN "' . $taskName . '" /SC MINUTE /MO 1 /TR "wscript.exe ' . $vbs . '" /F';
    $checkCmd = 'schtasks /Query /TN "' . $taskName . '"';
    $removeCmd = 'schtasks /Delete /TN "' . $taskName . '" /F';
    $manualCmd = '"' . $php . '" "' . $artisan . '" schedule:run';
    $cronLine = '* * * * * cd ' . $basePath . ' && php artisan schedule:run >> /dev/null 2>&1';
@endphp
<div class="st-page">

    <div class="cv-band">
        <div>
            <h1><i class="fas fa-clock"></i> Scheduled tasks</h1>
            <p>Jobs the panel runs on its own, when they run, whether they really ran, and how to switch the scheduler on.</p>
        </div>
    </div>

    @if (session('schedule_ok'))
        <div class="st-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('schedule_ok') }}</div>
    @endif

    {{-- Scheduler status --}}
    <div class="st-status {{ $alive ? 'is-on' : 'is-off' }}">
        <span class="st-status-ic"><i class="fas {{ $alive ? 'fa-heartbeat' : 'fa-power-off' }}"></i></span>
        <div>
            <b>{{ $alive ? 'The scheduler is running' : 'The scheduler is not running' }}</b>
            <p>
                @if ($alive)
                    Last check-in {{ $heartbeat->diffForHumans() }}. The tasks below run at their times.
                @elseif ($heartbeat)
                    Last seen {{ $heartbeat->diffForHumans() }} ({{ $heartbeat->timezone($timezone)->format('d M Y, h:i A') }}). Nothing below runs until it is back. Check that this PC is on and the Windows task exists.
                @else
                    It has never run on this server, so none of the tasks below have run on their own. Follow “Switch the scheduler on” below once.
                @endif
            </p>
        </div>
        <a href="#setup" class="st-status-btn">{{ $alive ? 'Setup steps' : 'Switch it on' }} <i class="fas fa-arrow-down"></i></a>
    </div>

    {{-- Tasks --}}
    <div class="st-section-h"><h2>Tasks on the schedule</h2><span>Times are {{ $timezone }}</span></div>
    <div class="st-tasks">
        @foreach ($tasks as $t)
            @php
                [$c, $bg] = $tones[$t['tone'] ?? 'navy'] ?? $tones['navy'];
                $fin = $t['last']['finished_at'] ? \Carbon\Carbon::parse($t['last']['finished_at'])->timezone($timezone) : null;
                $sta = $t['last']['started_at'] ? \Carbon\Carbon::parse($t['last']['started_at'])->timezone($timezone) : null;
                $running = $sta && (!$fin || $sta->gt($fin));
            @endphp
            <article class="st-task" style="--c:{{ $c }};--bg:{{ $bg }}">
                <header>
                    <span class="st-ic"><i class="fas {{ $t['icon'] }}"></i></span>
                    <div class="st-name">
                        <h3>{{ $t['title'] }}</h3>
                        @if (!empty($t['title_bn']))<small class="bn">{{ $t['title_bn'] }}</small>@endif
                    </div>
                    <span class="st-when"><i class="far fa-clock"></i> {{ $t['when'] }}</span>
                </header>
                <p class="st-what">{{ $t['what'] }}</p>
                @if ($t['switch'])
                    <form method="POST" action="{{ route('scheduled-tasks.bill-reminders') }}" class="st-switch {{ $t['switch']['on'] ? 'is-on' : '' }}"
                          @unless ($t['switch']['on']) onsubmit="return confirm('Send reminder SMS by itself every day? {{ $t['switch']['bills'] }} unpaid bills would get one now.')" @endunless>
                        @csrf
                        <input type="hidden" name="on" value="{{ $t['switch']['on'] ? 0 : 1 }}">
                        <span><b>{{ $t['switch']['on'] ? 'Switched on' : 'Switched off' }}</b><small>{{ $t['switch']['bills'] }} unpaid bills past the due date</small></span>
                        <button type="submit" class="st-btn {{ $t['switch']['on'] ? '' : 'is-primary' }}"><i class="fas fa-power-off"></i> {{ $t['switch']['on'] ? 'Switch off' : 'Switch on' }}</button>
                    </form>
                @endif
                <dl class="st-grid">
                    <div><dt>Next run</dt><dd>{{ $t['next']->format('D d M, h:i A') }}<small>{{ $t['next']->diffForHumans() }}</small></dd></div>
                    <div><dt>Last run</dt><dd>
                        @if ($running)
                            <span class="st-pill is-run"><i class="fas fa-spinner fa-spin"></i> Running since {{ $sta->format('h:i A') }}</span>
                        @elseif ($fin)
                            <span class="st-pill {{ $t['last']['ok'] ? 'is-ok' : 'is-bad' }}"><i class="fas {{ $t['last']['ok'] ? 'fa-check' : 'fa-times' }}"></i> {{ $t['last']['ok'] ? 'Finished' : 'Failed' }}</span>
                            {{ $fin->format('d M, h:i A') }}<small>{{ $fin->diffForHumans() }}</small>
                        @else
                            <span class="st-pill is-none">Not seen yet</span>
                        @endif
                    </dd></div>
                    <div><dt>Command</dt><dd><code>php artisan {{ $t['command'] }}</code><small>cron {{ $t['cron'] }}</small></dd></div>
                </dl>
                @if (!empty($t['checks']) || !empty($t['needs']))
                    <ul class="st-checks">
                        @foreach ($t['checks'] as [$label, $tone])
                            <li class="is-{{ $tone }}"><i class="fas {{ $tone === 'ok' ? 'fa-check-circle' : ($tone === 'warn' ? 'fa-exclamation-circle' : 'fa-times-circle') }}"></i>{{ $label }}</li>
                        @endforeach
                        @foreach ($t['needs'] ?? [] as $need)
                            <li class="is-need"><i class="fas fa-info-circle"></i>Needs: {{ $need }}</li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
    </div>

    @if (count($background))
        <div class="st-section-h"><h2>Runs in the background</h2><span>Not part of the schedule above</span></div>
        @foreach ($background as $b)
            <div class="st-bg">
                <span class="st-ic" style="--c:#16A36A;--bg:rgba(22,163,106,.12)"><i class="fas {{ $b['icon'] }}"></i></span>
                <div>
                    <b>{{ $b['title'] }}</b> <code>php artisan {{ $b['command'] }}</code>
                    <p>{{ $b['what'] }}</p>
                </div>
                @if ($b['link'])<a href="{{ $b['link'] }}" class="st-link">Hotspot settings <i class="fas fa-arrow-right"></i></a>@endif
            </div>
        @endforeach
    @endif

    {{-- Setup --}}
    <div class="st-section-h" id="setup"><h2>Switch the scheduler on</h2><span>Do this once per server</span></div>
    <div class="st-setup">
        <div class="st-tabs" role="tablist">
            <button type="button" role="tab" data-os="win" class="{{ $isWindows ? 'is-on' : '' }}"><i class="fab fa-windows"></i> Windows PC (Laragon)</button>
            <button type="button" role="tab" data-os="linux" class="{{ $isWindows ? '' : 'is-on' }}"><i class="fab fa-linux"></i> Linux server / cPanel</button>
        </div>

        <div class="st-os" data-os-pane="win" @unless ($isWindows) hidden @endunless>
            <p class="st-lead">Windows Task Scheduler starts the panel's scheduler every minute, without a console window. The PC must be on and signed in.</p>
            <ol class="st-steps">
                <li>
                    <b>Save the launcher file</b>
                    <p>A small file that runs <code>php artisan schedule:run</code> hidden.
                        @if ($vbsReady)<span class="st-pill is-ok"><i class="fas fa-check"></i> Saved</span>@endif</p>
                    <form method="POST" action="{{ route('scheduled-tasks.script') }}">
                        @csrf
                        <button type="submit" class="st-btn {{ $vbsReady ? '' : 'is-primary' }}"><i class="fas fa-file-code"></i> {{ $vbsReady ? 'Save it again' : 'Save launcher file' }}</button>
                    </form>
                    <small class="st-path">{{ $vbs }}</small>
                </li>
                <li>
                    <b>Create the Windows task</b>
                    <p>Open {!! $vbsHasSpace ? '<b>Command Prompt</b> (cmd)' : '<b>PowerShell</b> or Command Prompt' !!} on this PC and run this once. It runs while you are signed in to Windows.</p>
                    <div class="st-code"><code id="cmd-setup">{{ $setupCmd }}</code><button type="button" class="st-copy" data-copy="cmd-setup"><i class="far fa-copy"></i> Copy</button></div>
                </li>
                <li>
                    <b>Check it</b>
                    <p>Within a minute the green “scheduler is running” box appears at the top of this page (refresh). You can also run:</p>
                    <div class="st-code"><code id="cmd-check">{{ $checkCmd }}</code><button type="button" class="st-copy" data-copy="cmd-check"><i class="far fa-copy"></i> Copy</button></div>
                </li>
            </ol>
            <details class="st-more">
                <summary>Run it once by hand, or remove the task</summary>
                <p>Run the schedule once now (does only what is due this minute):</p>
                <div class="st-code"><code id="cmd-manual">{{ $manualCmd }}</code><button type="button" class="st-copy" data-copy="cmd-manual"><i class="far fa-copy"></i> Copy</button></div>
                <p>Remove the Windows task:</p>
                <div class="st-code"><code id="cmd-remove">{{ $removeCmd }}</code><button type="button" class="st-copy" data-copy="cmd-remove"><i class="far fa-copy"></i> Copy</button></div>
                <p>The separate task “Carnival panel hotspot checks” (Hotspot → Settings) only runs the hotspot SMS checks. Keep it; this one runs everything on the list above.</p>
            </details>
        </div>

        <div class="st-os" data-os-pane="linux" @if ($isWindows) hidden @endif>
            <p class="st-lead">Add one cron line. It wakes the scheduler every minute; Laravel then runs only what is due.</p>
            <ol class="st-steps">
                <li>
                    <b>Open the cron table</b>
                    <p>On the server run <code>crontab -e</code>, or in cPanel open <b>Cron Jobs</b> and choose “Once per minute”.</p>
                </li>
                <li>
                    <b>Add this line</b>
                    <p>Change the folder if the panel lives somewhere else on the server.</p>
                    <div class="st-code"><code id="cmd-cron">{{ $cronLine }}</code><button type="button" class="st-copy" data-copy="cmd-cron"><i class="far fa-copy"></i> Copy</button></div>
                </li>
                <li>
                    <b>Check it</b>
                    <p>Within a minute the green “scheduler is running” box appears at the top of this page. <code>php artisan schedule:list</code> shows the same list on the server.</p>
                </li>
            </ol>
        </div>
    </div>
</div>

<style>
.st-page{--ink:#0F1B3D;--navy:#13224F;--muted:#5A6482;--line:#E6E8F1;--soft:#F6F7FB;--brand:#E5267B;--green:#16A36A;--red:#E0483F;--amber:#B45309;
    display:grid;gap:16px;padding-bottom:28px;color:var(--ink)}
.st-page h2,.st-page h3{font-family:"Outfit","Hind Siliguri",system-ui,sans-serif;margin:0;letter-spacing:-.01em}
.st-page .bn{font-family:"Hind Siliguri",sans-serif}
.st-flash{background:#E8F7EF;color:#0E6B45;border:1px solid #BDE8D2;border-radius:12px;padding:12px 14px;font-weight:600}

.st-status{display:flex;gap:14px;align-items:center;flex-wrap:wrap;border-radius:18px;padding:16px 18px;border:1.5px solid}
.st-status.is-on{background:#EAF8F1;border-color:#BDE8D2}
.st-status.is-off{background:#FDF0EF;border-color:#F5C6C3}
.st-status-ic{width:46px;height:46px;border-radius:14px;display:grid;place-items:center;color:#fff;font-size:18px;flex:0 0 auto}
.is-on .st-status-ic{background:var(--green);animation:stBeat 1.6s ease-in-out infinite}
.is-off .st-status-ic{background:var(--red)}
.st-status > div{flex:1;min-width:220px}
.st-status b{font:700 17px "Outfit",sans-serif}
.st-status p{margin:2px 0 0;color:var(--muted);font-size:14px}
.st-status-btn{margin-left:auto;display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 15px;border-radius:12px;font-weight:700;font-size:14px;text-decoration:none;background:#fff;color:var(--ink);border:1px solid var(--line)}
.is-off .st-status-btn{background:var(--red);border-color:var(--red);color:#fff}
@keyframes stBeat{50%{transform:scale(1.08)}}

.st-section-h{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-top:6px}
.st-section-h h2{font-size:20px;font-weight:800}
.st-section-h span{color:var(--muted);font-size:13px}

.st-tasks{display:grid;grid-template-columns:repeat(auto-fill,minmax(380px,1fr));gap:16px}
@media (max-width:480px){.st-tasks{grid-template-columns:1fr}}
.st-task{background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px;display:grid;gap:12px;align-content:start;transition:transform .3s cubic-bezier(.2,.7,.2,1),box-shadow .3s}
.st-task:hover{transform:translateY(-3px);box-shadow:0 18px 36px -24px rgba(15,27,61,.45)}
.st-task header{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.st-ic{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:var(--bg);color:var(--c);flex:0 0 auto}
.st-name{flex:1;min-width:0}
.st-name h3{font-size:17px;font-weight:700}
.st-name small{color:var(--brand);font-weight:600}
.st-when{font-size:12.5px;font-weight:800;background:var(--soft);border-radius:999px;padding:5px 11px;color:var(--navy);white-space:nowrap}
.st-what{margin:0;color:var(--muted);font-size:14px}
.st-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:0}
@media (max-width:560px){.st-grid{grid-template-columns:1fr}}
.st-grid > div{background:var(--soft);border-radius:12px;padding:10px 12px;min-width:0}
.st-grid dt{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:4px}
.st-grid dd{margin:0;font-size:13.5px;font-weight:700;display:grid;gap:3px}
.st-grid small{font-weight:500;color:#8A92AD;font-size:12px}
.st-grid code{font-size:12px;color:var(--navy);word-break:break-all}
.st-pill{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:800;border-radius:999px;padding:3px 9px;width:max-content}
.st-pill.is-ok{background:#E3F6EC;color:var(--green)}
.st-pill.is-bad{background:#FCE9E8;color:var(--red)}
.st-pill.is-run{background:#E7F0FC;color:#1E6FD9}
.st-pill.is-none{background:#EEF0F6;color:var(--muted)}
.st-switch{margin:0;display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;padding:12px 14px;border-radius:12px;background:#FFF4E5}.st-switch.is-on{background:#E8F7EF}.st-switch b,.st-switch small{display:block}.st-switch small{color:var(--muted)}
    .st-checks{list-style:none;margin:0;padding:0;display:grid;gap:5px;font-size:13px}
.st-checks li{display:flex;gap:8px;align-items:flex-start}
.st-checks i{margin-top:2px}
.st-checks .is-ok{color:var(--green)}.st-checks .is-warn{color:var(--amber)}.st-checks .is-bad{color:var(--red)}.st-checks .is-need{color:var(--muted)}

.st-bg{display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 18px}
.st-bg > div{flex:1;min-width:240px}
.st-bg code{font-size:12px;color:var(--navy);background:var(--soft);border-radius:6px;padding:2px 6px}
.st-bg p{margin:4px 0 0;color:var(--muted);font-size:14px}
.st-link{font-weight:700;color:#1E6FD9;text-decoration:none;white-space:nowrap}

.st-setup{background:#fff;border:1px solid var(--line);border-radius:18px;overflow:hidden}
.st-tabs{display:flex;gap:4px;padding:8px 10px 0;border-bottom:1px solid var(--line);background:var(--soft)}
.st-tabs button{border:0;background:transparent;padding:10px 14px;font-weight:700;color:var(--muted);border-bottom:2px solid transparent;cursor:pointer;display:inline-flex;gap:8px;align-items:center}
.st-tabs button.is-on{color:var(--brand);border-bottom-color:var(--brand)}
.st-os{padding:18px 20px;display:grid;gap:12px}
.st-lead{margin:0;color:var(--muted)}
.st-steps{margin:0;padding:0;list-style:none;counter-reset:st;display:grid;gap:14px}
.st-steps li{counter-increment:st;position:relative;padding-left:46px;display:grid;gap:6px}
.st-steps li::before{content:counter(st);position:absolute;left:0;top:0;width:32px;height:32px;border-radius:10px;background:var(--navy);color:#fff;display:grid;place-items:center;font:800 15px "Outfit",sans-serif}
.st-steps b{font-size:15px}
.st-steps p{margin:0;color:var(--muted);font-size:14px}
.st-steps code,.st-more code{font-size:12.5px}
.st-path{color:#8A92AD;font-size:12px;word-break:break-all}
.st-code{display:flex;gap:8px;align-items:stretch;background:#0F1B3D;border-radius:12px;padding:10px 10px 10px 14px}
.st-code code{flex:1;color:#E9ECF8;font-size:12.5px;word-break:break-all;align-self:center;background:none}
.st-copy{border:0;border-radius:9px;background:rgba(255,255,255,.12);color:#fff;font-weight:700;font-size:12.5px;padding:0 12px;cursor:pointer;white-space:nowrap}
.st-copy:hover{background:var(--brand)}
.st-copy.is-done{background:var(--green)}
.st-btn{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 16px;border-radius:12px;border:1.5px solid var(--line);background:#fff;font-weight:700;cursor:pointer;width:max-content}
.st-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 12px 24px -12px rgba(229,38,123,.9)}
.st-more{border-top:1px dashed var(--line);padding-top:10px}
.st-more summary{cursor:pointer;font-weight:700;color:var(--navy)}
.st-more p{margin:10px 0 6px;color:var(--muted);font-size:14px}
@media (prefers-reduced-motion:reduce){.st-page *{animation:none!important;transition:none!important}}
</style>
@endsection

@section('scripts')
<script>
(function () {
    document.querySelectorAll('.st-tabs button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('.st-tabs button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
            document.querySelectorAll('[data-os-pane]').forEach(function (p) { p.hidden = p.dataset.osPane !== b.dataset.os; });
        });
    });
    document.querySelectorAll('.st-copy').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = document.getElementById(b.dataset.copy), text = el.textContent;
            function done() { b.classList.add('is-done'); b.innerHTML = '<i class="fas fa-check"></i> Copied'; setTimeout(function () { b.classList.remove('is-done'); b.innerHTML = '<i class="far fa-copy"></i> Copy'; }, 1500); }
            function select() { var r = document.createRange(); r.selectNodeContents(el); var s = getSelection(); s.removeAllRanges(); s.addRange(r); }
            if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, select); else select();
        });
    });
})();
</script>
@endsection

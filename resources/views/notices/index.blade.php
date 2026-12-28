@extends('layouts.app')

@section('title', 'Daily notices')

@section('content')
@php
    $v = fn ($k) => $errors->any() ? old($k) : $s[$k];
    $devices = fn ($k) => $people[$k]['device'] . ' of ' . $people[$k]['all'] . ' people have notifications switched on';
    $lastRun = fn ($k) => $last[$k] ? 'Last sent ' . $last[$k]->format('d M, h:i A') : 'Not sent yet';
@endphp
<div class="nt-page">
    <x-cv-hero title="Daily notices" bn="দৈনিক নোটিশ" icon="fa-sun" subtitle="What the panel tells you, your staff and your clients by itself." />

    @if (session('nt_ok'))<div class="nt-flash" role="status">{{ session('nt_ok') }}</div>@endif
    @if (session('nt_bad'))<div class="nt-flash is-bad" role="alert">{{ session('nt_bad') }}</div>@endif
    @if ($errors->any())<div class="nt-flash is-bad" role="alert">{{ $errors->first() }}</div>@endif
    @if (!$alive)<div class="nt-flash is-bad">The scheduler is not running on this machine, so the morning summary and the promise reminders do not go out from here. <a href="{{ route('scheduled-tasks.index') }}">Scheduled tasks</a></div>@endif

    <form method="POST" action="{{ route('notices.update') }}">
        @csrf
        <section class="nt-card">
            <h2>Morning summary</h2>
            <p>Yesterday's collection, open tickets, who expires today. Only for people who may see the dashboard.</p>
            <label class="nt-time">Every day at <input type="time" name="summary_time" value="{{ $v('summary_time') }}" required></label>
            <label class="nt-line"><input type="checkbox" name="summary_push" value="1" @if ($v('summary_push')) checked @endif> <span>Phone notification <small>{{ $devices('summary') }}</small></span></label>
            <label class="nt-line"><input type="checkbox" name="summary_telegram" value="1" @if ($v('summary_telegram')) checked @endif> <span>Telegram, with the names of the clients who expire today <small>{{ $telegramReady ? 'Goes to the owner chat' : 'Telegram is not set up on this machine' }}</small></span></label>
            <div class="nt-preview"><b>{{ $preview['title'] }}</b><span>{!! nl2br(e($preview['body'])) !!}</span></div>
            <small class="nt-muted">This is what it would say now. {{ $lastRun('summary') }}.</small>
        </section>

        <section class="nt-card">
            <h2>Promised to pay today</h2>
            <p>Clients marked "Will pay" on the <a href="{{ route('due-bills.call-list') }}">call list</a>, on the day they named. Whoever has paid by then gets nothing.</p>
            <label class="nt-time">On that day at <input type="time" name="promise_time" value="{{ $v('promise_time') }}" required></label>
            <label class="nt-line"><input type="checkbox" name="promise_push" value="1" @if ($v('promise_push')) checked @endif> <span>Notification to the people who collect bills <small>{{ $devices('promise') }}</small></span></label>
            <label class="nt-line"><input type="checkbox" name="promise_sms" value="1" @if ($v('promise_sms')) checked @endif> <span>SMS to the client <small>{{ $smsReady ? 'Usually 3 SMS parts. Skipped when a bill reminder went out the same day' : 'The SMS gateway is not set up on this machine' }}</small></span></label>
            <small class="nt-muted">Today: {{ $promised->count() }} {{ $promised->count() === 1 ? 'client' : 'clients' }}. {{ $lastRun('promises') }}.</small>
        </section>

        <section class="nt-card">
            <h2>Same client complaining again and again</h2>
            <p>The ticket desk gets a notification and the team's Telegram group a message, and the client is listed on top of the ticket page.</p>
            <label class="nt-line"><input type="checkbox" name="repeat_on" value="1" @if ($v('repeat_on')) checked @endif> <span>Tell us <small>{{ $devices('repeat') }}</small></span></label>
            <div class="nt-time">From <input type="number" name="repeat_count" min="2" max="10" value="{{ $v('repeat_count') }}" aria-label="Number of tickets" required> tickets in <input type="number" name="repeat_days" min="7" max="90" value="{{ $v('repeat_days') }}" aria-label="Number of days" required> days</div>
        </section>
        <section class="nt-card">
            <h2>Rating after a solved ticket</h2>
            <p>The client gives 1 to 5 stars. See them under Tickets, <a href="{{ route('tickets.ratings') }}">Ratings</a>.</p>
            <label class="nt-line"><input type="checkbox" name="rating_sms" value="1" @if ($v('rating_sms')) checked @endif> <span>Put the link in the "solved" SMS <small>The SMS then counts as 2 parts instead of 1. When off, clients can still rate in their portal</small></span></label>
        </section>
        <section class="nt-card">
            <h2>First answer in the client portal</h2>
            <p>Before a complaint becomes a ticket, the client sees a few things to check. Sending the complaint stays possible.</p>
            <label class="nt-line"><input type="checkbox" name="portal_ai" value="1" @if ($v('portal_ai')) checked @endif> <span>Let the AI fit the checks to what the client wrote <small>{{ $aiReady ? 'Only the text goes to the AI, without phone numbers and without who it is. When off, a fixed list is shown' : 'Needs an AI key in .env. Until then a fixed list is shown' }}</small></span></label>
        </section>
        <section class="nt-card">
            <h2>Voice messages as text</h2>
            <p>Under each voice message in Team Chat the AI writes what is said, so it can be read and searched.</p>
            <label class="nt-line"><input type="checkbox" name="voice_text" value="1" @if ($v('voice_text')) checked @endif> <span>Write every voice message out <small>{{ $canHear ? 'The recording is sent to Google Gemini. When off, it can still be done for one message from its menu' : 'Needs a Gemini key in .env and the chat migration' }}</small></span></label>
        </section>
        <button class="nt-btn">Save</button>
    </form>

    <section class="nt-card nt-test">
        <h2>Try it on your own phone</h2>
        <p>Sends the summary above to your devices only. Switch notifications on first: open <a href="{{ route('chat.index') }}">Team Chat</a> on that phone.</p>
        <form method="POST" action="{{ route('notices.test') }}">@csrf<button class="nt-btn is-line">Send me a test notification</button></form>
    </section>
</div>
<style>
    .nt-page{max-width:820px}
    .nt-card{background:#fff;border:1px solid var(--cv-line);border-radius:18px;padding:20px 22px;margin-bottom:16px}
    .nt-card h2{font-size:18px;font-weight:800;color:var(--cv-ink);margin:0 0 4px}
    .nt-card p{color:var(--cv-muted);margin:0 0 14px}
    .nt-time{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px;font-weight:600;color:var(--cv-ink)}
    .nt-time input{min-height:42px;border:1px solid var(--cv-line);border-radius:11px;padding:0 11px;font-weight:700;color:var(--cv-ink)}
    .nt-time input[type=number]{width:74px}
    .nt-line{display:flex;align-items:flex-start;gap:11px;padding:9px 0;margin:0;color:var(--cv-ink);cursor:pointer}
    .nt-line input{width:20px;height:20px;margin-top:2px;flex:none;accent-color:var(--cv-brand)}
    .nt-line small{display:block;color:var(--cv-muted)}
    .nt-preview{margin:12px 0 8px;padding:13px 16px;border-radius:14px;background:#F4F6FB;font-family:"Hind Siliguri",sans-serif;color:var(--cv-ink)}
    .nt-preview b,.nt-preview span{display:block}
    .nt-muted{color:var(--cv-muted)}
    .nt-btn{min-height:46px;border:0;border-radius:12px;padding:0 24px;background:var(--cv-brand);color:#fff;font-weight:700}
    .nt-btn.is-line{background:#fff;border:1.5px solid var(--cv-line);color:var(--cv-ink)}
    .nt-test{margin-top:22px}
    .nt-flash{padding:12px 16px;border-radius:13px;margin-bottom:14px;background:#EAF8F0;color:#137A3E;font-weight:600}
    .nt-flash.is-bad{background:#FFF1F0;color:#A12A1D}
</style>
@endsection

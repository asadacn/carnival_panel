@extends('layouts.app')

@section('title', 'Team chat')

@section('content')
@if (!$ready)
    <x-cv-hero title="Team chat" bn="টিম চ্যাট" icon="fa-comment-dots" subtitle="Talk with the office and the technicians inside the panel." />
    <div class="alert alert-warning">Not ready yet: the chat migration has to be run first.</div>
@else
@php
    $boot = [
        'current'  => $current,
        'messages' => $messages,
        'chats'    => $chats,
        'people'   => $people,
        'seen'     => $seen,
        'presence' => (object) $presence,
        'me'       => auth()->id(),
        'urls'     => [
            'feed'   => route('chat.feed'),
            'send'   => route('chat.send', $current['id']),
            'older'  => route('chat.older', $current['id']),
            'delete' => url('chat/messages'),
            'index'  => route('chat.index'),
            'direct' => url('chat/with'),
        ],
    ];
@endphp
<div class="ch-app {{ request()->filled('c') ? 'is-open' : '' }}" id="chatApp">
    <aside class="ch-side" aria-label="Chats">
        <div class="ch-side-head">
            <h1><i class="fas fa-comment-dots"></i> Team chat <small>টিম চ্যাট</small></h1>
            <button type="button" class="ch-icon" id="chSound" title="Message sound on / off" aria-label="Message sound" aria-pressed="true"><i class="fas fa-volume-up"></i></button>
            <button type="button" class="ch-icon" id="chNew" title="New chat with someone" aria-label="New chat"><i class="fas fa-user-plus"></i></button>
        </div>
        <button type="button" class="ch-alerts" id="chAlerts" hidden><i class="fas fa-bell"></i> <span>Turn on notifications for new messages, even when the panel is closed</span></button>
        <input type="search" class="ch-find" id="chFind" placeholder="Search chats or people" aria-label="Search chats or people" autocomplete="off">
        <div class="ch-list" id="chList" role="list"></div>
        <div class="ch-list" id="chPeople" role="list" hidden></div>
    </aside>

    <section class="ch-main" aria-label="Messages">
        <header class="ch-head">
            <a href="{{ route('chat.index') }}" class="ch-icon ch-back" aria-label="Back to chats"><i class="fas fa-arrow-left"></i></a>
            <span class="ch-avatar is-{{ $current['type'] }}" id="chHeadAvatar">
                @if ($current['type'] === 'team')<i class="fas fa-users"></i>@elseif ($current['type'] === 'ticket')<i class="fas fa-ticket-alt"></i>@else{{ mb_strtoupper(mb_substr($current['title'], 0, 1)) }}@endif
            </span>
            <div class="ch-head-text">
                <h2>{{ $current['title'] }}</h2>
                <p>{{ $current['sub'] }}<span id="chHeadPresence"></span></p>
            </div>
            @if ($current['type'] === 'direct')
                @foreach ($current['calls'] as $call)<a class="ch-icon ch-call" href="tel:{{ $call['tel'] }}" title="Call {{ $call['phone'] }}" aria-label="Call {{ $call['name'] }}"><i class="fas fa-phone-alt"></i></a>@endforeach
            @endif
            @if ($current['link'])<a class="ch-headbtn" href="{{ $current['link'] }}"><i class="fas fa-external-link-alt"></i> <span>{{ $current['link_label'] }}</span></a>@endif
        </header>
        @if ($current['type'] === 'ticket' && $current['calls'])
            <div class="ch-calls">
                @foreach ($current['calls'] as $call)
                    <a href="tel:{{ $call['tel'] }}" title="{{ $call['phone'] }}"><i class="fas fa-phone-alt"></i> <span>{{ $call['name'] }}</span></a>
                @endforeach
            </div>
        @endif

        <div class="ch-msgs" id="chMsgs" aria-live="polite">
            <button type="button" class="ch-older" id="chOlder" hidden>Show older messages</button>
            <div id="chItems"></div>
            <p class="ch-empty" id="chEmpty" hidden>No messages yet. Say hello 👋</p>
        </div>

        <form class="ch-compose" id="chForm" autocomplete="off">
            <label class="ch-icon ch-photo" title="Send a photo" aria-label="Send a photo">
                <i class="fas fa-camera"></i>
                <input type="file" id="chFile" accept="image/*" hidden>
            </label>
            <div class="ch-input">
                <div class="ch-preview" id="chPreview" hidden>
                    <img alt="Photo to send" id="chPreviewImg">
                    <button type="button" id="chPreviewDrop" aria-label="Remove the photo">×</button>
                </div>
                <textarea id="chText" rows="1" maxlength="{{ \App\Services\TeamChat::MAX_TEXT }}" placeholder="Write a message…" aria-label="Message"></textarea>
            </div>
            <button type="button" class="ch-icon ch-photo" id="chMic" title="Record a voice message" aria-label="Record a voice message" hidden><i class="fas fa-microphone"></i></button>
            <button type="submit" class="ch-send" id="chSend" aria-label="Send"><i class="fas fa-paper-plane"></i></button>
        </form>
        <div class="ch-compose ch-rec" id="chRec" hidden>
            <button type="button" class="ch-icon ch-photo" id="chRecDrop" title="Throw away" aria-label="Throw the recording away"><i class="fas fa-trash"></i></button>
            <div class="ch-rec-info" role="status"><i class="ch-rec-dot"></i> <b id="chRecTime">0:00</b> <span id="chRecText">Recording…</span></div>
            <button type="button" class="ch-send" id="chRecSend" aria-label="Send the voice message"><i class="fas fa-paper-plane"></i></button>
        </div>
    </section>
</div>

@include('chat._styles')
@include('chat._scripts', ['boot' => $boot])
@endif
@endsection

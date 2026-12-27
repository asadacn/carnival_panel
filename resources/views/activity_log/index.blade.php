@extends('layouts.app')

@section('title', 'Activity log')

@section('content')
@php
    $show = fn ($v) => $v === null || $v === '' ? 'empty' : ($v === true ? 'yes' : ($v === false ? 'no' : $v));
    $field = fn ($name) => ucfirst(str_replace('_', ' ', $name));
@endphp
<div class="al-page">
    <x-cv-hero title="Activity log" bn="কে কী করেছে" icon="fa-history"
        subtitle="Who added, changed or deleted what in the panel. Nobody can edit this list. Only admins see it." />

    @if ($errors->any())<div class="al-flash" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>@endif

    @if (!$ready)
        <div class="al-flash" role="alert"><i class="fas fa-exclamation-triangle"></i> Not ready yet: the activity_logs migration has to be run first.</div>
    @else
        <form method="GET" action="{{ route('activity-log.index') }}" class="al-filter">
            @if ($f['client'])<input type="hidden" name="client" value="{{ $f['client'] }}">@endif
            <label>Person<select name="user"><option value="">Everyone</option>@foreach ($users as $id => $name)<option value="{{ $id }}" {{ (int) $f['user'] === (int) $id ? 'selected' : '' }}>{{ $name }}</option>@endforeach</select></label>
            <label>What<select name="subject"><option value="">Everything</option>@foreach ($subjects as $key => $label)<option value="{{ $key }}" {{ $f['subject'] === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></label>
            <label>Action<select name="action"><option value="">All</option>@foreach (\App\Models\ActivityLog::ACTIONS as $key => $label)<option value="{{ $key }}" {{ $f['action'] === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></label>
            <label>From<input type="date" name="from" value="{{ $f['from'] }}"></label>
            <label>To<input type="date" name="to" value="{{ $f['to'] }}"></label>
            <label>Search<input type="search" name="q" value="{{ $f['q'] }}" maxlength="80" placeholder="Client, amount, title"></label>
            <div class="al-go"><button type="submit" class="al-btn">Show</button>@if ($filtered)<a href="{{ route('activity-log.index') }}">Clear</a>@endif</div>
        </form>

        @forelse ($days as $day => $rows)
            <h2>{{ \Carbon\Carbon::parse($day)->isToday() ? 'Today' : \Carbon\Carbon::parse($day)->format('l, d M Y') }}</h2>
            <div class="al-card">
                @foreach ($rows as $l)
                    <div class="al-row">
                        <time datetime="{{ $l->created_at->toIso8601String() }}">{{ $l->created_at->format('g:i A') }}</time>
                        <div>
                            <p><b>{{ $l->user_name ?: 'Not signed in' }}</b>
                                <span class="al-act {{ in_array($l->action, ['deleted', 'erased', 'refused'], true) ? 'is-bad' : '' }}">{{ $l->actionLabel() }}</span>
                                @unless (in_array($l->action, ['login', 'refused'], true)){{ Str::lower($l->subjectLabel()) }}:@endunless {{ $l->title }}
                                @if ($l->client && $l->subject !== 'client')<a href="{{ route('clients.show', $l->client_id) }}">{{ $l->client->name }}</a>@endif
                            </p>
                            @if ($l->action === 'updated')
                                @foreach ($l->changes ?? [] as $name => $c)
                                    <p class="al-change">{{ $field($name) }}: @if ($c[0] === \App\Services\ActivityRecorder::HIDDEN)changed (not shown)@else<del>{{ $show($c[0]) }}</del> <i class="fas fa-arrow-right" aria-label="to"></i> <ins>{{ $show($c[1]) }}</ins>@endif</p>
                                @endforeach
                            @elseif ($l->changes)
                                <details><summary>What was in it</summary>
                                    @foreach ($l->changes as $name => $c)<p class="al-change">{{ $field($name) }}: {{ $show($c[0] ?? $c[1]) }}</p>@endforeach
                                </details>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @empty
            <div class="al-card"><p class="al-none">{{ $filtered ? 'Nothing matches these filters.' : 'Nothing written down yet.' }}</p></div>
        @endforelse
        {{ $logs->links() }}
        @if ($since)<p class="al-muted">The log starts on {{ $since->format('d M Y') }}. Work the panel does by itself (scheduled tasks, router sync) is not in it.</p>@endif
    @endif
</div>

<style>
    .al-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .al-page h2{font-size:16px;font-weight:800;color:var(--navy);margin:20px 0 8px}.al-page p{margin:0}.al-muted{color:var(--muted);margin-top:12px!important}
    .al-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:12px;font-weight:600;background:#FFF4E5;color:#8A4A00;border:1px solid #FFD9A8}
    .al-filter{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(46%,150px),1fr));gap:10px;align-items:end;background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px;margin:0}
    .al-filter label{display:block;font-weight:600;margin:0;min-width:0}.al-filter label > *{display:block;width:100%;min-height:44px;margin-top:4px;padding:8px 10px;border:1px solid #C9CFDF;border-radius:10px;font-size:16px;color:var(--ink);background:#fff}
    .al-go{display:flex;gap:14px;align-items:center}.al-btn{min-height:44px;padding:0 22px;border:0;border-radius:10px;background:var(--brand);color:#fff;font-weight:800}
    .al-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:0 16px;overflow-wrap:anywhere}.al-none{padding:16px 0}
    .al-row{display:grid;grid-template-columns:76px minmax(0,1fr);gap:10px;padding:11px 0}.al-row + .al-row{border-top:1px solid var(--line)}
    .al-row time{color:var(--muted);font-variant-numeric:tabular-nums}.al-act{font-weight:600}.al-act.is-bad{color:#C9362D}
    .al-change{color:var(--muted);font-size:14px}.al-change ins{text-decoration:none;color:var(--ink);font-weight:600}.al-change i{font-size:10px}
    .al-row summary{cursor:pointer;color:#C21766;font-weight:600;width:fit-content}
</style>
@endsection

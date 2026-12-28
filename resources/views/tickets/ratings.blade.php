@extends('layouts.app')

@section('title', 'Ratings')

@section('content')
<div class="rt-page">
    <x-cv-hero title="Ratings" bn="ক্লায়েন্টের রেটিং" icon="fa-star" subtitle="What clients think of the work after a ticket is closed." />

    @if (!$ready)
        <div class="rt-card">Not ready yet: the ticket_ratings migration has to be run first.</div>
    @else
        <nav class="rt-tabs" aria-label="Period">
            @foreach ([30 => '30 days', 90 => '90 days', 365 => '1 year'] as $d => $label)
                <a href="{{ route('tickets.ratings', ['days' => $d]) }}" @if ($days === $d) class="is-on" aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <section class="rt-card">
            @if ($r['count'])
                <p class="rt-big">{{ $r['average'] }} <span aria-hidden="true">★</span></p>
                <p class="rt-muted">{{ $r['count'] }} {{ Str::plural('client', $r['count']) }} answered.</p>
                <ul class="rt-bars">
                    @foreach ($r['stars'] as $n => $count)
                        <li><span>{{ $n }} ★</span><i><b style="width:{{ round($count / $r['count'] * 100) }}%"></b></i><span>{{ $count }}</span></li>
                    @endforeach
                </ul>
            @else
                <p>No ratings in this period yet. Clients get the link in the "solved" SMS and in their portal.</p>
            @endif
        </section>

        @if ($r['people']->isNotEmpty())
        <section class="rt-card">
            <h2>By technician</h2>
            <table class="rt-table">
                <thead><tr><th>Technician</th><th>Stars</th><th>Ratings</th><th>1 or 2 stars</th><th>Closed tickets</th></tr></thead>
                <tbody>
                @foreach ($r['people'] as $p)
                    <tr><td>{{ $p['name'] }}</td><td>{{ $p['average'] !== null ? $p['average'] . ' ★' : 'None yet' }}</td><td>{{ $p['rated'] }}</td><td>{{ $p['low'] }}</td><td>{{ $p['closed'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
        @endif

        @if ($r['latest']->isNotEmpty())
        <section class="rt-card">
            <h2>Latest</h2>
            @foreach ($r['latest'] as $x)
                <div class="rt-one {{ $x->stars <= 2 ? 'is-low' : '' }}">
                    <b>{{ $x->stars }} ★</b>
                    <div>
                        <strong>@if ($x->client)@can('clients.view')<a href="{{ route('clients.show', $x->client_id) }}">{{ $x->client->name }}</a>@else{{ $x->client->name }}@endcan @endif</strong>
                        <span class="rt-muted">ticket #{{ $x->ticket_id }}@if ($x->ticket), {{ $x->ticket->isNewConnection() ? 'New connection' : $x->ticket->typeName() }}@endif @if ($x->technician), {{ $x->technician->name }}@endif, {{ $x->rated_at->format('d M') }}</span>
                        @if ($x->comment)<p>{{ $x->comment }}</p>@endif
                    </div>
                </div>
            @endforeach
        </section>
        @endif
    @endif
</div>
<style>
    .rt-page{max-width:900px;color:var(--cv-ink)}.rt-page p{margin:0}.rt-muted{color:var(--cv-muted)}
    .rt-card{background:#fff;border:1px solid var(--cv-line);border-radius:16px;padding:18px 20px;margin-bottom:14px;overflow-wrap:anywhere}
    .rt-card h2{font-size:17px;font-weight:800;margin:0 0 12px;color:var(--cv-ink)}
    .rt-tabs{display:flex;gap:8px;margin-bottom:14px}
    .rt-tabs a{padding:10px 16px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink);text-decoration:none!important}
    .rt-tabs a.is-on{border-color:var(--cv-brand);box-shadow:inset 0 0 0 1px var(--cv-brand)}
    .rt-big{font-size:38px;font-weight:800;line-height:1.1}.rt-big span{color:#F2A20C}
    .rt-bars{list-style:none;margin:14px 0 0;padding:0;max-width:420px}
    .rt-bars li{display:flex;align-items:center;gap:10px;margin-bottom:6px;font-weight:600}.rt-bars li > span{min-width:34px}
    .rt-bars i{flex:1;height:10px;border-radius:5px;background:#EEF1F7;overflow:hidden}.rt-bars i b{display:block;height:100%;background:#F2A20C;border-radius:5px}
    .rt-table{width:100%}.rt-table th{font-size:13px;color:var(--cv-muted);font-weight:600;text-align:left;padding:6px 8px}.rt-table td{padding:10px 8px;border-top:1px solid var(--cv-line);font-weight:600}
    .rt-one{display:flex;gap:14px;padding:12px 0;border-top:1px solid var(--cv-line)}.rt-one:first-of-type{border-top:0}
    .rt-one > b{flex:none;width:44px;font-size:17px}.rt-one.is-low > b{color:#B4232C}.rt-one a{color:inherit}
</style>
@endsection

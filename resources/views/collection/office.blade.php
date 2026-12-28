@extends('layouts.app')

@section('title', 'Field collection')

@section('content')
@php $tk = fn ($v) => ($v < 0 ? '-' : '') . '৳' . \App\Services\PaymentGuide::money(abs((float) $v)); @endphp
<div class="fc-page">
    <x-cv-hero title="Field collection" bn="মাঠের কালেকশন" icon="fa-motorcycle"
        subtitle="Cash the collectors took from clients. It is in the office cash box only after you take it over here." />

    @if (session('fc_ok'))<div class="fc-flash" role="status">{{ session('fc_ok') }}</div>@endif
    @if (session('fc_bad'))<div class="fc-flash is-bad" role="alert">{{ session('fc_bad') }}</div>@endif
    @if ($errors->any())<div class="fc-flash is-bad" role="alert">{{ $errors->first() }}</div>@endif

    @if (!$ready)
        <div class="fc-flash is-bad" role="alert">Not ready yet: the field collection migration has to be run first.</div>
    @else
        <nav class="fc-tabs" aria-label="Pages">
            <a href="{{ route('field-collection.index') }}" class="is-on" aria-current="page">Cash</a>
            <a href="{{ route('field-collection.clients') }}">Who collects where</a>
        </nav>

        @if ($people->isEmpty())
            <div class="fc-card">
                <h2>No collector yet</h2>
                <p>1. An admin makes an account with the role "Collector" on @can('users.manage')<a href="{{ route('users.index') }}">Users & roles</a>@else Users & roles @endcan.<br>2. Give them their clients under "Who collects where".<br>3. They sign in on their phone and see whom to visit.</p>
            </div>
        @elseif ($free)
            <p class="fc-card">{{ $free }} {{ Str::plural('client', $free) }} with unpaid bills {{ $free === 1 ? 'has' : 'have' }} no collector. <a href="{{ route('field-collection.clients', ['who' => 'none', 'due' => 1]) }}">Give them to somebody</a></p>
        @endif

        @foreach ($people as $p)
            <section class="fc-card">
                <h2>{{ $p['user']->name }}</h2>
                <dl>
                    <div class="fc-hand"><dt>Cash in hand</dt><dd>{{ $tk($p['hand']) }}</dd></div>
                    <div><dt>Collected today</dt><dd>{{ $tk($p['today']) }} <small>({{ $p['today_n'] }})</small></dd></div>
                    <div><dt>This month</dt><dd>{{ $tk($p['month']) }}</dd></div>
                    <div><dt>Clients</dt><dd><a href="{{ route('field-collection.clients', ['who' => $p['user']->id]) }}">{{ $p['clients'] }}</a></dd></div>
                    <div><dt>Still to collect</dt><dd>{{ $tk($p['due']) }}</dd></div>
                    <div><dt>Last handed in</dt><dd>{{ $p['last'] ? \Carbon\Carbon::parse($p['last'])->format('d M, h:i A') : 'Never' }}</dd></div>
                </dl>
                @if ($p['hand'] < 0)
                    <p class="fc-muted">Below zero: a payment was deleted or corrected after its cash was handed in.</p>
                @elseif ($p['hand'] > 0 && $p['user']->id !== $me->id)
                    <form method="POST" action="{{ route('field-collection.receive', $p['user']->id) }}" class="fc-form" data-take="{{ $p['user']->name }}">
                        @csrf
                        <label>Cash counted<input type="number" name="amount" value="{{ $p['hand'] }}" min="1" max="{{ $p['hand'] }}" step="0.01" inputmode="decimal" required></label>
                        <label class="is-wide">Note<input type="text" name="note" maxlength="255"></label>
                        <button class="fc-btn is-main">Take over</button>
                    </form>
                @endif
            </section>
        @endforeach

        @if ($handovers->isNotEmpty())
        <section class="fc-card">
            <h2>Handed in</h2>
            <ul class="fc-lines">
                @foreach ($handovers as $h)
                    <li><span>{{ optional($h->user)->name ?? 'Deleted user' }}<small>{{ $h->created_at->format('d M, h:i A') }}, to {{ optional($h->receiver)->name ?? 'unknown' }}@if ($h->note). {{ $h->note }}@endif</small>
                        @if ($me->isPanelAdmin())<form method="POST" action="{{ route('field-collection.undo', $h->id) }}" onsubmit="return confirm('Undo? The cash is then with the collector again.')">@csrf @method('DELETE')<button class="fc-undo">Undo</button></form>@endif</span><b>{{ $tk($h->amount) }}</b></li>
                @endforeach
            </ul>
        </section>
        @endif
        @if ($visits->isNotEmpty())
        <section class="fc-card">
            <h2>Latest collections</h2>
            <ul class="fc-lines">
                @foreach ($visits as $v)<li><span>@if ($v->client)@can('clients.view')<a href="{{ route('clients.show', $v->client_id) }}">{{ $v->client->name }}</a>@else{{ $v->client->name }}@endcan @else Deleted client @endif<small>{{ $v->created_at->format('d M, h:i A') }}, {{ optional($v->user)->name ?? 'Deleted user' }}</small></span><b>{{ $tk($v->amount) }}</b></li>@endforeach
            </ul>
        </section>
        @endif
    @endif
</div>
@include('collection._styles')
<script>
document.querySelectorAll('[data-take]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (!confirm('You counted ৳' + f.elements.amount.value + ' from ' + f.dataset.take + '?')) { e.preventDefault(); return; }
        f.querySelector('button').disabled = true;
    });
});
</script>
@endsection

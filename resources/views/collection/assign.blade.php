@extends('layouts.app')

@section('title', 'Who collects where')

@section('content')
@php $tk = fn ($v) => '৳' . \App\Services\PaymentGuide::money((float) $v); @endphp
<div class="fc-page">
    <x-cv-hero title="Who collects where" bn="কে কোথায় তুলবে" icon="fa-map-signs" subtitle="Find clients by address, tick them, and give them to a collector." />

    @if (session('fc_ok'))<div class="fc-flash" role="status">{{ session('fc_ok') }}</div>@endif
    @if ($errors->any())<div class="fc-flash is-bad" role="alert">{{ $errors->first() }}</div>@endif

    <nav class="fc-tabs" aria-label="Pages">
        <a href="{{ route('field-collection.index') }}">Cash</a>
        <a href="{{ route('field-collection.clients') }}" class="is-on" aria-current="page">Who collects where</a>
    </nav>

    <form method="GET" action="{{ route('field-collection.clients') }}" class="fc-card fc-form">
        <label class="is-wide">Address, name, ID or phone<input type="search" name="q" value="{{ $f['q'] }}" maxlength="100"></label>
        @if ($areas->isNotEmpty())<label>Area<select name="area"><option value="">All</option>@foreach ($areas as $a)<option @if ($f['area'] === $a) selected @endif>{{ $a }}</option>@endforeach</select></label>@endif
        @if ($isps->count() > 1)<label>ISP<select name="isp"><option value="">All</option>@foreach ($isps as $i)<option value="{{ $i }}" @if ($f['isp'] === $i) selected @endif>{{ isp_name($i, ucfirst($i)) }}</option>@endforeach</select></label>@endif
        <label>Collector<select name="who"><option value="">All</option><option value="none" @if ($f['who'] === 'none') selected @endif>Nobody</option>@foreach ($people as $p)<option value="{{ $p->id }}" @if ($f['who'] === (string) $p->id) selected @endif>{{ $p->name }}</option>@endforeach</select></label>
        <label class="fc-check"><input type="checkbox" name="due" value="1" @if ($f['due']) checked @endif> Only with unpaid bills</label>
        <button class="fc-btn">Show</button>
    </form>

    @if ($rows->isEmpty())
        <p class="fc-card">No client matches.</p>
    @else
    <form method="POST" action="{{ route('field-collection.assign') }}" id="fcAssign">
        @csrf
        @foreach (array_filter($f) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="fc-card fc-form">
            <label class="fc-check"><input type="checkbox" id="fcPage"> This page ({{ $rows->count() }})</label>
            @if ($rows->hasPages())<label class="fc-check"><input type="checkbox" name="all" value="1" id="fcAll"> All {{ $rows->total() }} found</label>@endif
            <label class="is-wide">Give to<select name="to" required><option value="">Pick a collector</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach<option value="none">Nobody (take away)</option></select></label>
            <button class="fc-btn is-main">Save</button>
            @if ($people->isEmpty())<p class="fc-muted">No collector yet: make an account with the role "Collector" first.</p>@endif
        </div>
        <div class="fc-card">
            @foreach ($rows as $c)
                <label class="fc-pick"><input type="checkbox" name="ids[]" value="{{ $c->id }}"><span><b>{{ $c->name }}</b><small>{{ $c->username }}, {{ $c->contact }}</small><small>{{ $c->address ?: 'No address' }}</small></span><em>{{ $c->due > 0 ? $tk($c->due) : '' }}<small>{{ $c->collector_id ? ($names[$c->collector_id] ?? 'Deleted user') : 'Nobody' }}</small></em></label>
            @endforeach
        </div>
    </form>
    {{ $rows->links() }}
    @endif
</div>
@include('collection._styles')
<script>
(function () {
    var form = document.getElementById('fcAssign');
    if (!form) return;
    var boxes = form.querySelectorAll('[name="ids[]"]'), page = document.getElementById('fcPage'), all = document.getElementById('fcAll');
    page.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = page.checked; }); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; b.disabled = all.checked; }); page.disabled = all.checked; });
    form.addEventListener('submit', function (e) {
        var n = all && all.checked ? {{ $rows->total() }} : form.querySelectorAll('[name="ids[]"]:checked').length;
        if (!n) { e.preventDefault(); alert('Tick the clients first.'); return; }
        if (!confirm(n + (n === 1 ? ' client: ' : ' clients: ') + form.elements.to.selectedOptions[0].text + '?')) e.preventDefault();
    });
})();
</script>
@endsection

@extends('layouts.app')

@section('title', 'Call list')

@section('content')
@php
    $tk = fn ($v) => '৳' . bdtFormat((float) $v, 0);
    $tomorrow = now()->addDay()->toDateString();
    $keep = array_filter(['isp' => $isp]);
@endphp
<div class="cl-page">
    <x-cv-hero title="Call list" bn="বকেয়া কল লিস্ট" icon="fa-phone"
        subtitle="Clients with unpaid bills, one row each. Call, write down what they said, and they come back on that day." />

    @if (session('cl_ok'))<div class="cl-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('cl_ok') }}</div>@endif
    @if ($errors->any())<div class="cl-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>@endif

    @if (!$ready)
        <div class="cl-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> Not ready yet: the bill_followups migration has to be run first.</div>
    @else
        <nav class="cl-tabs" aria-label="Lists">
            @foreach ($tabs as $key => $t)
                <a href="{{ route('due-bills.call-list', ['list' => $key] + $keep) }}" class="{{ $tab === $key ? 'is-on' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                    <b>{{ $t['label'] }}</b><span>{{ $t['count'] }} {{ Str::plural('client', $t['count']) }}, {{ $tk($t['due']) }}</span>
                </a>
            @endforeach
        </nav>

        <div class="cl-tools">
            <input type="search" id="clSearch" placeholder="Name, ID, phone or address" aria-label="Search this list">
            @if ($isps->count() > 1)
                <form method="GET" action="{{ route('due-bills.call-list') }}">
                    <input type="hidden" name="list" value="{{ $tab }}">
                    <select name="isp" aria-label="ISP" onchange="this.form.submit()">
                        <option value="">All ISPs</option>
                        @foreach ($isps as $code)<option value="{{ $code }}" {{ $isp === $code ? 'selected' : '' }}>{{ isp_name($code, ucfirst($code)) }}</option>@endforeach
                    </select>
                </form>
            @endif
            <span class="cl-muted">{{ $called }} {{ Str::plural('client', $called) }} written down today</span>
        </div>

        @forelse ($rows as $r)
            @php $c = $r['client']; $phone = preg_replace('/[^\d+]/', '', (string) $c->contact); @endphp
            <article class="cl-row" data-find="{{ Str::lower($c->name . ' ' . $c->username . ' ' . $c->contact . ' ' . $c->address) }}">
                <div class="cl-who">
                    <h2>@can('clients.view')<a href="{{ route('clients.show', $c->id) }}">{{ $c->name }}</a>@else{{ $c->name }}@endcan <small>{{ $c->username }}</small></h2>
                    <p class="cl-muted">{{ $c->address ?: 'No address' }}</p>
                    <p>
                        {{ $r['bills']->map(fn ($b) => \Carbon\Carbon::create($b->year, $b->month, 1)->format('M'))->implode(', ') }}
                        <span class="{{ $r['overdue'] ? 'cl-bad' : 'cl-muted' }}">{{ $r['overdue'] ? $r['overdue'] . ' ' . Str::plural('day', $r['overdue']) . ' late' : 'due ' . optional($r['due_on'])->format('d M') }}</span>
                        @if ($c->closed_at)<span class="cl-bad">Closed client</span>@elseif ($c->status !== 'Active')<span class="cl-muted">{{ $c->status }}</span>@endif
                    </p>
                    @if ($r['call'])
                        <p class="cl-said {{ $r['broken'] ? 'cl-bad' : '' }}">
                            {{ $r['broken'] ? 'Promised to pay ' . $r['call']->next_on->format('d M') . ', not paid' : $r['call']->label() . ', ' . ($r['call']->result === 'promised' ? '' : 'call again ') . $r['call']->next_on->format('d M') }}@if ($r['call']->note): {{ $r['call']->note }}@endif
                        </p>
                    @endif
                    @if ($r['reminded_at'])<p class="cl-muted">Reminder SMS {{ $r['reminded_at']->format('d M') }}</p>@endif
                </div>
                <strong class="cl-due">{{ $tk($r['due']) }}</strong>
                <div class="cl-acts">
                    @if ($phone)<a class="cl-btn is-call" href="tel:{{ $phone }}"><i class="fas fa-phone"></i> {{ $c->contact }}</a>@endif
                    <button type="button" class="cl-btn" data-collect="{{ $r['bills']->first()->id }}"><i class="fas fa-hand-holding-usd"></i> Collect</button>
                    <button type="button" class="cl-btn" data-remind="{{ route('due-bills.send-reminder', $r['bills']->last()->id) }}" data-name="{{ $c->name }}"><i class="fas fa-sms"></i> Reminder SMS</button>
                </div>
                <details class="cl-write">
                    <summary><i class="fas fa-pen"></i> Write down what they said</summary>
                    <form method="POST" action="{{ route('due-bills.call-list.store', $c->id) }}">
                        @csrf
                        <input type="hidden" name="list" value="{{ $tab }}">@if ($isp)<input type="hidden" name="isp" value="{{ $isp }}">@endif
                        <label>Answer<select name="result" required>@foreach (\App\Models\BillFollowup::RESULTS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                        <label>Pays on / call again on<input type="date" name="next_on" value="{{ $tomorrow }}" min="{{ now()->toDateString() }}" max="{{ now()->addDays(90)->toDateString() }}" required></label>
                        <label class="is-wide">Note<input type="text" name="note" maxlength="255"></label>
                        <button type="submit" class="cl-btn is-main">Save</button>
                    </form>
                    @foreach ($r['history'] as $h)
                        <p class="cl-muted">{{ $h->created_at->format('d M, g:i A') }}, {{ optional($h->user)->name ?? 'unknown' }}: {{ $h->label() }}, {{ $h->next_on->format('d M') }}{{ $h->note ? ' (' . $h->note . ')' : '' }}</p>
                    @endforeach
                </details>
            </article>
        @empty
            <p class="cl-row">{{ $tab === 'today' ? 'Nobody to call today.' : 'Nobody on this list.' }}</p>
        @endforelse
        <p class="cl-row" id="clNone" hidden>No client on this list matches.</p>
    @endif
</div>
@if ($ready) @include('due_bills.partials.collect_modal') @endif

<style>
    .cl-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .cl-page p{margin:0}.cl-muted,.cl-page small{color:var(--muted);font-weight:500}.cl-bad{color:#C9362D;font-weight:600}
    .cl-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:12px;font-weight:600;background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5;overflow-wrap:anywhere}
    .cl-flash.is-bad{background:#FFF4E5;color:#8A4A00;border-color:#FFD9A8}
    .cl-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:12px}
    .cl-tabs a{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;color:var(--ink);text-decoration:none!important}
    .cl-tabs a.is-on{border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}.cl-tabs b,.cl-tabs span{display:block}.cl-tabs span{color:var(--muted);font-size:13px}
    .cl-tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px}.cl-tools form{margin:0}.cl-tools input[type=search]{flex:1 1 220px;max-width:380px}
    .cl-page input:not([type=hidden]),.cl-page select{min-height:44px;padding:8px 12px;border:1px solid #C9CFDF;border-radius:10px;font-size:16px;color:var(--ink);background:#fff}
    .cl-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px 16px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px;margin-bottom:10px!important;overflow-wrap:anywhere}
    .cl-row[hidden]{display:none}.cl-row.is-done{background:#E8F8F0;border-color:#BFEBD5}.cl-row h2{font-size:16px;font-weight:800;margin:0;color:var(--navy)}.cl-row h2 a{color:inherit}
    .cl-due{font-size:20px;color:var(--navy);font-variant-numeric:tabular-nums}
    .cl-said{font-weight:600}.cl-acts,.cl-write{grid-column:1/-1}.cl-acts{display:flex;flex-wrap:wrap;gap:8px}
    .cl-btn{display:inline-flex;gap:8px;align-items:center;justify-content:center;min-height:44px;padding:0 14px;border-radius:10px;border:1px solid #C9CFDF;background:#fff;font-weight:700;color:var(--navy)!important;text-decoration:none!important}
    .cl-btn.is-call{border-color:#0E7A4D;color:#0E7A4D!important}.cl-btn.is-main{background:var(--brand);border-color:var(--brand);color:#fff!important}
    .cl-write summary{cursor:pointer;font-weight:700;color:#C21766;min-height:32px;list-style:none;width:fit-content}.cl-write summary::-webkit-details-marker{display:none}
    .cl-write form{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px;align-items:end;margin:8px 0}
    .cl-write label{display:block;font-weight:600;margin:0}.cl-write label > *{display:block;width:100%;margin-top:4px}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var search = document.getElementById('clSearch');
    if (!search) return;
    var rows = document.querySelectorAll('article.cl-row');
    search.addEventListener('input', function () {
        var words = search.value.toLowerCase().trim().split(/\s+/), shown = 0;
        rows.forEach(function (r) {
            r.hidden = !words.every(function (w) { return r.dataset.find.indexOf(w) !== -1; });
            if (!r.hidden) shown++;
        });
        document.getElementById('clNone').hidden = shown > 0 || !rows.length;
    });
    document.addEventListener('click', function (e) {
        var collect = e.target.closest('[data-collect]'), remind = e.target.closest('[data-remind]');
        if (collect) {
            DbCollect.open(collect.dataset.collect, function () {
                // no reload: the dialog still offers to print the receipt
                collect.disabled = true; collect.textContent = 'Payment saved';
                collect.closest('.cl-row').classList.add('is-done');
            });
        }
        if (remind && confirm('Send a reminder SMS to ' + remind.dataset.name + '?')) {
            remind.disabled = true;
            fetch(remind.dataset.remind, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) { remind.textContent = d.success ? 'SMS sent' : 'Not sent'; if (!d.success) { remind.disabled = false; alert(d.message || 'The reminder was not sent.'); } })
                .catch(function () { remind.disabled = false; alert('The reminder was not sent. Try again.'); });
        }
    });
});
</script>
@endsection

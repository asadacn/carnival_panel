@extends('layouts.app')

@section('title', 'Cash closing')

@section('content')
@php
    $tk = fn ($v) => ($v < 0 ? '−' : '') . '৳' . bdtFormat(abs((float) $v));
    $diff = fn ($v) => $v == 0 ? 'Matches' : $tk(abs($v)) . ($v < 0 ? ' short' : ' over');
@endphp
<div class="cc-page">
    <x-cv-hero title="Cash closing" bn="ক্যাশ ক্লোজিং" icon="fa-cash-register"
        subtitle="Count the cash box at the end of the day and check it against the cash entries in the panel." />

    @if (session('cc_ok'))<div class="cc-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('cc_ok') }}</div>@endif
    @if ($errors->any())<div class="cc-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>@endif

    @if (!$ready)
        <div class="cc-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> Not ready yet: the cash_closings migration has to be run first.</div>
    @elseif (!$last)
        <div class="cc-card">
            <h2>Start the cash box</h2>
            @if ($isAdmin)
                <p class="cc-muted">Count the cash in the box once. From that day on, the panel works out what should be in it.</p>
                <form method="POST" action="{{ route('cash-closing.start') }}" class="cc-form">
                    @csrf
                    <label>First day to count<input type="date" name="day" value="{{ old('day', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></label>
                    <label>Cash in the box at the start of that day (৳)<input type="number" name="cash" value="{{ old('cash') }}" min="0" step="0.01" inputmode="decimal" required></label>
                    <button type="submit" class="cc-btn">Start</button>
                </form>
            @else
                <p class="cc-muted">An admin has to enter the starting cash first.</p>
            @endif
        </div>
    @elseif (!$position)
        <div class="cc-card">
            <h2>Today is closed</h2>
            <p>{{ $tk($last->left()) }} stayed in the box. The next closing starts from {{ $last->closed_on->copy()->addDay()->format('d M Y') }}.</p>
            @if ($late != 0)<p class="cc-bad">Entries of closed days have changed by {{ $tk($late) }} since. This goes into the next closing.</p>@endif
        </div>
    @else
        @php $p = $position; $oneDay = $p['from']->isSameDay($p['until']); @endphp
        <div class="cc-grid">
            <div class="cc-card">
                <h2>{{ $oneDay ? $p['until']->format('d M Y') : $p['from']->format('d M') . ' to ' . $p['until']->format('d M Y') }}</h2>
                <form method="GET" action="{{ route('cash-closing.index') }}" class="cc-until">
                    <label>Count up to the end of<input type="date" name="until" value="{{ $until->toDateString() }}" min="{{ $p['from']->toDateString() }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()"></label>
                </form>
                <dl class="cc-lines">
                    <div><dt>In the box before</dt><dd>{{ $tk($p['opening']) }}</dd></div>
                    @foreach ($p['in'] as $l)<div><dt>{{ $l['label'] }} <small>{{ $l['count'] }}</small></dt><dd>+ {{ $tk($l['amount']) }}</dd></div>@endforeach
                    @foreach ($p['out'] as $l)<div><dt>{{ $l['label'] }} <small>{{ $l['count'] }}</small></dt><dd>− {{ $tk($l['amount']) }}</dd></div>@endforeach
                    @if ($p['late'] != 0)<div class="cc-bad"><dt>Changes in days already closed</dt><dd>{{ $tk($p['late']) }}</dd></div>@endif
                    <div class="cc-total"><dt>Should be in the box</dt><dd>{{ $tk($p['expected']) }}</dd></div>
                </dl>
                <p class="cc-muted">bKash, Nagad, bank and other: {{ $tk($p['online']) }}. That money is not in the box.</p>
                @if ($onRoad > 0)<p class="cc-muted">Collectors still hold {{ $tk($onRoad) }}. Take it over on <a href="{{ route('field-collection.index') }}">Field collection</a> before you count.</p>@endif
            </div>

            <div class="cc-card">
                <h2>Count the cash</h2>
                <form method="POST" action="{{ route('cash-closing.store') }}" class="cc-form" id="ccForm" data-expected="{{ $p['expected'] }}">
                    @csrf
                    <input type="hidden" name="closed_on" value="{{ $until->toDateString() }}">
                    <input type="hidden" name="last_id" value="{{ $last->id }}">
                    <label>Cash counted (৳)<input type="number" name="counted" value="{{ old('counted') }}" min="0" step="0.01" inputmode="decimal" required></label>
                    <p class="cc-diff" id="ccDiff" aria-live="polite"></p>
                    <label>Note <small>needed when the cash does not match</small><input type="text" name="note" value="{{ old('note') }}" maxlength="500"></label>
                    <div class="cc-two">
                        <label>Handed over (৳) <small>owner, bank</small><input type="number" name="handed_over" value="{{ old('handed_over') }}" min="0" step="0.01" inputmode="decimal"></label>
                        <label>To whom<input type="text" name="handed_to" value="{{ old('handed_to') }}" maxlength="120"></label>
                    </div>
                    <div class="cc-two">
                        <label>Other cash put in (৳) <small>not entered in the panel</small><input type="number" name="other_in" value="{{ old('other_in') }}" min="0" step="0.01" inputmode="decimal"></label>
                        <label>Where it came from<input type="text" name="other_note" value="{{ old('other_note') }}" maxlength="255"></label>
                    </div>
                    <button type="submit" class="cc-btn">Close {{ $until->format('d M') }}</button>
                </form>
            </div>
        </div>

        @if ($p['people'])
            <div class="cc-card">
                <h2>Cash by person</h2>
                <dl class="cc-lines">
                    @foreach ($p['people'] as $who)<div><dt>{{ $who['name'] }}</dt><dd>+ {{ $tk($who['in']) }}@if ($who['out'] > 0) <span class="cc-muted">− {{ $tk($who['out']) }}</span>@endif</dd></div>@endforeach
                </dl>
            </div>
        @endif
    @endif

    @if ($closings)
        <h2 id="history">Past closings</h2>
        <div class="cc-card cc-list">
            @foreach ($closings as $c)
                <details>
                    <summary>
                        <b>{{ $c->is_start ? 'Start' : $c->closed_on->format('d M Y') }}</b>
                        <span>{{ $tk($c->counted) }}</span>
                        <span class="{{ $c->difference == 0 ? 'cc-ok' : 'cc-bad' }}">{{ $c->is_start ? 'Cash at the start' : $diff($c->difference) }}</span>
                    </summary>
                    <dl class="cc-lines">
                        @unless ($c->is_start)
                            <div><dt>In the box before</dt><dd>{{ $tk($c->opening) }}</dd></div>
                            @foreach ($c->details['in'] ?? [] as $l)<div><dt>{{ $l['label'] }} <small>{{ $l['count'] }}</small></dt><dd>+ {{ $tk($l['amount']) }}</dd></div>@endforeach
                            @foreach ($c->details['out'] ?? [] as $l)<div><dt>{{ $l['label'] }} <small>{{ $l['count'] }}</small></dt><dd>− {{ $tk($l['amount']) }}</dd></div>@endforeach
                            @if ($c->late_changes != 0)<div class="cc-bad"><dt>Changes in days already closed</dt><dd>{{ $tk($c->late_changes) }}</dd></div>@endif
                            @if ($c->other_in > 0)<div><dt>Other cash: {{ $c->other_note }}</dt><dd>+ {{ $tk($c->other_in) }}</dd></div>@endif
                            <div class="cc-total"><dt>Should be in the box</dt><dd>{{ $tk($c->expected) }}</dd></div>
                            @if ($c->handed_over > 0)<div><dt>Handed over{{ $c->handed_to ? ' to ' . $c->handed_to : '' }}</dt><dd>− {{ $tk($c->handed_over) }}</dd></div>@endif
                        @endunless
                        <div><dt>Left in the box</dt><dd>{{ $tk($c->left()) }}</dd></div>
                    </dl>
                    @if ($c->note)<p>{{ $c->note }}</p>@endif
                    <p class="cc-muted">By {{ optional($c->closer)->name ?? 'unknown' }}, {{ $c->created_at->format('d M Y, g:i A') }}</p>
                    @if ($isAdmin && $c->id === $last->id)
                        <form method="POST" action="{{ route('cash-closing.destroy', $c) }}" onsubmit="return confirm('Undo this closing? The numbers typed in it are lost.')">
                            @csrf @method('DELETE')<button type="submit" class="cc-undo">Undo this closing</button>
                        </form>
                    @endif
                </details>
            @endforeach
        </div>
        {{ $closings->links() }}
    @endif
</div>

<style>
    .cc-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .cc-page h2{font-size:17px;font-weight:800;color:var(--navy);margin:0 0 10px}.cc-page > h2{margin-top:22px}
    .cc-page p{margin:0 0 8px}.cc-page form{margin:0}.cc-muted,.cc-page small{color:var(--muted);font-weight:500}
    .cc-ok{color:#0E7A4D}.cc-bad{color:#C9362D}
    .cc-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:12px;font-weight:600;background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5;overflow-wrap:anywhere}
    .cc-flash.is-bad{background:#FFF4E5;color:#8A4A00;border-color:#FFD9A8}
    .cc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:14px;align-items:start}
    .cc-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px;margin-bottom:14px;overflow-wrap:anywhere;min-width:0}
    .cc-lines{margin:0 0 10px}.cc-lines > div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid var(--line)}
    .cc-lines dt{font-weight:500}.cc-lines dd{margin:0;font-weight:700;white-space:nowrap;font-variant-numeric:tabular-nums}
    .cc-lines .cc-total{border-bottom:0;font-size:18px;color:var(--navy)}.cc-total dt{font-weight:800}
    .cc-page label{display:block;font-weight:600;margin:0 0 12px}
    .cc-page label input{display:block;width:100%;min-height:44px;margin-top:4px;padding:8px 12px;border:1px solid #C9CFDF;border-radius:10px;font-size:16px;color:var(--ink);background:#fff}
    .cc-page label input:focus{outline:2px solid var(--brand);outline-offset:1px}
    .cc-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr));gap:0 12px;align-items:end}
    .cc-diff{font-weight:700;min-height:22px}
    .cc-btn{min-height:46px;padding:0 22px;border:0;border-radius:12px;background:var(--brand);color:#fff;font-weight:800}
    .cc-undo{min-height:40px;padding:0 14px;border:1px solid var(--line);border-radius:10px;background:#fff;color:#C9362D;font-weight:700}
    .cc-list{padding:0 16px}.cc-list details + details{border-top:1px solid var(--line)}
    .cc-list summary{display:grid;grid-template-columns:1.1fr 1fr 1fr;gap:10px;align-items:center;min-height:48px;cursor:pointer;list-style:none}
    .cc-list summary::-webkit-details-marker{display:none}.cc-list summary span{text-align:right;font-weight:600}
    .cc-list details[open]{padding-bottom:14px}
</style>
<script>
(function () {
    var form = document.getElementById('ccForm');
    if (!form) return;
    var out = document.getElementById('ccDiff');
    function show() {
        if (form.counted.value === '') { out.textContent = ''; form.note.required = false; return; }
        var d = Math.round((parseFloat(form.counted.value || 0) - parseFloat(form.dataset.expected) - parseFloat(form.other_in.value || 0)) * 100) / 100;
        out.textContent = d === 0 ? 'Matches' : '৳' + Math.abs(d).toFixed(2) + (d < 0 ? ' short' : ' over');
        out.className = 'cc-diff ' + (d === 0 ? 'cc-ok' : 'cc-bad');
        form.note.required = d !== 0;
    }
    form.addEventListener('input', show);
    form.addEventListener('submit', function () { form.querySelector('button').disabled = true; });
    show();
})();
</script>
@endsection

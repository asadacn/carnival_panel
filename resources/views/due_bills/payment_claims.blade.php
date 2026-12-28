@extends('layouts.app')

@section('title', 'TrxID check')

@section('content')
@php
    $tk = fn ($v) => '৳' . \App\Services\PaymentGuide::money((float) $v);
    $tabs = ['pending' => 'To check', 'approved' => 'Approved', 'rejected' => 'Rejected'];
@endphp
<div class="pc-page">
    <x-cv-hero title="TrxID check" bn="TrxID মিলানো" icon="fa-receipt"
        subtitle="Clients paid by bKash or Nagad and sent the TrxID. Find it in the app, then approve: the bill is paid by itself." />

    @if (session('pc_ok'))<div class="pc-flash" role="status">{{ session('pc_ok') }}</div>@endif
    @if (session('pc_bad'))<div class="pc-flash is-bad" role="alert">{{ session('pc_bad') }}</div>@endif
    @if ($errors->any())<div class="pc-flash is-bad" role="alert">{{ $errors->first() }}</div>@endif

    @if (!$ready)
        <div class="pc-flash is-bad" role="alert">Not ready yet: the payment_claims migration has to be run first.</div>
    @else
        <nav class="pc-tabs" aria-label="Lists">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('payment-claims.index', $key === 'pending' ? [] : ['list' => $key]) }}" @if ($tab === $key) class="is-on" aria-current="page" @endif>{{ $label }}@if ($key === 'pending') ({{ $waiting }})@endif</a>
            @endforeach
        </nav>

        @forelse ($rows as $c)
            @php $x = $extra[$c->id] ?? null; $client = $c->client; @endphp
            <article class="pc-row">
                <div>
                    <h2>@if ($client)@can('clients.view')<a href="{{ route('clients.show', $client->id) }}">{{ $client->name }}</a>@else{{ $client->name }}@endcan <small>{{ $client->username }}</small>@else Deleted client @endif</h2>
                    <p class="pc-muted">{{ optional($client)->contact }}@if ($client), {{ isp_name($client->isp_code, ucfirst((string) $client->isp_code)) }}@endif. Sent {{ $c->created_at->format('d M, h:i A') }}</p>
                </div>
                <dl>
                    <div><dt>{{ $c->methodLabel() }} TrxID</dt><dd class="pc-trx">{{ $c->trx_id }} <button type="button" class="pc-copy" data-copy="{{ $c->trx_id }}">Copy</button></dd></div>
                    <div><dt>Amount</dt><dd>{{ $tk($c->received_amount ?? $c->amount) }}</dd></div>
                    @if ($c->sender)<div><dt>Sent from</dt><dd>{{ $c->sender }}</dd></div>@endif
                    @if ($x)<div><dt>Owes now</dt><dd>{{ $tk($x['due']) }}</dd></div>@endif
                    @if ($c->decided_at)<div><dt>{{ $tabs[$c->status] }}</dt><dd>{{ $c->decided_at->format('d M, h:i A') }}@if ($c->decider), {{ $c->decider->name }}@endif</dd></div>@endif
                </dl>
                @if ($c->reason)<p class="pc-muted">{{ $c->reason }}</p>@endif
                @if ($x)
                    @if ($x['taken']->isNotEmpty())<p class="pc-warn">The same TrxID was given for {{ $x['taken']->implode(', ') }} too. Check whose payment it is.</p>@endif
                    @if ($x['mine']->isNotEmpty())<p class="pc-warn">Already in the books for this client: {{ $tk($x['mine']->sum('amount')) }}. Approving adds nothing, it only closes this.</p>@endif
                    <form method="POST" action="{{ route('payment-claims.approve', $c->id) }}" class="pc-act" data-once>
                        @csrf
                        <label>Amount received<input type="number" name="amount" value="{{ (float) $c->amount }}" min="1" step="0.01" inputmode="decimal" required></label>
                        <label class="pc-check"><input type="checkbox" name="sms" value="1" checked> SMS to the client</label>
                        <button class="pc-btn is-main">Approve</button>
                    </form>
                    <details>
                        <summary>Reject</summary>
                        <form method="POST" action="{{ route('payment-claims.reject', $c->id) }}" class="pc-act" data-once>
                            @csrf
                            <label>Why<select name="reason" required>@foreach (\App\Services\PaymentClaims::REASONS as $k => $r)<option value="{{ $k }}">{{ $r[0] }}</option>@endforeach<option value="other">Other, written here</option></select></label>
                            <label class="is-wide">Text for the client (only for "Other")<input type="text" name="note" maxlength="200"></label>
                            <label class="pc-check"><input type="checkbox" name="sms" value="1" checked> SMS to the client</label>
                            <button class="pc-btn">Reject</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p class="pc-row">{{ $tab === 'pending' ? 'Nothing to check.' : 'Nothing here yet.' }}</p>
        @endforelse
        {{ $rows->links() }}
    @endif
</div>
<style>
    .pc-page{max-width:900px;color:var(--cv-ink)}
    .pc-page p{margin:0}.pc-muted,.pc-page small{color:var(--cv-muted)}
    .pc-flash{padding:12px 16px;border-radius:13px;margin-bottom:14px;background:#EAF8F0;color:#137A3E;font-weight:600}
    .pc-flash.is-bad{background:#FFF1F0;color:#A12A1D}
    .pc-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
    .pc-tabs a{padding:10px 16px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:700;color:var(--cv-ink);text-decoration:none!important}
    .pc-tabs a.is-on{border-color:var(--cv-brand);box-shadow:inset 0 0 0 1px var(--cv-brand)}
    .pc-row{display:grid;gap:12px;background:#fff;border:1px solid var(--cv-line);border-radius:16px;padding:16px 18px;margin-bottom:12px!important;overflow-wrap:anywhere}
    .pc-row h2{font-size:17px;font-weight:800;margin:0;color:var(--cv-ink)}.pc-row h2 a{color:inherit}
    .pc-row dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:10px 18px;margin:0}
    .pc-row dt{font-weight:500;color:var(--cv-muted);font-size:13px}.pc-row dd{margin:0;font-weight:700;font-size:16px}
    .pc-copy{border:1px solid var(--cv-line);background:#fff;border-radius:8px;padding:3px 10px;font-size:13px;font-weight:700;color:var(--cv-ink)}
    .pc-warn{background:#FFF6E0;color:#6B4A00;border-radius:10px;padding:10px 13px;font-weight:600}
    .pc-act{display:flex;flex-wrap:wrap;gap:10px 16px;align-items:flex-end;margin:0}
    .pc-act label{margin:0;font-weight:600;color:var(--cv-ink)}.pc-act label.is-wide{flex:1 1 240px}
    .pc-act input:not([type=checkbox]),.pc-act select{display:block;width:100%;min-height:44px;margin-top:4px;padding:8px 12px;border:1px solid #C9CFDF;border-radius:10px;font-size:16px;background:#fff;color:var(--cv-ink)}
    .pc-act .pc-check{display:flex;align-items:center;gap:8px;min-height:44px}.pc-check input{width:20px;height:20px;accent-color:var(--cv-brand)}
    .pc-btn{min-height:44px;padding:0 22px;border-radius:11px;border:1px solid #C9CFDF;background:#fff;font-weight:700;color:var(--cv-ink)}
    .pc-btn.is-main{background:var(--cv-brand);border-color:var(--cv-brand);color:#fff}.pc-btn:disabled{opacity:.6}
    .pc-row summary{cursor:pointer;font-weight:700;color:var(--cv-muted);min-height:32px;width:fit-content}.pc-row details form{margin-top:8px}
</style>
<script>
document.querySelectorAll('.pc-page [data-once]').forEach(function (f) {
    f.addEventListener('submit', function () { f.querySelector('button').disabled = true; });
});
document.querySelectorAll('.pc-copy').forEach(function (b) {
    b.addEventListener('click', function () {
        if (navigator.clipboard) navigator.clipboard.writeText(b.dataset.copy).then(function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500); });
    });
});
</script>
@endsection

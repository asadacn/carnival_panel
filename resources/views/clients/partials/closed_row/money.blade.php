{{-- Money held for a closed client: security deposit (জামানত, to settle) and advance (অগ্রিম, to refund). --}}
@php
    $deposit = (float) ($client->deposit_total ?? 0);
    $advance = (float) ($client->advance_total ?? 0);
    $money   = function (float $v) {
        return fmod($v, 1) == 0 ? number_format($v, 0) : number_format($v, 2);
    };
    $who = 'data-id="' . e($client->id) . '" data-name="' . e($client->name) . '"';
@endphp
@if($deposit > 0 || $advance > 0)
    <div class="cx-money">
        @if($deposit > 0)
            <div class="cx-money-row">
                <span class="badge bg-warning text-dark">Deposit ৳{{ $money($deposit) }}</span>
                <button type="button" class="cx-btn cx-btn-warn" data-closed-action="settle-deposit" {!! $who !!} title="Refund, adjust or deduct the security deposit">Settle</button>
            </div>
        @endif
        @if($advance > 0)
            <div class="cx-money-row">
                <span class="badge bg-info">Advance ৳{{ $money($advance) }}</span>
                <button type="button" class="cx-btn cx-btn-info" data-closed-action="refund-advance" {!! $who !!} title="Refund the advance">Refund</button>
            </div>
        @endif
    </div>
@else
    <span class="cl-none">—</span>
@endif

{{-- "Total Due" cell of /clients: what the client owes, plus the advance (অগ্রিম) they hold so staff do not ask a prepaid client again. --}}
@php
    $due     = (float) ($client->due_total ?? 0);
    $advance = (float) ($client->advance_total ?? 0);
    $money   = function (float $v) {
        return fmod($v, 1) == 0 ? number_format($v, 0) : number_format($v, 2);
    };
@endphp
<div class="cl-due">
    @if($due > 0)
        <span class="cl-due-amt" title="Unpaid bills">৳ {{ $money($due) }}</span>
    @else
        <span class="cl-due-ok"><i class="fas fa-check"></i> Paid</span>
    @endif
    @if($advance > 0)
        <span class="cl-adv" title="Advance (অগ্রিম) held for this client">Adv ৳{{ $money($advance) }}</span>
    @endif
</div>

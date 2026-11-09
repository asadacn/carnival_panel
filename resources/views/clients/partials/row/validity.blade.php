{{-- "Validity" cell of /clients: the expiry date, coloured by how close it is. --}}
@php
    $exp  = $client->expiration ? \Illuminate\Support\Carbon::parse($client->expiration)->startOfDay() : null;
    $days = $exp ? (int) now()->startOfDay()->diffInDays($exp, false) : null;   // negative = already past

    // Today counts as expired, the same way the "Expired" filter reads it (expiry date before now).
    $state = $exp === null ? 'none' : ($days <= 0 ? 'expired' : ($days <= 3 ? 'soon' : 'ok'));

    if ($exp === null) {
        $when = '';
    } elseif ($days === 0) {
        $when = 'today';
    } elseif ($days === 1) {
        $when = 'tomorrow';
    } elseif ($days === -1) {
        $when = 'yesterday';
    } elseif (abs($days) <= 30) {
        $when = $days > 0 ? 'in ' . $days . ' days' : abs($days) . ' days ago';
    } else {
        $when = $exp->diffForHumans();   // "in 2 months" / "3 months ago"
    }
@endphp
@if($exp)
    <div class="cl-valid cl-valid-{{ $state }}" title="{{ $exp->format('d F Y') }}">
        <span class="cl-valid-date">{{ $exp->format('d-m-Y') }}</span>
        <span class="cl-valid-rel">{{ $when }}</span>
    </div>
@else
    <span class="cl-none">No expiry</span>
@endif

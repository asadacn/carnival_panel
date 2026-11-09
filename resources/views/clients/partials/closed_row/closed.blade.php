{{-- "Closed" cell: since when this client is on the closed list. --}}
@php
    $closed = $client->closed_at;
    $days   = \App\Services\ClosedClientsQuery::daysClosed($client);
@endphp
@if($closed)
    <div class="cx-closed" title="Closed on {{ $closed->format('d F Y, H:i') }}">
        <span class="cx-closed-date">{{ $closed->format('d-m-Y') }}</span>
        <span class="cx-closed-rel">{{ $days === 0 ? 'today' : ($days === 1 ? 'yesterday' : $days . ' days ago') }}</span>
    </div>
@else
    <span class="cl-none">—</span>
@endif

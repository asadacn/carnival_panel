{{-- "Status" cell of /clients. --}}
@php
    $status = (string) $client->status;
    $class  = ['Active' => 'cl-st-active', 'Expired' => 'cl-st-expired', 'Registered' => 'cl-st-registered'][$status] ?? 'cl-st-other';
@endphp
<span class="cl-status {{ $class }}">{{ $status !== '' ? $status : 'Unknown' }}</span>
@if($client->closed_at)
    <span class="cl-status cl-st-closed" title="In the closed list since {{ $client->closed_at->format('d-m-Y') }}">Closed</span>
@endif

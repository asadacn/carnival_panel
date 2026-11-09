{{-- Row actions of the Closed Clients table. Buttons carry escaped data-* attributes
     (clients/partials/closed_scripts.blade.php listens for [data-closed-action]); no inline onclick with a name in it. --}}
@php
    $id  = $client->id;
    $who = 'data-id="' . e($id) . '" data-name="' . e($client->name) . '" data-contact="' . e($client->contact) . '"';
@endphp
<div class="cl-actions btn-group btn-group-sm" role="group">
    <button type="button" class="btn cl-btn cx-restore" data-closed-action="restore" {!! $who !!} title="Take this client off the closed list">
        <i class="fas fa-user-check"></i><span class="cl-btn-text">Restore</span>
    </button>
    <button type="button" class="btn cl-btn cl-btn-more dropdown-toggle dropdown-toggle-split"
            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' data-fit-menu aria-expanded="false" title="More options">
        <span class="visually-hidden">More options</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end cl-menu shadow-lg border-0">
        <li><button type="button" class="dropdown-item" data-closed-action="copy-details" {!! $who !!}>
            <i class="fa fa-copy" style="color:#0891b2;"></i> Copy details for technician</button></li>
        <li><a class="dropdown-item" href="{{ route('tickets.live', ['client_id' => $id, 'client_name' => $client->name]) }}">
            <i class="fas fa-ticket-alt" style="color:#8b5cf6;"></i> Open ticket (pickup)</a></li>
        <li><a class="dropdown-item" href="{{ route('clients.edit', $id) }}">
            <i class="fa fa-edit" style="color:#d97706;"></i> Edit client</a></li>
        <li><a class="dropdown-item" href="{{ route('clients.show', $id) }}">
            <i class="fa fa-eye text-primary"></i> View profile</a></li>
    </ul>
</div>

{{-- Row actions of /clients.
     Everything that needs JavaScript is a <button data-row-action="..."> carrying escaped data-* attributes;
     clients/partials/list_scripts.blade.php listens for them. There is no inline onclick with a name pasted into
     a string any more, so a client called  O'Neil "Bob" <b>  can no longer break (or script) the row menu. --}}
@php
    $id           = $client->id;
    $commentCount = (int) ($client->comments_count ?? 0);
    // WhatsApp chat link: 01XXXXXXXXX / +8801XXXXXXXXX -> wa.me/8801XXXXXXXXX (main number, else the second one)
    $waKey = \App\Services\ClientMerger::phoneKey($client->contact ?? null) ?? \App\Services\ClientMerger::phoneKey($client->secondary_contact ?? null);
    $waUrl = $waKey ? 'https://wa.me/880' . $waKey : null;
    $who = 'data-id="' . e($id) . '" data-name="' . e($client->name) . '" data-contact="' . e($client->contact) . '" data-address="' . e($client->address) . '"';
@endphp
<div class="cl-actions btn-group btn-group-sm" role="group">
    @can('billing.collect')
    {{-- Opens the shared Collect payment dialog (due_bills/partials/collect_modal); the href is the no-JS fallback. --}}
    <a href="{{ route('due-bill-payments.create', ['client_id' => $id]) }}" class="btn cl-btn cl-btn-pay" title="Collect a payment from this client"
       data-row-action="pay" {!! $who !!}>
        <i class="fas fa-money-bill-wave"></i><span class="cl-btn-text">Pay</span>
    </a>
    @endcan
    <a href="{{ route('clients.edit', $id) }}" class="btn cl-btn cl-btn-edit" title="Edit client"><i class="fa fa-edit"></i><span class="cl-btn-text">Edit</span></a>
    <button type="button" class="btn cl-btn cl-btn-note" title="Notes" data-row-action="notes" {!! $who !!}>
        <i class="fa fa-comment"></i>@if($commentCount > 0)<span class="cl-badge">{{ $commentCount }}</span>@endif
    </button>
    @if($waUrl)
    <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="btn cl-btn cl-btn-wa" title="WhatsApp {{ $client->name }}" aria-label="WhatsApp {{ $client->name }}">
        <i class="fab fa-whatsapp"></i><span class="cl-btn-text">WhatsApp</span>
    </a>
    @endif
    <button type="button" class="btn cl-btn cl-btn-more dropdown-toggle dropdown-toggle-split"
            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' data-fit-menu data-client-id="{{ $id }}"
            aria-expanded="false" title="More options">
        <span class="visually-hidden">More options</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end cl-menu shadow-lg border-0">
        @can('billing.collect')
        <li><button type="button" class="dropdown-item" data-row-action="quick-bill" {!! $who !!}>
            <i class="fas fa-receipt text-warning"></i> Quick Bill</button></li>
        <li><a class="dropdown-item" href="{{ route('due-bill-payments.create', ['client_id' => $id]) }}" data-row-action="pay" {!! $who !!}>
            <i class="fas fa-money-bill-wave text-success"></i> Collect Payment</a></li>
        <li><button type="button" class="dropdown-item" data-row-action="wallet" data-wallet="advance" {!! $who !!}>
            <i class="fas fa-piggy-bank text-info"></i> Receive Advance</button></li>
        <li><button type="button" class="dropdown-item" data-row-action="wallet" data-wallet="deposit" {!! $who !!}>
            <i class="fas fa-shield-alt text-warning"></i> Receive Deposit</button></li>
        <li><a class="dropdown-item" href="{{ route('clients.due-bills', $id) }}">
            <i class="fas fa-file-invoice text-info"></i> View Due Bills</a></li>
        <li><hr class="dropdown-divider"></li>
        @endcan

        @can('sms.send')
        <li><button type="button" class="dropdown-item" data-row-action="sms" {!! $who !!}>
            <i class="fa fa-paper-plane" style="color:#E5267B;"></i> Send SMS</button></li>
        @endcan
        @if($waUrl)
        <li><a class="dropdown-item" href="{{ $waUrl }}" target="_blank" rel="noopener">
            <i class="fab fa-whatsapp" style="color:#1FA855;"></i> WhatsApp</a></li>
        @endif
        <li><button type="button" class="dropdown-item" data-row-action="copy-details" {!! $who !!}>
            <i class="fa fa-copy" style="color:#0891b2;"></i> Copy Details</button></li>
        <li><button type="button" class="dropdown-item" data-row-action="qr" {!! $who !!}>
            <i class="fas fa-qrcode text-dark"></i> Show QR Code</button></li>

        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="{{ route('clients.show', $id) }}">
            <i class="fa fa-eye text-primary"></i> View Profile</a></li>
        <li><a class="dropdown-item" href="{{ route('clients.edit', $id) }}">
            <i class="fa fa-edit" style="color:#d97706;"></i> Edit Client</a></li>
        <li><button type="button" class="dropdown-item" data-row-action="notes" {!! $who !!}>
            <i class="fas fa-comments" style="color:#06b6d4;"></i> Client Notes
            @if($commentCount > 0)<span class="cl-badge cl-badge-inline">{{ $commentCount }}</span>@endif</button></li>
        <li><a class="dropdown-item fw-semibold" href="{{ route('tickets.live', ['client_id' => $id, 'client_name' => $client->name]) }}"
               title="Open a new support ticket for this client">
            <i class="fas fa-ticket-alt" style="color:#8b5cf6;"></i> <span style="color:#8b5cf6;">Open Ticket</span></a></li>
        @if($client->closed_at)
            <li><button type="button" class="dropdown-item text-success fw-semibold" data-row-action="open-list" {!! $who !!}>
                <i class="fas fa-user-check"></i> Remove from Closed List</button></li>
        @else
            <li><button type="button" class="dropdown-item text-warning fw-semibold" data-row-action="close-list" {!! $who !!}>
                <i class="fas fa-user-slash"></i> Add to Closed List</button></li>
        @endif

        @can('clients.delete')
        <li><hr class="dropdown-divider"></li>
        <li><button type="button" class="dropdown-item text-danger fw-semibold" data-row-action="delete" {!! $who !!}>
            <i class="fa fa-trash"></i> Delete Client</button></li>
        @endcan
    </ul>
</div>

{{-- "Client" cell of /clients: who they are, plus a way into the ISP's own portal for them. --}}
@php
    $username  = (string) $client->username;
    $ispCode   = strtolower((string) $client->isp_code);
    $portalUrl = $ispCode === 'bijoy'
        ? 'https://selfcare.bijoy.net/pay/' . rawurlencode($username)
        : 'https://reportpanel.carnival.com.bd/zonecrm/user_details.php?carnivalid=' . rawurlencode($username);
@endphp
<div class="cl-client">
    <div class="cl-name-row">
        <a href="{{ route('clients.show', $client->id) }}" class="cl-name" title="Open client profile">{{ $client->name }}</a>
        @if(empty($compact))
            @if($client->onu_free)
                <span class="cl-tag cl-tag-info" title="Free ONU">ONU free</span>
            @endif
            @if($client->cable_returned)
                <span class="cl-tag cl-tag-ok" title="Cable returned"><i class="fas fa-plug"></i> Cable back</span>
            @endif
        @endif
    </div>
    <div class="cl-sub">
        <a href="{{ $portalUrl }}" target="_blank" rel="noopener" class="cl-username" title="Open in the ISP portal">{{ $username }}</a>
        <button type="button" class="cl-copy" data-copy="{{ $username }}" title="Copy customer ID" aria-label="Copy customer ID {{ $username }}"><i class="far fa-copy"></i></button>
        <span class="cl-isp cl-isp-{{ \Illuminate\Support\Str::slug($ispCode) }}">{{ ucfirst($ispCode) }}</span>
        @if(filled($client->package))
            <span class="cl-pkg-inline">{{ $client->package }}</span>
        @endif
    </div>
</div>

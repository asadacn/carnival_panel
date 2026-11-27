{{-- "Client" cell of /clients: who they are, plus a way into the ISP's own panel for them (ISP Settings > Client panel link). --}}
@php
    $username  = (string) $client->username;
    $ispCode   = strtolower((string) $client->isp_code);
    $portalUrl = \App\Models\Client::ispPanelUrl($ispCode, $username);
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
        @if($username === '')
            {{-- new connection: the ISP has not given the customer ID yet --}}
            <span class="cl-tag" style="background:#FEF1DF;color:#B45309" title="New connection: customer ID not added yet"><i class="fas fa-hourglass-half"></i> ID pending</span>
        @elseif($portalUrl)
            <a href="{{ $portalUrl }}" target="_blank" rel="noopener" class="cl-username is-panel-link" title="{{ __('messages.quick_search_open_panel') }}">{{ $username }}<i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
        @else
            <span class="cl-username">{{ $username }}</span>
        @endif
        @if($username !== '')
            <button type="button" class="cl-copy" data-copy="{{ $username }}" title="Copy customer ID" aria-label="Copy customer ID {{ $username }}"><i class="far fa-copy"></i></button>
        @endif
        <span class="cl-isp cl-isp-{{ \Illuminate\Support\Str::slug($ispCode) }}">{{ ucfirst($ispCode) }}</span>
        @if(filled($client->package))
            <span class="cl-pkg-inline">{{ $client->package }}</span>
        @endif
    </div>
</div>

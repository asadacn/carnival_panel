{{-- Top of the client profile: who the client is and the main actions. Needs $client, $billing, $walletBalances, $walletDues, $walletReady. --}}
@php
    $cur = $billing['currency'];
    $today = now()->startOfDay();
    $exp = $client->expiration;
    $expDays = $exp ? $today->diffInDays($exp->copy()->startOfDay(), false) : null;
    if ($client->closed_at) {
        $state = ['Closed', 'st-closed'];
    } elseif ($client->isPending()) {
        $state = ['Pending connection', 'st-pending'];
    } elseif ($exp && $expDays < 0) {
        $state = ['Expired', 'st-expired'];
    } else {
        $state = [ucfirst($client->status ?: 'Active'), $client->status === 'Registered' ? 'st-registered' : 'st-active'];
    }
    $isp = strtolower((string) $client->isp_code);
    $phoneDigits = preg_replace('/\D+/', '', (string) $client->contact);
    $waNumber = (strlen($phoneDigits) === 11 && strpos($phoneDigits, '01') === 0) ? '88' . $phoneDigits : $phoneDigits;
    $gps = trim((string) $client->gps_location);
    $mapUrl = $gps !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($gps) : null;
@endphp

<div class="cp-hero">
    <div class="cp-hero-top">
        <a href="{{ route('clients.index') }}" class="cp-back" title="Back to clients" aria-label="Back to clients">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="cp-avatar {{ $state[1] }}">{{ mb_strtoupper(mb_substr($client->name ?: '?', 0, 1)) }}</div>

        <div class="cp-who">
            <div class="cp-name-row">
                <h1 class="cp-name">{{ $client->name }}</h1>
                <span class="cp-state {{ $state[1] }}">{{ $state[0] }}</span>
                @if($isp !== '')
                    <span class="cp-isp cp-isp-{{ \Illuminate\Support\Str::slug($isp) }}" title="{{ isp_name($client->isp_code) }}">{{ strtoupper($isp) }}</span>
                @endif
            </div>

            <div class="cp-facts">
                @if(!$client->hasCustomerId())
                    <span class="cp-fact cp-idpend">
                        <i class="fas fa-hourglass-half"></i> Customer ID pending
                        @can('clients.manage')
                            <form method="POST" action="{{ route('clients.customer-id', $client->id) }}" class="cp-idform">
                                @csrf
                                <input type="text" name="username" maxlength="255" placeholder="ID from the ISP" aria-label="Customer ID" required value="{{ old('username') }}">
                                <button type="submit">Save</button>
                            </form>
                        @endcan
                    </span>
                @endif
                @if($client->username)
                    <span class="cp-fact">
                        <i class="fas fa-id-badge"></i>
                        @if($client->isp_panel_url)
                            <a href="{{ $client->isp_panel_url }}" target="_blank" rel="noopener" class="cp-mono cp-panel-link" title="Open in the ISP panel">
                                {{ $client->username }} <i class="fas fa-external-link-alt"></i>
                            </a>
                        @else
                            <span class="cp-mono">{{ $client->username }}</span>
                        @endif
                        <button type="button" class="cl-copy cp-copy" data-copy="{{ $client->username }}" title="Copy customer ID" aria-label="Copy customer ID"><i class="far fa-copy"></i></button>
                    </span>
                @endif
                @if($client->contact)
                    <span class="cp-fact">
                        <i class="fas fa-phone-alt"></i>
                        <a href="tel:{{ $client->contact }}">{{ $client->contact }}</a>
                        <button type="button" class="cl-copy cp-copy" data-copy="{{ $client->contact }}" title="Copy phone number" aria-label="Copy phone number"><i class="far fa-copy"></i></button>
                    </span>
                @endif
                @if($client->secondary_contact)
                    <span class="cp-fact"><i class="fas fa-mobile-alt"></i><a href="tel:{{ $client->secondary_contact }}">{{ $client->secondary_contact }}</a></span>
                @endif
                @if($client->package)
                    <span class="cp-fact">
                        <i class="fas fa-box-open"></i>{{ $client->package }}
                        @if($billing['package_price'] !== null)<span class="text-muted">· {{ $cur }}{{ number_format($billing['package_price'], 0) }}/mo</span>@endif
                    </span>
                @endif
                @if($exp)
                    <span class="cp-fact {{ $expDays < 0 ? 'is-bad' : ($expDays <= 5 ? 'is-warn' : '') }}">
                        <i class="fas fa-hourglass-half"></i>
                        Valid till {{ $exp->format('d M Y') }}
                        <span class="cp-fact-sub">
                            @if($expDays < 0) ({{ abs($expDays) }} {{ \Illuminate\Support\Str::plural('day', abs($expDays)) }} ago)
                            @elseif($expDays === 0) (today)
                            @else (in {{ $expDays }} {{ \Illuminate\Support\Str::plural('day', $expDays) }})
                            @endif
                        </span>
                    </span>
                @endif
            </div>

            @if($client->address)
                <div class="cp-address">
                    <i class="fas fa-map-marker-alt"></i> {{ $client->address }}
                    @if($mapUrl)
                        <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="ms-1">Map</a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="cp-actions">
        @can('billing.collect')
        <button type="button" class="btn btn-success cp-collect-btn {{ $billing['collect_bill_id'] ? '' : 'd-none' }}"
                data-collect="{{ $billing['collect_bill_id'] }}" id="cpCollectBtn">
            <i class="fas fa-hand-holding-usd"></i>
            Collect <span class="cp-collect-amount" id="cpCollectAmount">{{ $cur }}{{ number_format($billing['total_due'], 2) }}</span>
        </button>
        <button type="button" class="btn btn-primary" data-action="new-bill">
            <i class="fas fa-file-invoice"></i> New bill
        </button>
        @if($walletReady)
            <button type="button" class="btn btn-light" onclick='walletReceive({{ $client->id }}, @json($client->name), "advance")'>
                <i class="fas fa-piggy-bank"></i> Advance
            </button>
        @endif
        @endcan
        @can('clients.manage')
        <a href="{{ route('clients.edit', $client->id) }}" class="btn btn-light"><i class="fas fa-pen"></i> Edit</a>
        @endcan

        <div class="dropdown">
            <button type="button" class="btn btn-light cp-more" data-bs-toggle="dropdown" aria-expanded="false" title="More actions">
                <i class="fas fa-ellipsis-h"></i><span class="d-none d-sm-inline">More</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end cp-menu">
                @can('sms.send')
                <li><button type="button" class="dropdown-item" onclick="setSmsId({{ $client->id }})" data-bs-toggle="modal" data-bs-target="#smsModal"><i class="fas fa-paper-plane"></i> Send SMS</button></li>
                @endcan
                @if($waNumber)
                    <li><a class="dropdown-item" href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a></li>
                @endif
                <li><button type="button" class="dropdown-item" onclick='openCommentModal({{ $client->id }}, @json($client->name))'><i class="fas fa-comment-medical"></i> Add note</button></li>
                <li><button type="button" class="dropdown-item" onclick='showQr({{ $client->id }}, @json($client->name), @json($client->contact ?? ""))'><i class="fas fa-qrcode"></i> Contact QR</button></li>
                @can('billing.collect')
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('clients.bills-statement-pdf', $client->id) }}" target="_blank" rel="noopener"><i class="fas fa-file-pdf"></i> Bills statement (PDF)</a></li>
                <li><a class="dropdown-item" href="{{ route('clients.payments-statement-pdf', $client->id) }}" target="_blank" rel="noopener"><i class="fas fa-file-invoice"></i> Payments statement (PDF)</a></li>
                @endcan
                <li><hr class="dropdown-divider"></li>
                @if(!$client->closed_at)
                    <li><button type="button" class="dropdown-item text-warning" onclick='addToClosedList({{ $client->id }}, @json($client->name))'><i class="fas fa-user-slash"></i> Close connection</button></li>
                @else
                    <li><button type="button" class="dropdown-item text-success" onclick='removeFromClosedList({{ $client->id }}, @json($client->name))'><i class="fas fa-user-check"></i> Reopen connection</button></li>
                @endif
                @can('clients.delete')
                <li><button type="button" class="dropdown-item text-danger" onclick="deleteClient({{ $client->id }})"><i class="fas fa-trash"></i> Delete client</button></li>
                @endcan
            </ul>
        </div>
    </div>
</div>

{{-- Things that need attention --}}
@php
    $alerts = [];
    if ($client->closed_at) {
        $alerts[] = ['dark', 'fa-user-slash', 'Connection closed on ' . $client->closed_at->format('d M Y') . '.'
            . (!$client->onu_returned && ($client->onu_owner ?? '') === 'company' ? ' ONU not returned yet.' : '')
            . (!$client->cable_returned && ($client->cable_owner ?? 'company') === 'company' ? ' Cable not returned yet.' : ''), null];
    }
    if ($walletReady && $walletBalances['advance'] > 0 && $walletDues > 0) {
        $alerts[] = ['warn', 'fa-exclamation-triangle', 'This client has ' . $cur . number_format($walletBalances['advance'], 2) . ' advance and '
            . $cur . number_format($walletDues, 2) . ' unpaid dues.', ['Adjust advance to dues', 'walletApplyAdvance(' . $client->id . ')']];
    }
    if ($walletReady && $client->closed_at && $walletBalances['deposit'] > 0) {
        $alerts[] = ['warn', 'fa-shield-alt', 'Security deposit of ' . $cur . number_format($walletBalances['deposit'], 2) . ' is still held.',
            ['Settle deposit', 'walletSettleDeposit(' . $client->id . ', ' . json_encode($client->name) . ')']];
    }
@endphp
@foreach($alerts as [$tone, $icon, $text, $action])
    <div class="cp-alert tone-{{ $tone }}">
        <i class="fas {{ $icon }}"></i>
        <span>{{ $text }}</span>
        @if($action)
            <button type="button" class="btn btn-sm btn-light ms-auto" onclick="{{ $action[1] }}">{{ $action[0] }}</button>
        @endif
    </div>
@endforeach

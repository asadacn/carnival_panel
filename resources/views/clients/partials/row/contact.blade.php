{{-- "Contact" cell of /clients: tap-to-call number with a copy button, and where the client lives. --}}
@php
    $phone  = preg_replace('/[^\d+]/', '', (string) $client->contact);
    $phone2 = preg_replace('/[^\d+]/', '', (string) $client->secondary_contact);
    $address = trim((string) preg_replace('/\s+/', ' ', (string) $client->address));
@endphp
<div class="cl-contact">
    @if(filled($phone))
        <div class="cl-phone-row">
            <a href="tel:{{ $phone }}" class="cl-phone" title="Call {{ $client->contact }}"><i class="fas fa-phone-alt"></i>{{ $client->contact }}</a>
            <button type="button" class="cl-copy" data-copy="{{ $client->contact }}" title="Copy number" aria-label="Copy number {{ $client->contact }}"><i class="far fa-copy"></i></button>
        </div>
        @if(filled($phone2))
            <div class="cl-phone-row">
                <a href="tel:{{ $phone2 }}" class="cl-phone cl-phone-second" title="Second number: call {{ $client->secondary_contact }}"><i class="fas fa-phone-alt"></i>{{ $client->secondary_contact }}</a>
            </div>
        @endif
    @else
        <span class="cl-none">No number</span>
    @endif
    @if($address !== '')
        <div class="cl-address" title="{{ $address }}"><i class="fas fa-map-marker-alt"></i>{{ \Illuminate\Support\Str::limit($address, 90) }}</div>
    @endif
</div>

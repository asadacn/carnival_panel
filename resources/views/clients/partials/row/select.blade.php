{{-- Row checkbox for /clients. The client's details travel in data-* attributes (escaped here, decoded by the
     browser) so the bulk SMS / bulk bill code never has to put a name into a JavaScript string. --}}
<label class="cl-check" title="Select {{ $client->name }}">
    <input type="checkbox" class="form-check-input js-row-check"
           data-id="{{ $client->id }}"
           data-name="{{ $client->name }}"
           data-contact="{{ $client->contact }}"
           data-address="{{ $client->address }}"
           aria-label="Select {{ $client->name }}">
</label>

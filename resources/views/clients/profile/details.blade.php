{{-- Details tab of the client profile: contact, connection and equipment. Needs $client. --}}
@php
    $box = \App\Services\NetworkPoints::ready() && $client->network_point_id ? \App\Models\NetworkPoint::find($client->network_point_id) : null;
    $fmt = function ($date) {
        return $date ? \Carbon\Carbon::parse($date)->setTimezone('Asia/Dhaka')->format('d M Y, h:i A') : null;
    };
    $yesNo = function ($value, $yes, $no) {
        return $value
            ? '<span class="cp-yes"><i class="fas fa-check-circle"></i> ' . e($yes) . '</span>'
            : '<span class="cp-no"><i class="fas fa-times-circle"></i> ' . e($no) . '</span>';
    };
    $sections = [
        ['Contact & connection', 'fa-id-card', [
            ['Full name', e($client->name)],
            ['Customer ID', $client->username ? '<span class="cp-mono">' . e($client->username) . '</span>' : null],
            ['ISP', e(isp_name($client->isp_code, 'Carnival Internet'))],
            ['Primary phone', $client->contact ? '<a href="tel:' . e($client->contact) . '">' . e($client->contact) . '</a>' : null],
            ['Second phone', $client->secondary_contact ? '<a href="tel:' . e($client->secondary_contact) . '">' . e($client->secondary_contact) . '</a>' : null],
            ['Email', $client->email ? '<a href="mailto:' . e($client->email) . '">' . e($client->email) . '</a>' : null],
            ['Package', e($client->package)],
            ['Billing type', e(ucfirst($client->billing_type ?? 'prepaid'))],
            ['Valid till', e($fmt($client->expiration))],
            ['Address', e($client->address)],
            ['GPS location', $client->gps_location ? e($client->gps_location) : null],
            ['Box', $box ? '<a href="' . e(route('clients.map', ['box' => $box->id])) . '">' . e($box->label()) . '</a>' : null],
            ['Added on', e($fmt($client->created_at))],
        ]],
        ['ONU', 'fa-network-wired', [
            ['Serial', $client->onu_serial ? '<span class="cp-mono">' . e($client->onu_serial) . '</span>' : null],
            ['Brand', e($client->onu_brand)],
            ['MAC', $client->Onu_mac ? '<span class="cp-mono">' . e($client->Onu_mac) . '</span>' : null],
            ['Owner', e(ucfirst($client->onu_owner ?? 'client'))],
            ['Free ONU', $yesNo($client->onu_free, 'Yes', 'No')],
            ['Returned', $yesNo($client->onu_returned, 'Returned', 'Not returned')],
            ['Returned on', e($fmt($client->onu_returned_at))],
            ['Return reason', e($client->onu_return_reason)],
        ]],
        ['Cable', 'fa-plug', [
            ['Cable (m)', e($client->cable)],
            ['Owner', e(ucfirst($client->cable_owner ?? 'company'))],
            ['Returned', $yesNo($client->cable_returned, 'Returned', 'Not returned')],
            ['Returned on', e($fmt($client->cable_returned_at))],
            ['Return reason', e($client->cable_return_reason)],
        ]],
    ];
@endphp

<div class="cp-details">
    @foreach($sections as [$title, $icon, $rows])
        <section class="cp-detail-card">
            <h6><i class="fas {{ $icon }}"></i> {{ $title }}</h6>
            <dl>
                @foreach($rows as [$label, $value])
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{!! filled($value) ? $value : '<span class="text-muted">—</span>' !!}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    @if(filled($client->comment))
        <section class="cp-detail-card cp-detail-wide">
            <h6><i class="fas fa-sticky-note"></i> Comment</h6>
            <p class="mb-0" style="white-space:pre-line">{{ $client->comment }}</p>
        </section>
    @endif

    <div class="cp-detail-wide text-end">
        <a href="{{ route('clients.edit', $client->id) }}" class="btn btn-light btn-sm"><i class="fas fa-pen"></i> Edit details</a>
    </div>
</div>

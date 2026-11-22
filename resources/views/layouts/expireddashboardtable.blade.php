
<div class="table-responsive">
    <table class="table table-sm table-bordered" id="clients">
        <thead>
            <tr>
                <th>#</th>
                <th>@lang('models/clients.fields.name')</th>
                <th>@lang('models/clients.fields.username')</th>

                <th>@lang('models/clients.fields.contact')</th>
                <th>@lang('models/clients.fields.address')</th>
                <th>@lang('models/clients.fields.package')</th>
                <th>@lang('models/clients.fields.billing_type')</th>
                <th>@lang('models/clients.fields.comment')</th>
            </tr>
        </thead>
         <tbody>

        @foreach($clients as $client)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $client->name }}</td>
                <td>
                    {{-- the ISP's "Client panel link" (ISP Settings) --}}
                    @if($client->isp_panel_url)
                        <a href="{{ $client->isp_panel_url }}" target="_blank" rel="noopener" class="text-primary fw-bold">{{ $client->username }}</a>
                    @else
                        <span class="fw-bold">{{ $client->username }}</span>
                    @endif
                </td>
            <td><a href="tel:{{ $client->contact }}">{{ $client->contact }}</a></td>
            <td>{{ $client->address }}</td>
            <td>{{ $client->package }}</td>
            <td class="text-capitalize">{{ $client->billing_type }}</td>
            <td class="text-capitalize">{{ $client->comment ?? '-' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

<?php

namespace App\Http\Requests\Concerns;

use App\Models\HotspotClient;
use App\Models\HotspotClientDevice;

/**
 * Hotspot client forms: tidy the MikroTik fields before validation, but only the ones the form
 * actually sent (the quick "Edit expiry" dialog posts expiry + status only and must not reset
 * the devices or the internet access mode).
 */
trait NormalizesHotspotNetworkFields
{
    protected function prepareForValidation()
    {
        $merge = [];

        if ($this->has('device_macs')) {
            $macs = (array) $this->input('device_macs');
            $merge['device_macs'] = array_values(array_filter(
                array_map([HotspotClient::class, 'normalizeMac'], $macs),
                fn ($m) => $m !== null
            ));
        }

        if ($this->has('ip_address')) {
            $ip = trim((string) $this->input('ip_address'));
            $merge['ip_address'] = $ip === '' ? null : $ip;
        }

        // "No limit" in the data limit choice is an empty value
        if ($this->has('data_cap_gb') && trim((string) $this->input('data_cap_gb')) === '') {
            $merge['data_cap_gb'] = null;
        }

        // "Unlimited" in the speed select is an empty value
        if ($this->has('speed_mbps') && trim((string) $this->input('speed_mbps')) === '') {
            $merge['speed_mbps'] = null;
        }

        if ($this->has('internet_access') && trim((string) $this->input('internet_access')) === '') {
            $merge['internet_access'] = HotspotClient::ACCESS_AUTO;
        }

        if ($merge) {
            $this->merge($merge);
        }
    }

    /** A device belongs to one client: say who has it instead of silently moving it. */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $macs = $this->input('device_macs');
            if (!is_array($macs) || !$macs) {
                return;
            }

            $currentId = $this->route('hotspotClient');
            $taken = HotspotClientDevice::with('client')
                ->whereIn('mac', $macs)
                ->when($currentId, fn ($q) => $q->where('hotspot_client_id', '!=', $currentId))
                ->get();

            foreach ($taken as $device) {
                $index = array_search($device->mac, $macs, true);
                $owner = $device->client ? $device->client->name : 'another client';
                $validator->errors()->add(
                    'device_macs.' . $index,
                    "{$device->mac} already belongs to {$owner}. Remove it there first (or use Link on the MikroTik page to move it)."
                );
            }
        });
    }

    public function messages()
    {
        return [
            'device_macs.*.regex'    => 'Device MAC must look like AA:BB:CC:DD:EE:FF.',
            'device_macs.*.distinct' => 'The same device MAC is written twice.',
            'device_macs.max'        => 'At most 20 devices per client.',
            'ip_address.ipv4'        => 'IP address must be an IPv4 address such as 10.10.0.25.',
        ];
    }
}

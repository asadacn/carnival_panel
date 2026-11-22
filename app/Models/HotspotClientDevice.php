<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A device (MAC) the MikroTik sees for a hotspot client: TV, NVR, box... A MAC belongs to one client.
 */
class HotspotClientDevice extends Model
{
    protected $table = 'hotspot_client_devices';

    protected $fillable = ['hotspot_client_id', 'mac', 'label'];

    /** counter_up / counter_down: the router's byte counters at the last check-in (usage meter). */
    protected $casts = [
        'counter_up'   => 'integer',
        'counter_down' => 'integer',
        'counter_at'   => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(HotspotClient::class, 'hotspot_client_id')->withTrashed();
    }
}

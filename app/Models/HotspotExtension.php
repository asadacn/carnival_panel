<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * "Pay tomorrow" extension: an expired hotspot client kept online for a few days without payment.
 */
class HotspotExtension extends Model
{
    protected $table = 'hotspot_extensions';

    protected $fillable = ['hotspot_client_id', 'days', 'starts_at', 'ends_at', 'note', 'given_by'];

    protected $casts = [
        'days'      => 'integer',
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(HotspotClient::class, 'hotspot_client_id')->withTrashed();
    }

    public function giver()
    {
        return $this->belongsTo(User::class, 'given_by');
    }
}

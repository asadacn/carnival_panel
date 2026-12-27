<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One automatic expiry SMS to an ISP client (see App\Services\ExpiryAlerts). */
class ClientExpiryAlert extends Model
{
    protected $table = 'client_expiry_alerts';

    protected $fillable = ['client_id', 'rule', 'expires_on', 'recipient', 'message', 'status', 'error', 'sent_at'];

    protected $casts = ['expires_on' => 'date', 'sent_at' => 'datetime'];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }
}

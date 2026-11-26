<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One automatic hotspot message (client SMS or owner alert). kind + ref is unique: the row is made
 * before sending, so the same message never goes out twice.
 */
class HotspotNotification extends Model
{
    protected $table = 'hotspot_notifications';

    protected $fillable = ['kind', 'ref', 'hotspot_client_id', 'channel', 'recipient', 'message', 'status', 'error', 'attempts', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime', 'attempts' => 'integer'];

    const KINDS = [
        'sms_expiring'     => 'SMS: expiring soon',
        'sms_blocked'      => 'SMS: internet off',
        'sms_renewed'      => 'SMS: renewed',
        'sms_test'         => 'SMS: test',
        'alert_router'     => 'Alert: router silent',
        'alert_router_back'=> 'Alert: router back',
        'alert_wan'        => 'Alert: internet line down',
        'alert_wan_back'   => 'Alert: internet line back',
        'alert_backup'     => 'Alert: backup failed',
        'alert_new_device' => 'Alert: new device',
        'alert_summary'    => 'Nightly summary',
        'alert_test'       => 'Alert: test',
    ];

    public function client()
    {
        return $this->belongsTo(HotspotClient::class, 'hotspot_client_id')->withTrashed();
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}

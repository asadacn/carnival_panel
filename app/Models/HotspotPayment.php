<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One renewal of a hotspot client's package, with the money taken for it.
 * Deleting it (soft) is how a mistaken renewal is undone.
 */
class HotspotPayment extends Model
{
    use SoftDeletes;

    protected $table = 'hotspot_payments';

    const METHODS = [
        'cash'  => 'Cash',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'bank'  => 'Bank',
        'other' => 'Other',
    ];

    /** Not stored: "pay tomorrow" extension days this renewal counted in (for the confirmation message). */
    public $extension_days_used = 0;

    protected $fillable = [
        'hotspot_client_id', 'amount', 'payment_method', 'transaction_id', 'days',
        'expires_before', 'expires_after', 'note', 'received_by', 'paid_at', 'deleted_by',
    ];

    protected $casts = [
        'amount'         => 'decimal:2',
        'days'           => 'integer',
        'expires_before' => 'datetime',
        'expires_after'  => 'datetime',
        'paid_at'        => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(HotspotClient::class, 'hotspot_client_id')->withTrashed();
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->payment_method] ?? ucfirst((string) $this->payment_method);
    }
}

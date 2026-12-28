<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A payment a client reported in the portal (TrxID). No money is booked until the office approves it. */
class PaymentClaim extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $fillable = ['client_id', 'method', 'trx_id', 'amount', 'sender'];

    protected $casts = [
        'amount' => 'decimal:2',
        'received_amount' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function methodLabel(): string
    {
        return DueBillPayment::METHOD_LABELS[$this->method] ?? ucfirst($this->method);
    }
}

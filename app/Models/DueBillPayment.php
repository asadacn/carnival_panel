<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DueBillPayment extends Model
{
    use HasFactory;

    protected $table = 'due_bill_payments';

    protected $fillable = [
        'due_bill_id',
        'client_id',
        'payment_date',
        'amount',
        'payment_method',
        'transaction_id',
        'notes'
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
    ];

    /**
     * Payment methods that are real money handed over by the client.
     * "advance" / "deposit" are NOT new cash: they settle a bill from money the
     * company already holds in the client's wallet (see ClientWalletService).
     */
    public const CASH_METHODS = ['cash', 'bkash', 'nagad', 'bank', 'other'];
    public const WALLET_METHODS = ['advance', 'deposit'];

    public const METHOD_LABELS = [
        'cash'    => 'Cash',
        'bkash'   => 'bKash',
        'nagad'   => 'Nagad',
        'bank'    => 'Bank',
        'other'   => 'Other',
        'advance' => 'Advance',
        'deposit' => 'Security Deposit',
    ];

    protected static function booted()
    {
        // Deleting a payment that was funded from the wallet must give the money back.
        static::deleting(function (DueBillPayment $payment) {
            if ($payment->isWalletFunded()) {
                app(\App\Services\ClientWalletService::class)->releaseForPayment($payment);
            }
        });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** True when this payment was taken from the client's advance / security deposit. */
    public function isWalletFunded(): bool
    {
        return in_array($this->payment_method, self::WALLET_METHODS, true);
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHOD_LABELS[$this->payment_method] ?? ucfirst((string) $this->payment_method);
    }

    // ── Relationships ─────────────────────────────────────────────────────────

    /**
     * Payment belongs to DueBill
     */
    public function dueBill()
    {
        return $this->belongsTo(DueBill::class);
    }

    /**
     * Payment belongs to Client
     */
    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /**
     * Get payments for specific bill
     */
    public function scopeForBill($query, $billId)
    {
        return $query->where('due_bill_id', $billId);
    }

    /**
     * Get payments for specific client
     */
    public function scopeForClient($query, $clientId)
    {
        return $query->where('client_id', $clientId);
    }

    /**
     * Get payments within date range
     */
    public function scopeInDateRange($query, $fromDate, $toDate)
    {
        return $query->whereBetween('payment_date', [$fromDate, $toDate]);
    }
}

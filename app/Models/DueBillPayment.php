<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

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
        'notes',
        'received_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'counted_on' => 'date',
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
        // counted_on is decided here, never taken from the browser. Only an admin can move money to another
        // day: what anyone else enters is counted on the day of the entry, whatever date they write on it.
        static::creating(function (DueBillPayment $payment) {
            if (self::tracksCountedOn()) {
                $payment->counted_on = self::mayMoveCollections() ? $payment->payment_date : now()->toDateString();
            }
        });
        static::updating(function (DueBillPayment $payment) {
            if ($payment->isDirty('payment_date') && self::tracksCountedOn()) {
                $payment->counted_on = self::mayMoveCollections()
                    ? $payment->payment_date
                    : ($payment->getRawOriginal('counted_on') ?: $payment->getRawOriginal('payment_date'));
            }
        });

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

    /** @var bool */
    private static $tracksReceiver = false;

    /** False until the received_by migration has run, so payments keep working before it does. */
    public static function tracksReceiver(): bool
    {
        if (!self::$tracksReceiver) {
            self::$tracksReceiver = Schema::hasColumn('due_bill_payments', 'received_by');
        }

        return self::$tracksReceiver;
    }

    /** @var bool */
    private static $tracksCountedOn = false;

    /** False until the counted_on migration has run: everything is counted on the payment date, as before. */
    public static function tracksCountedOn(): bool
    {
        if (!self::$tracksCountedOn) {
            self::$tracksCountedOn = Schema::hasColumn('due_bill_payments', 'counted_on');
        }

        return self::$tracksCountedOn;
    }

    /** Admins, and work with nobody signed in (scheduled tasks, imports). */
    private static function mayMoveCollections(): bool
    {
        $user = auth()->user();

        return !$user || $user->isPanelAdmin();
    }

    /** The signed-in user's payment dates do not move the money to another day (shown as a hint on the forms). */
    public static function countsOnEntryDay(): bool
    {
        return self::tracksCountedOn() && !self::mayMoveCollections();
    }

    /**
     * SQL for the day a payment counts in collection figures: use this, not payment_date, in every report.
     */
    public static function countedOnSql(): string
    {
        return self::tracksCountedOn()
            ? 'COALESCE(due_bill_payments.counted_on, due_bill_payments.payment_date)'
            : 'due_bill_payments.payment_date';
    }

    /** The day it was counted, only when that is not the date written on the payment. */
    public function getCountedElsewhereAttribute(): ?\Illuminate\Support\Carbon
    {
        $counted = $this->counted_on;

        return $counted && $this->payment_date && !$counted->isSameDay($this->payment_date) ? $counted : null;
    }

    /** Who took the money; null for payments made before this was recorded. */
    public function getReceivedByNameAttribute(): ?string
    {
        if ($this->isWalletFunded()) {
            return 'From ' . strtolower($this->method_label);
        }

        return $this->receiver->name ?? null;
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

    /** The panel user who took the money (never set for payments from advance / deposit). */
    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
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
     * Payments counted from / up to a day (either end may be empty)
     */
    public function scopeCountedBetween($query, $fromDate, $toDate)
    {
        return $query
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereRaw(self::countedOnSql() . ' >= ?', [$fromDate]);
            })
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereRaw(self::countedOnSql() . ' <= ?', [$toDate]);
            });
    }
}

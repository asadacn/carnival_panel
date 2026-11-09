<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the client wallet ledger (advance / security deposit).
 *
 * Balance of a wallet = SUM(received) - SUM(refunded + applied + forfeited),
 * ignoring voided rows.
 *
 *  type       balance  cash        meaning
 *  ---------  -------  ----------  -------------------------------------------------
 *  received   +        money in    client handed over money
 *  refunded   -        money out   money given back to the client
 *  applied    -        none        used to pay a bill (creates a DueBillPayment)
 *  forfeited  -        none        deposit kept by the company (damage / lost ONU) = income
 */
class ClientWalletTransaction extends Model
{
    public const WALLET_ADVANCE = 'advance';
    public const WALLET_DEPOSIT = 'deposit';

    public const TYPE_RECEIVED  = 'received';
    public const TYPE_REFUNDED  = 'refunded';
    public const TYPE_APPLIED   = 'applied';
    public const TYPE_FORFEITED = 'forfeited';

    public const WALLETS = [
        self::WALLET_ADVANCE => 'Advance',
        self::WALLET_DEPOSIT => 'Security Deposit',
    ];

    public const TYPES = [
        self::TYPE_RECEIVED  => 'Received',
        self::TYPE_REFUNDED  => 'Refunded',
        self::TYPE_APPLIED   => 'Adjusted to bill',
        self::TYPE_FORFEITED => 'Deducted',
    ];

    public const PAYMENT_METHODS = ['cash', 'bkash', 'nagad', 'bank', 'other'];

    protected $table = 'client_wallet_transactions';

    protected $fillable = [
        'client_id',
        'wallet',
        'type',
        'amount',
        'payment_method',
        'transaction_id',
        'txn_date',
        'due_bill_id',
        'due_bill_payment_id',
        'note',
        'created_by',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected $casts = [
        'amount'    => 'decimal:2',
        'txn_date'  => 'date',
        'voided_at' => 'datetime',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function dueBill()
    {
        return $this->belongsTo(DueBill::class);
    }

    public function dueBillPayment()
    {
        return $this->belongsTo(DueBillPayment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Rows that count towards balances (not voided). */
    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }

    public function scopeWallet($query, string $wallet)
    {
        return $query->where('wallet', $wallet);
    }

    // ── Balances ──────────────────────────────────────────────────────────────

    /** SQL fragment: +amount for received rows, -amount for everything else. */
    public static function signedAmountSql(): string
    {
        return "CASE WHEN type = '" . self::TYPE_RECEIVED . "' THEN amount ELSE -amount END";
    }

    /** Current balance of one wallet of one client. */
    public static function balanceFor(int $clientId, string $wallet): float
    {
        $sum = static::query()
            ->where('client_id', $clientId)
            ->where('wallet', $wallet)
            ->whereNull('voided_at')
            ->selectRaw('COALESCE(SUM(' . self::signedAmountSql() . '), 0) AS balance')
            ->value('balance');

        return round((float) $sum, 2);
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getIsCreditAttribute(): bool
    {
        return $this->type === self::TYPE_RECEIVED;
    }

    public function getIsVoidedAttribute(): bool
    {
        return $this->voided_at !== null;
    }

    /** True when real cash changed hands (shows up in the cash book). */
    public function getIsCashMovementAttribute(): bool
    {
        return in_array($this->type, [self::TYPE_RECEIVED, self::TYPE_REFUNDED], true);
    }

    public function getWalletLabelAttribute(): string
    {
        return self::WALLETS[$this->wallet] ?? ucfirst((string) $this->wallet);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /** e.g. ADV-20261108-00012 (advance), SD-20261108-00013 (deposit), SDR-... (deposit refund) */
    public function getReceiptNumberAttribute(): string
    {
        $prefix = $this->wallet === self::WALLET_ADVANCE ? 'ADV' : 'SD';
        if ($this->type === self::TYPE_REFUNDED) {
            $prefix .= 'R';
        }

        $date = $this->txn_date ? $this->txn_date->format('Ymd') : '00000000';

        return sprintf('%s-%s-%05d', $prefix, $date, $this->id);
    }
}

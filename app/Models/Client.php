<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\ClientComment;

class Client extends Model
{
    use SoftDeletes, HasFactory;

    protected $table = 'clients';

    protected $dates = ['deleted_at', 'expiration', 'closed_at', 'cable_returned_at', 'onu_returned_at'];

    protected $fillable = [
        'name',
        'contact',
        'isp_code',
        'secondary_contact',
        'email',
        'address',
        'package',
        'username',
        'password',
        'Onu_mac',
        'onu_serial',
        'onu_brand',
        'onu_free',
        'onu_returned',
        'onu_owner',
        'cable',
        'cable_returned',
        'cable_owner',
        'billing_type',
        'gps_location',
        'expiration',
        'status',
        'comment',
        'closed_at',
        'cable_returned_at',
        'cable_return_reason',
        'onu_returned_at',
        'onu_return_reason',
    ];

    protected $casts = [
        'name'              => 'string',
        'contact'           => 'string',
        'secondary_contact' => 'string',
        'email'             => 'string',
        'address'           => 'string',
        'package'           => 'string',
        'username'          => 'string',
        'isp_code'          => 'string',
        'password'          => 'string',
        'Onu_mac'           => 'string',
        'onu_serial'        => 'string',
        'onu_brand'         => 'string',
        'onu_free'          => 'boolean',
        'onu_returned'      => 'boolean',
        'onu_owner'         => 'string',
        'cable'             => 'integer',
        'cable_returned'    => 'boolean',
        'cable_owner'       => 'string',
        'billing_type'      => 'string',
        'gps_location'      => 'string',
        'expiration'        => 'datetime',
        'status'            => 'string',
        'comment'           => 'string',
        'closed_at'         => 'datetime',
        'cable_returned_at' => 'datetime',
        'cable_return_reason' => 'string',
        'onu_returned_at'   => 'datetime',
        'onu_return_reason'  => 'string',
    ];

    public static $rules = [
        'name'              => 'required|string|max:255',
        'contact'           => 'nullable|string|max:255',
        'secondary_contact' => 'nullable|string|max:255',
        'email'             => 'nullable|email|max:255',
        'address'           => 'nullable|string|max:255',
        'package'           => 'required|string|max:255',
        'username'          => 'nullable|string|max:255',
        'isp_code'          => 'required|string|max:255',
        'password'          => 'nullable|string|max:255',
        'Onu_mac'           => 'nullable|string|max:255',
        'onu_serial'        => 'nullable|string|max:255',
        'onu_brand'         => 'nullable|string|max:255',
        'onu_free'          => 'nullable|boolean',
        'onu_returned'      => 'nullable|boolean',
        'onu_owner'         => 'nullable|string|max:255',
        'cable'             => 'nullable|integer',
        'cable_returned'    => 'nullable|boolean',
        'cable_owner'       => 'nullable|string|max:255',
        'billing_type'      => 'nullable|string|max:255',
        'gps_location'      => 'nullable|string|max:255',
        'expiration'        => 'nullable|date',
        'status'            => 'required|in:Registered,Active,Expired,Pending',
        'comment'           => 'nullable|string|max:500',
        'closed_at'         => 'nullable|date',
        'cable_returned_at' => 'nullable|date',
        'cable_return_reason' => 'nullable|string',
        'onu_returned_at'   => 'nullable|date',
        'onu_return_reason'  => 'nullable|string',
    ];

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Filter by ISP: Client::isp('carnival')->get() */
    public function scopeIsp($query, string $isp_code)
    {
        return $query->where('isp_code', strtolower($isp_code));
    }

    /** Client::active()->get() */
    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    /** Client::expired()->get() */
    public function scopeExpired($query)
    {
        return $query->where('status', 'Expired');
    }

    // ── New connections (opened as a ticket, customer ID comes later from the ISP) ──

    public const STATUS_PENDING = 'Pending';

    /** Client::pending()->get(): new connections that are not live yet */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /** An empty customer ID is stored as NULL: many pending clients may wait for one (unique isp_code + username). */
    public function setUsernameAttribute($value): void
    {
        $value = is_string($value) ? trim($value) : $value;
        $this->attributes['username'] = ($value === '' || $value === null) ? null : $value;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function hasCustomerId(): bool
    {
        return trim((string) $this->username) !== '';
    }

    /**
     * A pending client becomes Active once it has its customer ID and its new-connection
     * ticket is closed (installed). Returns true when it was switched to Active now.
     */
    public function activateIfReady(): bool
    {
        if (!$this->isPending() || !$this->hasCustomerId()) {
            return false;
        }

        $openInstall = Ticket::where('client_id', $this->id)
            ->where('kind', Ticket::KIND_NEW_CONNECTION)
            ->active()
            ->exists();
        if ($openInstall) {
            return false;
        }

        $this->forceFill(['status' => 'Active'])->save();

        return true;
    }

    /** Client::registered()->get() */
    public function scopeRegistered($query)
    {
        return $query->where('status', 'Registered');
    }

    /** Client::expiringWithin(7)->get() */
    public function scopeExpiringWithin($query, int $days)
    {
        return $query->whereBetween('expiration', [now(), now()->addDays($days)]);
    }

    /** Client::closed()->get() — clients added to the closed list */
    public function scopeClosed($query)
    {
        return $query->whereNotNull('closed_at');
    }

    /** Client::notClosed()->get() */
    public function scopeNotClosed($query)
    {
        return $query->whereNull('closed_at');
    }

    // ── ISP panel ─────────────────────────────────────────────────────────────

    /**
     * The client's page in the ISP's own panel, from the ISP's "Client panel link" setting
     * (ISP Settings, e.g. https://selfcare.bijoy.net/pay/{id}). Null when there is no customer ID or no link is set.
     */
    public static function ispPanelUrl(?string $ispCode, ?string $username): ?string
    {
        $username = trim((string) $username);
        if ($username === '') {
            return null;
        }

        $template = Isp::clientPanelTemplate($ispCode);

        return $template === null ? null : Isp::fillPanelUrl($template, $username);
    }

    /** $client->isp_panel_url */
    public function getIspPanelUrlAttribute(): ?string
    {
        return self::ispPanelUrl($this->isp_code, $this->username);
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    /** e.g. "25-12-2025 [in 3 days]" */
    public function getExpirationFormattedAttribute(): ?string
    {
        if (!empty($this->attributes['expiration'])) {
            $date = Carbon::parse($this->attributes['expiration']);
            return $date->format('d-m-Y') . ' [' . $date->diffForHumans() . ']';
        }
        return null;
    }

    /** true if expiration is in the past */
    public function getIsExpiredAttribute(): bool
    {
        return $this->expiration && $this->expiration->isPast();
    }

    /** true if expiring within 7 days */
    public function getIsExpiringSoonAttribute(): bool
    {
        return $this->expiration
            && !$this->expiration->isPast()
            && $this->expiration->diffInDays(now()) <= 7;
    }

    /**
     * Cable return summary string, e.g. "Returned on 25-12-2025"
     */
    public function getCableReturnStatusAttribute(): string
    {
        if ($this->cable_returned) {
            if ($this->cable_returned_at) {
                $date = \Carbon\Carbon::parse($this->cable_returned_at)->setTimezone('Asia/Dhaka');
                return 'Returned on ' . $date->format('d-m-Y');
            }
            return 'Returned';
        }
        return $this->cable_return_reason ? 'Not Returned (' . $this->cable_return_reason . ')' : 'Not Returned';
    }

    /**
     * ONU return summary string
     */
    public function getOnuReturnStatusAttribute(): string
    {
        if ($this->onu_returned) {
            if ($this->onu_returned_at) {
                $date = \Carbon\Carbon::parse($this->onu_returned_at)->setTimezone('Asia/Dhaka');
                return 'Returned on ' . $date->format('d-m-Y');
            }
            return 'Returned';
        }
        return $this->onu_return_reason ? 'Not Returned (' . $this->onu_return_reason . ')' : 'Not Returned';
    }

    // ── Comment Relationships ─────────────────────────────────────────────────

    /**
     * Client has many social-style comments
     */
    public function comments()
    {
        return $this->hasMany(ClientComment::class)->orderBy('created_at', 'desc');
    }

    /**
     * Eager-loadable latest comment (one per client via subquery — no limit(1) bug)
     */
    public function latestComment()
    {
        return $this->hasOne(ClientComment::class)->with('author')->latestOfMany();
    }

    // ── Billing Relationships ─────────────────────────────────────────────────

    /**
     * Client has many DueBills
     */
    public function dueBills()
    {
        return $this->hasMany(DueBill::class);
    }

    /**
     * Client has many DueBillPayments
     */
    public function dueBillPayments()
    {
        return $this->hasMany(DueBillPayment::class);
    }

    /**
     * Get client's unpaid bills
     */
    public function unpaidDueBills()
    {
        return $this->hasMany(DueBill::class)->unpaid();
    }

    /**
     * Get client's overdue bills
     */
    public function overdueDueBills()
    {
        return $this->hasMany(DueBill::class)->overdue();
    }

    /**
     * Get total due amount
     */
    public function getTotalDueAttribute()
    {
        return $this->dueBills()
            ->unpaid()
            ->sum(\DB::raw('amount - paid_amount'));
    }

    /**
     * Get all SMS logs for this client.
     */
    public function smsLogs()
    {
        return $this->hasMany(SMSLOG::class, 'client_id', 'id')->latest();
    }

    // ── Wallet (advance + security deposit) ──────────────────────────────────

    /**
     * Ledger of money this client has handed over that is not income yet.
     */
    public function walletTransactions()
    {
        return $this->hasMany(ClientWalletTransaction::class)->orderBy('id', 'desc');
    }

    /**
     * Prepaid money (অগ্রিম) waiting to be used against future bills.
     */
    public function getAdvanceBalanceAttribute(): float
    {
        return ClientWalletTransaction::balanceFor((int) $this->id, ClientWalletTransaction::WALLET_ADVANCE);
    }

    /**
     * Refundable security deposit (জামানত) held for this client.
     */
    public function getSecurityDepositBalanceAttribute(): float
    {
        return ClientWalletTransaction::balanceFor((int) $this->id, ClientWalletTransaction::WALLET_DEPOSIT);
    }
}


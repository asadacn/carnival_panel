<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A staff member who is paid a monthly salary. May be linked to a technician (tickets screen).
 */
class Employee extends Model
{
    use SoftDeletes;

    public $table = 'employees';

    protected $fillable = [
        'name', 'phone', 'designation', 'join_date', 'monthly_salary', 'payment_method', 'payment_account',
        'nid', 'address', 'status', 'left_at', 'notes', 'technician_id', 'created_by',
    ];

    protected $casts = [
        'join_date' => 'date',
        'left_at' => 'date',
        'monthly_salary' => 'float',
        'technician_id' => 'integer',
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    /** Paid-by options. Keys match OfficeExpense::PAYMENT_METHODS so salary lands in the expense ledger as-is. */
    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'bank' => 'Bank Transfer',
    ];

    /** Suggestions only - designation is free text. */
    public const DESIGNATIONS = [
        'Manager', 'Accountant', 'Office Staff', 'Technician', 'Line Man', 'Bill Collector', 'Support Executive', 'Network Engineer',
    ];

    public function technician()
    {
        return $this->belongsTo(Technician::class);
    }

    public function slips()
    {
        return $this->hasMany(SalarySlip::class);
    }

    public function payments()
    {
        return $this->hasMany(SalaryPayment::class);
    }

    public function advances()
    {
        return $this->hasMany(SalaryAdvance::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ACTIVE);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $like = '%' . addcslashes($term, '\\%_') . '%';

        return $q->where(function ($w) use ($like) {
            $w->where('employees.name', 'like', $like)
              ->orWhere('employees.phone', 'like', $like)
              ->orWhere('employees.designation', 'like', $like)
              ->orWhere('employees.payment_account', 'like', $like)
              ->orWhere('employees.nid', 'like', $like);
        });
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst((string) $this->payment_method);
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first . $last);
    }

    /** Advance still to be recovered: everything given minus everything taken back through salary slips. */
    public function advanceBalance(): float
    {
        $given = (float) $this->advances()->sum('amount');
        $recovered = (float) $this->slips()->sum('advance_deduction');

        return round(max(0, $given - $recovered), 2);
    }
}

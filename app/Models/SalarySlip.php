<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One employee's salary for one month (unique per employee + year + month).
 * net = basic + bonus - deduction - advance_deduction; status follows paid_amount.
 */
class SalarySlip extends Model
{
    public $table = 'salary_slips';

    protected $fillable = [
        'employee_id', 'year', 'month', 'basic_salary', 'bonus', 'deduction', 'advance_deduction',
        'net_salary', 'paid_amount', 'status', 'note', 'created_by',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'basic_salary' => 'float',
        'bonus' => 'float',
        'deduction' => 'float',
        'advance_deduction' => 'float',
        'net_salary' => 'float',
        'paid_amount' => 'float',
    ];

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';

    public const STATUSES = [
        self::STATUS_UNPAID => 'Unpaid',
        self::STATUS_PARTIAL => 'Partly paid',
        self::STATUS_PAID => 'Paid',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function payments()
    {
        return $this->hasMany(SalaryPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function scopeForPeriod($q, int $year, int $month)
    {
        return $q->where('salary_slips.year', $year)->where('salary_slips.month', $month);
    }

    public static function computeNet(float $basic, float $bonus, float $deduction, float $advance): float
    {
        return round($basic + $bonus - $deduction - $advance, 2);
    }

    public static function statusFor(float $net, float $paid): string
    {
        if ($paid <= 0.004) {
            return $net <= 0.004 ? self::STATUS_PAID : self::STATUS_UNPAID;
        }

        return $paid + 0.004 >= $net ? self::STATUS_PAID : self::STATUS_PARTIAL;
    }

    /** Recompute net, paid and status from the stored parts and the payments. */
    public function refreshTotals(): self
    {
        $this->net_salary = self::computeNet($this->basic_salary, $this->bonus, $this->deduction, $this->advance_deduction);
        $this->paid_amount = round((float) SalaryPayment::where('salary_slip_id', $this->id)->sum('amount'), 2);
        $this->status = self::statusFor($this->net_salary, $this->paid_amount);
        $this->save();

        return $this;
    }

    public function getGrossAttribute(): float
    {
        return round($this->basic_salary + $this->bonus, 2);
    }

    public function getDueAttribute(): float
    {
        return round(max(0, $this->net_salary - $this->paid_amount), 2);
    }

    public function getPeriodAttribute(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function getPeriodLabelAttribute(): string
    {
        return Carbon::create($this->year, $this->month, 1)->format('F Y');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}

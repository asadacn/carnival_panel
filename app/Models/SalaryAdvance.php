<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Advance / loan paid to an employee. It is taken back through salary_slips.advance_deduction:
 * `installment` per month, or everything from the next salary when installment is empty.
 */
class SalaryAdvance extends Model
{
    public $table = 'salary_advances';

    protected $fillable = [
        'employee_id', 'amount', 'installment', 'given_on', 'method', 'reason', 'office_expense_id', 'created_by',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'amount' => 'float',
        'installment' => 'float',
        'given_on' => 'date',
        'office_expense_id' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function expense()
    {
        return $this->belongsTo(OfficeExpense::class, 'office_expense_id');
    }

    public function getMethodLabelAttribute(): string
    {
        return Employee::PAYMENT_METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}

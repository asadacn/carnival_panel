<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money paid against a salary slip. office_expense_id points at the matching Daily Expenses row. */
class SalaryPayment extends Model
{
    public $table = 'salary_payments';

    protected $fillable = [
        'salary_slip_id', 'employee_id', 'amount', 'method', 'paid_on', 'reference', 'note', 'office_expense_id', 'created_by',
    ];

    protected $casts = [
        'salary_slip_id' => 'integer',
        'employee_id' => 'integer',
        'amount' => 'float',
        'paid_on' => 'date',
        'office_expense_id' => 'integer',
    ];

    public function slip()
    {
        return $this->belongsTo(SalarySlip::class, 'salary_slip_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function expense()
    {
        return $this->belongsTo(OfficeExpense::class, 'office_expense_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getMethodLabelAttribute(): string
    {
        return Employee::PAYMENT_METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}

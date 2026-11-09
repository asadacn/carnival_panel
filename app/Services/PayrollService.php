<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OfficeExpense;
use App\Models\SalaryAdvance;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Salary sheet, salary payments and advances.
 *
 * Ledger: every salary payment and every advance handed out also writes one Daily Expenses row
 * (office_expenses, category "salary"), linked back through office_expense_id. Removing the payment / advance
 * removes (soft-deletes) that expense row too, so the expense report always matches the money that left.
 */
class PayrollService
{
    private const EPS = 0.004;

    // ── salary sheet ─────────────────────────────────────────────────────────

    /**
     * Create the month's slip for every active employee who has joined by the end of that month and does not
     * have one yet. Safe to run again: existing slips are never touched (unique employee + year + month).
     *
     * @return array{created:int, existing:int, not_joined:int}
     */
    public function generate(int $year, int $month, ?int $userId = null): array
    {
        $this->assertPeriod($year, $month);
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $active = Employee::active()->orderBy('name')->get();
        $existing = SalarySlip::forPeriod($year, $month)->pluck('employee_id')->flip();

        $created = 0;
        $notJoined = 0;
        foreach ($active as $employee) {
            if ($existing->has($employee->id)) {
                continue;
            }
            if ($employee->join_date && $employee->join_date->toDateString() > $end) {
                $notJoined++;
                continue;
            }

            $basic = round((float) $employee->monthly_salary, 2);
            $advance = $this->suggestedAdvanceDeduction($employee, $basic);
            $net = SalarySlip::computeNet($basic, 0, 0, $advance);

            try {
                SalarySlip::create([
                    'employee_id' => $employee->id, 'year' => $year, 'month' => $month,
                    'basic_salary' => $basic, 'bonus' => 0, 'deduction' => 0, 'advance_deduction' => $advance,
                    'net_salary' => $net, 'paid_amount' => 0, 'status' => SalarySlip::statusFor($net, 0),
                    'note' => $advance > 0 ? 'Advance taken back: ' . number_format($advance, 2) : null,
                    'created_by' => $userId,
                ]);
                $created++;
            } catch (QueryException $e) {
                // someone else generated the same slip a moment ago (unique key): leave theirs alone
                if ((string) $e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }

        return ['created' => $created, 'existing' => $existing->count(), 'not_joined' => $notJoined];
    }

    /** Active employees who would get a slip if the month were generated now. */
    public function missingCount(int $year, int $month): int
    {
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        return Employee::active()
            ->where(function ($q) use ($end) {
                $q->whereNull('join_date')->orWhere('join_date', '<=', $end);
            })
            ->whereNotIn('id', SalarySlip::forPeriod($year, $month)->select('employee_id'))
            ->count();
    }

    /**
     * How much advance to take back from a salary: each advance still open gives its installment (or all
     * that is left of it when it has no installment), oldest first, capped at what the salary can bear.
     */
    public function suggestedAdvanceDeduction(Employee $employee, float $available, ?int $exceptSlipId = null): float
    {
        $recovered = (float) SalarySlip::where('employee_id', $employee->id)
            ->when($exceptSlipId, function ($q) use ($exceptSlipId) {
                $q->where('id', '!=', $exceptSlipId);
            })
            ->sum('advance_deduction');

        $suggest = 0.0;
        foreach (SalaryAdvance::where('employee_id', $employee->id)->orderBy('given_on')->orderBy('id')->get() as $adv) {
            $left = (float) $adv->amount;
            $take = min($left, $recovered);
            $left -= $take;
            $recovered -= $take;
            if ($left > self::EPS) {
                $suggest += ($adv->installment && $adv->installment > 0) ? min($left, (float) $adv->installment) : $left;
            }
        }

        return round(max(0, min($suggest, $available)), 2);
    }

    /** Advance still open for this employee, not counting what the given slip already takes back. */
    public function advanceAvailable(Employee $employee, ?int $exceptSlipId = null): float
    {
        $given = (float) SalaryAdvance::where('employee_id', $employee->id)->sum('amount');
        $recovered = (float) SalarySlip::where('employee_id', $employee->id)
            ->when($exceptSlipId, function ($q) use ($exceptSlipId) {
                $q->where('id', '!=', $exceptSlipId);
            })
            ->sum('advance_deduction');

        return round(max(0, $given - $recovered), 2);
    }

    /** Change basic / bonus / deduction / advance taken back / note on one slip. */
    public function adjust(SalarySlip $slip, array $data): SalarySlip
    {
        return DB::transaction(function () use ($slip, $data) {
            /** @var SalarySlip $slip */
            $slip = SalarySlip::lockForUpdate()->findOrFail($slip->id);
            $employee = Employee::withTrashed()->findOrFail($slip->employee_id);

            // a field that is sent empty means 0; a field that is not sent at all keeps its current value
            $pick = function (string $k) use ($data, $slip) {
                return round(array_key_exists($k, $data) ? (float) ($data[$k] ?? 0) : (float) $slip->{$k}, 2);
            };
            $basic = $pick('basic_salary');
            $bonus = $pick('bonus');
            $deduction = $pick('deduction');
            $advance = $pick('advance_deduction');

            foreach (['Basic salary' => $basic, 'Bonus' => $bonus, 'Deduction' => $deduction, 'Advance taken back' => $advance] as $label => $v) {
                if ($v < 0) {
                    throw new PayrollException("{$label} cannot be negative.");
                }
            }

            $open = $this->advanceAvailable($employee, $slip->id);
            if ($advance > $open + self::EPS) {
                throw new PayrollException('Only ' . number_format($open, 2) . ' of advance is still open for ' . $employee->name . '.');
            }

            $net = SalarySlip::computeNet($basic, $bonus, $deduction, $advance);
            if ($net < -self::EPS) {
                throw new PayrollException('Deductions are more than the salary: net pay would be ' . number_format($net, 2) . '.');
            }
            $paid = (float) SalaryPayment::where('salary_slip_id', $slip->id)->sum('amount');
            if ($net + self::EPS < $paid) {
                throw new PayrollException('Already paid ' . number_format($paid, 2) . ', so net pay cannot go below that. Remove a payment first.');
            }

            $slip->fill([
                'basic_salary' => $basic, 'bonus' => $bonus, 'deduction' => $deduction, 'advance_deduction' => $advance,
                'note' => isset($data['note']) ? (mb_substr(trim((string) $data['note']), 0, 255) ?: null) : $slip->note,
            ]);

            return $slip->refreshTotals();
        });
    }

    public function deleteSlip(SalarySlip $slip): void
    {
        DB::transaction(function () use ($slip) {
            $slip = SalarySlip::lockForUpdate()->findOrFail($slip->id);
            if (SalaryPayment::where('salary_slip_id', $slip->id)->exists()) {
                throw new PayrollException('This salary already has payments. Remove the payments first.');
            }
            $slip->delete();
        });
    }

    // ── payments ─────────────────────────────────────────────────────────────

    /**
     * Pay all or part of what is still due on a slip.
     *
     * @param array{amount:float|string, method:string, paid_on?:string, reference?:?string, note?:?string} $data
     */
    public function pay(SalarySlip $slip, array $data, ?int $userId = null): SalaryPayment
    {
        $method = (string) ($data['method'] ?? '');
        if (!array_key_exists($method, Employee::PAYMENT_METHODS)) {
            throw new PayrollException('Choose how the salary was paid.');
        }
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new PayrollException('Amount must be more than zero.');
        }
        $paidOn = Carbon::parse($data['paid_on'] ?? Carbon::today())->toDateString();

        return DB::transaction(function () use ($slip, $data, $userId, $method, $amount, $paidOn) {
            /** @var SalarySlip $slip */
            $slip = SalarySlip::lockForUpdate()->findOrFail($slip->id);
            $slip->refreshTotals();
            $employee = Employee::withTrashed()->findOrFail($slip->employee_id);

            if ($slip->due <= self::EPS) {
                throw new PayrollException($employee->name . "'s salary for " . $slip->period_label . ' is already fully paid.');
            }
            if ($amount > $slip->due + self::EPS) {
                throw new PayrollException('Only ' . number_format($slip->due, 2) . ' is due on this salary.');
            }

            $reference = isset($data['reference']) ? (mb_substr(trim((string) $data['reference']), 0, 100) ?: null) : null;
            $note = isset($data['note']) ? (mb_substr(trim((string) $data['note']), 0, 255) ?: null) : null;

            $expense = OfficeExpense::create([
                'expense_date' => $paidOn,
                'category' => 'salary',
                'title' => mb_substr('Salary: ' . $employee->name . ' (' . $slip->period_label . ')', 0, 120),
                'description' => 'Salary payment for ' . $slip->period_label . ($employee->designation ? ' · ' . $employee->designation : ''),
                'amount' => $amount,
                'payment_method' => $method,
                'reference_number' => $reference,
                'notes' => $note,
                'created_by' => $userId,
            ]);

            $payment = SalaryPayment::create([
                'salary_slip_id' => $slip->id, 'employee_id' => $employee->id, 'amount' => $amount, 'method' => $method,
                'paid_on' => $paidOn, 'reference' => $reference, 'note' => $note,
                'office_expense_id' => $expense->id, 'created_by' => $userId,
            ]);

            $slip->refreshTotals();

            return $payment;
        });
    }

    /** Undo a payment (wrong amount, paid twice ...). Its Daily Expenses row goes too. */
    public function deletePayment(SalaryPayment $payment): SalarySlip
    {
        return DB::transaction(function () use ($payment) {
            $slip = SalarySlip::lockForUpdate()->findOrFail($payment->salary_slip_id);
            if ($payment->office_expense_id) {
                optional(OfficeExpense::find($payment->office_expense_id))->delete();
            }
            $payment->delete();

            return $slip->refreshTotals();
        });
    }

    // ── advances ─────────────────────────────────────────────────────────────

    public function giveAdvance(Employee $employee, array $data, ?int $userId = null): SalaryAdvance
    {
        $method = (string) ($data['method'] ?? '');
        if (!array_key_exists($method, Employee::PAYMENT_METHODS)) {
            throw new PayrollException('Choose how the advance was paid.');
        }
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new PayrollException('Amount must be more than zero.');
        }
        $installment = isset($data['installment']) && $data['installment'] !== '' ? round((float) $data['installment'], 2) : null;
        if ($installment !== null && ($installment <= 0 || $installment > $amount + self::EPS)) {
            throw new PayrollException('Monthly cut must be more than zero and not more than the advance.');
        }
        $givenOn = Carbon::parse($data['given_on'] ?? Carbon::today())->toDateString();
        $reason = isset($data['reason']) ? (mb_substr(trim((string) $data['reason']), 0, 255) ?: null) : null;

        return DB::transaction(function () use ($employee, $userId, $method, $amount, $installment, $givenOn, $reason) {
            $expense = OfficeExpense::create([
                'expense_date' => $givenOn,
                'category' => 'salary',
                'title' => mb_substr('Salary advance: ' . $employee->name, 0, 120),
                'description' => 'Advance against salary' . ($installment ? ', ' . number_format($installment, 2) . ' to be cut per month' : ', cut from next salary'),
                'amount' => $amount,
                'payment_method' => $method,
                'notes' => $reason,
                'created_by' => $userId,
            ]);

            return SalaryAdvance::create([
                'employee_id' => $employee->id, 'amount' => $amount, 'installment' => $installment, 'given_on' => $givenOn,
                'method' => $method, 'reason' => $reason, 'office_expense_id' => $expense->id, 'created_by' => $userId,
            ]);
        });
    }

    public function deleteAdvance(SalaryAdvance $advance): void
    {
        DB::transaction(function () use ($advance) {
            $given = (float) SalaryAdvance::where('employee_id', $advance->employee_id)->lockForUpdate()->sum('amount');
            $recovered = (float) SalarySlip::where('employee_id', $advance->employee_id)->sum('advance_deduction');
            if ($recovered > $given - (float) $advance->amount + self::EPS) {
                throw new PayrollException('Part of this advance has already been cut from a salary. Change the advance cut on that salary first.');
            }
            if ($advance->office_expense_id) {
                optional(OfficeExpense::find($advance->office_expense_id))->delete();
            }
            $advance->delete();
        });
    }

    /**
     * Per-advance progress for one employee (oldest advance is taken back first).
     *
     * @return array<int, array{recovered:float, left:float}> keyed by advance id
     */
    public function advanceProgress(int $employeeId): array
    {
        $recovered = (float) SalarySlip::where('employee_id', $employeeId)->sum('advance_deduction');
        $out = [];
        foreach (SalaryAdvance::where('employee_id', $employeeId)->orderBy('given_on')->orderBy('id')->get() as $adv) {
            $take = min((float) $adv->amount, $recovered);
            $recovered -= $take;
            $out[$adv->id] = ['recovered' => round($take, 2), 'left' => round((float) $adv->amount - $take, 2)];
        }

        return $out;
    }

    // ── numbers ──────────────────────────────────────────────────────────────

    /** Totals for one month's sheet. */
    public function summary(int $year, int $month): array
    {
        $row = SalarySlip::forPeriod($year, $month)->selectRaw('
            COUNT(*) as employees,
            COALESCE(SUM(basic_salary),0) as basic, COALESCE(SUM(bonus),0) as bonus,
            COALESCE(SUM(deduction),0) as deduction, COALESCE(SUM(advance_deduction),0) as advance,
            COALESCE(SUM(net_salary),0) as net, COALESCE(SUM(paid_amount),0) as paid,
            SUM(status = ?) as paid_count, SUM(status = ?) as partial_count, SUM(status = ?) as unpaid_count
        ', [SalarySlip::STATUS_PAID, SalarySlip::STATUS_PARTIAL, SalarySlip::STATUS_UNPAID])->first();

        $net = round((float) $row->net, 2);
        $paid = round((float) $row->paid, 2);

        return [
            'employees' => (int) $row->employees,
            'basic' => round((float) $row->basic, 2),
            'bonus' => round((float) $row->bonus, 2),
            'deduction' => round((float) $row->deduction, 2),
            'advance' => round((float) $row->advance, 2),
            'gross' => round((float) $row->basic + (float) $row->bonus, 2),
            'net' => $net,
            'paid' => $paid,
            'due' => round(max(0, $net - $paid), 2),
            'rate' => $net > 0 ? (int) round($paid / $net * 100) : 0,
            'paid_count' => (int) $row->paid_count,
            'partial_count' => (int) $row->partial_count,
            'unpaid_count' => (int) $row->unpaid_count,
        ];
    }

    /** Month-by-month totals of one year (only months that have a sheet). */
    public function yearOverview(int $year): array
    {
        return SalarySlip::where('year', $year)
            ->selectRaw('month, COUNT(*) as employees, SUM(net_salary) as net, SUM(paid_amount) as paid')
            ->groupBy('month')->orderBy('month')->get()
            ->map(function ($r) use ($year) {
                $net = round((float) $r->net, 2);
                $paid = round((float) $r->paid, 2);

                return [
                    'month' => (int) $r->month,
                    'period' => sprintf('%04d-%02d', $year, $r->month),
                    'label' => Carbon::create($year, (int) $r->month, 1)->format('F'),
                    'employees' => (int) $r->employees,
                    'net' => $net, 'paid' => $paid, 'due' => round(max(0, $net - $paid), 2),
                ];
            })->all();
    }

    /** Paid against one month's sheet, by method. */
    public function methodBreakdown(int $year, int $month): array
    {
        return SalaryPayment::whereIn('salary_slip_id', SalarySlip::forPeriod($year, $month)->select('id'))
            ->selectRaw('method, COUNT(*) as payments, SUM(amount) as total')
            ->groupBy('method')->orderByDesc('total')->get()
            ->map(function ($r) {
                return [
                    'method' => $r->method,
                    'label' => Employee::PAYMENT_METHODS[$r->method] ?? ucfirst((string) $r->method),
                    'payments' => (int) $r->payments,
                    'total' => round((float) $r->total, 2),
                ];
            })->all();
    }

    /** "2026-11" → [2026, 11]; anything else → the current month. */
    public static function parsePeriod(?string $period): array
    {
        if (is_string($period) && preg_match('/^(\d{4})-(\d{2})$/', $period, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            if ($y >= 2000 && $y <= 2100 && $mo >= 1 && $mo <= 12) {
                return [$y, $mo];
            }
        }
        $now = Carbon::now('Asia/Dhaka');

        return [$now->year, $now->month];
    }

    private function assertPeriod(int $year, int $month): void
    {
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new PayrollException('Invalid month.');
        }
    }
}

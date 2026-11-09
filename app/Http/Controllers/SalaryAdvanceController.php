<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\SalarySlip;
use App\Services\PayrollException;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Advances / loans against salary (/salary-advances). */
class SalaryAdvanceController extends Controller
{
    /** @var PayrollService */
    private $payroll;

    public function __construct(PayrollService $payroll)
    {
        $this->payroll = $payroll;
    }

    public function index(Request $request)
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'show' => $request->query('show') === 'all' ? 'all' : 'open',
        ];

        $advances = SalaryAdvance::with('employee')
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $q->whereHas('employee', function ($e) use ($filters) {
                    $e->withTrashed()->search($filters['q']);
                });
            })
            ->orderByDesc('given_on')->orderByDesc('id')->get();

        $progress = [];
        foreach ($advances->pluck('employee_id')->unique() as $eid) {
            $progress += $this->payroll->advanceProgress($eid);
        }
        $openCount = $advances->filter(function ($a) use ($progress) {
            return ($progress[$a->id]['left'] ?? 0) > 0.004;
        })->count();
        if ($filters['show'] === 'open') {
            $advances = $advances->filter(function ($a) use ($progress) {
                return ($progress[$a->id]['left'] ?? 0) > 0.004;
            })->values();
        }

        $now = Carbon::now('Asia/Dhaka');

        return view('salaries.advances', [
            'advances' => $advances,
            'progress' => $progress,
            'filters' => $filters,
            'openCount' => $openCount,
            'allCount' => SalaryAdvance::count(),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'designation', 'monthly_salary']),
            'methods' => Employee::PAYMENT_METHODS,
            'today' => $now->toDateString(),
            'kpi' => [
                'open' => round(max(0, (float) SalaryAdvance::sum('amount') - (float) SalarySlip::sum('advance_deduction')), 2),
                'month' => round((float) SalaryAdvance::whereYear('given_on', $now->year)->whereMonth('given_on', $now->month)->sum('amount'), 2),
                'recovered' => round((float) SalarySlip::sum('advance_deduction'), 2),
                'monthLabel' => $now->format('F Y'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'installment' => 'nullable|numeric|min:0.01|max:9999999',
            'given_on' => 'required|date',
            'method' => ['required', Rule::in(array_keys(Employee::PAYMENT_METHODS))],
            'reason' => 'nullable|string|max:255',
        ]);
        $employee = Employee::findOrFail($data['employee_id']);

        try {
            $this->payroll->giveAdvance($employee, $data, Auth::id());
        } catch (PayrollException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Advance of ' . number_format($data['amount'], 2) . ' given to ' . $employee->name
            . '. It will be cut from ' . (!empty($data['installment']) ? 'each salary (' . number_format($data['installment'], 2) . '/month).' : 'the next salary.'));
    }

    public function destroy(SalaryAdvance $advance)
    {
        try {
            $this->payroll->deleteAdvance($advance);
        } catch (PayrollException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Advance removed (and its Daily Expenses entry).');
    }
}

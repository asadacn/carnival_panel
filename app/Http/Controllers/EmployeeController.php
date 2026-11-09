<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use App\Models\Technician;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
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
            'status' => in_array($request->query('status'), ['active', 'inactive', 'all'], true) ? $request->query('status') : 'active',
            'designation' => trim((string) $request->query('designation', '')),
            'sort' => in_array($request->query('sort'), ['name', 'salary', 'newest', 'joined'], true) ? $request->query('sort') : 'name',
        ];

        $base = Employee::query()->search($filters['q'])
            ->when($filters['designation'] !== '', function ($q) use ($filters) {
                $q->where('designation', $filters['designation']);
            });

        $counts = [
            'active' => (clone $base)->where('status', Employee::STATUS_ACTIVE)->count(),
            'inactive' => (clone $base)->where('status', Employee::STATUS_INACTIVE)->count(),
        ];
        $counts['all'] = $counts['active'] + $counts['inactive'];

        $list = (clone $base)->when($filters['status'] !== 'all', function ($q) use ($filters) {
            $q->where('status', $filters['status']);
        });
        switch ($filters['sort']) {
            case 'salary': $list->orderByDesc('monthly_salary')->orderBy('name'); break;
            case 'newest': $list->orderByDesc('id'); break;
            case 'joined': $list->orderByRaw('join_date IS NULL')->orderBy('join_date')->orderBy('name'); break;
            default: $list->orderBy('name');
        }

        $now = Carbon::now('Asia/Dhaka');
        $employees = $list->paginate(25)->withQueryString();

        // this month's slip + open advance for the employees on this page
        $ids = $employees->pluck('id');
        $slips = SalarySlip::forPeriod($now->year, $now->month)->whereIn('employee_id', $ids)->get()->keyBy('employee_id');
        $given = SalaryAdvance::whereIn('employee_id', $ids)->groupBy('employee_id')->selectRaw('employee_id, SUM(amount) s')->pluck('s', 'employee_id');
        $taken = SalarySlip::whereIn('employee_id', $ids)->groupBy('employee_id')->selectRaw('employee_id, SUM(advance_deduction) s')->pluck('s', 'employee_id');
        $advanceOpen = $ids->mapWithKeys(function ($id) use ($given, $taken) {
            return [$id => round(max(0, (float) ($given[$id] ?? 0) - (float) ($taken[$id] ?? 0)), 2)];
        });

        $totalGiven = (float) SalaryAdvance::sum('amount');
        $totalTaken = (float) SalarySlip::sum('advance_deduction');

        return view('employees.index', [
            'employees' => $employees,
            'filters' => $filters,
            'counts' => $counts,
            'designations' => Employee::query()->select('designation')->distinct()->orderBy('designation')->pluck('designation'),
            'slips' => $slips,
            'advanceOpen' => $advanceOpen,
            'kpi' => [
                'active' => Employee::active()->count(),
                'payroll' => round((float) Employee::active()->sum('monthly_salary'), 2),
                'month' => $this->payroll->summary($now->year, $now->month),
                'missing' => $this->payroll->missingCount($now->year, $now->month),
                'advance' => round(max(0, $totalGiven - $totalTaken), 2),
            ],
            'period' => $now->format('Y-m'),
            'periodLabel' => $now->format('F Y'),
        ]);
    }

    public function create(Request $request)
    {
        $employee = new Employee([
            'status' => Employee::STATUS_ACTIVE,
            'payment_method' => 'cash',
            'join_date' => Carbon::today('Asia/Dhaka'),
        ]);

        // "Add as employee" from a technician: prefill from that record
        if ($request->filled('technician_id') && ($tech = Technician::find($request->query('technician_id')))) {
            $employee->fill(['name' => $tech->name, 'phone' => $tech->phone, 'designation' => 'Technician', 'technician_id' => $tech->id]);
        }

        return view('employees.form', $this->formData($employee));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = Auth::id();
        $employee = Employee::create($data);

        return redirect()->route('employees.show', $employee)->with('success', $employee->name . ' added.');
    }

    public function show(Employee $employee)
    {
        $slips = $employee->slips()->with('payments')->orderByDesc('year')->orderByDesc('month')->get();
        $advances = $employee->advances()->orderByDesc('given_on')->orderByDesc('id')->get();
        $year = Carbon::now('Asia/Dhaka')->year;

        return view('employees.show', [
            'employee' => $employee->load('technician'),
            'slips' => $slips,
            'advances' => $advances,
            'progress' => $this->payroll->advanceProgress($employee->id),
            'payments' => SalaryPayment::with('slip')->where('employee_id', $employee->id)->orderByDesc('paid_on')->orderByDesc('id')->limit(50)->get(),
            'stats' => [
                'advance' => $employee->advanceBalance(),
                'due' => round($slips->sum(function ($s) { return $s->due; }), 2),
                'paid_year' => round((float) SalaryPayment::where('employee_id', $employee->id)->whereYear('paid_on', $year)->sum('amount'), 2),
                'year' => $year,
            ],
            'methods' => Employee::PAYMENT_METHODS,
        ]);
    }

    public function edit(Employee $employee)
    {
        return view('employees.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $this->validated($request, $employee);
        $employee->update($data);

        return redirect()->route('employees.show', $employee)->with('success', $employee->name . ' updated.');
    }

    /** Deactivate (left the job) or bring back. Salary history stays. */
    public function toggleStatus(Request $request, Employee $employee)
    {
        if ($employee->isActive()) {
            $leftAt = $request->input('left_at');
            $employee->update([
                'status' => Employee::STATUS_INACTIVE,
                'left_at' => $leftAt && strtotime($leftAt) ? Carbon::parse($leftAt)->toDateString() : Carbon::today('Asia/Dhaka')->toDateString(),
            ]);
            $msg = $employee->name . ' deactivated. No new salary will be made for them.';
        } else {
            $employee->update(['status' => Employee::STATUS_ACTIVE, 'left_at' => null]);
            $msg = $employee->name . ' is active again.';
        }

        return redirect()->back()->with('success', $msg);
    }

    /** Only for a record made by mistake: anyone with salary history must be deactivated instead. */
    public function destroy(Employee $employee)
    {
        if ($employee->slips()->exists() || $employee->advances()->exists()) {
            return redirect()->back()->with('error', $employee->name . ' has salary history, so they cannot be deleted. Deactivate them instead.');
        }
        $name = $employee->name;
        $employee->delete();

        return redirect()->route('employees.index')->with('success', $name . ' deleted.');
    }

    private function formData(Employee $employee): array
    {
        $linked = Employee::whereNotNull('technician_id')
            ->when($employee->id, function ($q) use ($employee) {
                $q->where('id', '!=', $employee->id);
            })
            ->pluck('technician_id');

        return [
            'employee' => $employee,
            'methods' => Employee::PAYMENT_METHODS,
            'designations' => collect(Employee::DESIGNATIONS)
                ->merge(Employee::query()->select('designation')->distinct()->pluck('designation'))
                ->filter()->unique()->sort()->values(),
            'technicians' => Technician::whereNotIn('id', $linked)->orderBy('name')->get(['id', 'name', 'phone', 'status']),
        ];
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'designation' => 'required|string|max:80',
            'join_date' => 'nullable|date',
            'monthly_salary' => 'required|numeric|min:0|max:9999999',
            'payment_method' => ['required', Rule::in(array_keys(Employee::PAYMENT_METHODS))],
            'payment_account' => 'nullable|string|max:120',
            'nid' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:1000',
            'status' => ['required', Rule::in([Employee::STATUS_ACTIVE, Employee::STATUS_INACTIVE])],
            'left_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'technician_id' => [
                'nullable', 'integer', 'exists:technicians,id',
                Rule::unique('employees', 'technician_id')->ignore(optional($employee)->id)->whereNull('deleted_at'),
            ],
        ], [
            'phone.regex' => 'Phone may only contain digits, +, - and spaces.',
            'technician_id.unique' => 'That technician is already linked to another employee.',
        ]);

        $data['name'] = trim($data['name']);
        $data['designation'] = trim($data['designation']);
        if ($data['status'] === Employee::STATUS_ACTIVE) {
            $data['left_at'] = null;
        } elseif (empty($data['left_at'])) {
            $data['left_at'] = optional(optional($employee)->left_at)->toDateString() ?: Carbon::today('Asia/Dhaka')->toDateString();
        }

        return $data;
    }
}

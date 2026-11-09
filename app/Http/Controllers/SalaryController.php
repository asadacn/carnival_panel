<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use App\Services\PayrollException;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly salary sheet (/salaries), salary payments, payslip, report and CSV export.
 */
class SalaryController extends Controller
{
    /** @var PayrollService */
    private $payroll;

    public function __construct(PayrollService $payroll)
    {
        $this->payroll = $payroll;
    }

    public function index(Request $request)
    {
        [$year, $month] = PayrollService::parsePeriod($request->query('period'));
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), ['unpaid', 'partial', 'paid', 'open'], true) ? $request->query('status') : 'all',
        ];

        $query = SalarySlip::forPeriod($year, $month)
            ->join('employees', 'employees.id', '=', 'salary_slips.employee_id')
            ->select('salary_slips.*')
            ->with(['employee', 'payments'])
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $q->where(function ($w) use ($filters) {
                    $like = '%' . addcslashes($filters['q'], '\\%_') . '%';
                    $w->where('employees.name', 'like', $like)->orWhere('employees.phone', 'like', $like)
                      ->orWhere('employees.designation', 'like', $like);
                });
            });

        $counts = [];
        foreach (['unpaid', 'partial', 'paid'] as $s) {
            $counts[$s] = (clone $query)->where('salary_slips.status', $s)->count();
        }
        $counts['open'] = $counts['unpaid'] + $counts['partial'];
        $counts['all'] = $counts['open'] + $counts['paid'];

        $slips = $query
            ->when($filters['status'] === 'open', function ($q) {
                $q->whereIn('salary_slips.status', [SalarySlip::STATUS_UNPAID, SalarySlip::STATUS_PARTIAL]);
            })
            ->when(in_array($filters['status'], ['unpaid', 'partial', 'paid'], true), function ($q) use ($filters) {
                $q->where('salary_slips.status', $filters['status']);
            })
            ->orderByRaw("FIELD(salary_slips.status, 'unpaid', 'partial', 'paid')")
            ->orderBy('employees.name')
            ->get();

        $date = Carbon::create($year, $month, 1);

        return view('salaries.index', [
            'slips' => $slips,
            'filters' => $filters,
            'counts' => $counts,
            'summary' => $this->payroll->summary($year, $month),
            'missing' => $this->payroll->missingCount($year, $month),
            'period' => $date->format('Y-m'),
            'periodLabel' => $date->format('F Y'),
            'prev' => $date->copy()->subMonth()->format('Y-m'),
            'next' => $date->copy()->addMonth()->format('Y-m'),
            'methods' => Employee::PAYMENT_METHODS,
            'today' => Carbon::today('Asia/Dhaka')->toDateString(),
            'advanceOpen' => $this->openAdvances($slips),
        ]);
    }

    public function generate(Request $request)
    {
        $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        [$year, $month] = PayrollService::parsePeriod($request->input('period'));
        $label = Carbon::create($year, $month, 1)->format('F Y');

        try {
            $r = $this->payroll->generate($year, $month, Auth::id());
        } catch (PayrollException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($r['created'] === 0) {
            $msg = $r['existing'] > 0
                ? "Salary sheet for {$label} is already up to date ({$r['existing']} employees)."
                : "No active employees to add for {$label}.";

            return redirect()->route('salaries.index', ['period' => sprintf('%04d-%02d', $year, $month)])->with('info', $msg);
        }

        $msg = "Salary for {$r['created']} employee" . ($r['created'] === 1 ? '' : 's') . " added to {$label}.";
        if ($r['existing'] > 0) {
            $msg .= " {$r['existing']} already had it and were left as they were.";
        }

        return redirect()->route('salaries.index', ['period' => sprintf('%04d-%02d', $year, $month)])->with('success', $msg);
    }

    public function adjust(Request $request, SalarySlip $slip)
    {
        $data = $request->validate([
            'basic_salary' => 'required|numeric|min:0|max:9999999',
            'bonus' => 'nullable|numeric|min:0|max:9999999',
            'deduction' => 'nullable|numeric|min:0|max:9999999',
            'advance_deduction' => 'nullable|numeric|min:0|max:9999999',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $slip = $this->payroll->adjust($slip, $data + ['note' => '']);
        } catch (PayrollException $e) {
            return $this->fail($request, $e->getMessage());
        }

        return $this->done($request, 'Salary of ' . $slip->employee->name . ' updated. Net pay ' . number_format($slip->net_salary, 2) . '.', $slip);
    }

    public function pay(Request $request, SalarySlip $slip)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'method' => ['required', Rule::in(array_keys(Employee::PAYMENT_METHODS))],
            'paid_on' => 'required|date|before_or_equal:' . Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $payment = $this->payroll->pay($slip, $data, Auth::id());
        } catch (PayrollException $e) {
            return $this->fail($request, $e->getMessage());
        }

        $slip = $payment->slip->fresh('employee');
        $msg = number_format($payment->amount, 2) . ' paid to ' . $slip->employee->name . '.'
            . ($slip->due > 0 ? ' Still due ' . number_format($slip->due, 2) . '.' : ' Salary fully paid.');

        return $this->done($request, $msg, $slip);
    }

    public function destroyPayment(Request $request, SalaryPayment $payment)
    {
        $slip = $this->payroll->deletePayment($payment);

        return $this->done($request, 'Payment removed (and its Daily Expenses entry).', $slip);
    }

    public function destroy(Request $request, SalarySlip $slip)
    {
        $name = optional($slip->employee)->name;
        try {
            $this->payroll->deleteSlip($slip);
        } catch (PayrollException $e) {
            return $this->fail($request, $e->getMessage());
        }

        return redirect()->route('salaries.index', ['period' => $slip->period])
            ->with('success', "{$name}'s salary for {$slip->period_label} removed from the sheet.");
    }

    public function payslip(SalarySlip $slip)
    {
        $slip->load(['employee', 'payments']);

        return view('salaries.payslip', [
            'slip' => $slip,
            'employee' => $slip->employee,
            'advanceLeft' => $slip->employee ? $slip->employee->advanceBalance() : 0,
        ]);
    }

    public function report(Request $request)
    {
        [$year, $month] = PayrollService::parsePeriod($request->query('period'));
        $date = Carbon::create($year, $month, 1);

        $slips = SalarySlip::forPeriod($year, $month)
            ->join('employees', 'employees.id', '=', 'salary_slips.employee_id')
            ->select('salary_slips.*')->with('employee')
            ->orderBy('employees.name')->get();

        return view('salaries.report', [
            'slips' => $slips,
            'summary' => $this->payroll->summary($year, $month),
            'methods' => $this->payroll->methodBreakdown($year, $month),
            'year' => $year,
            'yearRows' => $this->payroll->yearOverview($year),
            'period' => $date->format('Y-m'),
            'periodLabel' => $date->format('F Y'),
            'prev' => $date->copy()->subMonth()->format('Y-m'),
            'next' => $date->copy()->addMonth()->format('Y-m'),
        ]);
    }

    /** CSV of every slip of a month (?period=YYYY-MM) or of a whole year (?year=YYYY). */
    public function export(Request $request): StreamedResponse
    {
        $query = SalarySlip::query()
            ->join('employees', 'employees.id', '=', 'salary_slips.employee_id')
            ->select('salary_slips.*')
            ->with(['employee', 'payments']);

        if (preg_match('/^\d{4}$/', (string) $request->query('year'))) {
            $year = (int) $request->query('year');
            $query->where('salary_slips.year', $year);
            $name = "salary-{$year}.csv";
        } else {
            [$year, $month] = PayrollService::parsePeriod($request->query('period'));
            $query->forPeriod($year, $month);
            $name = sprintf('salary-%04d-%02d.csv', $year, $month);
        }
        $slips = $query->orderBy('salary_slips.year')->orderBy('salary_slips.month')->orderBy('employees.name')->get();

        return response()->streamDownload(function () use ($slips) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bangla names
            fputcsv($out, ['Month', 'Employee', 'Designation', 'Phone', 'Basic', 'Bonus', 'Deduction', 'Advance cut',
                'Net pay', 'Paid', 'Due', 'Status', 'Last paid on', 'Paid by', 'Note']);
            foreach ($slips as $s) {
                $e = $s->employee;
                $last = $s->payments->last();
                fputcsv($out, [
                    $s->period, $this->csvText(optional($e)->name), $this->csvText(optional($e)->designation), $this->csvText(optional($e)->phone),
                    number_format($s->basic_salary, 2, '.', ''), number_format($s->bonus, 2, '.', ''),
                    number_format($s->deduction, 2, '.', ''), number_format($s->advance_deduction, 2, '.', ''),
                    number_format($s->net_salary, 2, '.', ''), number_format($s->paid_amount, 2, '.', ''),
                    number_format($s->due, 2, '.', ''), $s->status_label,
                    $last ? $last->paid_on->format('Y-m-d') : '',
                    $this->csvText($s->payments->pluck('method_label')->unique()->implode(' + ')),
                    $this->csvText($s->note),
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Stop spreadsheet formula injection (=, +, -, @ at the start of a cell). */
    private function csvText($v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
    }

    /** Open advance per employee on the sheet, not counting what each slip itself already cuts. */
    private function openAdvances($slips): array
    {
        $ids = $slips->pluck('employee_id')->unique();
        $given = \App\Models\SalaryAdvance::whereIn('employee_id', $ids)->groupBy('employee_id')
            ->selectRaw('employee_id, SUM(amount) s')->pluck('s', 'employee_id');
        $taken = SalarySlip::whereIn('employee_id', $ids)->groupBy('employee_id')
            ->selectRaw('employee_id, SUM(advance_deduction) s')->pluck('s', 'employee_id');

        $out = [];
        foreach ($slips as $s) {
            $open = (float) ($given[$s->employee_id] ?? 0) - (float) ($taken[$s->employee_id] ?? 0) + $s->advance_deduction;
            $out[$s->id] = round(max(0, $open), 2);
        }

        return $out;
    }

    private function done(Request $request, string $msg, SalarySlip $slip)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'slip' => $slip->only(['id', 'net_salary', 'paid_amount', 'status'])]);
        }

        return redirect()->back()->with('success', $msg);
    }

    private function fail(Request $request, string $msg)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $msg], 422);
        }

        return redirect()->back()->withInput()->with('error', $msg);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\OfficeExpense;
use App\Models\SalaryAdvance;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use App\Models\Technician;
use App\Models\User;
use App\Services\PayrollException;
use App\Services\PayrollService;
use Carbon\Carbon;
use Tests\LocalDatabaseTestCase;

/**
 * Employees, monthly salary sheet, payments, advances, payslip, report and CSV.
 * Local scratch database only (see LocalDatabaseTestCase).
 */
class EmployeeSalaryTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-09 12:00:00');

        $this->actingAs(User::forceCreate([
            'name' => 'HR Staff', 'email' => 'hr' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(array $o = []): Employee
    {
        self::$seq++;

        return Employee::create($o + [
            'name' => 'Staff ' . self::$seq, 'phone' => '0171100' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'designation' => 'Technician', 'join_date' => '2026-01-01', 'monthly_salary' => 10000,
            'payment_method' => 'bkash', 'payment_account' => '01711000000', 'status' => 'active',
        ]);
    }

    private function payroll(): PayrollService
    {
        return app(PayrollService::class);
    }

    // ── employees ────────────────────────────────────────────────────────────

    public function test_employee_can_be_created_edited_searched_and_deactivated(): void
    {
        $this->post('/employees', ['name' => ''])->assertSessionHasErrors(['name', 'designation', 'monthly_salary']);

        $this->post('/employees', [
            'name' => 'Rahim Uddin', 'phone' => '01712345678', 'designation' => 'Bill Collector', 'join_date' => '2026-03-01',
            'monthly_salary' => '12000', 'payment_method' => 'nagad', 'payment_account' => '01712345678',
            'status' => 'active', 'notes' => 'Area 5',
        ])->assertRedirect();

        $e = Employee::where('name', 'Rahim Uddin')->firstOrFail();
        $this->assertSame(12000.0, $e->monthly_salary);
        $this->assertSame('nagad', $e->payment_method);

        $this->employee(['name' => 'Karim Mia', 'designation' => 'Line Man']);

        $this->get('/employees?q=rahim')->assertOk()->assertSee('Rahim Uddin')->assertDontSee('Karim Mia');
        $this->get('/employees?designation=Line+Man')->assertOk()->assertSee('Karim Mia')->assertDontSee('Rahim Uddin');

        $this->put("/employees/{$e->id}", [
            'name' => 'Rahim Uddin', 'designation' => 'Senior Collector', 'monthly_salary' => '13000',
            'payment_method' => 'cash', 'status' => 'active',
        ])->assertRedirect("/employees/{$e->id}");
        $this->assertSame(13000.0, $e->fresh()->monthly_salary);

        $this->post("/employees/{$e->id}/toggle-status")->assertRedirect();
        $e->refresh();
        $this->assertSame('inactive', $e->status);
        $this->assertSame('2026-11-09', $e->left_at->toDateString());

        // inactive ones are hidden from the default (active) list
        $this->get('/employees')->assertOk()->assertDontSee('>Rahim Uddin</a>', false); // (the flash toast still names them)
        $this->get('/employees?status=inactive')->assertOk()->assertSee('Rahim Uddin');

        $this->post("/employees/{$e->id}/toggle-status");
        $this->assertSame('active', $e->fresh()->status);
        $this->assertNull($e->fresh()->left_at);
    }

    public function test_employee_with_salary_history_cannot_be_deleted_but_a_fresh_one_can(): void
    {
        $fresh = $this->employee();
        $this->delete("/employees/{$fresh->id}")->assertRedirect('/employees');
        $this->assertSoftDeleted('employees', ['id' => $fresh->id]);

        $old = $this->employee();
        $this->payroll()->generate(2026, 11);
        $this->delete("/employees/{$old->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('employees', ['id' => $old->id]);
    }

    public function test_technician_can_be_linked_once(): void
    {
        $tech = Technician::create(['name' => 'Tech One', 'phone' => '01900000001', 'status' => 'active']);

        $this->get('/employees/create?technician_id=' . $tech->id)->assertOk()->assertSee('Tech One');

        $base = ['designation' => 'Technician', 'monthly_salary' => 9000, 'payment_method' => 'cash', 'status' => 'active', 'technician_id' => $tech->id];
        $this->post('/employees', $base + ['name' => 'Tech One'])->assertRedirect();
        $this->post('/employees', $base + ['name' => 'Someone else'])->assertSessionHasErrors('technician_id');
        $this->assertSame(1, Employee::where('technician_id', $tech->id)->count());
    }

    // ── salary sheet ─────────────────────────────────────────────────────────

    public function test_generate_makes_one_slip_per_active_employee_and_never_duplicates(): void
    {
        $a = $this->employee(['monthly_salary' => 15000]);
        $b = $this->employee(['monthly_salary' => 8000, 'join_date' => '2026-11-20']); // joins later this month: included
        $this->employee(['status' => 'inactive']);
        $this->employee(['join_date' => '2026-12-05']); // not joined yet

        $this->post('/salaries/generate', ['period' => '2026-11'])->assertRedirect('/salaries?period=2026-11')->assertSessionHas('success');

        $slips = SalarySlip::forPeriod(2026, 11)->get()->keyBy('employee_id');
        $this->assertCount(2, $slips);
        $this->assertSame(15000.0, $slips[$a->id]->net_salary);
        $this->assertSame('unpaid', $slips[$a->id]->status);
        $this->assertTrue($slips->has($b->id));

        // run again: nothing new, nothing changed
        $slips[$a->id]->update(['bonus' => 500]);
        $this->post('/salaries/generate', ['period' => '2026-11'])->assertSessionHas('info');
        $this->assertSame(2, SalarySlip::forPeriod(2026, 11)->count());
        $this->assertSame(500.0, SalarySlip::find($slips[$a->id]->id)->bonus);

        // a new joiner is picked up by the next run
        $c = $this->employee();
        $this->assertSame(1, $this->payroll()->missingCount(2026, 11));
        $r = $this->payroll()->generate(2026, 11);
        $this->assertSame(['created' => 1, 'existing' => 2, 'not_joined' => 1], $r);
        $this->assertTrue(SalarySlip::forPeriod(2026, 11)->where('employee_id', $c->id)->exists());
    }

    public function test_adjust_recalculates_net_and_guards_limits(): void
    {
        $e = $this->employee(['monthly_salary' => 10000]);
        $this->payroll()->generate(2026, 11);
        $slip = SalarySlip::forPeriod(2026, 11)->firstOrFail();

        $this->put("/salaries/{$slip->id}", ['basic_salary' => 10000, 'bonus' => 1500, 'deduction' => 500, 'advance_deduction' => 0, 'note' => 'Eid bonus'])
            ->assertSessionHas('success');
        $slip->refresh();
        $this->assertSame(11000.0, $slip->net_salary);
        $this->assertSame('Eid bonus', $slip->note);

        // no advance is open, so none can be cut
        $this->putJson("/salaries/{$slip->id}", ['basic_salary' => 10000, 'advance_deduction' => 100])->assertStatus(422);

        // cannot go below what was already paid
        $this->payroll()->pay($slip, ['amount' => 9000, 'method' => 'cash']);
        $this->putJson("/salaries/{$slip->id}", ['basic_salary' => 7000])->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertSame(11000.0, $slip->fresh()->net_salary);
    }

    // ── payments & ledger ────────────────────────────────────────────────────

    public function test_partial_then_full_payment_updates_status_and_writes_expenses(): void
    {
        $e = $this->employee(['name' => 'Payee Person', 'monthly_salary' => 10000]);
        $this->payroll()->generate(2026, 11);
        $slip = SalarySlip::forPeriod(2026, 11)->firstOrFail();

        $this->post("/salaries/{$slip->id}/pay", ['amount' => 4000, 'method' => 'bkash', 'paid_on' => '2026-11-05', 'reference' => 'TX1'])
            ->assertSessionHas('success');
        $slip->refresh();
        $this->assertSame('partial', $slip->status);
        $this->assertSame(4000.0, $slip->paid_amount);

        $exp = OfficeExpense::where('category', 'salary')->firstOrFail();
        $this->assertSame(4000.0, $exp->amount);
        $this->assertSame('bkash', $exp->payment_method);
        $this->assertSame('2026-11-05', $exp->expense_date->toDateString());
        $this->assertStringContainsString('Payee Person', $exp->title);
        $this->assertSame($exp->id, SalaryPayment::firstOrFail()->office_expense_id);

        // more than due is refused
        $this->postJson("/salaries/{$slip->id}/pay", ['amount' => 6000.01, 'method' => 'cash', 'paid_on' => '2026-11-09'])->assertStatus(422);
        $this->postJson("/salaries/{$slip->id}/pay", ['amount' => 100, 'method' => 'card', 'paid_on' => '2026-11-09'])->assertStatus(422);

        $this->post("/salaries/{$slip->id}/pay", ['amount' => 6000, 'method' => 'cash', 'paid_on' => '2026-11-09']);
        $slip->refresh();
        $this->assertSame('paid', $slip->status);
        $this->assertSame(0.0, $slip->due);
        $this->assertSame(10000.0, (float) OfficeExpense::where('category', 'salary')->sum('amount'));

        // a paid slip takes no more money and cannot be removed
        $this->postJson("/salaries/{$slip->id}/pay", ['amount' => 1, 'method' => 'cash', 'paid_on' => '2026-11-09'])->assertStatus(422);
        $this->delete("/salaries/{$slip->id}")->assertSessionHas('error');

        // undo the second payment: back to partly paid, and its expense row is gone
        $second = SalaryPayment::orderByDesc('id')->firstOrFail();
        $this->delete("/salary-payments/{$second->id}")->assertSessionHas('success');
        $slip->refresh();
        $this->assertSame('partial', $slip->status);
        $this->assertSame(4000.0, (float) OfficeExpense::where('category', 'salary')->sum('amount'));
        $this->assertSoftDeleted('office_expenses', ['id' => $second->office_expense_id]);
    }

    // ── advances ─────────────────────────────────────────────────────────────

    public function test_advance_is_cut_from_salaries_by_installment(): void
    {
        $e = $this->employee(['monthly_salary' => 10000]);

        $this->post('/salary-advances', ['employee_id' => $e->id, 'amount' => 5000, 'installment' => 2000, 'given_on' => '2026-10-20', 'method' => 'cash', 'reason' => 'Medical'])
            ->assertSessionHas('success');
        $this->assertSame(5000.0, $e->advanceBalance());
        $this->assertSame(5000.0, (float) OfficeExpense::where('category', 'salary')->sum('amount'));

        $this->payroll()->generate(2026, 10);
        $this->payroll()->generate(2026, 11);
        $this->payroll()->generate(2026, 12);
        $this->payroll()->generate(2027, 1);

        $cuts = SalarySlip::where('employee_id', $e->id)->orderBy('year')->orderBy('month')->pluck('advance_deduction')->all();
        $this->assertSame([2000.0, 2000.0, 1000.0, 0.0], $cuts);
        $this->assertSame(8000.0, SalarySlip::forPeriod(2026, 10)->first()->net_salary);
        $this->assertSame(0.0, $e->advanceBalance());

        // already recovered: cannot be removed
        $adv = SalaryAdvance::firstOrFail();
        $this->delete("/salary-advances/{$adv->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('salary_advances', ['id' => $adv->id]);
    }

    public function test_advance_without_installment_is_cut_whole_and_capped_by_salary(): void
    {
        $e = $this->employee(['monthly_salary' => 3000]);
        $this->payroll()->giveAdvance($e, ['amount' => 5000, 'method' => 'bkash', 'given_on' => '2026-11-01']);

        $this->payroll()->generate(2026, 11);
        $slip = SalarySlip::forPeriod(2026, 11)->firstOrFail();
        $this->assertSame(3000.0, $slip->advance_deduction);
        $this->assertSame(0.0, $slip->net_salary);
        $this->assertSame('paid', $slip->status); // nothing to pay out
        $this->assertSame(2000.0, $e->advanceBalance());

        // a not-yet-recovered advance can be removed with its expense row
        $e2 = $this->employee();
        $adv = $this->payroll()->giveAdvance($e2, ['amount' => 700, 'method' => 'cash']);
        $this->delete("/salary-advances/{$adv->id}")->assertSessionHas('success');
        $this->assertDatabaseMissing('salary_advances', ['id' => $adv->id]);
        $this->assertSoftDeleted('office_expenses', ['id' => $adv->office_expense_id]);
    }

    public function test_service_refuses_bad_amounts(): void
    {
        $e = $this->employee();
        $this->expectException(PayrollException::class);
        $this->payroll()->giveAdvance($e, ['amount' => 1000, 'installment' => 2000, 'method' => 'cash']);
    }

    // ── pages, payslip, report, CSV ──────────────────────────────────────────

    public function test_pages_render(): void
    {
        $e = $this->employee(['name' => 'Page Person']);
        $this->payroll()->giveAdvance($e, ['amount' => 1000, 'installment' => 500, 'method' => 'cash', 'given_on' => '2026-11-01']);
        $this->payroll()->generate(2026, 11);
        $slip = SalarySlip::forPeriod(2026, 11)->firstOrFail();
        $this->payroll()->adjust($slip, ['basic_salary' => 10000, 'bonus' => 250, 'deduction' => 0, 'advance_deduction' => 500]);
        $this->payroll()->pay($slip, ['amount' => 3000, 'method' => 'nagad', 'reference' => 'NG-77']);

        $this->get('/employees')->assertOk()->assertSee('Page Person')->assertSee('Salary Sheet');
        $this->get('/employees/create')->assertOk();
        $this->get("/employees/{$e->id}")->assertOk()->assertSee('November 2026')->assertSee('NG-77');
        $this->get("/employees/{$e->id}/edit")->assertOk()->assertSee('Page Person');
        $this->get('/salaries?period=2026-11')->assertOk()->assertSee('Page Person')->assertSee('Partly paid');
        $this->get('/salaries?period=2026-11&status=paid')->assertOk()->assertDontSee('Page Person</a>', false);
        $this->get('/salaries?period=2026-12')->assertOk()->assertSee('Make December 2026 salary');
        $this->get('/salary-advances')->assertOk()->assertSee('Page Person');
        $this->get('/salaries/report?period=2026-11')->assertOk()->assertSee('Page Person')->assertSee('Nagad');
        $this->get("/salaries/{$slip->id}/payslip")->assertOk()->assertSee('Page Person')->assertSee('9,750.00')->assertSee('6,750.00')->assertSee('NG-77');
    }

    public function test_csv_export_has_every_row_and_neutralises_formulas(): void
    {
        $this->employee(['name' => '=HYPERLINK("x")']);
        $this->employee(['name' => 'Plain Name']);
        $this->payroll()->generate(2026, 10);
        $this->payroll()->generate(2026, 11);

        $csv = $this->get('/salaries/export?period=2026-11')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(3, $lines); // header + 2
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Plain Name', $csv);

        $year = $this->get('/salaries/export?year=2026')->assertOk()->streamedContent();
        $this->assertCount(5, array_values(array_filter(explode("\n", trim($year)))));
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $this->get('/employees')->assertRedirect('/login');
        $this->get('/salaries')->assertRedirect('/login');
    }
}

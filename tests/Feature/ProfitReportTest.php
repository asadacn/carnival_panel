<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\HotspotPayment;
use App\Models\Isp;
use App\Models\OfficeExpense;
use App\Models\User;
use App\Services\ProfitReport;
use Carbon\Carbon;
use Tests\LocalDatabaseTestCase;

/** Profit and loss: only the office's own part of a bill is income, nothing is counted twice, admins only. */
class ProfitReportTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 18:00:00');
        OfficeExpense::query()->forceDelete();
        Isp::query()->delete();
        foreach (['carnival' => 45, 'icc' => 30] as $code => $share) {
            Isp::forceCreate(['isp_code' => $code, 'isp_name' => strtoupper($code), 'commission_percentage' => $share]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bill(string $isp, float $amount, float $paid = 0): DueBill
    {
        static $n = 0;
        $n++;
        $c = Client::forceCreate(['name' => 'C' . $n, 'username' => 'pl' . $n, 'contact' => '0171100' . (1000 + $n), 'isp_code' => $isp, 'package' => 'P', 'status' => 'Active', 'expiration' => '2026-12-30']);

        return DueBill::create(['client_id' => $c->id, 'month' => 12, 'year' => 2026, 'bill_date' => '2026-12-01', 'due_date' => '2026-12-10', 'amount' => $amount, 'paid_amount' => $paid, 'status' => $paid ? 'partially_paid' : 'unpaid']);
    }

    private function pay(DueBill $bill, float $amount, string $day, string $method = 'cash'): void
    {
        DueBillPayment::create(['due_bill_id' => $bill->id, 'client_id' => $bill->client_id, 'payment_date' => $day, 'amount' => $amount, 'payment_method' => $method]);
    }

    private function spend(float $amount, string $category, string $day): OfficeExpense
    {
        return OfficeExpense::create(['expense_date' => $day, 'category' => $category, 'title' => 'x', 'amount' => $amount, 'payment_method' => 'cash']);
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => $role . uniqid() . '@example.test', 'password' => bcrypt('secret-test'), 'role' => $role]);
    }

    public function test_the_result_counts_our_part_once()
    {
        $a = $this->bill('carnival', 2000, 1500);
        $b = $this->bill('icc', 1000);
        $this->pay($a, 1000, '2026-12-01');
        $this->pay($a, 500, '2026-12-31', 'advance');       // paid from the advance: income now
        $this->pay($b, 1000, '2026-12-15', 'bkash');
        $this->pay($b, 200, '2026-11-30');
        $this->pay($b, 9000, '2025-12-31');                 // 13 months ago
        Client::find($b->client_id)->delete();              // a deleted client's money still came in
        $w = ['client_id' => $a->client_id, 'payment_method' => 'cash', 'txn_date' => '2026-12-05'];
        ClientWalletTransaction::create($w + ['wallet' => 'advance', 'type' => 'received', 'amount' => 700]);
        ClientWalletTransaction::create($w + ['wallet' => 'deposit', 'type' => 'forfeited', 'amount' => 60]);
        ClientWalletTransaction::create($w + ['wallet' => 'deposit', 'type' => 'forfeited', 'amount' => 999, 'voided_at' => now()]);
        $h = ['hotspot_client_id' => 1, 'payment_method' => 'cash', 'days' => 30];
        HotspotPayment::create($h + ['amount' => 100, 'paid_at' => '2026-12-31 23:59:30']);
        HotspotPayment::create($h + ['amount' => 555, 'paid_at' => '2026-12-10 10:00:00'])->delete();
        $this->spend(400, 'salary', '2026-12-31');
        $this->spend(100, 'food', '2026-12-01');
        $this->spend(50, 'food', '2026-11-30');
        $this->spend(888, 'food', '2026-12-02')->delete();

        $months = app(ProfitReport::class)->months(Carbon::parse('2026-12-01'));
        $this->assertCount(12, $months);
        $this->assertSame('2026-01', array_key_first($months));
        $d = $months['2026-12'];
        $this->assertSame([2500.0, 975.0, 1525.0, 100.0, 60.0], [$d['collected'], $d['own_bills'], $d['isp_part'], $d['hotspot'], $d['deposits']]);
        $this->assertSame(['salary' => 400.0, 'food' => 100.0], $d['costs']);
        $this->assertSame([1135.0, 500.0, 635.0], [$d['income'], $d['cost'], $d['profit']]);
        $this->assertSame([60.0, 50.0, 10.0], [$months['2026-11']['income'], $months['2026-11']['cost'], $months['2026-11']['profit']]);
        $this->assertSame(0.0, $months['2026-01']['income']);
        // 500 of 2000 at 45% and 1000 at 30% are still open
        $this->assertSame(525.0, app(ProfitReport::class)->aside(Carbon::parse('2026-12-01'))['unpaid']);
    }

    public function test_the_page_is_for_admins_and_asks_for_the_password()
    {
        $this->actingAs($this->user('manager'))->get(route('reports.profit'))->assertStatus(403);
        $this->actingAs($this->user('admin'))->get(route('reports.profit'))->assertRedirect(route('password.confirm'));
        $this->post(url('password/confirm'), ['password' => 'secret-test'])->assertRedirect(route('reports.profit'));

        $this->spend(1300, 'salary', '2026-12-10');
        $this->get(route('reports.profit'))->assertOk()->assertSee('Loss in December 2026, so far')->assertSee('1,300');
        $this->get(route('reports.profit', ['month' => '2026-11']))->assertOk()->assertSee('Profit in November 2026');
        foreach (['2027-05', 'abc', '2026-13'] as $bad) {
            $this->get(route('reports.profit', ['month' => $bad]))->assertOk()->assertSee('December 2026, so far');
        }
    }
}

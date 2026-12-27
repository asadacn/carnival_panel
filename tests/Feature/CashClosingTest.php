<?php

namespace Tests\Feature;

use App\Models\CashClosing;
use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\HotspotPayment;
use App\Models\OfficeExpense;
use App\Models\User;
use App\Services\CashBox;
use Carbon\Carbon;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Cash closing: what the box should hold, the count, changes in closed days, who may do what. */
class CashClosingTest extends LocalDatabaseTestCase
{
    private $telegram = [];
    private $admin;
    private $client;
    private $bill;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 18:00:00');
        config(['services.telegram.bot_token' => 't', 'services.telegram.chat_id' => '1']);
        Http::swap(new HttpFactory());
        Http::fake(function ($request) {
            $this->telegram[] = $request['text'];

            return Http::response(['ok' => true]);
        });
        CashClosing::query()->delete();
        OfficeExpense::query()->forceDelete();
        $this->admin = $this->user('admin');
        $this->client = Client::forceCreate(['name' => 'Rahim', 'username' => 'cc1', 'contact' => '01711000001', 'isp_code' => 'carnival', 'package' => '30 Mbps', 'status' => 'Active', 'expiration' => '2026-12-30']);
        $this->bill = DueBill::create(['client_id' => $this->client->id, 'month' => 12, 'year' => 2026, 'bill_date' => '2026-12-01', 'due_date' => '2026-12-10', 'amount' => 9000, 'paid_amount' => 0, 'status' => 'unpaid']);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role) . ' User', 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function pay(float $amount, string $method = 'cash', string $day = '2026-12-10'): DueBillPayment
    {
        return DueBillPayment::create(['due_bill_id' => $this->bill->id, 'client_id' => $this->client->id, 'payment_date' => $day, 'amount' => $amount, 'payment_method' => $method, 'received_by' => $this->admin->id]);
    }

    private function spend(float $amount, string $method = 'cash', string $day = '2026-12-10'): OfficeExpense
    {
        return OfficeExpense::create(['expense_date' => $day, 'category' => 'food', 'title' => 'Tea', 'amount' => $amount, 'payment_method' => $method, 'created_by' => $this->admin->id]);
    }

    private function wallet(float $amount, string $type, array $more = []): ClientWalletTransaction
    {
        return ClientWalletTransaction::create($more + ['client_id' => $this->client->id, 'wallet' => 'advance', 'type' => $type, 'amount' => $amount, 'payment_method' => 'cash', 'txn_date' => '2026-12-10', 'created_by' => $this->admin->id]);
    }

    private function start(float $cash = 1000, string $day = '2026-12-10'): CashClosing
    {
        return app(CashBox::class)->start(Carbon::parse($day), $cash, $this->admin->id);
    }

    private function close(array $input, string $day = '2026-12-10')
    {
        return $this->post(route('cash-closing.store'), $input + ['closed_on' => $day, 'last_id' => app(CashBox::class)->last()->id]);
    }

    public function test_only_cash_of_the_open_days_counts()
    {
        $this->start(1000);
        $this->pay(500);
        $this->pay(70, 'bkash');
        $this->pay(80, 'advance');
        $this->pay(900, 'cash', '2026-12-09');      // before the start
        $this->pay(40, 'cash', '2026-12-11');       // tomorrow
        $this->wallet(200, 'received');
        $this->wallet(30, 'refunded');
        $this->wallet(80, 'applied', ['payment_method' => null]);
        $this->wallet(999, 'received', ['voided_at' => now()]);
        $pay = ['hotspot_client_id' => 1, 'payment_method' => 'cash', 'days' => 30, 'received_by' => null];
        HotspotPayment::create($pay + ['amount' => 100, 'paid_at' => '2026-12-10 23:59:30']);
        HotspotPayment::create($pay + ['amount' => 777, 'paid_at' => '2026-12-10 10:00:00'])->delete();
        $this->spend(150);
        $this->spend(60, 'bank');
        $this->spend(555)->delete();

        $p = app(CashBox::class)->position(app(CashBox::class)->last(), Carbon::today());
        $this->assertSame([1000.0, 800.0, 180.0, 0.0, 1620.0, 70.0], [$p['opening'], $p['cash_in'], $p['cash_out'], $p['late'], $p['expected'], $p['online']]);
        $this->assertSame([['name' => 'Admin User', 'in' => 700.0, 'out' => 180.0], ['name' => 'Not recorded', 'in' => 100.0, 'out' => 0.0]], $p['people']);
        $this->get(route('cash-closing.index'))->assertOk()->assertSee('1,620.00');
    }

    public function test_closing_carries_the_rest_over_and_covers_skipped_days()
    {
        $this->start(1000);
        $this->pay(500);
        $this->close(['counted' => 1500, 'handed_over' => 1200, 'handed_to' => 'Owner'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->telegram);
        $this->assertStringContainsString('1,200.00 to Owner', $this->telegram[0]);
        $this->get(route('cash-closing.index'))->assertOk()->assertSee('Today is closed');
        $this->close(['counted' => 300])->assertSessionHasErrors('closed_on');

        Carbon::setTestNow('2026-12-13 18:00:00');
        $this->pay(100, 'cash', '2026-12-11');
        $this->pay(50, 'cash', '2026-12-13');
        $this->get(route('cash-closing.index', ['until' => '2026-12-12']))->assertOk()->assertSee('400.00');
        $this->close(['counted' => 450], '2026-12-13')->assertSessionHasNoErrors();
        $c = app(CashBox::class)->last();
        $this->assertSame([300.0, 150.0, 450.0, 0.0], [$c->opening, $c->cash_in, $c->expected, $c->difference]);
    }

    public function test_a_difference_needs_a_reason_and_other_rules()
    {
        $start = $this->start(1000);
        $this->close(['counted' => 900])->assertSessionHasErrors('note');
        $this->close(['counted' => 1000, 'handed_over' => 1001])->assertSessionHasErrors('handed_over');
        $this->close(['counted' => 1200, 'other_in' => 200])->assertSessionHasErrors('other_note');
        $this->close(['counted' => 1000], '2026-12-11')->assertSessionHasErrors('closed_on');
        $this->close(['counted' => 1000, 'last_id' => $start->id + 5])->assertSessionHasErrors('counted');
        $this->assertSame(1, CashClosing::count());
        $this->assertSame([], $this->telegram);

        $this->close(['counted' => 1100, 'other_in' => 200, 'other_note' => 'Owner put in', 'note' => 'Lost change'])->assertSessionHasNoErrors();
        $this->assertSame(-100.0, app(CashBox::class)->last()->difference);
        $this->assertStringContainsString('SHORT 100.00: Lost change', $this->telegram[0]);
        $this->get(route('cash-closing.index'))->assertSee('Lost change')->assertSee('100.00 short');
    }

    public function test_changes_in_closed_days_show_once_in_the_next_closing()
    {
        $this->start(0);
        $paid = $this->pay(500);
        $this->close(['counted' => 500])->assertSessionHasNoErrors();
        $paid->delete();
        $this->spend(20);
        $box = app(CashBox::class);
        $this->assertSame(-520.0, $box->lateChanges($box->last()));
        $this->get(route('cash-closing.index'))->assertSee('Entries of closed days have changed');

        Carbon::setTestNow('2026-12-11 18:00:00');
        $this->assertSame(-20.0, $box->position($box->last(), Carbon::today())['expected']);
        $this->close(['counted' => 480, 'note' => 'Payment was deleted'], '2026-12-11')->assertSessionHasNoErrors();
        $this->assertSame(-520.0, $box->last()->late_changes);
        $this->assertSame(500.0, $box->last()->difference);
        $this->assertSame(0.0, $box->lateChanges($box->last()));
    }

    public function test_who_may_start_close_and_undo()
    {
        $this->actingAs($this->user('staff'))->get(route('cash-closing.index'))->assertStatus(403);
        $manager = $this->user('manager');
        $this->actingAs($manager)->get(route('cash-closing.index'))->assertOk()->assertSee('An admin has to enter');
        $this->post(route('cash-closing.start'), ['cash' => 5, 'day' => '2026-12-10'])->assertStatus(403);

        $this->actingAs($this->admin)->post(route('cash-closing.start'), ['cash' => 1000, 'day' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->post(route('cash-closing.start'), ['cash' => 1, 'day' => '2026-12-10'])->assertSessionHasErrors('cash');

        $this->actingAs($manager);
        $this->close(['counted' => 1000])->assertSessionHasNoErrors();
        $closing = app(CashBox::class)->last();
        $this->assertSame($manager->id, (int) $closing->closed_by);
        $this->delete(route('cash-closing.destroy', $closing))->assertStatus(403);

        $this->actingAs($this->admin);
        $first = CashClosing::where('is_start', true)->first();
        $this->delete(route('cash-closing.destroy', $first))->assertSessionHasErrors('closing');
        $this->delete(route('cash-closing.destroy', $closing))->assertSessionHas('cc_ok');
        $this->assertSame(1, CashClosing::count());
        $this->get(route('cash-closing.index'))->assertSee('Count the cash');
    }
}

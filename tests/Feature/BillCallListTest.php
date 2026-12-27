<?php

namespace Tests\Feature;

use App\Models\BillFollowup;
use App\Models\Client;
use App\Models\DueBill;
use App\Models\User;
use App\Services\BillCallList;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/** Call list: who is on today's list, in which order, and how a written-down answer moves them. */
class BillCallListTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 11:00:00');
        $this->actingAs($this->user('manager'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function owes(string $name, string $dueOn, float $amount = 500, float $paid = 0, string $isp = 'carnival', ?Client $client = null): Client
    {
        static $n = 0;
        $n++;
        $client = $client ?: Client::forceCreate(['name' => $name, 'username' => 'cl' . $n, 'contact' => '01711' . (200000 + $n), 'isp_code' => $isp, 'package' => 'P', 'status' => 'Active', 'expiration' => '2026-12-30']);
        $d = Carbon::parse($dueOn);
        $bill = DueBill::create(['client_id' => $client->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d->copy()->startOfMonth(), 'due_date' => $dueOn, 'amount' => $amount, 'paid_amount' => $paid, 'status' => $paid >= $amount ? 'paid' : ($paid ? 'partially_paid' : 'unpaid')]);
        DB::table('due_bills')->where('id', $bill->id)->update(['created_at' => $d->copy()->startOfMonth()]);

        return $client;
    }

    private function said(Client $c, string $result, string $next, string $at): void
    {
        DB::table('bill_followups')->insert(['client_id' => $c->id, 'result' => $result, 'next_on' => $next, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function names(string $list): array
    {
        return app(BillCallList::class)->rows()->where('list', $list)->map(fn ($r) => $r['client']->name)->values()->all();
    }

    public function test_who_is_on_which_list_and_the_order()
    {
        $this->owes('Fresh', '2026-12-25');
        $this->owes('Due today', '2026-12-20');
        $this->owes('Paid', '2026-12-01', 500, 500);
        $this->owes('Late', '2026-12-10', 500, 200);
        $this->owes('Very late', '2026-10-10', 100);
        $this->said($this->owes('Broken', '2026-12-15'), 'promised', '2026-12-18', '2026-12-16 10:00:00');
        $this->said($this->owes('Promised today', '2026-12-15'), 'promised', '2026-12-20', '2026-12-16 10:00:00');
        $this->said($this->owes('Promised later', '2026-12-15'), 'promised', '2026-12-28', '2026-12-16 10:00:00');
        $old = $this->owes('Old promise', '2026-12-25');
        $this->said($old, 'promised', '2026-09-05', '2026-09-01 10:00:00');       // about a bill that is paid by now
        $this->owes('Removed', '2026-11-10')->delete();
        $this->owes('Very late', '2026-12-10', 300, 0, 'carnival', Client::where('name', 'Very late')->first());

        $this->assertSame(['Broken', 'Promised today', 'Very late', 'Late'], $this->names('today'));
        $this->assertSame(['Promised later'], $this->names('later'));
        $this->assertEqualsCanonicalizing(['Fresh', 'Due today', 'Old promise'], $this->names('not_due'));
        $row = app(BillCallList::class)->rows()->first(fn ($r) => $r['client']->name === 'Very late');
        $this->assertSame([400.0, 2, 71], [$row['due'], $row['bills']->count(), $row['overdue']]);

        $this->get(route('due-bills.call-list'))->assertOk()->assertSee('Promised to pay 18 Dec, not paid')->assertDontSee('Promised later');
        $this->get(route('due-bills.call-list', ['list' => 'later']))->assertOk()->assertSee('Promised later');
    }

    public function test_writing_down_an_answer()
    {
        $c = $this->owes('Rahim', '2026-12-10', 500, 200);
        $url = route('due-bills.call-list.store', $c->id);
        $this->post($url, ['result' => 'promised', 'next_on' => '2026-12-19'])->assertSessionHasErrors('next_on');
        $this->post($url, ['result' => 'promised', 'next_on' => '2027-06-19'])->assertSessionHasErrors('next_on');
        $this->post($url, ['result' => 'nonsense', 'next_on' => '2026-12-22'])->assertSessionHasErrors('result');
        $this->assertSame(0, BillFollowup::count());

        $this->post($url, ['result' => 'promised', 'next_on' => '2026-12-22', 'note' => 'After salary'])->assertSessionHasNoErrors();
        $this->assertSame([[], ['Rahim']], [$this->names('today'), $this->names('later')]);
        $this->assertSame(300.0, BillFollowup::first()->due_then);
        $this->get(route('due-bills.call-list', ['list' => 'later']))->assertSee('After salary');

        Carbon::setTestNow('2026-12-23 09:00:00');
        $this->assertSame(['Rahim'], $this->names('today'));
        $this->assertTrue(app(BillCallList::class)->rows()->first()['broken']);
    }

    public function test_isp_filter_and_permission()
    {
        $this->owes('Carnival client', '2026-12-10');
        $this->owes('Icc client', '2026-12-10', 500, 0, 'icc');
        $this->get(route('due-bills.call-list', ['isp' => 'icc']))->assertOk()->assertSee('Icc client')->assertDontSee('Carnival client');
        $this->get(route('due-bills.call-list', ['isp' => 'zzz']))->assertOk()->assertSee('Carnival client');
        $this->actingAs($this->user('staff'))->get(route('due-bills.call-list'))->assertStatus(403);
    }
}

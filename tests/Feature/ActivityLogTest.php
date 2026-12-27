<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\IspSetting;
use App\Models\OfficeExpense;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/** Activity log: signed-in changes are written down once, secrets are not, rollbacks leave nothing. */
class ActivityLogTest extends LocalDatabaseTestCase
{
    private $admin;
    private $transactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the base test keeps everything in one open transaction; the log waits for commits, so hide that one
        $this->transactions = new DatabaseTransactionsManager();
        DB::connection()->setTransactionManager($this->transactions);
        $this->admin = $this->user('admin');
    }

    private function user(string $role, bool $active = true): User
    {
        return User::forceCreate(['name' => ucfirst($role) . ' Person', 'email' => $role . uniqid() . '@example.test', 'password' => bcrypt('secret-test'), 'role' => $role, 'is_active' => $active]);
    }

    private function client(): Client
    {
        return Client::forceCreate(['name' => 'Rahim', 'username' => 'al' . uniqid(), 'password' => 'pppoe-old', 'contact' => '01711000001', 'isp_code' => 'carnival', 'package' => '30 Mbps', 'status' => 'Active', 'expiration' => '2026-12-30']);
    }

    private function saved()
    {
        app(ActivityRecorder::class)->flush();

        return ActivityLog::orderBy('id')->get();
    }

    public function test_changes_are_written_with_old_and_new_values()
    {
        $client = $this->client();                                   // nobody signed in: not logged
        $this->actingAs($this->admin);
        $client->update(['package' => '50 Mbps', 'password' => 'pppoe-new']);
        $client->touch();                                            // nothing worth a line
        $bill = DueBill::create(['client_id' => $client->id, 'month' => 12, 'year' => 2026, 'bill_date' => '2026-12-01', 'due_date' => '2026-12-10', 'amount' => 500, 'paid_amount' => 0, 'status' => 'unpaid']);
        $pay = DueBillPayment::create(['due_bill_id' => $bill->id, 'client_id' => $client->id, 'payment_date' => '2026-12-10', 'amount' => 500, 'payment_method' => 'cash']);
        $bill->update(['paid_amount' => 500, 'status' => 'paid']);   // follows the payment
        $pay->delete();
        $client->delete();

        $logs = $this->saved();
        $this->assertSame(['updated client', 'created bill', 'created payment', 'deleted payment', 'deleted client'], $logs->map(fn ($l) => $l->action . ' ' . $l->subject)->all());
        $this->assertSame(['30 Mbps', '50 Mbps'], $logs[0]->changes['package']);
        $this->assertSame([$this->admin->id, 'Admin Person', $client->id], [(int) $logs[0]->user_id, $logs[0]->user_name, (int) $logs[0]->client_id]);
        $this->assertStringContainsString('500.00 cash', $logs[3]->title);
        $this->assertStringNotContainsString('pppoe', DB::table('activity_logs')->pluck('changes')->implode(' '));

        $this->get(route('activity-log.index'))->assertOk()->assertSee('50 Mbps')->assertSee('changed (not shown)')->assertSee('Rahim');
        $this->get(route('activity-log.index', ['subject' => 'payment', 'action' => 'deleted']))->assertOk()->assertSee('500.00 cash')->assertDontSee('50 Mbps');
        $this->get(route('activity-log.index', ['q' => 'nobody like this']))->assertOk()->assertSee('Nothing matches');
        $this->get(route('activity-log.index', ['user' => 999999]))->assertOk()->assertSee('Nothing matches');
    }

    public function test_a_rolled_back_change_leaves_no_line()
    {
        $this->actingAs($this->admin);
        $row = ['expense_date' => '2026-12-10', 'category' => 'food', 'amount' => 10, 'payment_method' => 'cash'];
        try {
            DB::transaction(function () use ($row) {
                OfficeExpense::create($row + ['title' => 'Undone']);
                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException $e) {
        }
        DB::transaction(function () use ($row) {
            OfficeExpense::create($row + ['title' => 'Tea']);
            $this->assertCount(0, $this->saved());               // not before the commit
        });
        $this->transactions->commit(DB::connection()->getName());   // what the connection does at the outermost commit
        $this->assertSame(['Tea, ৳10.00'], $this->saved()->pluck('title')->all());
    }

    public function test_settings_hide_secrets_and_the_panels_own_notes()
    {
        IspSetting::set('phone', '1');
        IspSetting::set('mikrotik_api_password', 'router-old');
        $this->actingAs($this->admin);
        IspSetting::set('phone', '2');
        IspSetting::set('mikrotik_api_password', 'router-secret');
        IspSetting::set('mikrotik_last_sync_at', 'x');
        IspSetting::set('db_backup_status_abc', 'x');
        $logs = $this->saved();
        $this->assertSame(['Phone', 'Mikrotik api password'], $logs->pluck('title')->all());
        $this->assertSame(['value' => ['1', '2']], $logs[0]->changes);
        $this->assertStringNotContainsString('router-', $logs->toJson());
    }

    public function test_sign_ins_and_role_changes()
    {
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
        $off = $this->user('staff', false);
        $this->post('/login', ['email' => $off->email, 'password' => 'secret-test']);
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'secret-test']);
        $this->assertSame(['refused', 'refused', 'login'], $this->saved()->pluck('action')->all());
        $this->assertSame('Staff Person (account is off)', ActivityLog::orderBy('id')->get()[1]->title);
    }

    public function test_only_admins_see_it()
    {
        $this->actingAs($this->user('manager'))->get(route('activity-log.index'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('activity-log.index'))->assertOk()->assertSee('Nothing written down yet');
        $this->get(route('activity-log.index', ['from' => 'abc']))->assertSessionHasErrors('from');
    }
}

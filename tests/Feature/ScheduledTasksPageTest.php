<?php

namespace Tests\Feature;

use App\Console\Commands\SendDueBillRemindersCommand;
use App\Http\Controllers\ScheduledTaskController;
use App\Models\Client;
use App\Models\DueBill;
use App\Models\IspSetting;
use App\Models\User;
use App\Support\ScheduleMonitor;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

class ScheduledTasksPageTest extends LocalDatabaseTestCase
{
    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    public function test_admin_sees_every_scheduled_task_with_setup_steps()
    {
        $this->actingAs($this->user('admin'));

        $this->get(route('scheduled-tasks.index'))
            ->assertOk()
            ->assertSee('The scheduler is not running')
            ->assertSee('Bill reminder SMS')
            ->assertSee('Hotspot expiry alert (Telegram)')
            ->assertSee('Router backup')
            ->assertSee('Every day at 09:00 AM')
            ->assertSee('php artisan due-bills:send-reminders')
            ->assertSee('schtasks /Create', false)
            ->assertSee('schedule:run')
            ->assertSee('Not seen yet');
    }

    public function test_heartbeat_and_task_runs_show_up()
    {
        $this->actingAs($this->user('admin'));
        ScheduleMonitor::heartbeat();
        ScheduleMonitor::started('due-bills:send-reminders');
        ScheduleMonitor::finished('due-bills:send-reminders', true);
        ScheduleMonitor::started('mikrotik:backup');
        ScheduleMonitor::finished('mikrotik:backup', false);

        $this->get(route('scheduled-tasks.index'))
            ->assertOk()
            ->assertSee('The scheduler is running')
            ->assertSee('Finished')
            ->assertSee('Failed');
    }

    public function test_bill_reminders_are_off_until_an_admin_switches_them_on()
    {
        IspSetting::where('key', SendDueBillRemindersCommand::SETTING)->delete();
        IspSetting::clearCache();
        config(['services.mram.api_key' => 'k', 'services.mram.sender_id' => 's']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response('SMS SUBMITTED: ID - abc')]);
        $client = Client::forceCreate(['name' => 'Rahim', 'username' => 'r1', 'contact' => '01711000001', 'isp_code' => 'carnival', 'package' => 'x', 'status' => 'Active']);
        $bill = DueBill::forceCreate(['client_id' => $client->id, 'month' => now()->month, 'year' => now()->year, 'bill_date' => today(), 'due_date' => today(), 'amount' => 500, 'paid_amount' => 0, 'status' => 'unpaid']);

        $this->artisan('due-bills:send-reminders')->assertExitCode(0);
        Http::assertNothingSent();

        $this->actingAs($this->user('manager'))->post(route('scheduled-tasks.bill-reminders'), ['on' => 1])->assertStatus(403);
        $this->actingAs($this->user('admin'))->get(route('scheduled-tasks.index'))->assertOk()->assertSee('Switched off')->assertSee('1 unpaid bills');
        $this->post(route('scheduled-tasks.bill-reminders'), ['on' => 1])->assertRedirect(route('scheduled-tasks.index'));
        $this->get(route('scheduled-tasks.index'))->assertSee('Switched on');

        $this->artisan('due-bills:send-reminders')->assertExitCode(0);
        Http::assertSentCount(1);
        $this->assertNotNull($bill->fresh()->reminder_sent_at);

        $this->post(route('scheduled-tasks.bill-reminders'), ['on' => 0]);
        $bill->forceFill(['reminder_sent_at' => null])->save();
        $this->artisan('due-bills:send-reminders')->assertExitCode(0);
        Http::assertSentCount(1);
    }

    public function test_only_settings_roles_can_open_it_and_the_launcher_is_written()
    {
        $this->actingAs($this->user('manager'));
        $this->get(route('scheduled-tasks.index'))->assertStatus(403);
        $this->post(route('scheduled-tasks.script'))->assertStatus(403);

        $ctrl = app(ScheduledTaskController::class);
        $path = $ctrl->scriptPath();
        $before = File::exists($path) ? File::get($path) : null;

        $this->actingAs($this->user('admin'));
        $this->post(route('scheduled-tasks.script'))->assertRedirect(route('scheduled-tasks.index'))->assertSessionHas('schedule_ok');
        $this->assertStringContainsString('schedule:run', File::get($path));
        $this->assertStringContainsString(base_path('artisan'), File::get($path));

        // leave the file as it was
        $before === null ? File::delete($path) : File::put($path, $before);
    }
}

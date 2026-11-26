<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduledTaskController;
use App\Models\User;
use App\Support\ScheduleMonitor;
use Illuminate\Support\Facades\File;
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

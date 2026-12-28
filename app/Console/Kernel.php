<?php

namespace App\Console;

use App\Support\ScheduleMonitor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\ExpiringHotspotClientsCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * Nothing here runs unless "php artisan schedule:run" is started every minute
     * (Windows Task Scheduler or cron). Settings → Scheduled tasks shows whether it is,
     * and how to set it up.
     */
    protected function schedule(Schedule $schedule): void
    {
        // lets the panel see that the scheduler is alive
        $schedule->call(fn () => ScheduleMonitor::heartbeat())->everyMinute()->name('scheduler-heartbeat');

        $tasks = [
            // Telegram alert to the office about hotspot clients expired / expiring tomorrow
            'clients:notify-expired'   => fn ($e) => $e->dailyAt('11:00'),
            // SMS reminder to clients with an unpaid bill past its due date (once per bill per day)
            'due-bills:send-reminders' => fn ($e) => $e->dailyAt('09:00'),
            // expiry SMS to ISP clients: only when switched on in Settings → Expiry alerts, each once
            'clients:expiry-sms'       => fn ($e) => $e->everyFifteenMinutes(),
            // morning summary + clients who promised to pay today, each once a day (Settings → Daily notices)
            // team chat tasks whose time has come
            'chat:task-reminders'      => fn ($e) => $e->everyFiveMinutes(),
            'panel:notices'            => fn ($e) => $e->everyFiveMinutes(),
            // copy of the whole database on this machine (the office PC makes its own from hotspot:tick)
            'db:backup'                => fn ($e) => $e->dailyAt('02:30'),
            // MikroTik configuration backup (also started from router check-ins when due)
            'mikrotik:backup'          => fn ($e) => $e->dailyAt('03:00'),
            // last month's business summary (AI, Bangla) to the owner's Telegram
            'ai:monthly-summary'       => fn ($e) => $e->monthlyOn(1, '09:30'),
        ];

        foreach ($tasks as $command => $when) {
            $when($schedule->command($command))
                ->before(fn () => ScheduleMonitor::started($command))
                ->onSuccess(fn () => ScheduleMonitor::finished($command, true))
                ->onFailure(fn () => ScheduleMonitor::finished($command, false));
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}

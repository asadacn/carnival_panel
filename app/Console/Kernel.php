<?php

namespace App\Console;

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
        \App\Console\Commands\ExpiringHotspotClientsCommand::class, // 👈 এখানে যোগ করুন
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // প্রতিদিন সকাল ৯টায় রান করাতে চাইলে
        $schedule->command('clients:notify-expired')->dailyAt('11:00');
        $schedule->command('due-bills:send-reminders')->dailyAt('09:00');
        // also started from router check-ins when due, for PCs where the scheduler does not run
        $schedule->command('mikrotik:backup')->dailyAt('03:00');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}

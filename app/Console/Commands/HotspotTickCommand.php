<?php

namespace App\Console\Commands;

use App\Services\HotspotNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Hotspot checks: client SMS (expiring / internet off) and owner alerts (router, line, backup,
 * new device, nightly summary). Safe to run often: every message goes out once.
 * Started in the background by the panel; Windows Task Scheduler can run it every 5 minutes too.
 * Runs ONLY the hotspot checks, never the whole Laravel schedule.
 */
class HotspotTickCommand extends Command
{
    protected $signature = 'hotspot:tick {--from=manual : who started it (router, page, task)}';

    protected $description = 'Send due hotspot SMS and owner alerts (each only once)';

    public function handle(HotspotNotifier $notifier): int
    {
        $lock = Cache::lock('hotspot_tick_running', 300);
        if (!$lock->get()) {
            $this->line('Another hotspot check is running.');

            return self::SUCCESS;
        }

        try {
            if (!$notifier->ready()) {
                $this->warn('The hotspot_notifications table is missing: run its migration first.');

                return self::SUCCESS;
            }
            $done = $notifier->tick(null, (string) $this->option('from'));
            $this->info($done ? 'Done: ' . json_encode($done) : 'Nothing to send.');
        } finally {
            $lock->release();
            Cache::forget('hotspot_tick_starting');
        }

        return self::SUCCESS;
    }
}

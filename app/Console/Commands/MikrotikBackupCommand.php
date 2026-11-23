<?php

namespace App\Console\Commands;

use App\Services\MikrotikBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Save the MikroTik config export on this PC (see MikrotikBackupService).
 * Started in the background by a router check-in once a day; --force ignores "is it due?".
 */
class MikrotikBackupCommand extends Command
{
    protected $signature = 'mikrotik:backup {--force : back up even if today\'s backup exists}';
    protected $description = 'Save the MikroTik router configuration (export over SSH) on this PC';

    public function handle(MikrotikBackupService $backups): int
    {
        try {
            if (!$this->option('force') && !$backups->due()) {
                $this->info('Not due.');

                return 0;
            }
            $name = $backups->backup();
            $this->info("Saved {$name}");

            return 0;
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return 1;
        } finally {
            Cache::forget('mikrotik_backup_starting');
        }
    }
}

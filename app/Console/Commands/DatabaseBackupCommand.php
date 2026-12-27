<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'db:backup {--if-due : only when this machine has no backup from the last 20 hours}';

    protected $description = 'Save a copy of the whole database on this machine';

    public function handle(DatabaseBackups $backups): int
    {
        if ($this->option('if-due') && !$backups->due()) {
            $this->info('Not due.');

            return self::SUCCESS;
        }
        $lock = Cache::lock('db_backup_running', 600);
        if (!$lock->get()) {
            $this->line('Already running.');

            return self::SUCCESS;
        }

        try {
            $this->info('Saved ' . $backups->make());

            return self::SUCCESS;
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}

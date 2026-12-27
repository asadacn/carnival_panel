<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackups;
use App\Support\ScheduleMonitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Settings → Database backup. Admins only: a backup holds every client and password. */
class DatabaseBackupController extends Controller
{
    public function index(DatabaseBackups $backups)
    {
        return view('db_backups.index', [
            'places' => $backups->places(),
            'files'  => $backups->files(),
            'here'   => $backups->placeName(),
            'dir'    => $backups->dir(),
            'late'   => $backups->late(),
            'alive'  => ScheduleMonitor::schedulerAlive(),
        ]);
    }

    public function store(DatabaseBackups $backups)
    {
        @set_time_limit(300);
        $back = redirect()->route('db-backups.index');
        $lock = Cache::lock('db_backup_running', 600);
        if (!$lock->get()) {
            return $back->withErrors(['backup' => 'A backup is already running. Refresh in a minute.']);
        }

        try {
            return $back->with('bk_ok', 'Backup saved: ' . $backups->make());
        } catch (\RuntimeException $e) {
            return $back->withErrors(['backup' => 'Backup failed: ' . $e->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public function download(string $name, DatabaseBackups $backups)
    {
        $path = $backups->path($name);
        abort_unless($path, 404);
        \App\Services\ActivityRecorder::note('exported', 'backup', $name);
        Log::info('Database backup downloaded', ['file' => $name, 'user_id' => auth()->id()]);

        return response()->download($path, $name, ['Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store, private']);
    }
}

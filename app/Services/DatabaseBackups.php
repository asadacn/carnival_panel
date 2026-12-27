<?php

namespace App\Services;

use App\Models\IspSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Database backups kept on this machine (storage/app/db-backups, never in git or in public/).
 *
 * The hosting server makes one every night from the scheduler. The office PC makes its own copy from
 * the "hotspot checks" Windows task, so losing one place does not lose the backups. Files belong to a
 * machine; each machine writes how its last backup went into isp_settings, so both panels see both.
 */
class DatabaseBackups
{
    const STATUS_PREFIX = 'db_backup_status_';
    const KEEP_DAYS = 14;
    const KEEP_MONTHS = 6;
    const LATE_HOURS = 48;
    const FILE_PATTERN = '/^backup-(\d{4}-\d{2}-\d{2})_(\d{6})\.sql\.gz$/';

    private $dumper;

    public function __construct(DatabaseDumper $dumper)
    {
        $this->dumper = $dumper;
    }

    public function dir(): string
    {
        return config('backup.dir') ?: storage_path('app' . DIRECTORY_SEPARATOR . 'db-backups');
    }

    /** Make a backup now. Returns the file name; throws with a readable message (also kept and sent to Telegram). */
    public function make(): string
    {
        $now = Carbon::now();
        $name = 'backup-' . $now->format('Y-m-d_His') . '.sql.gz';
        $part = null;

        try {
            if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0700, true) && !is_dir($this->dir())) {
                throw new RuntimeException('Cannot create the folder ' . $this->dir());
            }
            @touch($this->tryFile(), $now->timestamp);
            $part = $this->dir() . DIRECTORY_SEPARATOR . $name . '.part';
            $done = $this->dumper->dump(config('database.connections.' . config('database.default')), $part);
            @chmod($part, 0600);
            if (!rename($part, $this->dir() . DIRECTORY_SEPARATOR . $name)) {
                throw new RuntimeException('Cannot save the backup file.');
            }
            $size = filesize($this->dir() . DIRECTORY_SEPARATOR . $name);
            $this->prune($now);
            $this->saveStatus(['ok_at' => $now->toDateTimeString(), 'size' => $size, 'rows' => $done['rows'], 'tables' => $done['tables'], 'error' => null]);

            return $name;
        } catch (\Throwable $e) {
            if ($part && is_file($part)) {
                @unlink($part);
            }
            $this->failed($e, $now);
            throw new RuntimeException($e->getMessage(), 0, $e);
        }
    }

    /** No backup on this machine for 20 hours, and none tried in the last 3. */
    public function due(): bool
    {
        $newest = $this->files()->first();
        if ($newest && $newest['at']->gt(Carbon::now()->subHours(20))) {
            return false;
        }
        $try = $this->tryFile();
        clearstatcache(true, $try);

        return !is_file($try) || filemtime($try) < Carbon::now()->subHours(3)->timestamp;
    }

    /** Backups on this machine, newest first: name, at, size. */
    public function files(): Collection
    {
        if (!is_dir($this->dir())) {
            return collect();
        }

        return collect(File::files($this->dir()))
            ->filter(fn ($f) => preg_match(self::FILE_PATTERN, $f->getFilename()))
            ->map(function ($f) {
                preg_match(self::FILE_PATTERN, $f->getFilename(), $m);

                return ['name' => $f->getFilename(), 'at' => Carbon::createFromFormat('Y-m-d His', $m[1] . ' ' . $m[2]), 'size' => $f->getSize()];
            })
            ->sortByDesc('name')->values();
    }

    /** Full path of one of our files, or null for any other name. */
    public function path(string $name): ?string
    {
        $path = $this->dir() . DIRECTORY_SEPARATOR . $name;

        return preg_match(self::FILE_PATTERN, $name) && is_file($path) ? $path : null;
    }

    /** Keep the newest of each of the last 14 days, and the newest of each of the last 6 months. */
    public function prune(Carbon $now): void
    {
        $files = $this->files();
        $today = $now->toDateString();
        $keep = $files->filter(fn ($f) => $f['at']->toDateString() === $today)->pluck('name')
            ->merge($files->groupBy(fn ($f) => $f['at']->toDateString())->take(self::KEEP_DAYS)->map(fn ($day) => $day->first()['name']))
            ->merge($files->groupBy(fn ($f) => $f['at']->format('Y-m'))->take(self::KEEP_MONTHS)->map(fn ($month) => $month->first()['name']));

        foreach ($files->whereNotIn('name', $keep->all()) as $old) {
            @unlink($this->dir() . DIRECTORY_SEPARATOR . $old['name']);
        }
    }

    // ── how it went, on every machine ─────────────────────────────────────────

    /** One row per machine that ever made a backup. Read past the settings cache: the other machine writes too. */
    public function places(): Collection
    {
        return IspSetting::where('key', 'like', self::STATUS_PREFIX . '%')->pluck('value')
            ->map(fn ($v) => (array) json_decode((string) $v, true))
            ->filter(fn ($p) => !empty($p['place']))
            ->map(function ($p) {
                $p['ok_at'] = !empty($p['ok_at']) ? Carbon::parse($p['ok_at']) : null;
                $p['late'] = !$p['ok_at'] || $p['ok_at']->lt(Carbon::now()->subHours(self::LATE_HOURS));

                return $p;
            })
            ->sortByDesc(fn ($p) => $p['ok_at'] ? $p['ok_at']->timestamp : 0)->values();
    }

    /** No good backup anywhere for two days. */
    public function late(): bool
    {
        return $this->places()->every(fn ($p) => $p['late']);
    }

    public function placeName(): string
    {
        return (DIRECTORY_SEPARATOR === '\\' ? 'Office PC' : 'Hosting server') . ' (' . gethostname() . ')';
    }

    private function statusKey(): string
    {
        return self::STATUS_PREFIX . substr(md5((string) gethostname()), 0, 10);
    }

    private function saveStatus(array $changes): void
    {
        $old = (array) json_decode((string) IspSetting::where('key', $this->statusKey())->value('value'), true);
        IspSetting::set($this->statusKey(), json_encode(['place' => $this->placeName()] + $changes + $old, JSON_UNESCAPED_UNICODE));
    }

    private function failed(\Throwable $e, Carbon $now): void
    {
        Log::error('Database backup failed', ['error' => $e->getMessage()]);
        try {
            $this->saveStatus(['error' => $now->format('d M Y, g:i A') . ': ' . mb_substr($e->getMessage(), 0, 300)]);
        } catch (\Throwable $ignored) {
            // the database itself may be the problem
        }
        sendTelegram('⚠️ Database backup failed on ' . $this->placeName() . ': ' . mb_substr($e->getMessage(), 0, 200));
    }

    private function tryFile(): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . 'last-try';
    }
}

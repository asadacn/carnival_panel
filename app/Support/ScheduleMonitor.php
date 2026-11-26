<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Remembers when the Laravel scheduler last woke up and when each scheduled task last
 * started / finished, so Settings → Scheduled tasks can tell whether anything really runs.
 * Kept in the cache (cheap, no table); a cache:clear simply forgets the history.
 */
class ScheduleMonitor
{
    private const PREFIX = 'schedule-monitor:';

    public static function heartbeat(): void
    {
        Cache::forever(self::PREFIX . 'heartbeat', now()->toIso8601String());
    }

    public static function lastHeartbeat(): ?Carbon
    {
        $v = Cache::get(self::PREFIX . 'heartbeat');

        return $v ? Carbon::parse($v) : null;
    }

    /** The scheduler woke up in the last few minutes. */
    public static function schedulerAlive(int $minutes = 3): bool
    {
        $last = static::lastHeartbeat();

        return $last !== null && $last->gt(now()->subMinutes($minutes));
    }

    public static function started(string $task): void
    {
        $row = static::get($task);
        $row['started_at'] = now()->toIso8601String();
        Cache::forever(self::PREFIX . 'task:' . $task, $row);
    }

    public static function finished(string $task, bool $ok): void
    {
        $row = static::get($task);
        $row['finished_at'] = now()->toIso8601String();
        $row['ok'] = $ok;
        Cache::forever(self::PREFIX . 'task:' . $task, $row);
    }

    /** ['started_at' => iso|null, 'finished_at' => iso|null, 'ok' => bool|null] */
    public static function get(string $task): array
    {
        return (array) Cache::get(self::PREFIX . 'task:' . $task, []) + ['started_at' => null, 'finished_at' => null, 'ok' => null];
    }
}

<?php

namespace App\Services;

use App\Models\IspSetting;

/**
 * What the voice broadcast page remembers between visits, kept in the existing isp_settings table (no migration):
 *
 *  - the voice messages (approved Elit Call audio ids) the staff can pick from. The page used to have two of them
 *    written into its HTML, so a new audio meant a code change; now it is a list the staff keep themselves.
 *  - the last campaigns that were started, so a campaign can be checked again without having to remember its id.
 */
class VoiceLibrary
{
    private const BROADCASTS_KEY = 'voice_broadcasts';
    private const HISTORY_KEY    = 'voice_campaign_history';
    private const HISTORY_LIMIT  = 15;

    /** The audios that used to be written into the page: they stay until the list is changed for the first time. */
    private const DEFAULT_BROADCASTS = [
        ['id' => 1679, 'name' => 'Carnival Expiring Tomorrow Audio'],
        ['id' => 1678, 'name' => 'Carnival Expired Today Audio'],
    ];

    // ── Voice messages ────────────────────────────────────────────────────────

    /** @return array<int, array{id: int, name: string}> */
    public static function broadcasts(): array
    {
        $stored = self::read(self::BROADCASTS_KEY);

        if ($stored === null) {
            return self::DEFAULT_BROADCASTS;
        }

        $list = [];
        foreach ($stored as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $list[$id] = ['id' => $id, 'name' => self::cleanName((string) ($row['name'] ?? ''), $id)];
            }
        }

        return array_values($list);
    }

    /** Add a voice message, or rename the one with that id. Returns the new list. */
    public static function addBroadcast(int $id, string $name): array
    {
        $list = [];
        foreach (self::broadcasts() as $row) {
            $list[$row['id']] = $row;
        }

        $list[$id] = ['id' => $id, 'name' => self::cleanName($name, $id)];

        self::write(self::BROADCASTS_KEY, array_values($list));

        return self::broadcasts();
    }

    /** Forget a voice message. Returns the new list. */
    public static function removeBroadcast(int $id): array
    {
        $kept = array_values(array_filter(self::broadcasts(), function ($row) use ($id) {
            return $row['id'] !== $id;
        }));

        self::write(self::BROADCASTS_KEY, $kept);

        return $kept;
    }

    public static function broadcastName(int $id): ?string
    {
        foreach (self::broadcasts() as $row) {
            if ($row['id'] === $id) {
                return $row['name'];
            }
        }

        return null;
    }

    // ── Campaign history ──────────────────────────────────────────────────────

    /** @return array<int, array<string, mixed>> newest first */
    public static function history(): array
    {
        return array_slice(self::read(self::HISTORY_KEY) ?? [], 0, self::HISTORY_LIMIT);
    }

    /**
     * Remember a campaign that was just started.
     *
     * @param array{campaign_id: mixed, title: string, count: int, broadcast_id: int, by: ?string} $entry
     * @return array<int, array<string, mixed>>
     */
    public static function record(array $entry): array
    {
        $entry['broadcast_name'] = self::broadcastName((int) ($entry['broadcast_id'] ?? 0));
        $entry['at']             = now()->toIso8601String();

        $history = array_slice(array_merge([$entry], self::history()), 0, self::HISTORY_LIMIT);

        self::write(self::HISTORY_KEY, $history);

        return $history;
    }

    /** The virtual number the calls come from. */
    public static function callerId(): string
    {
        return (string) (config('services.elitcall.caller_id') ?: '9610990410');
    }

    // ── Storage ───────────────────────────────────────────────────────────────

    private static function read(string $key): ?array
    {
        $raw = IspSetting::get($key);

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function write(string $key, array $value): void
    {
        IspSetting::set($key, json_encode($value, JSON_UNESCAPED_UNICODE));
    }

    private static function cleanName(string $name, int $id): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');

        return $name !== '' ? mb_substr($name, 0, 80) : 'Voice message #' . $id;
    }
}

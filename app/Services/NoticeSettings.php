<?php

namespace App\Services;

use App\Models\IspSetting;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;

/** Settings → Daily notices. One JSON in isp_settings ("daily_notices"), so no migration is needed. */
class NoticeSettings
{
    public const KEY = 'daily_notices';

    public const DEFAULTS = [
        'promise_push'     => true,       // phone notification to the people who collect bills
        'promise_sms'      => true,       // SMS to the client on the day they promised
        'promise_time'     => '09:30',
        'summary_push'     => true,       // morning summary to people who may see the dashboard
        'summary_telegram' => true,       // the longer version to the owner's Telegram
        'summary_time'     => '08:00',
        'repeat_on'        => true,       // same client complaining again and again
        'repeat_count'     => 3,
        'repeat_days'      => 30,
        'rating_sms'       => true,       // link to rate the work in the "solved" SMS (makes it 2 SMS parts)
        'portal_ai'        => true,       // client portal: the AI picks the first checks for what a client wrote
        'voice_text'       => true,       // team chat: voice messages are written out by the AI
    ];

    public function all(): array
    {
        $saved = json_decode((string) IspSetting::get(self::KEY), true);

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    public function get(string $key)
    {
        return $this->all()[$key];
    }

    public function save(array $values): void
    {
        IspSetting::set(self::KEY, json_encode(array_merge($this->all(), array_intersect_key($values, self::DEFAULTS))));
    }

    /** Ids of the active panel users who hold a permission. */
    public static function usersWith(string $permission): array
    {
        return User::all()->filter(fn ($u) => Roles::isActive($u) && Roles::allows($u, $permission))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** How many of these people have switched phone notifications on. */
    public static function withDevice(array $userIds): int
    {
        return WebPush::ready() ? DB::table('push_subscriptions')->whereIn('user_id', $userIds)->distinct()->count('user_id') : 0;
    }
}

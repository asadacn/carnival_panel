<?php

namespace App\Services;

use App\Models\IspSetting;

/**
 * Settings → Expiry alerts, kept as one JSON value in isp_settings. Everything is OFF until an
 * admin switches it on: every SMS costs money.
 */
class ExpiryAlertSettings
{
    const KEY = 'expiry_alerts';
    const STATE_KEY = 'expiry_alerts_state';

    /** Short on purpose: Bangla SMS are 70 letters (67 per part when split) and every part costs. */
    const RULES = [
        'before' => [
            'label' => 'Before expiry', 'icon' => 'fa-hourglass-half', 'color' => '#1E6FD9',
            'on' => true, 'days' => 3, 'min' => 2, 'max' => 15,
            'text' => '{name} ({id}), আপনার নেটের মেয়াদ {date} শেষ হবে। চালু রাখতে {methods} {number} নম্বরে বিল দিন। {isp}',
        ],
        'last' => [
            'label' => 'Last reminder', 'icon' => 'fa-bell', 'color' => '#E07B0B',
            'on' => false, 'days' => 1, 'min' => 1, 'max' => 14,
            'text' => '{name} ({id}), আর {days} দিন পর আপনার নেটের মেয়াদ শেষ। চালু রাখতে {methods} {number} নম্বরে বিল দিন। {isp}',
        ],
        'today' => [
            'label' => 'On the expiry day', 'icon' => 'fa-calendar-day', 'color' => '#E5267B',
            'on' => false, 'days' => 0, 'min' => 0, 'max' => 0,
            'text' => '{name} ({id}), আজ আপনার নেটের মেয়াদ শেষ। চালু রাখতে {methods} {number} নম্বরে বিল দিন। {isp}',
        ],
        'after' => [
            'label' => 'After expiry', 'icon' => 'fa-user-clock', 'color' => '#C9362D',
            'on' => false, 'days' => 2, 'min' => 1, 'max' => 15,
            'text' => '{name} ({id}), আপনার নেটের মেয়াদ {date} শেষ হয়েছে। চালু করতে {methods} {number} নম্বরে বিল দিন। {isp}',
        ],
    ];

    const PLACEHOLDERS = [
        '{name}'    => 'client name',
        '{id}'      => 'customer ID',
        '{date}'    => 'expiry date',
        '{days}'    => 'days left (or days since)',
        '{package}' => 'package name',
        '{fee}'     => 'package price',
        '{methods}' => 'payment methods',
        '{number}'  => 'payment number',
        '{isp}'     => 'ISP name',
    ];

    const TEXT_MAX = 480;

    private $data;

    private function data(): array
    {
        if ($this->data === null) {
            $this->data = (array) json_decode((string) IspSetting::get(self::KEY, ''), true);
        }

        return $this->data;
    }

    public function enabled(): bool
    {
        return !empty($this->data()['on']);
    }

    /** ['on' => bool, 'days' => int, 'text' => string] */
    public function rule(string $rule): array
    {
        $default = self::RULES[$rule];
        $saved = (array) ($this->data()['rules'][$rule] ?? []);
        $text = trim((string) ($saved['text'] ?? ''));

        return [
            'on'   => (bool) ($saved['on'] ?? $default['on']),
            'days' => max($default['min'], min($default['max'], (int) ($saved['days'] ?? $default['days']))),
            'text' => $text !== '' ? $text : $default['text'],
        ];
    }

    /** Rules that are switched on, the most urgent first (they win when the daily limit is short). */
    public function activeRules(): array
    {
        return array_values(array_filter(['today', 'last', 'before', 'after'], fn ($r) => $this->rule($r)['on']));
    }

    /** SMS only between these hours. */
    public function hours(): array
    {
        return [(int) ($this->data()['from_hour'] ?? 10), (int) ($this->data()['to_hour'] ?? 20)];
    }

    public function dailyLimit(): int
    {
        return (int) ($this->data()['daily_limit'] ?? 150);
    }

    /** ISP codes left out. Kept as "left out", so a new ISP is included by itself. */
    public function skippedIsps(): array
    {
        return (array) ($this->data()['skip_isps'] ?? []);
    }

    public function skipPaid(): bool
    {
        return (bool) ($this->data()['skip_paid'] ?? true);
    }

    public function telegramOn(): bool
    {
        return (bool) ($this->data()['telegram'] ?? false);
    }

    public function save(array $input, array $allIsps): void
    {
        $rules = [];
        foreach (self::RULES as $key => $default) {
            $in = (array) ($input['rules'][$key] ?? []);
            $text = trim(str_replace("\r\n", "\n", (string) ($in['text'] ?? '')));
            $rules[$key] = [
                'on'   => !empty($in['on']),
                'days' => (int) ($in['days'] ?? $default['days']),
                'text' => $text === $default['text'] ? '' : $text,
            ];
        }

        $this->data = [
            'on'          => !empty($input['on']),
            'rules'       => $rules,
            'from_hour'   => (int) $input['from_hour'],
            'to_hour'     => (int) $input['to_hour'],
            'daily_limit' => (int) $input['daily_limit'],
            'skip_isps'   => array_values(array_diff($allIsps, (array) ($input['isps'] ?? []))),
            'skip_paid'   => !empty($input['skip_paid']),
            'telegram'    => !empty($input['telegram']),
        ];
        IspSetting::set(self::KEY, json_encode($this->data, JSON_UNESCAPED_UNICODE));
    }

    // ── what the last run did ─────────────────────────────────────────────────

    public function state(): array
    {
        return (array) json_decode((string) IspSetting::get(self::STATE_KEY, ''), true);
    }

    public function saveState(array $changes): void
    {
        IspSetting::set(self::STATE_KEY, json_encode(array_merge($this->state(), $changes), JSON_UNESCAPED_UNICODE));
    }
}

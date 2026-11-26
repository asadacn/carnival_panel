<?php

namespace App\Services;

use App\Models\IspSetting;

/**
 * Hotspot settings kept in isp_settings (no migration): package prices, the automatic client SMS and
 * the owner alerts. Everything that sends is OFF until someone switches it on.
 */
class HotspotSettings
{
    /** Package price keys: speed in Mbps, 0 = unlimited. */
    const PRICE_PREFIX = 'hotspot_price_';

    const SMS_KINDS = ['expiring', 'blocked', 'renewed'];

    /** Short on purpose: Bangla SMS are 70 letters per part (67 when split), every part costs. */
    const DEFAULT_TEMPLATES = [
        'expiring' => 'প্রিয় {name}, আপনার নেট {date} তারিখে শেষ হবে। {fee} {methods} {number} নম্বরে পাঠিয়ে রিনিউ করুন।',
        'blocked'  => 'প্রিয় {name}, মেয়াদ শেষ তাই নেট বন্ধ। {fee} {methods} {number} নম্বরে পাঠালে চালু হবে।',
        'renewed'  => 'ধন্যবাদ {name}, {amount} টাকা পেয়েছি। {date} পর্যন্ত চালু।',
    ];

    const PLACEHOLDERS = [
        '{name}'    => 'client name',
        '{date}'    => 'expiry date',
        '{fee}'     => 'monthly fee, e.g. "500 টাকা"',
        '{amount}'  => 'amount paid (renewed SMS)',
        '{methods}' => 'payment methods (ISP settings)',
        '{number}'  => 'payment number (ISP settings)',
        '{isp}'     => 'ISP name',
    ];

    const ALERT_KINDS = [
        'router'     => 'Router stops checking in',
        'wan'        => 'Internet line (PPPoE) goes down',
        'backup'     => 'Config backup fails',
        'new_device' => 'A new device is blocked',
        'summary'    => 'Nightly summary',
    ];

    private function get(string $key, $default = null)
    {
        return IspSetting::get($key, $default);
    }

    private function set(string $key, $value): void
    {
        IspSetting::set($key, $value);
    }

    // ── package prices ────────────────────────────────────────────────────────

    /** Speed (Mbps, 0 = unlimited) => monthly price or null. */
    public function prices(): array
    {
        $out = [];
        foreach (array_merge(\App\Models\HotspotClient::SPEED_OPTIONS, [0]) as $speed) {
            $v = $this->get(self::PRICE_PREFIX . $speed, '');
            $out[$speed] = $v === '' || $v === null ? null : (float) $v;
        }

        return $out;
    }

    public function priceFor(?int $speedMbps): ?float
    {
        return $this->prices()[(int) $speedMbps] ?? null;
    }

    public function savePrices(array $prices): void
    {
        foreach (array_merge(\App\Models\HotspotClient::SPEED_OPTIONS, [0]) as $speed) {
            $v = $prices[$speed] ?? null;
            $this->set(self::PRICE_PREFIX . $speed, $v === null || $v === '' ? '' : (string) max(0, (int) $v));
        }
    }

    // ── client SMS ────────────────────────────────────────────────────────────

    public function smsOn(string $kind): bool
    {
        return (string) $this->get("hotspot_sms_{$kind}_on", '0') === '1';
    }

    public function template(string $kind): string
    {
        $t = (string) $this->get("hotspot_sms_{$kind}_text", '');

        return trim($t) !== '' ? $t : self::DEFAULT_TEMPLATES[$kind];
    }

    /** SMS "expiring" goes this many days before the end. */
    public function daysBefore(): int
    {
        return max(1, min(7, (int) $this->get('hotspot_sms_days_before', 2)));
    }

    /** Client SMS only between these hours (no SMS at night). */
    public function smsHours(): array
    {
        return [
            max(0, min(23, (int) $this->get('hotspot_sms_from_hour', 9))),
            max(1, min(24, (int) $this->get('hotspot_sms_to_hour', 21))),
        ];
    }

    public function saveSms(array $data): void
    {
        foreach (self::SMS_KINDS as $kind) {
            $this->set("hotspot_sms_{$kind}_on", !empty($data["{$kind}_on"]) ? '1' : '0');
            $text = trim((string) ($data["{$kind}_text"] ?? ''));
            $this->set("hotspot_sms_{$kind}_text", $text === self::DEFAULT_TEMPLATES[$kind] ? '' : $text);
        }
        $this->set('hotspot_sms_days_before', (string) max(1, min(7, (int) ($data['days_before'] ?? 2))));
        $this->set('hotspot_sms_from_hour', (string) max(0, min(23, (int) ($data['from_hour'] ?? 9))));
        $this->set('hotspot_sms_to_hour', (string) max(1, min(24, (int) ($data['to_hour'] ?? 21))));
    }

    // ── owner alerts ──────────────────────────────────────────────────────────

    public function alertOn(string $kind): bool
    {
        return (string) $this->get("hotspot_alert_{$kind}_on", '0') === '1';
    }

    /** Telegram chat for alerts: the saved one, else TELEGRAM_CHAT_ID. */
    public function telegramChat(): string
    {
        return trim((string) $this->get('hotspot_alert_telegram_chat', '')) ?: (string) config('services.telegram.chat_id', '');
    }

    public function telegramReady(): bool
    {
        return trim((string) config('services.telegram.bot_token', '')) !== '' && $this->telegramChat() !== '';
    }

    /** Optional owner mobile: gets the urgent alerts (router / line down) as SMS too. */
    public function ownerPhone(): string
    {
        return trim((string) $this->get('hotspot_alert_owner_phone', ''));
    }

    /** Minutes without a router check-in before "router silent". */
    public function silentMinutes(): int
    {
        return max(10, min(240, (int) $this->get('hotspot_alert_silent_minutes', 20)));
    }

    /** Hour (0-23) of the nightly summary. */
    public function summaryHour(): int
    {
        return max(0, min(23, (int) $this->get('hotspot_alert_summary_hour', 21)));
    }

    public function saveAlerts(array $data): void
    {
        foreach (array_keys(self::ALERT_KINDS) as $kind) {
            $this->set("hotspot_alert_{$kind}_on", !empty($data["{$kind}_on"]) ? '1' : '0');
        }
        $this->set('hotspot_alert_telegram_chat', trim((string) ($data['telegram_chat'] ?? '')));
        $this->set('hotspot_alert_owner_phone', trim((string) ($data['owner_phone'] ?? '')));
        $this->set('hotspot_alert_silent_minutes', (string) max(10, min(240, (int) ($data['silent_minutes'] ?? 20))));
        $this->set('hotspot_alert_summary_hour', (string) max(0, min(23, (int) ($data['summary_hour'] ?? 21))));
    }

    /** Anything at all switched on (so the checker has work). */
    public function anythingOn(): bool
    {
        foreach (self::SMS_KINDS as $k) {
            if ($this->smsOn($k)) {
                return true;
            }
        }
        foreach (array_keys(self::ALERT_KINDS) as $k) {
            if ($this->alertOn($k)) {
                return true;
            }
        }

        return false;
    }
}

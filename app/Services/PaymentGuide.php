<?php

namespace App\Services;

use App\Models\Isp;
use App\Models\IspSetting;

/**
 * How to pay with bKash / Nagad, shown to clients in the client portal. Each ISP has its own number, way of
 * paying and (optional) own wording, set on the ISP Settings page.
 *
 * It only explains: no money moves here and no bill is marked paid. The office records the payment as before.
 * Kept in isp_settings (key "pay_guide.<isp_code>", JSON), so no migration is needed. Nothing saved yet: the
 * ISP's "payment number" and "payment methods" from the invoice settings are used.
 */
class PaymentGuide
{
    public const METHODS = [
        'bkash' => ['label' => 'বিকাশ', 'label_en' => 'bKash', 'dial' => '*247#', 'color' => '#D12053', 'words' => ['bkash', 'বিকাশ']],
        'nagad' => ['label' => 'নগদ', 'label_en' => 'Nagad', 'dial' => '*167#', 'color' => '#E5521D', 'words' => ['nagad', 'নগদ']],
    ];

    /** type => [name on the settings page, the button in the app] */
    public const TYPES = [
        'send_money' => ['Send Money (personal number)', 'সেন্ড মানি (Send Money)'],
        'payment'    => ['Payment (merchant number)', 'পেমেন্ট (Payment)'],
        'bill_pay'   => ['Pay Bill (the ISP is listed in the app)', 'পে বিল (Pay Bill)'],
    ];

    public static function key(string $ispCode): string
    {
        return 'pay_guide.' . strtolower(trim($ispCode));
    }

    /** ['bkash' => ['on', 'type', 'number', 'biller', 'steps'], 'nagad' => ...] for one ISP. */
    public function settings(?Isp $isp): array
    {
        $saved = $isp ? json_decode((string) IspSetting::get(self::key($isp->isp_code)), true) : null;
        $number = self::cleanNumber($isp->payment_number ?? '');
        $methods = mb_strtolower((string) ($isp->payment_methods ?? ''));

        $out = [];
        foreach (self::METHODS as $method => $info) {
            $named = $methods === '' || collect($info['words'])->contains(fn ($w) => mb_strpos($methods, $w) !== false);
            $default = ['on' => $number !== '' && $named, 'type' => 'send_money', 'number' => $number, 'biller' => (string) ($isp->isp_name ?? ''), 'steps' => ''];
            $out[$method] = array_merge($default, is_array($saved[$method] ?? null) ? array_intersect_key($saved[$method], $default) : []);
        }

        return $out;
    }

    public function save(Isp $isp, array $input): void
    {
        $data = [];
        foreach (array_keys(self::METHODS) as $method) {
            $m = $input[$method] ?? [];
            $data[$method] = [
                'on'     => !empty($m['on']),
                'type'   => isset(self::TYPES[$m['type'] ?? '']) ? $m['type'] : 'send_money',
                'number' => self::cleanNumber($m['number'] ?? ''),
                'biller' => trim((string) ($m['biller'] ?? '')),
                'steps'  => trim((string) ($m['steps'] ?? '')),
            ];
        }
        IspSetting::set(self::key($isp->isp_code), json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /**
     * What the client sees: one entry per switched-on method, with the steps written out for this client.
     * {id}, {amount} and {number} work in an ISP's own wording.
     */
    public function forClient(?Isp $isp, string $customerId, float $amount): array
    {
        $out = [];
        foreach ($this->settings($isp) as $method => $s) {
            $needs = $s['type'] === 'bill_pay' ? $s['biller'] : $s['number'];
            if (!$s['on'] || $needs === '') {
                continue;
            }
            $info = self::METHODS[$method];
            $money = $amount > 0 ? '৳' . self::money($amount) : 'আপনার বিলের পরিমাণ';
            $steps = $s['steps'] !== ''
                ? array_values(array_filter(array_map('trim', preg_split('/\R/u', $s['steps']))))
                : $this->steps($info, $s);
            $out[$method] = $s + $info + [
                'button' => self::TYPES[$s['type']][1],
                'steps_text' => array_map(fn ($l) => strtr($l, ['{id}' => $customerId ?: 'আপনার নাম', '{amount}' => $money, '{number}' => $s['number']]), $steps),
            ];
        }

        return $out;
    }

    private function steps(array $info, array $s): array
    {
        $button = self::TYPES[$s['type']][1];
        $open = "{$info['label']} অ্যাপ খুলে “{$button}” চাপুন। অ্যাপ না থাকলে {$info['dial']} ডায়াল করুন।";

        if ($s['type'] === 'bill_pay') {
            return [
                $open,
                "ইন্টারনেট বিলের তালিকা থেকে “{$s['biller']}” বেছে নিন।",
                'গ্রাহক আইডির ঘরে {id} লিখুন।',
                'টাকার পরিমাণ {amount} মিলিয়ে নিন।',
                "আপনার {$info['label']} পিন দিয়ে পেমেন্ট সম্পন্ন করুন।",
            ];
        }

        return [
            $open,
            'নম্বরের ঘরে {number} লিখুন।',
            'টাকার পরিমাণ লিখুন: {amount}।',
            'রেফারেন্স (Reference) ঘরে লিখুন: {id}। এটা দেখেই আমরা বুঝি বিলটি আপনার।',
            "সব মিলিয়ে দেখে আপনার {$info['label']} পিন দিয়ে সম্পন্ন করুন।",
        ];
    }

    public static function money(float $amount): string
    {
        return number_format($amount, floor($amount) == $amount ? 0 : 2);
    }

    /** "+880 1711-000501" -> "01711000501"; anything that is not one mobile number -> "". */
    public static function cleanNumber($raw): string
    {
        $number = SmsGateway::normalize($raw);

        return $number ? substr($number, 2) : '';
    }
}

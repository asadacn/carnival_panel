<?php

namespace App\Services;

use App\Models\IspSetting;
use Illuminate\Support\Str;

/**
 * One extra line in the due-bill reminder SMS, picked by how many bills the client owes:
 * a friendly nudge for one month, firmer for two, clear for three or more. The lines are
 * written once (by AI or by hand) on Billing → Reminder SMS tone, saved in isp_settings,
 * and reused for every reminder: no AI call per SMS, and staff see the exact words first.
 */
class ReminderTone
{
    public const SEGMENTS = [
        'first'  => ['label' => '1 bill due', 'who' => 'Owes only this month. Usually just forgot.'],
        'second' => ['label' => '2 bills due', 'who' => 'Owes this month and last month.'],
        'long'   => ['label' => '3+ bills due', 'who' => 'Owes three months or more. The line may be cut.'],
    ];

    public const MAX_LENGTH = 120;

    private const SYSTEM = <<<'TXT'
You write one extra sentence for the due-bill reminder SMS of a home internet provider (ISP) in Bangladesh.
The rest of the SMS (customer name, customer ID, amounts, how to pay, ISP name) is already there; your sentence goes right after the greeting.
Write three versions in simple, polite Bangla (Bengali script), one per group:
- first: the customer owes only this month's bill. Warm and friendly, a gentle reminder.
- second: owes two months. Polite but clearer, ask them to pay soon to avoid trouble.
- long: owes three months or more. Respectful but firm: say the connection may be stopped if the bill is not paid.
Each at most 100 characters. No names, no amounts, no dates, no phone numbers, no links, no emojis.
TXT;

    /** Saved line for a segment ('' when none). */
    public function line(string $segment): string
    {
        return trim((string) IspSetting::get('reminder_tone_' . $segment, ''));
    }

    public function lines(): array
    {
        return collect(array_keys(self::SEGMENTS))->mapWithKeys(fn ($s) => [$s => $this->line($s)])->all();
    }

    public function save(array $lines): void
    {
        foreach (array_keys(self::SEGMENTS) as $segment) {
            $text = trim(preg_replace('/\s+/u', ' ', (string) ($lines[$segment] ?? '')));
            IspSetting::set('reminder_tone_' . $segment, Str::limit(AiClient::fixBangla($text), self::MAX_LENGTH, ''));
        }
    }

    public static function segmentFor(int $billsDue): string
    {
        return $billsDue >= 3 ? 'long' : ($billsDue === 2 ? 'second' : 'first');
    }

    /** The line for a client who owes $billsDue bills ('' when none is saved). */
    public function lineFor(int $billsDue): string
    {
        return $this->line(self::segmentFor($billsDue));
    }

    /**
     * Ask the AI for the three lines. $hint is an optional wish from staff, e.g.
     * "mention that bKash is the easiest". Returns null when the AI is off or failed.
     */
    public function generate(?string $hint = null): ?array
    {
        $prompt = 'Write the three sentences.';
        if (trim((string) $hint) !== '') {
            $prompt .= "\nExtra wish from the office: " . Str::limit(trim($hint), 300);
        }

        $data = app(AiClient::class)->ask(self::SYSTEM, $prompt, [
            'type'                 => 'object',
            'properties'           => [
                'first'  => ['type' => 'string'],
                'second' => ['type' => 'string'],
                'long'   => ['type' => 'string'],
            ],
            'required'             => ['first', 'second', 'long'],
            'additionalProperties' => false,
        ], 'reminder-tone');

        if (!$data) {
            return null;
        }

        $out = [];
        foreach (array_keys(self::SEGMENTS) as $segment) {
            $out[$segment] = Str::limit(AiClient::fixBangla(trim(preg_replace('/\s+/u', ' ', (string) ($data[$segment] ?? '')))), self::MAX_LENGTH, '');
        }

        return array_filter($out) ? $out : null;
    }
}

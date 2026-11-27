<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * AI that reads the business numbers (BusinessSnapshot): answers questions on the dashboard
 * and writes the monthly summary sent to the owner on Telegram. It only ever sees totals and
 * counts, so it cannot leak a client's details, and it is told to answer only from them.
 */
class AiInsights
{
    private const ASK_SYSTEM = <<<'TXT'
You are the business assistant of a home internet provider (ISP) in Bangladesh. The owner or manager asks questions about the business.
Answer only from the JSON numbers given (this month so far, last month, and churn). Money is in taka (write ৳ before amounts).
Copy every number exactly as it is in the JSON, in English digits (0-9) with thousands separators, even inside Bangla text; never convert digits or round them differently.
For "what should we do" questions, give 2 or 3 practical suggestions based on the numbers (for example which group owes most, which ISP loses most clients, how many are at risk).
If the numbers do not contain the answer, say so plainly and say which page of the panel would have it; never guess or invent numbers.
Reply in the language of the question: Bangla script if asked in Bangla, simple Banglish if asked in Banglish, English if asked in English.
Keep it short: 1 to 5 sentences or a few short bullet lines. Mention a useful comparison (with last month) when it helps.
Also give up to 3 short follow-up questions the user might ask next, in the same language.
TXT;

    private const SUMMARY_SYSTEM = <<<'TXT'
You write the monthly business summary of a home internet provider (ISP) in Bangladesh for its owner, sent on Telegram.
Use only the JSON numbers given (the month that just ended, the month before it, and churn). Money is in taka (৳ before amounts).
Copy every number exactly as it is in the JSON, in English digits (0-9) with thousands separators, even inside Bangla text; never convert digits.
Write in simple Bangla (Bengali script). Plain text, no markdown symbols like * or #; you may start lines with an emoji.
Structure: one opening line with the month; then short lines for collection (and compare with the month before), dues outstanding,
clients (new, closed, expired and not renewed), tickets, expenses, hotspot; then 2 or 3 practical suggestions for next month based on the numbers.
At most 1200 characters. Never invent numbers; skip a part that has no numbers.
TXT;

    public function enabled(): bool
    {
        return app(AiClient::class)->enabled();
    }

    /** @return array{answer: string, follow_ups: string[]}|null */
    public function answer(string $question): ?array
    {
        $question = trim($question);
        if ($question === '' || !$this->enabled()) {
            return null;
        }

        $numbers = app(BusinessSnapshot::class)->forQuestions();
        $prompt = "Business numbers (JSON):\n" . json_encode($numbers, JSON_UNESCAPED_UNICODE)
            . "\n\nQuestion:\n" . Str::limit($question, 500);

        $data = app(AiClient::class)->ask(self::ASK_SYSTEM, $prompt, [
            'type'                 => 'object',
            'properties'           => [
                'answer'     => ['type' => 'string'],
                'follow_ups' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required'             => ['answer', 'follow_ups'],
            'additionalProperties' => false,
        ], 'dashboard-ask', 'think');

        $answer = AiClient::fixBangla(trim((string) ($data['answer'] ?? '')));
        if ($answer === '') {
            return null;
        }

        return [
            'answer'     => Str::limit($answer, 2000),
            'follow_ups' => collect($data['follow_ups'] ?? [])->map(fn ($q) => Str::limit(trim((string) $q), 120))
                ->filter()->take(3)->values()->all(),
        ];
    }

    /** Bangla summary of $month (default: last month). Null when the AI is off or failed. */
    public function monthlySummary(?Carbon $month = null): ?string
    {
        if (!$this->enabled()) {
            return null;
        }

        $month = ($month ?? now()->subMonthNoOverflow())->copy()->startOfMonth();
        $snapshot = app(BusinessSnapshot::class);
        $numbers = [
            'month'        => $snapshot->forMonth($month),
            'month_before' => $snapshot->forMonth($month->copy()->subMonthNoOverflow()),
            'churn_now'    => app(ChurnReport::class)->forAi(),
        ];

        $data = app(AiClient::class)->ask(self::SUMMARY_SYSTEM, "Numbers (JSON):\n" . json_encode($numbers, JSON_UNESCAPED_UNICODE), [
            'type'                 => 'object',
            'properties'           => ['summary' => ['type' => 'string']],
            'required'             => ['summary'],
            'additionalProperties' => false,
        ], 'monthly-summary', 'think');

        $text = AiClient::fixBangla(trim((string) ($data['summary'] ?? '')));

        return $text !== '' ? Str::limit($text, 3500) : null;
    }

    /** Plain numbers, used when the AI is off or failed, so the owner still gets the month. */
    public function plainSummary(?Carbon $month = null): string
    {
        $month = ($month ?? now()->subMonthNoOverflow())->copy()->startOfMonth();
        $s = app(BusinessSnapshot::class)->forMonth($month);
        $t = fn ($v) => '৳' . number_format((float) $v);

        $lines = ['📊 ' . $month->format('F Y') . ' summary'];
        if (isset($s['billing'])) {
            $lines[] = '💰 Collected: ' . $t($s['billing']['collected_in_month']) . ' · Outstanding now: ' . $t($s['billing']['outstanding_now_total']);
        }
        if (isset($s['clients'])) {
            $lines[] = '👥 New: ' . $s['clients']['new_in_month'] . ' · Closed: ' . $s['clients']['closed_in_month']
                . ' · Expired, not renewed: ' . $s['clients']['expired_in_month_still_expired'];
        }
        if (isset($s['tickets'])) {
            $lines[] = '🛠 Tickets: ' . $s['tickets']['opened_in_month'] . ' opened, ' . $s['tickets']['closed_in_month'] . ' closed';
        }
        if (isset($s['expenses'])) {
            $lines[] = '🧾 Expenses: ' . $t($s['expenses']['total']);
        }
        if (isset($s['hotspot'])) {
            $lines[] = '📶 Hotspot: ' . $t($s['hotspot']['collected_in_month']) . ' from ' . $s['hotspot']['renewals_in_month'] . ' renewals';
        }

        return implode("\n", $lines);
    }
}

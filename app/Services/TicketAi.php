<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * AI on the ticket screen (provider and key: App\Services\AiClient).
 *
 *  - suggest():  reads what the client said and picks the complaint type and priority.
 *  - closeSms(): turns the technician's close note into a short Bangla SMS for the client.
 *
 * Only the complaint text, the type names and the ticket number go to the API: never the
 * client's name, phone or address. Every method returns null when the AI is switched off
 * (no key), the request fails or the model declines; the screen then simply works the way
 * it did before.
 */
class TicketAi
{
    public const PRIORITIES = ['low', 'medium', 'high'];

    private const SUGGEST_SYSTEM = <<<'TXT'
You help the support desk of a home internet provider (ISP) in Bangladesh sort incoming complaints.
The complaint is written by office staff from what the customer said, in Bangla, Banglish (Bangla in Latin letters) or English.

Pick the one complaint type from the given list that fits best, and a priority:
- high: no internet at all, line or fiber down, red/LOS light on the ONU, several customers down, or a customer who says it is urgent.
- medium: slow speed, frequent disconnects, Wi-Fi range or password problems, router settings.
- low: questions, billing, package change, shifting requests, anything that can wait a day.

If nothing in the list fits, use null for the type. Write the reason in plain English, at most 12 words.
TXT;

    private const SMS_SYSTEM = <<<'TXT'
You write the SMS a home internet provider (ISP) in Bangladesh sends to a customer when their support ticket is closed.
Write in simple, polite Bangla (Bengali script). One or two short sentences, at most 140 characters in total.
Say in plain words what was fixed, based on the technician's note, mention the ticket number as (#number), and end with ধন্যবাদ।
Do not invent work that the note does not mention; if the note is empty or unclear, just say the problem has been solved.
No emojis, no links, no phone numbers, no customer name.
TXT;

    /** "gemini" (default) or "anthropic", from AI_PROVIDER. */
    public function provider(): string
    {
        return app(AiClient::class)->provider();
    }

    public function enabled(): bool
    {
        return app(AiClient::class)->enabled();
    }

    /**
     * @param Collection|array $types complaint types: objects or arrays with id and name
     * @return array{complain_type_id: int|null, priority: string, reason: string}|null
     */
    public function suggest(string $complaint, $types): ?array
    {
        $complaint = trim($complaint);
        if (!$this->enabled() || mb_strlen($complaint) < 3) {
            return null;
        }

        $types = collect($types)->map(fn ($t) => ['id' => (int) data_get($t, 'id'), 'name' => (string) data_get($t, 'name')])
            ->filter(fn ($t) => $t['id'] > 0)->values();
        $ids = $types->pluck('id')->all();

        $list = $types->map(fn ($t) => "{$t['id']}: {$t['name']}")->implode("\n");
        $prompt = "Complaint types (id: name):\n{$list}\n\nComplaint:\n" . Str::limit($complaint, 1500);

        $typeSchema = $ids ? ['anyOf' => [['type' => 'integer', 'enum' => $ids], ['type' => 'null']]] : ['type' => 'null'];
        $data = $this->ask(self::SUGGEST_SYSTEM, $prompt, [
            'type'                 => 'object',
            'properties'           => [
                'complain_type_id' => $typeSchema,
                'priority'         => ['type' => 'string', 'enum' => self::PRIORITIES],
                'reason'           => ['type' => 'string'],
            ],
            'required'             => ['complain_type_id', 'priority', 'reason'],
            'additionalProperties' => false,
        ], 'suggest');

        if (!$data || !in_array($data['priority'] ?? null, self::PRIORITIES, true)) {
            return null;
        }
        $typeId = isset($data['complain_type_id']) ? (int) $data['complain_type_id'] : null;

        return [
            'complain_type_id' => in_array($typeId, $ids, true) ? $typeId : null,
            'priority'         => $data['priority'],
            'reason'           => Str::limit(trim((string) ($data['reason'] ?? '')), 120),
        ];
    }

    /** A short Bangla "your ticket is solved" SMS written from the technician's note. */
    public function closeSms(Ticket $ticket, string $note): ?string
    {
        if (!$this->enabled()) {
            return null;
        }

        $prompt = "Ticket number: {$ticket->id}\n"
            . 'Ticket type: ' . ($ticket->isNewConnection() ? 'new connection installation' : $ticket->typeName()) . "\n"
            . "Technician's note: " . (trim($note) !== '' ? Str::limit(trim($note), 500) : '(none)');

        $data = $this->ask(self::SMS_SYSTEM, $prompt, [
            'type'                 => 'object',
            'properties'           => ['sms' => ['type' => 'string']],
            'required'             => ['sms'],
            'additionalProperties' => false,
        ], 'close-sms');

        $sms = AiClient::fixBangla(trim(preg_replace('/\s+/u', ' ', (string) ($data['sms'] ?? ''))));

        return $sms !== '' ? Str::limit($sms, 300, '') : null;
    }

    /** One structured-output request. Kept protected so tests can replace the network call. */
    protected function ask(string $system, string $prompt, array $schema, string $purpose): ?array
    {
        return app(AiClient::class)->ask($system, $prompt, $schema, 'ticket ' . $purpose);
    }
}

<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Technician;
use App\Models\Ticket;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Every message the ticket screen sends (client SMS, Telegram to the group / technician).
 *
 * Texts are unchanged from the original screen; they now live in one place, and SMS goes
 * through logSms() so ticket messages show up in the SMS log like every other SMS.
 * send* methods return true (sent), false (failed) or null (nothing to send / not configured).
 */
class TicketNotifier
{
    // ── Texts ─────────────────────────────────────────────────────────────────

    public function receivedSms(Ticket $ticket): string
    {
        if ($ticket->isNewConnection()) {
            return "আপনার নতুন সংযোগের অনুরোধ (#{$ticket->id}) গ্রহণ করা হয়েছে। শীঘ্রই আমাদের টেকনিশিয়ান যোগাযোগ করবেন।";
        }

        return "আপনার অভিযোগ (#{$ticket->id}) গ্রহণ করা হয়েছে। শীঘ্রই সমাধান করা হবে।";
    }

    public function assignedSms(Ticket $ticket, Technician $tech): string
    {
        return "আপনার টিকেট (#{$ticket->id}) {$ticket->eta_bangla} সমাধান করা হবে।\n👨‍🔧 টেকনিশিয়ান: {$tech->name}\n📞 {$tech->phone}";
    }

    public function closedSms(Ticket $ticket): string
    {
        if ($ticket->isNewConnection()) {
            return "আপনার নতুন সংযোগ (#{$ticket->id}) চালু হয়েছে। কার্নিভাল ইন্টারনেটে স্বাগতম!";
        }

        return "আপনার টিকেট (#{$ticket->id}) সমাধান সম্পন্ন হয়েছে। ধন্যবাদ!";
    }

    /** Announcement for the team's Telegram group when a ticket is created. */
    public function groupText(Ticket $ticket, Client $client): string
    {
        $type = $ticket->typeName();

        return "🔔 নতুন টিকেট তৈরি হয়েছে!\n\n📄 টিকেট ID: {$ticket->id}\n👤ক্লায়েন্ট আইডি: " . ($client->username ?: 'অপেক্ষমাণ') . "\n ক্লায়েন্ট: {$client->name}\n🏠ঠিকানাঃ {$client->address}\n📞 {$client->contact}\n⚙️ ধরন: {$type}\n🔥 Priority: "
            . ucfirst($ticket->priority) . "\n📝 বর্ণনা: " . Str::limit((string) $ticket->description, 100);
    }

    /** Private message to the technician who was just assigned. */
    public function technicianText(Ticket $ticket, Client $client): string
    {
        $type = $ticket->typeName();

        return "🛠 আপনাকে একটি নতুন টিকেট অ্যাসাইন করা হয়েছে!\n\n📄টিকেট ID: {$ticket->id}\n👤ক্লায়েন্ট আইডি: " . ($client->username ?: 'অপেক্ষমাণ') . "\n👤 ক্লায়েন্ট: {$client->name}\n🏠 ঠিকানাঃ {$client->address}\n📞 {$client->contact}\n⚙️ ধরন: {$type}\n🔥 Priority: "
            . ucfirst($ticket->priority) . "\n📝 বর্ণনা: " . Str::limit((string) $ticket->description, 120) . "\n⏱ ETA: {$ticket->eta_bangla}";
    }

    // ── Sending ───────────────────────────────────────────────────────────────

    /** SMS to the client. null = the client has no phone number. */
    public function sms(Client $client, string $message): ?bool
    {
        if (!$client->contact) {
            return null;
        }

        try {
            return (bool) logSms($client->contact, $message, 'unicode', $client->id, $client->username, 'ticket');
        } catch (\Throwable $e) {
            Log::warning('Ticket SMS failed: ' . $e->getMessage(), ['client_id' => $client->id]);

            return false;
        }
    }

    /** Message to the team's Telegram group. null = group not configured. */
    public function telegramGroup(string $text): ?bool
    {
        $groupChatId = config('services.telegram.group_chat_id');

        if (!$groupChatId) {
            Log::warning('Telegram group send skipped: missing TELEGRAM_GROUP_CHAT_ID');

            return null;
        }

        return $this->telegram($text, $groupChatId);
    }

    /** Private message to a technician. null = technician has no Telegram id. */
    public function telegramTechnician(Technician $tech, string $text): ?bool
    {
        if (!$tech->telegram_id) {
            return null;
        }

        return $this->telegram($text, $tech->telegram_id);
    }

    protected function telegram(string $text, $chatId): bool
    {
        try {
            return (bool) sendTelegram($text, $chatId);
        } catch (\Throwable $e) {
            Log::warning('Telegram send failed: ' . $e->getMessage(), ['chat_id' => $chatId]);

            return false;
        }
    }
}

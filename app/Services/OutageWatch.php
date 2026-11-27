<?php

namespace App\Services;

use App\Models\IspSetting;
use App\Models\Ticket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Spots a likely line outage: several "no internet" tickets from the same area within a short
 * time (default 3 clients in 30 minutes). Then it alerts the owner / team on Telegram once,
 * and the ticket screen shows a banner, so the line is checked before every client is visited
 * one by one.
 *
 * Area: the first name from Setup → Areas found in the client's address (longest name wins,
 * so "Mirpur 10" beats "Mirpur"). When no area name is found the client is grouped by ISP,
 * which still catches an outage on the ISP's side.
 */
class OutageWatch
{
    public const DEFAULT_WINDOW = 30;     // minutes
    public const DEFAULT_MIN_CLIENTS = 3;

    /** Words that mean "no internet at all" (type name or details; Bangla, Banglish, English). */
    private const DOWN_WORDS = [
        'no internet', 'internet down', 'internet nai', 'internet nei', 'net nai', 'net nei', 'net nei', 'no net',
        'line down', 'line nai', 'line nei', 'fiber', 'fibre', 'los ', 'los light', 'red light', 'lal bati', 'lal light',
        'নেট নাই', 'নেট নেই', 'ইন্টারনেট নাই', 'ইন্টারনেট নেই', 'লাইন নাই', 'লাইন নেই', 'লাল বাতি', 'সংযোগ নেই',
    ];

    private ?array $areas = null;

    public function windowMinutes(): int
    {
        return max(5, (int) IspSetting::get('outage_window_minutes', self::DEFAULT_WINDOW));
    }

    public function minClients(): int
    {
        return max(2, (int) IspSetting::get('outage_min_clients', self::DEFAULT_MIN_CLIENTS));
    }

    /** A complaint that looks like "no connection at all": high priority, or the words above. */
    public function isDownTicket(Ticket $ticket): bool
    {
        if ($ticket->isNewConnection()) {
            return false;
        }
        if ($ticket->priority === 'high') {
            return true;
        }

        $text = ' ' . mb_strtolower(optional($ticket->complainType)->name . ' ' . $ticket->description) . ' ';
        foreach (self::DOWN_WORDS as $word) {
            if (mb_strpos($text, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    /** [key, label] of the group a client belongs to: an area found in the address, else the ISP. */
    public function groupFor($client): array
    {
        $address = mb_strtolower((string) optional($client)->address);
        foreach ($this->areaNames() as $area) {
            if ($address !== '' && mb_strpos($address, mb_strtolower($area)) !== false) {
                return ['area:' . mb_strtolower($area), $area];
            }
        }

        $isp = strtolower((string) (optional($client)->isp_code ?: 'other'));

        return ['isp:' . $isp, ucfirst($isp) . ' (area not in the address)'];
    }

    /**
     * Groups that have reached the limit right now:
     * [['key', 'label', 'clients' => n, 'tickets' => [ids], 'since' => Carbon, 'isp' => ...], ...]
     */
    public function current(): array
    {
        $since = now()->subMinutes($this->windowMinutes());

        $tickets = Ticket::with(['client' => fn ($q) => $q->withTrashed(), 'complainType'])
            ->where('created_at', '>=', $since)
            ->where(function ($q) {
                $q->whereNull('kind')->orWhere('kind', '!=', Ticket::KIND_NEW_CONNECTION);
            })
            ->orderBy('created_at')
            ->get()
            ->filter(fn ($t) => $t->client && $this->isDownTicket($t));

        return $tickets->groupBy(fn ($t) => $this->groupFor($t->client)[0])
            ->map(function (Collection $group, $key) {
                $first = $group->first();

                return [
                    'key'     => $key,
                    'label'   => $this->groupFor($first->client)[1],
                    'clients' => $group->pluck('client_id')->unique()->count(),
                    'tickets' => $group->pluck('id')->values()->all(),
                    'since'   => $first->created_at,
                    'isp'     => $group->pluck('client.isp_code')->filter()->unique()->values()->all(),
                ];
            })
            ->filter(fn ($g) => $g['clients'] >= $this->minClients())
            ->sortByDesc('clients')
            ->values()
            ->all();
    }

    /**
     * Called right after a ticket is created. Sends the Telegram alert the first time the
     * ticket's group reaches the limit (once per group per two windows). Returns the group
     * when an outage is going on, else null. Never throws: a failed check must not stop the ticket.
     */
    public function check(Ticket $ticket, bool $sendAlert = true): ?array
    {
        try {
            $ticket->loadMissing(['client', 'complainType']);
            if (!$ticket->client || !$this->isDownTicket($ticket)) {
                return null;
            }

            [$key] = $this->groupFor($ticket->client);
            $group = collect($this->current())->firstWhere('key', $key);
            if (!$group) {
                return null;
            }

            // one alert per group; it can fire again once the window has passed twice
            if ($sendAlert && Cache::add('outage-alert:' . md5($key), now()->toDateTimeString(), now()->addMinutes($this->windowMinutes() * 2))) {
                $this->alert($group);
                $group['alerted'] = true;
            }

            return $group;
        } catch (\Throwable $e) {
            Log::warning('Outage check failed: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);

            return null;
        }
    }

    public function alertText(array $group): string
    {
        $ids = collect($group['tickets'])->map(fn ($id) => '#' . $id)->implode(', ');

        return "⚠️ সম্ভাব্য লাইন ডাউন: {$group['label']}\n"
            . "গত {$this->windowMinutes()} মিনিটে {$group['clients']} জন ক্লায়েন্ট নেট না থাকার অভিযোগ করেছেন।\n"
            . 'প্রথম অভিযোগ: ' . $group['since']->format('h:i A') . "\n"
            . "টিকেট: {$ids}\n"
            . ($group['isp'] ? 'ISP: ' . implode(', ', array_map('ucfirst', $group['isp'])) . "\n" : '')
            . '👉 একজন একজন করে না গিয়ে আগে লাইন / OLT / স্প্লিটার চেক করুন।';
    }

    /** Owner chat (TELEGRAM_CHAT_ID) and the team group (TELEGRAM_GROUP_CHAT_ID), each once. */
    private function alert(array $group): void
    {
        $text = $this->alertText($group);
        $chats = collect([config('services.telegram.chat_id'), config('services.telegram.group_chat_id')])
            ->map(fn ($c) => trim((string) $c))->filter()->unique();

        foreach ($chats as $chat) {
            try {
                sendTelegram($text, $chat);
            } catch (\Throwable $e) {
                Log::warning('Outage Telegram failed: ' . $e->getMessage());
            }
        }
        Log::info('Outage alert', ['group' => $group['key'], 'clients' => $group['clients'], 'tickets' => $group['tickets']]);
    }

    /** Area names from Setup → Areas, longest first. */
    private function areaNames(): array
    {
        if ($this->areas !== null) {
            return $this->areas;
        }

        $names = [];
        if (Schema::hasTable('areas')) {
            $names = DB::table('areas')->whereNull('deleted_at')->pluck('area')
                ->map(fn ($a) => trim((string) $a))->filter(fn ($a) => mb_strlen($a) >= 3)->unique()
                ->sortByDesc(fn ($a) => mb_strlen($a))->values()->all();
        }

        return $this->areas = $names;
    }
}

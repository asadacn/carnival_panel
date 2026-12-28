<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Ticket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * The same client complaining again and again (default 3 tickets in 30 days): fixing it one more time
 * will not help, the whole line, ONU and router need a look. New connections do not count.
 */
class RepeatComplaints
{
    private $settings;

    public function __construct(NoticeSettings $settings)
    {
        $this->settings = $settings;
    }

    private function tickets()
    {
        return Ticket::query()->where('tickets.created_at', '>=', now()->subDays((int) $this->settings->get('repeat_days')))
            ->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', Ticket::KIND_NEW_CONNECTION));
    }

    /** Clients over the limit now, worst first: [['client', 'count', 'tickets' => Collection], ...]. */
    public function current(int $limit = 10): Collection
    {
        if (!$this->settings->get('repeat_on')) {
            return collect();
        }
        $counts = $this->tickets()->groupBy('client_id')->selectRaw('client_id, COUNT(*) AS n, MAX(id) AS last_id')
            ->havingRaw('COUNT(*) >= ?', [(int) $this->settings->get('repeat_count')])->orderByDesc('n')->orderByDesc('last_id')->limit($limit)->pluck('n', 'client_id');
        if ($counts->isEmpty()) {
            return collect();
        }
        $clients = Client::whereIn('id', $counts->keys())->whereNull('closed_at')->get()->keyBy('id');
        $tickets = $this->tickets()->with('complainType')->whereIn('client_id', $clients->keys())->orderByDesc('id')->get()->groupBy('client_id');

        return $counts->map(fn ($n, $id) => $clients->has($id) ? ['client' => $clients[$id], 'count' => (int) $n, 'tickets' => $tickets[$id]] : null)->filter()->values();
    }

    /**
     * Call right after a ticket is created. At the 3rd ticket (then the 6th, 9th...) the team's Telegram
     * group and the phones of the ticket desk hear about it. Returns the count when the client is over the
     * limit, else null. Never throws: a failed alert must not stop the ticket.
     */
    public function check(Ticket $ticket, bool $telegram = true): ?int
    {
        try {
            $limit = (int) $this->settings->get('repeat_count');
            if (!$this->settings->get('repeat_on') || $ticket->isNewConnection() || !$ticket->client) {
                return null;
            }
            $count = $this->tickets()->where('client_id', $ticket->client_id)->count();
            if ($count < $limit) {
                return null;
            }
            if ($count % $limit === 0) {
                $text = $this->alertText($ticket, $count);
                // after the answer: saving a ticket never waits on push services
                app()->terminating(fn () => $this->alert($ticket, $count, $text, $telegram));
            }

            return $count;
        } catch (\Throwable $e) {
            Log::warning('Repeat complaint check failed: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);

            return null;
        }
    }

    public function alertText(Ticket $ticket, int $count): string
    {
        $c = $ticket->client;
        $types = $this->tickets()->with('complainType')->where('client_id', $c->id)->get()->map(fn ($t) => $t->typeName())->countBy()->sortDesc()
            ->map(fn ($n, $type) => $n > 1 ? "{$type} ({$n})" : $type)->implode(', ');

        return "🔁 একই ক্লায়েন্টের বারবার অভিযোগ\n{$c->name} (" . ($c->username ?: '-') . ") {$c->contact}\n"
            . ($c->address ? "ঠিকানা: {$c->address}\n" : '')
            . "গত {$this->settings->get('repeat_days')} দিনে {$count} টি অভিযোগ: {$types}\n"
            . '👉 এবার পুরো লাইন, ONU আর রাউটার একসাথে চেক করুন।';
    }

    private function alert(Ticket $ticket, int $count, string $text, bool $telegram): void
    {
        try {
            if ($telegram) {
                app(TicketNotifier::class)->telegramGroup($text);
            }
            app(WebPush::class)->toUsers(NoticeSettings::usersWith('tickets.handle'), [
                'title' => "{$ticket->client->name}: {$count} বার অভিযোগ",
                'body'  => "গত {$this->settings->get('repeat_days')} দিনে {$count} টি অভিযোগ। এবার পুরো লাইন চেক করুন।",
                'url'   => route('tickets.live', ['q' => $ticket->id, 'status' => 'all'], false),
                'tag'   => 'repeat-' . $ticket->client_id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Repeat complaint alert failed: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }
    }
}

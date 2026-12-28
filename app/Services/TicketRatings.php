<?php

namespace App\Services;

use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketRating;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Stars for closed tickets. The link goes out with the "solved" SMS and stands in the client portal. It needs no
 * sign-in, so its page shows only the ticket number and the technician's name.
 */
class TicketRatings
{
    /** Days after closing in which a client can answer. */
    public const DAYS = 14;

    /** This many stars or fewer: the ticket desk hears about it at once. */
    public const LOW = 2;

    /** @var bool */
    private static $ready = false;

    private $settings;

    public function __construct(NoticeSettings $settings)
    {
        $this->settings = $settings;
    }

    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasTable('ticket_ratings');
    }

    /** The line for the "solved" SMS, or '' (switched off, already rated, or no address a phone can open). */
    public function smsLine(Ticket $ticket): string
    {
        try {
            $base = $this->publicBase();
            if (!$base || !self::ready() || !$this->settings->get('rating_sms')) {
                return '';
            }
            $row = $this->row($ticket);

            return $row->stars ? '' : "\nসেবা কেমন লাগল? {$base}/r/{$row->token}";
        } catch (\Throwable $e) {
            Log::warning('Rating link failed: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);   // the ticket still closes

            return '';
        }
    }

    /** The row of a ticket, made the first time. Closed again by somebody else: the last technician is rated. */
    public function row(Ticket $ticket): TicketRating
    {
        $row = TicketRating::firstOrCreate(['ticket_id' => $ticket->id], [
            'client_id' => $ticket->client_id, 'technician_id' => $ticket->technician_id, 'token' => Str::random(10),
        ]);
        if (!$row->stars && (int) $row->technician_id !== (int) $ticket->technician_id) {
            $row->forceFill(['technician_id' => $ticket->technician_id])->save();
        }

        return $row;
    }

    /** The panel's address when clients can reach it: never "localhost" or an office network address. */
    private function publicBase(): ?string
    {
        foreach ([request()->root(), (string) config('app.url')] as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (strpos($host, '.') !== false && !filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/\.(test|local|localhost|lan|internal)$/', $host)) {
                return rtrim($url, '/');
            }
        }

        return null;
    }

    public function isOpen(TicketRating $row): bool
    {
        $ticket = $row->ticket;

        return !$row->stars && $ticket && in_array($ticket->status, Ticket::STATUS_GROUPS['closed'], true)
            && ($ticket->closed_at ?? $ticket->updated_at) >= now()->subDays(self::DAYS);
    }

    /** The newest closed ticket of a client that has no stars yet, for the portal. */
    public function toRate(int $clientId): ?Ticket
    {
        if (!self::ready()) {
            return null;
        }

        return Ticket::with('technician')->where('client_id', $clientId)->whereIn('status', Ticket::STATUS_GROUPS['closed'])
            ->where('closed_at', '>=', now()->subDays(self::DAYS))
            ->whereNotIn('id', TicketRating::whereNotNull('stars')->where('client_id', $clientId)->select('ticket_id'))
            ->latest('closed_at')->first();
    }

    /** False when it was already rated (a double tap, or the link opened twice). */
    public function rate(TicketRating $row, int $stars, ?string $comment): bool
    {
        $comment = trim((string) $comment);
        $saved = TicketRating::whereKey($row->id)->whereNull('stars')
            ->update(['stars' => $stars, 'comment' => $comment !== '' ? $comment : null, 'rated_at' => now(), 'updated_at' => now()]) === 1;
        if (!$saved) {
            return false;
        }

        $row->refresh();
        $row->ticket->timeline()->create(['action' => 'Client rating', 'performed_by' => 'Client', 'note' => "{$stars} of 5" . ($comment !== '' ? ': ' . Str::limit($comment, 400) : '')]);
        if ($stars <= self::LOW) {
            app()->terminating(function () use ($row) {
                try {
                    app(WebPush::class)->toUsers(NoticeSettings::usersWith('tickets.handle'), [
                        'title' => "খারাপ রেটিং: {$row->stars}/5, টিকেট #{$row->ticket_id}",
                        'body'  => trim((optional($row->client)->name ?? '') . ($row->technician ? ', টেকনিশিয়ান ' . $row->technician->name : '') . ($row->comment ? "\n" . Str::limit($row->comment, 120) : '')),
                        'url'   => route('tickets.live'),      // the ratings page needs the reports permission
                        'tag'   => 'rating-' . $row->id,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Rating push failed: ' . $e->getMessage(), ['ticket_id' => $row->ticket_id]);
                }
            });
        }

        return true;
    }

    /** @return array{people: Collection, average: ?float, count: int, asked: int, stars: array, latest: Collection} */
    public function report(Carbon $from): array
    {
        $rated = TicketRating::with(['technician', 'client', 'ticket.complainType'])->where('rated_at', '>=', $from)->orderByDesc('rated_at')->get();
        $closed = Ticket::where('closed_at', '>=', $from)->whereIn('status', Ticket::STATUS_GROUPS['closed'])->whereNotNull('technician_id')
            ->groupBy('technician_id')->selectRaw('technician_id, COUNT(*) AS n')->pluck('n', 'technician_id');
        $byTech = $rated->whereNotNull('technician_id')->groupBy('technician_id');

        $people = Technician::whereIn('id', $closed->keys()->merge($byTech->keys())->unique())->get()->map(function ($t) use ($closed, $byTech) {
            $mine = $byTech->get($t->id, collect());

            return ['name' => $t->name, 'closed' => (int) ($closed[$t->id] ?? 0), 'rated' => $mine->count(), 'average' => $mine->isEmpty() ? null : round($mine->avg('stars'), 1), 'low' => $mine->where('stars', '<=', self::LOW)->count()];
        })->sort(fn ($a, $b) => [$b['average'] ?? 0, $b['rated'], $a['name']] <=> [$a['average'] ?? 0, $a['rated'], $b['name']])->values();

        return [
            'people'  => $people,
            'average' => $rated->isEmpty() ? null : round($rated->avg('stars'), 1),
            'count'   => $rated->count(),
            'asked'   => TicketRating::where('created_at', '>=', $from)->count(),
            'stars'   => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => $rated->where('stars', $s)->count()])->all(),
            'latest'  => $rated->take(50),
        ];
    }
}

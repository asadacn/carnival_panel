<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Team chat between panel users (permission chat.use):
 *  - the office group: everyone who may chat;
 *  - direct chats between two people;
 *  - one thread per ticket: whoever handles tickets plus the technician account the ticket is assigned to.
 *
 * Pages ask for news by polling (the hosted panel runs on cPanel, which has no websocket server).
 * Who has read what lives in chat_reads; a ticket chat someone opened once keeps counting for them
 * even after the ticket is closed ("following").
 */
class TeamChat
{
    public const PAGE = 60;
    public const MAX_TEXT = 2000;
    public const DISK = 'local';
    public const MAX_VOICE_SECONDS = 300;

    /** Seen this recently = online (the navbar asks every 25 s, every 60 s from a background tab). */
    public const ONLINE_SECONDS = 90;

    private const CLOSED = ['closed', 'resolved'];

    /** A sent message can be corrected this long; later people have acted on it. */
    public const EDIT_MINUTES = 60;

    /** Ticket history lines shown in its chat at most (the newest ones). */
    public const MAX_EVENTS = 200;

    /** One-tap answers for a technician on the road; Bangla letters, like the SMS texts and voice texts. */
    public const QUICK_REPLIES = ['যাচ্ছি', 'পৌঁছে গেছি', 'কাজ শেষ', 'ক্লায়েন্ট ফোন ধরছে না', 'ক্যাবল লাগবে'];

    private static $ready;
    private static $extras;
    private static $edits;

    /** False until the chat migration has run. */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = Schema::hasTable('chat_reads');
        }

        return self::$ready;
    }

    /** Replies, @mentions and tickets from messages: false until their migration has run. */
    public static function extras(): bool
    {
        if (self::$extras === null) {
            self::$extras = self::ready() && Schema::hasColumn('chat_messages', 'reply_to_id');
        }

        return self::$extras;
    }

    /** Editing and forwarding: false until their migration has run. */
    public static function edits(): bool
    {
        if (self::$edits === null) {
            self::$edits = self::extras() && Schema::hasColumn('chat_messages', 'forwarded_from_id');
        }

        return self::$edits;
    }

    public static function canChat($user): bool
    {
        return $user && Roles::allows($user, 'chat.use');
    }

    /** Whoever handles tickets, or the technician account the ticket is assigned to. */
    public function canSeeTicket(User $user, ?Ticket $ticket): bool
    {
        if (!$ticket || !static::canChat($user)) {
            return false;
        }
        if (Roles::allows($user, 'tickets.handle')) {
            return true;
        }

        return Roles::allows($user, 'tickets.own') && $user->technician_id
            && (int) $ticket->technician_id === (int) $user->technician_id;
    }

    public function canSee(User $user, ChatConversation $c): bool
    {
        if (!static::canChat($user)) {
            return false;
        }
        if ($c->isTeam()) {
            return true;
        }
        if ($c->isDirect()) {
            return in_array((int) $user->id, [(int) $c->user_one_id, (int) $c->user_two_id], true);
        }

        return $c->isTicket() && $this->canSeeTicket($user, $c->ticket);
    }

    // ── Who is online ────────────────────────────────────────────────────────

    /**
     * The panel was open for this user just now. Kept in the cache, not the database: it changes
     * every few seconds and losing it (cache cleared) only means "last seen" is unknown for a while.
     */
    public function touch(User $user): void
    {
        $key = 'chat.seen.' . $user->id;
        $now = Carbon::now()->getTimestamp();
        $prev = (int) Cache::get($key, 0);
        if ($now - $prev >= 20) {
            Cache::put($key, $now, now()->addDays(60));
        }
    }

    /**
     * @return array<int, array{at: ?string, on: bool}> user id => last seen (ISO time, null when not
     * known) and whether that counts as online (decided here: phone clocks can be wrong)
     */
    public function presence($userIds): array
    {
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $seen = Cache::many($ids->map(fn ($id) => 'chat.seen.' . $id)->all());
        // cache cleared (every update of the hosted panel): the last time they read or wrote here is close enough
        $unknown = $ids->filter(fn ($id) => empty($seen['chat.seen.' . $id]))->values();
        if ($unknown->isNotEmpty()) {
            $read = DB::table('chat_reads')->whereIn('user_id', $unknown)->groupBy('user_id')->selectRaw('user_id, MAX(updated_at) AS at')->pluck('at', 'user_id');
            $wrote = DB::table('chat_messages')->whereIn('user_id', $unknown)->groupBy('user_id')->selectRaw('user_id, MAX(created_at) AS at')->pluck('at', 'user_id');
            foreach ($unknown as $id) {
                $last = max((string) $read->get($id), (string) $wrote->get($id));
                if ($last !== '') {
                    $seen['chat.seen.' . $id] = Carbon::parse($last)->getTimestamp();
                }
            }
        }
        $out = [];
        $now = Carbon::now()->getTimestamp();
        foreach ($ids as $id) {
            $at = $seen['chat.seen.' . $id] ?? null;
            $out[$id] = [
                'at' => $at ? Carbon::createFromTimestamp((int) $at)->toIso8601String() : null,
                'on' => $at && $now - (int) $at <= self::ONLINE_SECONDS,
                'ago' => $at ? max(0, $now - (int) $at) : null,      // seconds; the page does not trust its own clock
            ];
        }

        return $out;
    }

    /** Technician accounts working on a ticket (whose being online matters in its chat). */
    public function ticketPeople(?Ticket $ticket): array
    {
        if (!$ticket || !$ticket->technician_id) {
            return [];
        }

        return User::where('technician_id', $ticket->technician_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // ── Finding / opening chats ──────────────────────────────────────────────

    public function team(): ChatConversation
    {
        return ChatConversation::firstOrCreate(['key' => 'team'], ['type' => ChatConversation::TEAM]);
    }

    public function direct(User $me, User $other): ChatConversation
    {
        $a = min($me->id, $other->id);
        $b = max($me->id, $other->id);

        return ChatConversation::firstOrCreate(
            ['key' => ChatConversation::directKey($a, $b)],
            ['type' => ChatConversation::DIRECT, 'user_one_id' => $a, 'user_two_id' => $b]
        );
    }

    public function forTicket(Ticket $ticket): ChatConversation
    {
        return ChatConversation::firstOrCreate(
            ['key' => 't:' . $ticket->id],
            ['type' => ChatConversation::TICKET, 'ticket_id' => $ticket->id]
        );
    }

    /** People this user can start a direct chat with. */
    public function people(User $me): Collection
    {
        return User::where('id', '!=', $me->id)->orderBy('name')->get()
            ->filter(fn (User $u) => static::canChat($u))
            ->values();
    }

    /** People who can be written as @Name here (everyone else who can read this chat). */
    public function mentionable(ChatConversation $c, User $me): Collection
    {
        if ($c->isDirect() || !static::extras()) {
            return collect();
        }

        return $this->people($me)->filter(fn (User $u) => Roles::isActive($u) && $this->canSee($u, $c))->values();
    }

    /** @return int[] who is meant by the @Names in a text */
    private function mentionedIn(string $body, ChatConversation $c, User $me): array
    {
        if (strpos($body, '@') === false) {
            return [];
        }
        $ids = [];
        // longest name first, and taken out once found: "@Rafiq Hasan" is not also "@Rafiq"
        foreach ($this->mentionable($c, $me)->groupBy(fn ($u) => mb_strtolower(trim($u->name)))->sortByDesc(fn ($g, $name) => mb_strlen($name)) as $name => $group) {
            $body = preg_replace('/(?<![^\s(])@' . preg_quote((string) $name, '/') . '(?![\p{L}\p{M}\p{N}])/iu', ' ', $body, -1, $hits) ?? $body;
            if ($hits) {
                $ids = array_merge($ids, $group->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
        }

        return array_slice($ids, 0, 30);
    }

    /**
     * Every chat this user should see in the list: the office group, direct chats that have
     * messages, and ticket chats with messages (open tickets, or ones they follow / work on).
     *
     * @return Collection<ChatConversation>
     */
    public function visible(User $me, ?int $alsoId = null): Collection
    {
        if (!static::canChat($me)) {
            return collect();
        }
        $list = collect([$this->team()]);

        $list = $list->merge(ChatConversation::where('type', ChatConversation::DIRECT)
            ->where(fn ($q) => $q->where('user_one_id', $me->id)->orWhere('user_two_id', $me->id))
            ->whereNotNull('last_message_at')->get());

        $handles = Roles::allows($me, 'tickets.handle');
        $techId = Roles::allows($me, 'tickets.own') ? (int) $me->technician_id : 0;
        if ($handles || $techId) {
            $since = Carbon::now()->subDays(60);
            $followed = DB::table('chat_reads')->where('user_id', $me->id)->select('conversation_id');
            $tickets = ChatConversation::query()->select('chat_conversations.*')
                ->join('tickets', 'tickets.id', '=', 'chat_conversations.ticket_id')
                ->where('chat_conversations.type', ChatConversation::TICKET)
                ->whereNotNull('chat_conversations.last_message_at')
                ->where(function ($q) use ($handles, $techId, $since, $followed) {
                    if ($handles) {
                        $q->orWhereNotIn('tickets.status', self::CLOSED)
                          ->orWhere(fn ($w) => $w->whereIn('chat_conversations.id', $followed)->where('chat_conversations.last_message_at', '>=', $since));
                    }
                    if ($techId) {
                        $q->orWhere(fn ($w) => $w->where('tickets.technician_id', $techId)
                            ->where(fn ($o) => $o->whereNotIn('tickets.status', self::CLOSED)->orWhere('chat_conversations.last_message_at', '>=', $since)));
                    }
                })
                ->with('ticket.client', 'ticket.complainType', 'ticket.technician')
                ->get();
            $list = $list->merge($tickets);
        }

        if ($alsoId && !$list->contains('id', $alsoId)) {
            $extra = ChatConversation::with('ticket.client', 'ticket.complainType', 'ticket.technician')->find($alsoId);
            if ($extra && $this->canSee($me, $extra)) {
                $list->push($extra);
            }
        }

        return $list->unique('id')->values();
    }

    /** conversation id => unread messages (written by others, after this user joined the panel). */
    public function unreadCounts(User $me, Collection $conversations): array
    {
        $ids = $conversations->pluck('id')->all();
        if (!$ids) {
            return [];
        }

        return DB::table('chat_messages as m')
            ->leftJoin('chat_reads as r', fn ($j) => $j->on('r.conversation_id', '=', 'm.conversation_id')->where('r.user_id', '=', $me->id))
            ->whereIn('m.conversation_id', $ids)
            ->whereNull('m.deleted_at')
            ->where(fn ($q) => $q->whereNull('m.user_id')->orWhere('m.user_id', '!=', $me->id))
            ->whereRaw('m.id > COALESCE(r.last_read_id, 0)')
            ->when($me->created_at, fn ($q) => $q->where('m.created_at', '>=', $me->created_at))
            ->groupBy('m.conversation_id')
            ->selectRaw('m.conversation_id, COUNT(*) as n')
            ->pluck('n', 'conversation_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** Chats with an unread message that says @me. @return int[] conversation ids */
    private function unreadMentions(User $me, array $counts): array
    {
        if (!$counts || !static::extras()) {
            return [];
        }

        return DB::table('chat_messages as m')
            ->leftJoin('chat_reads as r', fn ($j) => $j->on('r.conversation_id', '=', 'm.conversation_id')->where('r.user_id', '=', $me->id))
            ->whereIn('m.conversation_id', array_keys($counts))->whereNull('m.deleted_at')
            ->where('m.mentions', 'like', '%,' . (int) $me->id . ',%')
            ->whereRaw('m.id > COALESCE(r.last_read_id, 0)')
            ->distinct()->pluck('m.conversation_id')->map(fn ($id) => (int) $id)->all();
    }

    /** For the navbar: how many unread, and the newest one (to pop up). */
    public function unreadSummary(User $me): array
    {
        $visible = $this->visible($me);
        $counts = $this->unreadCounts($me, $visible);
        $total = array_sum($counts);
        $latest = null;
        if ($total) {
            $m = ChatMessage::with('user')->whereIn('conversation_id', array_keys($counts))
                ->whereNull('deleted_at')->where('user_id', '!=', $me->id)->latest('id')->first();
            if ($m) {
                $c = $visible->firstWhere('id', $m->conversation_id);
                $latest = [
                    'id'   => $m->id,
                    'from' => (optional($m->user)->name ?: 'Someone') . (in_array((int) $me->id, $m->mentionIds(), true) ? ' mentioned you' : ''),
                    'chat' => $c ? $this->title($c, $me) : '',
                    'text' => $this->preview($m),
                    'href' => route('chat.index', ['c' => $m->conversation_id]),
                ];
            }
        }

        return ['unread' => $total, 'latest' => $latest];
    }

    // ── What the page shows ──────────────────────────────────────────────────

    public function title(ChatConversation $c, User $me): string
    {
        if ($c->isTeam()) {
            return 'Office group';
        }
        if ($c->isDirect()) {
            return optional(User::find($c->otherUserId($me->id)))->name ?: 'Removed user';
        }
        $t = $c->ticket;

        return 'Ticket #' . $c->ticket_id . ($t && $t->client ? ' · ' . $t->client->name : '');
    }

    /** One line per chat for the list on the left. */
    public function summaries(User $me, ?int $alsoId = null): array
    {
        $visible = $this->visible($me, $alsoId);
        $counts = $this->unreadCounts($me, $visible);
        $mentioned = $this->unreadMentions($me, $counts);
        $lastIds = ChatMessage::whereIn('conversation_id', $visible->pluck('id'))
            ->groupBy('conversation_id')->selectRaw('MAX(id) as id')->pluck('id');
        $last = ChatMessage::with('user')->whereIn('id', $lastIds)->get()->keyBy('conversation_id');
        $others = User::whereIn('id', $visible->where('type', ChatConversation::DIRECT)->map(fn ($c) => $c->otherUserId($me->id)))->get()->keyBy('id');

        return $visible->map(function (ChatConversation $c) use ($me, $counts, $last, $others, $mentioned) {
            $m = $last->get($c->id);
            $sub = '';
            $icon = 'fa-users';
            if ($c->isDirect()) {
                $other = $others->get($c->otherUserId($me->id));
                $sub = $other ? Roles::label($other->role) : '';
                $icon = null;
            } elseif ($c->isTicket()) {
                $t = $c->ticket;
                $sub = $t ? trim(optional($t->complainType)->name . ($t->technician ? ' · ' . $t->technician->name : '') . ($t->is_closed ? ' · closed' : ''), ' ·') : 'Ticket deleted';
                $icon = 'fa-ticket-alt';
            }
            $title = $c->isDirect() ? (optional($others->get($c->otherUserId($me->id)))->name ?: 'Removed user') : $this->title($c, $me);

            return [
                'id'      => $c->id,
                'type'    => $c->type,
                'title'   => $title,
                'sub'     => $sub,
                'icon'    => $icon,
                'initial' => mb_strtoupper(mb_substr($title, 0, 1)),
                'unread'  => $counts[$c->id] ?? 0,
                'mention' => in_array((int) $c->id, $mentioned, true),
                'last'    => $m ? (((int) $m->user_id === (int) $me->id ? 'You' : Str::before((string) optional($m->user)->name, ' ')) . ': ' . $this->preview($m)) : ($c->isTeam() ? 'Everyone in the office' : ''),
                'at'      => $m ? $m->created_at->toIso8601String() : null,
                'ticket'  => $c->isTicket() ? $c->ticket_id : null,
                'other'   => $c->isDirect() ? $c->otherUserId($me->id) : null,
            ];
        })->sortByDesc(fn ($row) => [$row['at'] ? 1 : 0, $row['at']])->values()->all();
    }

    public function preview(ChatMessage $m): string
    {
        if ($m->isDeleted()) {
            return 'Message deleted';
        }
        if ($m->body !== null && $m->body !== '') {
            return Str::limit(preg_replace('/\s+/', ' ', $m->body), 70);
        }

        if ($m->isVoice()) {
            if ($m->words() !== '') {
                return '🎤 ' . Str::limit(preg_replace('/\s+/u', ' ', $m->words()), 68);
            }

            return '🎤 Voice message' . ($m->voiceSeconds() ? ' (' . gmdate('i:s', $m->voiceSeconds()) . ')' : '');
        }

        return $m->file_path ? 'Photo' : '';
    }

    /** Messages as the page draws them. $after: only newer; $before: one page of older ones. */
    public function messages(ChatConversation $c, User $me, ?int $after = null, ?int $before = null): array
    {
        $q = ChatMessage::with('user')->where('conversation_id', $c->id);
        if ($after !== null) {
            $rows = $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            if ($before) {
                $q->where('id', '<', $before);
            }
            $rows = $q->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
        }

        return $this->presentAll($rows, $me);
    }

    public function present(ChatMessage $m, User $me): array
    {
        return $this->presentAll(collect([$m]), $me)[0];
    }

    private function presentAll(Collection $rows, User $me): array
    {
        $rows = $rows->values();
        $extras = static::extras();
        $quoted = $extras ? ChatMessage::with('user')->whereIn('id', $rows->pluck('reply_to_id')->filter()->unique())->get()->keyBy('id') : collect();
        $names = $extras ? User::whereIn('id', $rows->flatMap(fn ($m) => array_merge($m->mentionIds(), [$m->forwarded_from_id]))->filter()->unique())->pluck('name', 'id') : collect();
        $tickets = $extras ? Ticket::whereIn('id', $rows->pluck('ticket_id')->filter()->unique())->get()->keyBy('id') : collect();
        $cards = app(ChatClients::class)->cards($rows->map(fn ($m) => $m->isDeleted() ? null : $m->words())->all(), $me);
        $tools = ChatTools::ready() ? app(ChatTools::class)->extrasFor($rows, $me) : [];

        return $rows->map(function (ChatMessage $m, $i) use ($me, $quoted, $names, $tickets, $cards, $tools) {
            $row = $this->row($m, $me);
            if ($m->isDeleted()) {
                return $row;
            }
            $q = $quoted->get($m->reply_to_id);
            $ids = $m->mentionIds();

            return $row + [
                'reply'    => $q ? ['id' => $q->id, 'user' => optional($q->user)->name ?: 'Removed user', 'text' => $this->preview($q)] : null,
                'mentions' => $names->only($ids)->values()->all(),
                'forwarded' => $m->forwarded_from_id ? ($names->get($m->forwarded_from_id) ?: 'Removed user') : null,
                'edited'   => $m->edited_at !== null,
                'can_edit' => $this->canEdit($me, $m),
                'for_me'   => in_array((int) $me->id, $ids, true),
                'clients'  => $cards[$i] ?? [],
                'ticket'   => $this->ticketChip($tickets->get($m->ticket_id), $me),
            ] + ($tools[$m->id] ?? []);
        })->all();
    }

    /** "Ticket #12" under the message it was made from. */
    private function ticketChip(?Ticket $t, User $me): ?array
    {
        return $t ? ['id' => $t->id, 'url' => $this->canSeeTicket($me, $t) ? route('chat.ticket', $t->id) : null] : null;
    }

    /**
     * Messages the page already shows (up to $shown) that changed since it last asked: reaction, pin,
     * task, ticket, text of a voice message, deleted. $since is the "now" of the previous answer.
     */
    public function changed(ChatConversation $c, User $me, int $since, int $shown): array
    {
        if (!$since || !$shown) {
            return [];
        }
        $from = Carbon::createFromTimestamp(max($since - 2, now()->subDay()->getTimestamp()));
        $rows = ChatMessage::with('user')->where('conversation_id', $c->id)->where('id', '<=', $shown)->where('updated_at', '>=', $from)
            ->orderByDesc('updated_at')->limit(100)->get();

        return $this->presentAll($rows, $me);
    }

    /**
     * The messages around an old one, for a page whose oldest message is $before: everything in between
     * when that is not too much, else only its neighbours with "gap" on the last one.
     */
    public function backTo(ChatConversation $c, User $me, int $target, int $before): array
    {
        $q = fn () => ChatMessage::with('user')->where('conversation_id', $c->id)->where('id', '<', $before);
        $start = (int) ($q()->where('id', '<=', $target)->orderByDesc('id')->skip(10)->take(1)->value('id') ?? 0);
        $rows = $q()->where('id', '>=', $start)->orderBy('id')->limit(601)->get();
        if ($rows->count() <= 600) {
            return $this->presentAll($rows, $me);
        }
        $out = $this->presentAll($rows->take(40), $me);
        $out[39]['gap'] = true;

        return $out;
    }

    /** A message this user may turn into a ticket, or null. */
    public function messageForTicket(User $me, $messageId): ?ChatMessage
    {
        if (!$messageId || !static::extras() || !Roles::allows($me, 'tickets.handle')) {
            return null;
        }
        $m = ChatMessage::with('user', 'conversation', 'replyTo')->find((int) $messageId);

        return $m && !$m->isDeleted() && $m->conversation && $this->canSee($me, $m->conversation) ? $m : null;
    }

    /** Remembers on the message (and in the ticket's history) that the ticket came from it. */
    public function linkTicket(User $me, $messageId, Ticket $ticket): void
    {
        $m = $this->messageForTicket($me, $messageId);
        if (!$m || !ChatMessage::whereKey($m->id)->whereNull('ticket_id')->update(['ticket_id' => $ticket->id, 'updated_at' => now()])) {
            return;
        }
        $ticket->log('Made from team chat', (optional($m->user)->name ?: 'Removed user') . ': ' . Str::limit($this->preview($m), 150));
    }

    /**
     * What happened to the ticket (assigned, arrived, note, closed), shown between the messages of its
     * chat. Read from the ticket's own history, so older tickets have it too and nothing is stored twice.
     *
     * @param int $after only lines newer than this id
     */
    public function events(ChatConversation $c, int $after = 0): array
    {
        if (!$c->isTicket() || !$c->ticket_id) {
            return [];
        }

        return TicketTimeline::where('ticket_id', $c->ticket_id)->where('id', '>', $after)
            ->orderByDesc('id')->limit(self::MAX_EVENTS)->get()->reverse()
            ->map(fn (TicketTimeline $e) => [
                'id'   => $e->id,
                'what' => (string) $e->action,
                'by'   => (string) $e->performed_by,
                'note' => Str::limit(trim((string) $e->note), 300),
                'at'   => $e->created_at->toIso8601String(),
            ])->values()->all();
    }

    /** @return string[] one-tap answers: for technicians, in direct chats and those of their open tickets */
    public function quickReplies(ChatConversation $c, User $me): array
    {
        $technician = $me->technician_id && Roles::allows($me, 'tickets.own') && !Roles::allows($me, 'tickets.handle');
        $here = $c->isDirect() || ($c->isTicket() && $c->ticket && !$c->ticket->is_closed);

        return $technician && $here ? self::QUICK_REPLIES : [];
    }

    private function row(ChatMessage $m, User $me): array
    {
        $deleted = $m->isDeleted();

        return [
            'id'      => $m->id,
            'mine'    => (int) $m->user_id === (int) $me->id,
            'user'    => optional($m->user)->name ?: 'Removed user',
            'body'    => $deleted ? null : $m->body,
            'file'    => !$deleted && $m->file_path ? route('chat.file', $m->id) : null,
            'voice'   => !$deleted && $m->isVoice() ? ['seconds' => $m->voiceSeconds(), 'text' => $m->transcript] : null,
            'deleted' => $deleted,
            'at'      => $m->created_at->toIso8601String(),
            'can_del' => !$deleted && ((int) $m->user_id === (int) $me->id || $me->isPanelAdmin()),
        ];
    }

    /** In a direct chat: the newest message of mine the other person has read. */
    public function seenUpTo(ChatConversation $c, User $me): ?int
    {
        if (!$c->isDirect()) {
            return null;
        }
        $id = DB::table('chat_reads')->where('conversation_id', $c->id)->where('user_id', $c->otherUserId($me->id))->value('last_read_id');

        return $id ? (int) $id : null;
    }

    // ── Changes ──────────────────────────────────────────────────────────────

    /**
     * webm / m4a / ogg from the first bytes of a recording, null for anything else. Not left to the
     * server's file-type list: that calls the same recording video/webm, audio/mp4 or unknown.
     */
    public static function voiceType(UploadedFile $file): ?string
    {
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 12);
        if (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") {
            return 'webm';
        }
        if (substr($head, 4, 4) === 'ftyp') {
            return 'm4a';
        }

        return substr($head, 0, 4) === 'OggS' ? 'ogg' : null;
    }

    /**
     * @param int|null $voiceSeconds set when $file is a voice recording
     * @param bool $looking false when it was sent later from another page (it had waited for the internet):
     *                      what others wrote here meanwhile then stays unread
     */
    public function send(User $me, ChatConversation $c, ?string $body, ?UploadedFile $file = null, ?int $voiceSeconds = null, ?int $replyTo = null, bool $looking = true): ChatMessage
    {
        $body = trim((string) $body);
        $data = ['conversation_id' => $c->id, 'user_id' => $me->id, 'body' => $body === '' ? null : Str::limit($body, self::MAX_TEXT, '')];
        if (static::extras()) {
            // only a message of this same chat can be answered
            $data['reply_to_id'] = $replyTo ? ChatMessage::where('conversation_id', $c->id)->whereNull('deleted_at')->whereKey($replyTo)->value('id') : null;
            $ids = $this->mentionedIn($body, $c, $me);
            $data['mentions'] = $ids ? ',' . implode(',', $ids) . ',' : null;
        }
        if ($file) {
            $voice = $voiceSeconds !== null ? static::voiceType($file) : null;
            $ext = $voice ?: strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $data['file_path'] = $file->storeAs('chat/' . date('Y/m'), Str::random(40) . '.' . $ext, self::DISK);
            $data['file_name'] = $voice ? 'voice-' . $voiceSeconds . '.' . $ext : Str::limit($file->getClientOriginalName() ?: 'photo.' . $ext, 140, '');
            $data['file_size'] = (int) $file->getSize();
        }

        $m = $this->store($c, $data);
        if ($looking) {
            $this->markRead($me, $c, $m->id);
        }

        return $m;
    }

    private function store(ChatConversation $c, array $data): ChatMessage
    {
        return DB::transaction(function () use ($c, $data) {
            $m = ChatMessage::create($data);
            $c->forceFill(['last_message_at' => $m->created_at])->save();

            return $m;
        });
    }

    /** Only one's own words (also those under a photo), and not for long; what was forwarded stays as it was said. */
    public function canEdit(User $me, ChatMessage $m): bool
    {
        return static::edits() && !$m->isDeleted() && (int) $m->user_id === (int) $me->id && (string) $m->body !== ''
            && !$m->forwarded_from_id && $m->created_at->gt(now()->subMinutes(self::EDIT_MINUTES));
    }

    /** @return int[] people @mentioned now who were not before */
    public function edit(User $me, ChatMessage $m, string $body): array
    {
        $body = Str::limit(trim($body), self::MAX_TEXT, '');
        if ($body === (string) $m->body) {
            return [];
        }
        $before = $m->mentionIds();
        $ids = $this->mentionedIn($body, $m->conversation, $me);
        $m->forceFill(['body' => $body, 'mentions' => $ids ? ',' . implode(',', $ids) . ',' : null, 'edited_at' => now()])->save();

        return array_values(array_diff($ids, $before));
    }

    /** Someone was added with @Name while correcting a message. */
    public function notifyMentioned(ChatMessage $m, User $sender, array $ids): int
    {
        $c = $m->conversation;

        return WebPush::ready() ? $this->push($ids, $sender->name . ' mentioned you · ' . ($c->isTeam() ? 'Office group' : $this->title($c, $sender)), $m, 'chat-you-' . $m->id) : 0;
    }

    /**
     * The same words, photo or recording in another chat, with the name of who first wrote it.
     * The file is copied: deleting one message must not empty the other. @Names in it call nobody.
     */
    public function forward(User $me, ChatMessage $m, ChatConversation $to): ChatMessage
    {
        $data = ['conversation_id' => $to->id, 'user_id' => $me->id, 'body' => $m->body, 'forwarded_from_id' => $m->forwarded_from_id ?: $m->user_id];
        if ($m->file_path) {
            $data['file_path'] = 'chat/' . date('Y/m') . '/' . Str::random(40) . '.' . pathinfo($m->file_path, PATHINFO_EXTENSION);
            if (!Storage::disk(self::DISK)->copy($m->file_path, $data['file_path'])) {
                throw new \RuntimeException('The file of chat message ' . $m->id . ' could not be copied.');
            }
            $data += ['file_name' => $m->file_name, 'file_size' => $m->file_size];
            if (ChatTools::ready()) {
                $data['transcript'] = $m->transcript;
            }
        }

        return $this->store($to, $data);
    }

    /**
     * Who gets a notification for a new message: everyone who has this chat in their list
     * (for a ticket chat: whoever handles tickets while it is open or follows it, and its technician).
     *
     * @return int[]
     */
    public function recipients(ChatConversation $c, User $sender): array
    {
        if ($c->isDirect()) {
            $other = User::find($c->otherUserId($sender->id));

            return $other && Roles::isActive($other) && static::canChat($other) ? [(int) $other->id] : [];
        }

        $followers = $c->isTicket() ? DB::table('chat_reads')->where('conversation_id', $c->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all() : [];
        $ticketOpen = $c->isTicket() && $c->ticket && !in_array($c->ticket->status, self::CLOSED, true);

        return User::where('id', '!=', $sender->id)->get()
            ->filter(function (User $u) use ($c, $followers, $ticketOpen) {
                if (!Roles::isActive($u) || !$this->canSee($u, $c)) {
                    return false;
                }
                if (!$c->isTicket()) {
                    return true;
                }
                $isItsTechnician = $u->technician_id && (int) $u->technician_id === (int) $c->ticket->technician_id;

                return $ticketOpen || $isItsTechnician || in_array((int) $u->id, $followers, true);
            })
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Phone / browser notification about a new message (sent after the page has its answer). */
    public function notify(ChatMessage $m, User $sender): int
    {
        if (!WebPush::ready() || $m->isDeleted()) {
            return 0;
        }
        $c = $m->conversation;
        // @Name also reaches someone who no longer follows this ticket chat
        $still = User::whereIn('id', $m->mentionIds())->get()->filter(fn ($u) => Roles::isActive($u) && $this->canSee($u, $c))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $to = array_values(array_unique(array_merge($this->recipients($c, $sender), $still)));
        $author = $m->reply_to_id && !$c->isDirect() ? (int) optional($m->replyTo)->user_id : 0;
        $answered = array_values(array_intersect(array_diff($to, $still), [$author]));
        $chat = $c->isDirect() ? '' : ' · ' . ($c->isTeam() ? 'Office group' : $this->title($c, $sender));

        return $this->push($still, $sender->name . ' mentioned you' . $chat, $m, 'chat-you-' . $m->id)
            + $this->push($answered, $sender->name . ' answered you' . $chat, $m, 'chat-you-' . $m->id)
            + $this->push(array_values(array_diff($to, $still, $answered)), $sender->name . $chat, $m, 'chat-' . $c->id);
    }

    /**
     * "New ticket for you" on the phones of the technician it was just given to, after the page has its
     * answer. Next to the Telegram message, which needs a Telegram ID and can be switched off.
     */
    public function tellTechnician(Ticket $ticket, ?User $by = null): void
    {
        if (!static::ready() || !WebPush::ready()) {
            return;
        }
        $to = User::whereIn('id', $this->ticketPeople($ticket))->when($by, fn ($q) => $q->where('id', '!=', $by->id))->get()
            ->filter(fn (User $u) => Roles::isActive($u) && Roles::allows($u, 'tickets.own'))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        if (!$to) {
            return;
        }
        $client = $ticket->client;
        $payload = [
            'title' => Str::limit("🛠 New ticket #{$ticket->id}: " . $ticket->typeName(), 80),
            'body'  => Str::limit(implode(' · ', array_filter([optional($client)->name, optional($client)->address, 'finish within ' . $ticket->eta_label])), 160),
            'url'   => route('tech.tickets', [], false),
            'tag'   => 'ticket-' . $ticket->id,      // no message id: shown even while a panel page is open
        ];
        app()->terminating(function () use ($to, $payload, $ticket) {
            try {
                app(WebPush::class)->toUsers($to, $payload);
            } catch (\Throwable $e) {
                Log::warning('Ticket push failed: ' . $e->getMessage(), ['ticket' => $ticket->id]);
            }
        });
    }

    /** @param string $tag notifications with the same tag replace each other on the phone */
    private function push(array $to, string $title, ChatMessage $m, string $tag): int
    {
        return !$to ? 0 : app(WebPush::class)->toUsers($to, [
            'title' => Str::limit($title, 80),
            'body'  => $this->preview($m) ?: 'New message',
            'url'   => route('chat.index', ['c' => $m->conversation_id], false),      // relative: opens on the address the phone uses
            'tag'   => $tag,
            'id'    => $m->id,
        ]);
    }

    public function markRead(User $me, ChatConversation $c, ?int $upTo = null): void
    {
        $upTo = $upTo ?: (int) ChatMessage::where('conversation_id', $c->id)->max('id');
        $row = DB::table('chat_reads')->where('conversation_id', $c->id)->where('user_id', $me->id)->first();
        if (!$row) {
            DB::table('chat_reads')->insert(['conversation_id' => $c->id, 'user_id' => $me->id, 'last_read_id' => $upTo, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($upTo > (int) $row->last_read_id) {
            DB::table('chat_reads')->where('id', $row->id)->update(['last_read_id' => $upTo, 'updated_at' => now()]);
        }
    }

    public function canDelete(User $me, ChatMessage $m): bool
    {
        return !$m->isDeleted() && ((int) $m->user_id === (int) $me->id || $me->isPanelAdmin());
    }

    public function delete(ChatMessage $m): void
    {
        if ($m->file_path) {
            Storage::disk(self::DISK)->delete($m->file_path);
        }
        $m->forceFill(['body' => null, 'file_path' => null, 'file_name' => null, 'file_size' => null, 'deleted_at' => now()]
            + (ChatTools::ready() ? ['transcript' => null, 'pinned_at' => null, 'pinned_by' => null] : []))->save();
    }
}

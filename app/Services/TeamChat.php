<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

    private const CLOSED = ['closed', 'resolved'];

    private static $ready;

    /** False until the chat migration has run. */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = Schema::hasTable('chat_reads');
        }

        return self::$ready;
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
                    'from' => optional($m->user)->name ?: 'Someone',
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
        $lastIds = ChatMessage::whereIn('conversation_id', $visible->pluck('id'))
            ->groupBy('conversation_id')->selectRaw('MAX(id) as id')->pluck('id');
        $last = ChatMessage::with('user')->whereIn('id', $lastIds)->get()->keyBy('conversation_id');
        $others = User::whereIn('id', $visible->where('type', ChatConversation::DIRECT)->map(fn ($c) => $c->otherUserId($me->id)))->get()->keyBy('id');

        return $visible->map(function (ChatConversation $c) use ($me, $counts, $last, $others) {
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
                'last'    => $m ? (((int) $m->user_id === (int) $me->id ? 'You' : Str::before((string) optional($m->user)->name, ' ')) . ': ' . $this->preview($m)) : ($c->isTeam() ? 'Everyone in the office' : ''),
                'at'      => $m ? $m->created_at->toIso8601String() : null,
                'ticket'  => $c->isTicket() ? $c->ticket_id : null,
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

        return $rows->map(fn (ChatMessage $m) => $this->present($m, $me))->all();
    }

    public function present(ChatMessage $m, User $me): array
    {
        $deleted = $m->isDeleted();

        return [
            'id'      => $m->id,
            'mine'    => (int) $m->user_id === (int) $me->id,
            'user'    => optional($m->user)->name ?: 'Removed user',
            'body'    => $deleted ? null : $m->body,
            'file'    => !$deleted && $m->file_path ? route('chat.file', $m->id) : null,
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

    public function send(User $me, ChatConversation $c, ?string $body, ?UploadedFile $file = null): ChatMessage
    {
        $body = trim((string) $body);
        $data = ['conversation_id' => $c->id, 'user_id' => $me->id, 'body' => $body === '' ? null : Str::limit($body, self::MAX_TEXT, '')];
        if ($file) {
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $data['file_path'] = $file->storeAs('chat/' . date('Y/m'), Str::random(40) . '.' . $ext, self::DISK);
            $data['file_name'] = Str::limit($file->getClientOriginalName() ?: 'photo.' . $ext, 140, '');
            $data['file_size'] = (int) $file->getSize();
        }

        $m = DB::transaction(function () use ($c, $data) {
            $m = ChatMessage::create($data);
            $c->forceFill(['last_message_at' => $m->created_at])->save();

            return $m;
        });
        $this->markRead($me, $c, $m->id);

        return $m;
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
        $m->forceFill(['body' => null, 'file_path' => null, 'file_name' => null, 'file_size' => null, 'deleted_at' => now()])->save();
    }
}

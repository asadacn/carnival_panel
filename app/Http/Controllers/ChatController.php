<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ChatTools;
use App\Services\NoticeSettings;
use App\Services\TeamChat;
use App\Services\WebPush;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Team chat page (/chat) and the small JSON calls its page and the navbar poll. */
class ChatController extends Controller
{
    private $chat;

    public function __construct(TeamChat $chat)
    {
        $this->chat = $chat;
    }

    public function index(Request $request)
    {
        if (!TeamChat::ready()) {
            return view('chat.index', ['ready' => false]);
        }
        $me = $request->user();
        $current = $request->filled('c') ? ChatConversation::find((int) $request->query('c')) : $this->chat->team();
        abort_unless($current && $this->chat->canSee($me, $current), 404);
        $this->chat->touch($me);
        $people = $this->chat->people($me);
        $tools = app(ChatTools::class);
        $now = now()->getTimestamp();
        $target = max(0, (int) $request->query('m'));      // opened from a search result, pin or task

        return view('chat.index', [
            'ready'    => true,
            'chats'    => $this->chat->summaries($me, $current->id),
            'people'   => $people->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => Roles::label($u->role)])->all(),
            'presence' => $this->chat->presence($people->pluck('id')),
            'current'  => $this->header($current, $me),
            'messages' => $this->chat->messages($current, $me),
            'events'   => $this->chat->events($current),
            'quick'    => $this->chat->quickReplies($current, $me),
            'now'      => $now,
            'target'   => $target,
            'seen'     => $this->chat->seenUpTo($current, $me),
            'extras'   => TeamChat::extras(),
            'tools'    => ChatTools::ready(),
            'edits'    => TeamChat::edits(),
            'canPin'   => $tools->canPin($me, $current),
            'canHear'  => ChatTools::canHear(),
            'pins'     => $tools->pins($current),
            'assignable' => ChatTools::ready() ? $tools->assignable($current, $me)->map(fn (User $u) => ['id' => $u->id, 'name' => $u->id === $me->id ? 'Me' : $u->name])->all() : [],
            'taskCount' => $tools->openCount($me),
            'mentionable' => $this->chat->mentionable($current, $me)->map(fn (User $u) => ['id' => $u->id, 'name' => trim($u->name), 'role' => Roles::label($u->role)])->all(),
            'canTicket' => TeamChat::extras() && !$current->isTicket() && Roles::allows($me, 'tickets.handle'),
        ]);
    }

    /** Opens (and makes, the first time) the chat of a ticket. */
    public function ticket(Request $request, $ticketId)
    {
        abort_unless(TeamChat::ready(), 404);
        $ticket = Ticket::find((int) $ticketId);
        abort_unless($this->chat->canSeeTicket($request->user(), $ticket), 403);

        return redirect()->route('chat.index', ['c' => $this->chat->forTicket($ticket)->id]);
    }

    public function direct(Request $request, $userId)
    {
        abort_unless(TeamChat::ready(), 404);
        $other = User::find((int) $userId);
        abort_unless($other && $other->id !== $request->user()->id && TeamChat::canChat($other), 404);

        return redirect()->route('chat.index', ['c' => $this->chat->direct($request->user(), $other)->id]);
    }

    /** The open chat page asks every few seconds: new messages here, and the list on the left. */
    public function feed(Request $request)
    {
        session()->reflash();      // asked in the background: must not use up another page's "saved" message
        abort_unless(TeamChat::ready(), 404);
        $me = $request->user();
        $c = $this->conversation($request, (int) $request->query('c'));
        $this->chat->touch($me);
        $tools = app(ChatTools::class);
        $now = now()->getTimestamp();
        $messages = $this->chat->messages($c, $me, max(0, (int) $request->query('after')));
        if ($request->boolean('read')) {
            $this->chat->markRead($me, $c);
        }

        return response()->json([
            'messages' => $messages,
            'events'   => $request->has('events') ? $this->chat->events($c, max(0, (int) $request->query('events'))) : [],
            'seen'     => $this->chat->seenUpTo($c, $me),
            'deleted'  => ChatMessage::where('conversation_id', $c->id)->where('deleted_at', '>=', now()->subMinutes(2))->pluck('id'),
            'changed'  => $this->chat->changed($c, $me, (int) $request->query('since'), (int) $request->query('after')),
            'now'      => $now,
            'pins'     => $tools->pins($c),
            'tasks'    => $tools->openCount($me),
            'chats'    => $this->chat->summaries($me, $c->id),
            'presence' => $this->chat->presence($this->chat->people($me)->pluck('id')),
        ]);
    }

    public function older(Request $request, $conversationId)
    {
        $c = $this->conversation($request, (int) $conversationId);
        if ($request->filled('to')) {
            return response()->json(['messages' => $this->chat->backTo($c, $request->user(), (int) $request->query('to'), max(1, (int) $request->query('before')))]);
        }

        return response()->json(['messages' => $this->chat->messages($c, $request->user(), null, max(1, (int) $request->query('before')))]);
    }

    public function send(Request $request, $conversationId)
    {
        $c = $this->conversation($request, (int) $conversationId);
        $request->validate([
            'body'  => 'nullable|string|max:' . TeamChat::MAX_TEXT,
            'reply_to' => 'nullable|integer|min:1',
            'photo' => 'nullable|file|image|mimes:jpeg,jpg,png,webp,gif|max:8192',
            'voice' => 'nullable|file|max:8192',
            'key'   => 'nullable|string|regex:/^[A-Za-z0-9-]{16,64}$/',
            'seconds' => 'required_with:voice|integer|min:1|max:' . (TeamChat::MAX_VOICE_SECONDS + 5),
        ], [
            'photo.image' => 'Only photos can be sent.',
            'photo.max'   => 'The photo is too big (8 MB at most).',
            'voice.max'   => 'The recording is too long.',
            'voice.uploaded' => 'The recording did not arrive. Try again.',
        ]);
        $voice = $request->file('voice');
        if ($voice && !TeamChat::voiceType($voice)) {
            return response()->json(['message' => 'This recording cannot be used.'], 422);
        }
        if (!$voice && trim((string) $request->input('body')) === '' && !$request->hasFile('photo')) {
            return response()->json(['message' => 'Write something or add a photo.'], 422);
        }
        // The page tries again when it got no answer, but the message may have arrived all the same:
        // the key it gave the message says so. Kept in the cache; losing it only risks one double message.
        $key = $request->filled('key') ? 'chat.sent.' . $request->user()->id . '.' . $request->input('key') : null;
        if ($key && !Cache::add($key, 0, now()->addMinutes(2))) {
            $sent = ChatMessage::with('user')->where('conversation_id', $c->id)->where('user_id', $request->user()->id)->find((int) Cache::get($key));

            return $sent ? response()->json(['message' => $this->chat->present($sent, $request->user())])
                : response()->json(['message' => 'This message is being sent.'], 409);
        }
        $replyTo = $request->filled('reply_to') ? (int) $request->input('reply_to') : null;
        $looking = !$request->boolean('later');
        try {
            if ($voice) {
                $m = $this->chat->send($request->user(), $c, null, $voice, (int) $request->input('seconds'), $replyTo, $looking);
            } else {
                $m = $this->chat->send($request->user(), $c, $request->input('body'), $request->file('photo'), null, $replyTo, $looking);
            }
        } catch (\Throwable $e) {
            if ($key) {
                Cache::forget($key);
            }
            throw $e;
        }
        if ($key) {
            Cache::put($key, $m->id, now()->addDays(3));
        }

        // phone notifications after the answer has gone out, so sending never waits on push services
        $sender = $request->user();
        app()->terminating(function () use ($m, $sender) {
            try {
                $this->chat->notify($m, $sender);
            } catch (\Throwable $e) {
                Log::warning('Chat push failed', ['message' => $m->id, 'error' => $e->getMessage()]);
            }
            if ($m->isVoice() && ChatTools::canHear() && app(NoticeSettings::class)->get('voice_text')) {
                app(ChatTools::class)->writeOut($m);
            }
        });

        return response()->json(['message' => $this->chat->present($m->load('user'), $request->user())]);
    }

    public function destroy(Request $request, $messageId)
    {
        $m = ChatMessage::findOrFail((int) $messageId);
        $this->conversation($request, (int) $m->conversation_id);
        abort_unless($this->chat->canDelete($request->user(), $m), 403);
        $this->chat->delete($m);

        return response()->json(['ok' => true]);
    }

    /** Photos and recordings are kept off the public folder and handed out only to people in that chat. */
    public function file(Request $request, $messageId)
    {
        $m = ChatMessage::findOrFail((int) $messageId);
        $this->conversation($request, (int) $m->conversation_id);
        abort_unless($m->file_path && !$m->isDeleted() && Storage::disk(TeamChat::DISK)->exists($m->file_path), 404);

        // type set here: a server may call an audio-only webm "video/webm", which phones then refuse to play
        $type = $m->isVoice() ? ['Content-Type' => ChatMessage::VOICE_TYPES[pathinfo($m->file_path, PATHINFO_EXTENSION)]] : [];

        return response()->file(Storage::disk(TeamChat::DISK)->path($m->file_path), $type + [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Navbar badge on every page. */
    public function unread(Request $request)
    {
        session()->reflash();      // asked in the background: must not use up another page's "saved" message
        if (!TeamChat::ready()) {
            return response()->json(['unread' => 0, 'latest' => null]);
        }
        $this->chat->touch($request->user());

        return response()->json($this->chat->unreadSummary($request->user()));
    }

    /** This phone / browser wants notifications (Push API subscription from the page). */
    public function subscribe(Request $request)
    {
        abort_unless(WebPush::ready(), 404);
        $data = $request->validate([
            'endpoint'    => 'required|url|starts_with:https://|max:1000',
            'keys.p256dh' => 'required|string|max:120',
            'keys.auth'   => 'required|string|max:40',
        ]);
        abort_unless(WebPush::isPushService($data['endpoint'])
            && strlen(WebPush::unb64($data['keys']['p256dh'])) === 65 && strlen(WebPush::unb64($data['keys']['auth'])) === 16, 422);
        $hash = hash('sha256', $data['endpoint']);
        DB::table('push_subscriptions')->updateOrInsert(['endpoint_hash' => $hash], [
            'user_id'    => $request->user()->id,          // a shared phone belongs to whoever signed in last
            'endpoint'   => $data['endpoint'],
            'p256dh'     => $data['keys']['p256dh'],
            'auth'       => $data['keys']['auth'],
            'device'     => Str::limit((string) $request->userAgent(), 115, ''),
            'updated_at' => now(),
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request)
    {
        abort_unless(WebPush::ready(), 404);
        DB::table('push_subscriptions')->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', (string) $request->input('endpoint')))->delete();

        return response()->json(['ok' => true]);
    }

    private function conversation(Request $request, int $id): ChatConversation
    {
        abort_unless(TeamChat::ready(), 404);
        $c = ChatConversation::find($id);
        abort_unless($c && $this->chat->canSee($request->user(), $c), 404);

        return $c;
    }

    /** Ordinary phone calls from the chat header; people without a number are left out. */
    private function calls(array $people): array
    {
        $out = [];
        foreach ($people as [$name, $phone]) {
            $tel = preg_replace('/[^\d+]/', '', (string) $phone);
            if (strlen($tel) >= 6) {
                $out[] = ['name' => $name, 'phone' => trim((string) $phone), 'tel' => $tel];
            }
        }

        return $out;
    }

    private function header(ChatConversation $c, User $me): array
    {
        $row = ['id' => $c->id, 'type' => $c->type, 'title' => $this->chat->title($c, $me), 'sub' => '', 'link' => null, 'link_label' => null, 'calls' => [],
            'other' => $c->otherUserId($me->id), 'watch' => $this->chat->ticketPeople($c->ticket)];
        if ($c->isTeam()) {
            $row['sub'] = 'Everyone in the office and the technicians';
        } elseif ($c->isDirect()) {
            $other = User::find($c->otherUserId($me->id));
            $row['sub'] = $other ? Roles::label($other->role) : '';
            if ($other) {
                $row['calls'] = $this->calls([[$other->name, $other->phone ?: optional($other->technician)->phone]]);
            }
        } elseif ($t = $c->ticket) {
            $row['sub'] = trim(optional($t->complainType)->name . ($t->technician ? ' · Technician: ' . $t->technician->name : ' · No technician yet') . ($t->is_closed ? ' · Closed' : ''), ' ·');
            $tech = $t->technician && (int) $me->technician_id !== (int) $t->technician_id ? $t->technician : null;
            $row['calls'] = $this->calls([
                [$t->client ? 'Client: ' . $t->client->name : '', optional($t->client)->contact],
                [$tech ? 'Technician: ' . $tech->name : '', optional($tech)->phone],
            ]);
            if (Roles::allows($me, 'tickets.handle')) {
                $row['link'] = route('tickets.live', ['q' => $t->id, 'status' => 'all']);
                $row['link_label'] = 'Open ticket';
            } elseif (Roles::allows($me, 'tickets.own')) {
                $row['link'] = route('tech.tickets');
                $row['link_label'] = 'My tickets';
            }
        }

        return $row;
    }
}

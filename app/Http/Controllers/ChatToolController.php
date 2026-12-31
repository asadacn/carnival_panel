<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatTask;
use App\Models\User;
use App\Services\ChatTools;
use App\Services\TeamChat;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Team chat: reactions, pins, who has read it, tasks, search, photos, voice as text. */
class ChatToolController extends Controller
{
    private $chat;
    private $tools;

    public function __construct(TeamChat $chat, ChatTools $tools)
    {
        $this->chat = $chat;
        $this->tools = $tools;
    }

    /** A message that is still there, in a chat this person can read. */
    private function message(Request $request, $id): ChatMessage
    {
        abort_unless(ChatTools::ready(), 404);
        $m = ChatMessage::with('user', 'conversation.ticket')->findOrFail((int) $id);
        abort_unless($m->conversation && $this->chat->canSee($request->user(), $m->conversation) && !$m->isDeleted(), 404);

        return $m;
    }

    private function answer(Request $request, ChatMessage $m)
    {
        return response()->json(['message' => $this->chat->present($m->fresh('user'), $request->user()), 'pins' => $this->tools->pins($m->conversation), 'tasks' => $this->tools->openCount($request->user())]);
    }

    public function react(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        $data = $request->validate(['emoji' => ['required', Rule::in(ChatTools::EMOJI)]]);
        $this->tools->react($request->user(), $m, $data['emoji']);

        return $this->answer($request, $m);
    }

    public function pin(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        abort_unless($this->tools->canPin($request->user(), $m->conversation), 403);
        $this->tools->pin($request->user(), $m, $request->boolean('on'));

        return $this->answer($request, $m);
    }

    public function edit(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        $me = $request->user();
        abort_unless(TeamChat::edits() && (int) $m->user_id === (int) $me->id, 403);
        $data = $request->validate(['body' => 'required|string|max:' . TeamChat::MAX_TEXT], ['body.required' => 'Write something, or delete the message.']);
        if (!$this->chat->canEdit($me, $m)) {
            return response()->json(['message' => 'A message can be changed for ' . TeamChat::EDIT_MINUTES . ' minutes after it was sent.'], 422);
        }
        $new = $this->chat->edit($me, $m, $data['body']);
        if ($new) {
            $this->later(fn () => $this->chat->notifyMentioned($m, $me, $new), $m);
        }

        return $this->answer($request, $m);
    }

    /** Into another chat, or to a person (the direct chat is made when there is none yet). */
    public function forward(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        $me = $request->user();
        abort_unless(TeamChat::edits(), 404);
        $request->validate(['chat' => 'required_without:user|integer', 'user' => 'required_without:chat|integer']);
        if ($request->filled('chat')) {
            $to = ChatConversation::with('ticket')->find((int) $request->input('chat'));
            abort_unless($to && $this->chat->canSee($me, $to), 404);
        } else {
            $other = User::find((int) $request->input('user'));
            abort_unless($other && $other->id !== $me->id && TeamChat::canChat($other), 404);
            $to = $this->chat->direct($me, $other);
        }
        if ($m->file_path && !Storage::disk(TeamChat::DISK)->exists($m->file_path)) {
            return response()->json(['message' => 'The file of this message is gone.'], 422);
        }
        $sent = $this->chat->forward($me, $m, $to);
        $this->later(fn () => $this->chat->notify($sent, $me), $sent);

        return response()->json(['ok' => true, 'chat' => $to->id]);
    }

    /** Phone notifications after the page has its answer. */
    private function later(callable $send, ChatMessage $m): void
    {
        app()->terminating(function () use ($send, $m) {
            try {
                $send();
            } catch (\Throwable $e) {
                Log::warning('Chat push failed', ['message' => $m->id, 'error' => $e->getMessage()]);
            }
        });
    }

    public function readers(Request $request, $messageId)
    {
        return response()->json($this->tools->readers($this->message($request, $messageId)));
    }

    public function text(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        if (($m->transcript === null || $request->boolean('again')) && !$this->tools->writeOut($m)) {
            return response()->json(['message' => 'It could not be written out now. Try again later.'], 422);
        }

        return $this->answer($request, $m);
    }

    public function task(Request $request, $messageId)
    {
        $m = $this->message($request, $messageId);
        $data = $request->validate([
            'title'   => 'required|string|max:300',
            'user_id' => 'required|integer',
            'due_at'  => 'nullable|date|after:now',
        ], ['due_at.after' => 'That time has already passed.', 'title.required' => 'Write what has to be done.']);
        $who = $this->tools->assignable($m->conversation, $request->user())->firstWhere('id', (int) $data['user_id']);
        if (!$who) {
            return response()->json(['message' => 'This person cannot read this chat.'], 422);
        }
        $this->tools->makeTask($request->user(), $m, $who, $data['title'], !empty($data['due_at']) ? Carbon::parse($data['due_at']) : null);

        return $this->answer($request, $m);
    }

    public function tasks(Request $request)
    {
        abort_unless(ChatTools::ready(), 404);

        return response()->json(['tasks' => $this->tools->tasks($request->user())]);
    }

    public function done(Request $request, $taskId)
    {
        $t = $this->findTask($request, $taskId);
        abort_unless($this->tools->canFinish($request->user(), $t), 403);
        $this->tools->finish($request->user(), $t, $request->boolean('done'));

        return $this->afterTask($request, $t);
    }

    public function drop(Request $request, $taskId)
    {
        $t = $this->findTask($request, $taskId);
        abort_unless($this->tools->canDrop($request->user(), $t), 403);
        $this->tools->drop($t);

        return $this->afterTask($request, $t);
    }

    private function findTask(Request $request, $id): ChatTask
    {
        abort_unless(ChatTools::ready(), 404);
        $t = ChatTask::with('conversation.ticket', 'message.user')->findOrFail((int) $id);
        abort_unless($t->conversation && $this->chat->canSee($request->user(), $t->conversation), 404);

        return $t;
    }

    private function afterTask(Request $request, ChatTask $t)
    {
        return response()->json([
            'message' => $t->message ? $this->chat->present($t->message, $request->user()) : null,
            'tasks'   => $this->tools->openCount($request->user()),
        ]);
    }

    public function search(Request $request)
    {
        abort_unless(TeamChat::ready(), 404);
        $q = mb_substr(trim((string) $request->query('q')), 0, 80);

        return response()->json(['results' => mb_strlen($q) >= 2 ? $this->tools->search($request->user(), $q) : []]);
    }

    public function photos(Request $request, $conversationId)
    {
        abort_unless(TeamChat::ready(), 404);
        $c = ChatConversation::find((int) $conversationId);
        abort_unless($c && $this->chat->canSee($request->user(), $c), 404);

        return response()->json($this->tools->photos($c, (int) $request->query('before') ?: null));
    }
}

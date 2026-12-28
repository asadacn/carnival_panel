<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TeamChat;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/** Team chat: who sees which chat, unread counts, sending, photos, deleting. */
class TeamChatTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' ' . (++self::$seq), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'created_at' => now()->subYear()]);
    }

    private function ticket(?Technician $tech, string $status = 'in_progress'): Ticket
    {
        self::$seq++;
        $client = Client::create(['name' => 'Karim ' . self::$seq, 'contact' => '01712' . str_pad((string) self::$seq, 6, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'ch' . self::$seq . uniqid(), 'status' => 'Active']);
        $t = new Ticket();
        $t->forceFill(['client_id' => $client->id, 'technician_id' => optional($tech)->id, 'description' => 'net nai', 'priority' => 'high', 'status' => $status, 'opened_at' => now()])->save();

        return $t;
    }

    private function send(User $u, int $conversationId, string $body)
    {
        return $this->actingAs($u)->postJson(route('chat.send', $conversationId), ['body' => $body]);
    }

    public function test_office_group_messages_and_unread_counts(): void
    {
        $manager = $this->user('manager');
        $staff = $this->user('staff');
        $team = app(TeamChat::class)->team();

        $this->actingAs($manager)->get(route('chat.index'))->assertOk()->assertSee('Office group')->assertSee('Write a message');
        $this->send($manager, $team->id, 'Sobai 10 tay office e ashben')->assertOk()->assertJsonPath('message.mine', true);
        $this->send($manager, $team->id, '<b>bold</b>')->assertOk();

        // the other person: 2 unread, the newest pops up
        $this->actingAs($staff)->getJson(route('chat.unread'))->assertOk()
            ->assertJsonPath('unread', 2)->assertJsonPath('latest.from', $manager->name);
        $this->assertSame(0, $this->actingAs($manager)->getJson(route('chat.unread'))->json('unread'), 'your own messages are not unread');

        // reading the chat clears it
        $feed = $this->actingAs($staff)->getJson(route('chat.feed', ['c' => $team->id, 'after' => 0, 'read' => 1]))->assertOk();
        $this->assertSame(['Sobai 10 tay office e ashben', '<b>bold</b>'], array_column($feed->json('messages'), 'body'));
        $this->assertSame(0, $this->actingAs($staff)->getJson(route('chat.unread'))->json('unread'));

        // only newer messages after a given id
        $first = ChatMessage::orderBy('id')->first();
        $this->assertCount(1, $this->actingAs($staff)->getJson(route('chat.feed', ['c' => $team->id, 'after' => $first->id]))->json('messages'));
    }

    public function test_someone_new_does_not_inherit_old_unread_messages(): void
    {
        $manager = $this->user('manager');
        $team = app(TeamChat::class)->team();
        $this->send($manager, $team->id, 'old news')->assertOk();
        Carbon::setTestNow(now()->addMinute());
        $newcomer = $this->user('staff', ['created_at' => now()]);
        $this->assertSame(0, $this->actingAs($newcomer)->getJson(route('chat.unread'))->json('unread'));
        Carbon::setTestNow();
    }

    public function test_direct_chats_are_private_and_show_seen(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $c = $this->user('staff');

        $this->actingAs($a)->get(route('chat.direct', $b->id))->assertRedirect();
        $conv = ChatConversation::where('type', 'direct')->firstOrFail();
        $this->assertSame(ChatConversation::directKey($a->id, $b->id), $conv->key);
        // the same chat both ways
        $this->actingAs($b)->get(route('chat.direct', $a->id))->assertRedirect(route('chat.index', ['c' => $conv->id]));

        $sent = $this->send($a, $conv->id, 'Router ta kothay?')->json('message.id');
        $this->actingAs($c)->getJson(route('chat.feed', ['c' => $conv->id]))->assertNotFound();
        $this->actingAs($c)->get(route('chat.index', ['c' => $conv->id]))->assertNotFound();
        $this->send($c, $conv->id, 'hi')->assertNotFound();
        $this->assertSame(0, $this->actingAs($c)->getJson(route('chat.unread'))->json('unread'));

        $this->assertNull($this->actingAs($a)->getJson(route('chat.feed', ['c' => $conv->id]))->json('seen'));
        $this->actingAs($b)->getJson(route('chat.feed', ['c' => $conv->id, 'read' => 1]))->assertOk();
        $this->assertSame($sent, $this->actingAs($a)->getJson(route('chat.feed', ['c' => $conv->id]))->json('seen'));

        // no chat with yourself, nor with someone who may not chat
        $this->actingAs($a)->get(route('chat.direct', $a->id))->assertNotFound();
    }

    public function test_ticket_chat_reaches_the_assigned_technician_only(): void
    {
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000001', 'status' => 'active']);
        $sumon = Technician::create(['name' => 'Sumon', 'phone' => '01711000002', 'status' => 'active']);
        $techUser = $this->user('technician', ['technician_id' => $rafiq->id]);
        $otherTech = $this->user('technician', ['technician_id' => $sumon->id]);
        $staff = $this->user('staff');
        $ticket = $this->ticket($rafiq);

        $this->actingAs($otherTech)->get(route('chat.ticket', $ticket->id))->assertForbidden();
        $this->actingAs($staff)->get(route('chat.ticket', $ticket->id))->assertRedirect();
        $conv = ChatConversation::where('ticket_id', $ticket->id)->firstOrFail();

        $this->send($staff, $conv->id, 'Client bolche 5 tar por bashay thakbe')->assertOk();
        $this->assertSame(1, $this->actingAs($techUser)->getJson(route('chat.unread'))->json('unread'));
        $this->assertSame(0, $this->actingAs($otherTech)->getJson(route('chat.unread'))->json('unread'));
        $this->actingAs($otherTech)->getJson(route('chat.feed', ['c' => $conv->id]))->assertNotFound();

        // the technician answers; every ticket handler sees it while the ticket is open
        $this->actingAs($techUser)->get(route('chat.index', ['c' => $conv->id]))->assertOk()->assertSee('Ticket #' . $ticket->id)->assertSee('My tickets');
        $this->send($techUser, $conv->id, 'Fiber cut, 1 ghonta lagbe')->assertOk();
        $manager = $this->user('manager');
        $this->assertSame(2, $this->actingAs($manager)->getJson(route('chat.unread'))->json('unread'));

        // closed and never opened: drops off the manager's list; the staff member who wrote keeps following it
        $ticket->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->assertSame(0, $this->actingAs($manager)->getJson(route('chat.unread'))->json('unread'));
        $this->assertSame(1, $this->actingAs($staff)->getJson(route('chat.unread'))->json('unread'));

        // moved to another technician: the first one loses it
        $ticket->forceFill(['status' => 'in_progress', 'technician_id' => $sumon->id])->save();
        $this->actingAs($techUser)->getJson(route('chat.feed', ['c' => $conv->id]))->assertNotFound();
        $this->actingAs($otherTech)->getJson(route('chat.feed', ['c' => $conv->id]))->assertOk();
    }

    public function test_photos_are_private_and_deleting_removes_them(): void
    {
        Storage::fake(TeamChat::DISK);
        $a = $this->user('manager');
        $b = $this->user('staff');
        $outsider = $this->user('staff');
        $conv = app(TeamChat::class)->direct($a, $b);

        $res = $this->actingAs($a)->post(route('chat.send', $conv->id), ['photo' => UploadedFile::fake()->image('onu.jpg', 800, 600)], ['Accept' => 'application/json'])->assertOk();
        $m = ChatMessage::findOrFail($res->json('message.id'));
        Storage::disk(TeamChat::DISK)->assertExists($m->file_path);
        $this->assertStringStartsWith('chat/', $m->file_path);

        $this->actingAs($b)->get(route('chat.file', $m->id))->assertOk();
        $this->actingAs($outsider)->get(route('chat.file', $m->id))->assertNotFound();

        // not a picture, nothing at all
        $this->actingAs($a)->post(route('chat.send', $conv->id), ['photo' => UploadedFile::fake()->create('x.php', 10, 'text/x-php')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->actingAs($a)->postJson(route('chat.send', $conv->id), ['body' => '   '])->assertStatus(422);

        // only the writer (or an admin) deletes
        $this->actingAs($b)->deleteJson(route('chat.destroy', $m->id))->assertForbidden();
        $this->actingAs($a)->deleteJson(route('chat.destroy', $m->id))->assertOk();
        Storage::disk(TeamChat::DISK)->assertMissing($m->file_path);
        $this->assertTrue($m->fresh()->isDeleted());
        $this->actingAs($b)->get(route('chat.file', $m->id))->assertNotFound();
        $this->assertContains($m->id, $this->actingAs($b)->getJson(route('chat.feed', ['c' => $conv->id]))->json('deleted'));
    }

    public function test_voice_messages(): void
    {
        Storage::fake(TeamChat::DISK);
        $a = $this->user('manager');
        $b = $this->user('staff');
        $outsider = $this->user('staff');
        $conv = app(TeamChat::class)->direct($a, $b);
        $post = fn (string $bytes, $seconds) => $this->actingAs($a)->post(route('chat.send', $conv->id),
            ['voice' => UploadedFile::fake()->createWithContent('voice', $bytes), 'seconds' => $seconds], ['Accept' => 'application/json']);

        foreach (['audio/webm' => "\x1A\x45\xDF\xA3" . 'opus sound', 'audio/mp4' => "\0\0\0\x20ftypisom" . 'aac sound', 'audio/ogg' => 'OggS' . 'opus sound'] as $type => $bytes) {
            $res = $post($bytes, 72)->assertOk()->assertJsonPath('message.voice.seconds', 72);
            $file = $this->actingAs($b)->get(route('chat.file', $res->json('message.id')))->assertOk();
            $this->assertSame($type, $file->headers->get('Content-Type'));
        }
        // phones ask for a part of the file to play and to jump
        $this->actingAs($b)->get(route('chat.file', $res->json('message.id')), ['Range' => 'bytes=0-3'])->assertStatus(206);
        $this->actingAs($outsider)->get(route('chat.file', $res->json('message.id')))->assertNotFound();
        $this->assertSame('🎤 Voice message (01:12)', $this->actingAs($b)->getJson(route('chat.unread'))->json('latest.text'));

        $post('<?php echo 1;', 5)->assertStatus(422);
        $post("\x1A\x45\xDF\xA3" . 'x', 0)->assertStatus(422);
        $post("\x1A\x45\xDF\xA3" . 'x', 4000)->assertStatus(422);
        $this->assertSame(3, ChatMessage::count());

        $path = ChatMessage::latest('id')->first()->file_path;
        $this->actingAs($a)->deleteJson(route('chat.destroy', $res->json('message.id')))->assertOk();
        Storage::disk(TeamChat::DISK)->assertMissing($path);
    }

    public function test_call_buttons(): void
    {
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711-000501', 'status' => 'active']);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $staff = $this->user('staff', ['phone' => '01811000502']);
        $ticket = $this->ticket($rafiq);
        $chat = app(TeamChat::class);
        $page = fn (User $u, $c) => $this->actingAs($u)->get(route('chat.index', ['c' => $c->id]))->assertOk();

        // ticket: the office can call both, the technician the client (not themselves)
        $conv = $chat->forTicket($ticket);
        $page($staff, $conv)->assertSee('tel:01711000501', false)->assertSee('tel:' . $ticket->client->contact, false);
        $page($tech, $conv)->assertDontSee('tel:01711000501', false)->assertSee('tel:' . $ticket->client->contact, false);
        // direct: the account's number, else the number of the technician it belongs to
        $direct = $chat->direct($staff, $tech);
        $page($staff, $direct)->assertSee('tel:01711000501', false);
        $page($tech, $direct)->assertSee('tel:01811000502', false);
    }

    public function test_who_is_online_and_last_seen(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $never = $this->user('staff');
        $team = app(TeamChat::class)->team();

        // b has the panel open (the navbar asks for unread messages)
        $this->actingAs($b)->getJson(route('chat.unread'))->assertOk();
        $p = $this->actingAs($a)->getJson(route('chat.feed', ['c' => $team->id]))->assertOk()->json('presence');
        $this->assertTrue($p[$b->id]['on']);
        $this->assertSame(['at' => null, 'on' => false, 'ago' => null], $p[$never->id]);
        $this->assertArrayNotHasKey($a->id, $p, 'you are not in your own list');

        // two minutes later: no longer online, last seen about 2 minutes ago
        Carbon::setTestNow(now()->addMinutes(2));
        $p = app(TeamChat::class)->presence([$b->id]);
        Carbon::setTestNow();
        $this->assertFalse($p[$b->id]['on']);
        $this->assertEqualsWithDelta(120, $p[$b->id]['ago'], 5);

        // the chat page knows the other person of a direct chat and the technician of a ticket
        $this->actingAs($a)->get(route('chat.direct', $b->id));
        $conv = ChatConversation::where('type', 'direct')->first();
        $this->actingAs($a)->get(route('chat.index', ['c' => $conv->id]))->assertOk()->assertSee('"other":' . $b->id, false);
    }

    public function test_chat_permission_can_be_taken_away(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff)->get(route('chat.index'))->assertOk();
        \Illuminate\Support\Facades\DB::table('panel_roles')->insert(['role' => 'staff', 'permissions' => json_encode(['chat.use' => false]), 'is_custom' => 0, 'created_at' => now(), 'updated_at' => now()]);
        \App\Support\Roles::flush();
        $this->actingAs($staff)->get(route('chat.index'))->assertForbidden();
        $this->actingAs($staff)->getJson(route('chat.unread'))->assertForbidden();
    }

    public function test_entry_points_on_the_ticket_pages(): void
    {
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000003', 'status' => 'active']);
        $ticket = $this->ticket($rafiq);
        $this->actingAs($this->user('manager'))->get(route('tickets.live'))->assertOk()->assertSee(route('chat.ticket', $ticket->id), false)->assertSee('chatNavBtn', false);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $this->actingAs($tech)->get(route('tech.tickets'))->assertOk()->assertSee(route('chat.ticket', $ticket->id), false)->assertSee('Team Chat');
    }
}

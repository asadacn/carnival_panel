<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TeamChat;
use App\Services\WebPush;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/** Correcting one's own chat message, and passing a message on to another chat. */
class ChatEditForwardTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' ' . (++self::$seq), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'created_at' => now()->subYear()]);
    }

    private function team(): int
    {
        return app(TeamChat::class)->team()->id;
    }

    private function send(User $u, int $chat, string $body): int
    {
        return $this->actingAs($u)->postJson(route('chat.send', $chat), ['body' => $body])->assertOk()->json('message.id');
    }

    private function phones(): object
    {
        $spy = new class extends WebPush {
            public $sent = [];
            public function toUsers(array $userIds, array $payload): int
            {
                if ($userIds) {
                    $this->sent[] = [$userIds, $payload['title']];
                }

                return count($userIds);
            }
        };
        $this->app->instance(WebPush::class, $spy);

        return $spy;
    }

    public function test_the_writer_corrects_a_message_and_open_pages_hear_of_it(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $id = $this->send($a, $this->team(), 'Client er number 01712000001');
        $this->actingAs($a)->postJson(route('chat.edit', $id), ['body' => ' Client er number 01712000002 '])->assertOk()
            ->assertJsonPath('message.body', 'Client er number 01712000002')->assertJsonPath('message.edited', true);

        $seen = $this->actingAs($b)->getJson(route('chat.feed', ['c' => $this->team(), 'after' => $id, 'since' => now()->timestamp]))->json('changed.0');
        $this->assertSame('Client er number 01712000002', $seen['body']);
        $this->assertTrue($seen['edited']);
        $this->assertFalse($seen['can_edit']);
        $this->assertStringContainsString('01712000002', $this->actingAs($b)->getJson(route('chat.unread'))->json('latest.text'));
    }

    public function test_the_same_text_again_is_not_an_edit(): void
    {
        $a = $this->user('manager');
        $id = $this->send($a, $this->team(), 'ok');
        $this->actingAs($a)->postJson(route('chat.edit', $id), ['body' => 'ok'])->assertOk()->assertJsonPath('message.edited', false);
    }

    public function test_who_may_not_edit_and_when(): void
    {
        $boss = $this->user('admin');
        $a = $this->user('staff');
        $id = $this->send($a, $this->team(), 'mine');
        $edit = fn (User $u, $body = 'changed') => $this->actingAs($u)->postJson(route('chat.edit', $id), ['body' => $body]);

        $edit($boss)->assertForbidden();          // an admin may delete it, not put words in someone's mouth
        $edit($a, '   ')->assertStatus(422);
        $edit($a, str_repeat('x', TeamChat::MAX_TEXT + 1))->assertStatus(422);

        $this->travel(TeamChat::EDIT_MINUTES + 1)->minutes();
        $edit($a)->assertStatus(422);
        $this->travelBack();
        $this->assertSame('mine', ChatMessage::find($id)->body);

        $this->actingAs($a)->deleteJson(route('chat.destroy', $id))->assertOk();
        $edit($a)->assertNotFound();
    }

    public function test_only_people_newly_mentioned_are_told(): void
    {
        $a = $this->user('manager');
        $rafiq = $this->user('staff', ['name' => 'Rafiq']);
        $sumon = $this->user('staff', ['name' => 'Sumon']);
        $id = $this->send($a, $this->team(), '@Rafiq dekhen');
        $spy = $this->phones();
        $this->actingAs($a)->postJson(route('chat.edit', $id), ['body' => '@Rafiq @Sumon dekhen'])->assertOk()->assertJsonPath('message.mentions', ['Rafiq', 'Sumon']);
        // (inside one test the first message's own notifications run again before it)
        $this->assertSame([[$sumon->id], $a->name . ' mentioned you · Office group'], end($spy->sent));
        $this->assertCount(1, array_filter($spy->sent, fn ($s) => $s[0] === [$sumon->id] && str_contains($s[1], 'mentioned')));
        $this->assertTrue($this->actingAs($sumon)->getJson(route('chat.feed', ['c' => $this->team(), 'after' => 0]))->json('messages.0.for_me'));
    }

    public function test_forwarding_to_a_chat_and_to_a_person(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $c = $this->user('staff');
        $direct = app(TeamChat::class)->direct($a, $b);
        $id = $this->send($b, $direct->id, '@' . $c->name . ' line kata');
        $spy = $this->phones();

        $this->actingAs($a)->postJson(route('chat.forward', $id), ['chat' => $this->team()])->assertOk();
        $m = $this->actingAs($c)->getJson(route('chat.feed', ['c' => $this->team(), 'after' => 0]))->json('messages.0');
        $this->assertSame(['@' . $c->name . ' line kata', $b->name, $a->name], [$m['body'], $m['forwarded'], $m['user']]);
        $this->assertFalse($m['for_me'], 'a name in a forwarded text calls nobody');
        $this->assertSame($a->name . ' · Office group', end($spy->sent)[1]);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], end($spy->sent)[0]);

        // on again, to someone without a chat yet: still the first writer's words, and not editable
        $to = $this->actingAs($c)->postJson(route('chat.forward', $m['id']), ['user' => $b->id])->assertOk()->json('chat');
        $this->assertSame(ChatConversation::directKey($b->id, $c->id), ChatConversation::find($to)->key);
        $last = $this->getJson(route('chat.feed', ['c' => $to, 'after' => 0]))->json('messages.0');
        $this->assertSame([$b->name, false], [$last['forwarded'], $last['can_edit']]);
        $this->postJson(route('chat.edit', $last['id']), ['body' => 'not said'])->assertStatus(422);
    }

    public function test_only_between_chats_one_can_read(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $c = $this->user('staff');
        $tech = $this->user('technician', ['technician_id' => Technician::create(['name' => 'T', 'phone' => '01811000999', 'status' => 'active'])->id]);
        $client = Client::create(['name' => 'Karim', 'contact' => '01712000001', 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'ef' . uniqid(), 'status' => 'Active']);
        $ticket = new Ticket();
        $ticket->forceFill(['client_id' => $client->id, 'description' => 'x', 'priority' => 'high', 'status' => 'pending', 'opened_at' => now()])->save();
        $ticketChat = app(TeamChat::class)->forTicket($ticket)->id;
        $private = app(TeamChat::class)->direct($a, $b)->id;
        $secret = $this->send($a, $private, 'betoner kotha');
        $open = $this->send($a, $this->team(), 'hello');

        $this->actingAs($c)->postJson(route('chat.forward', $secret), ['chat' => $this->team()])->assertNotFound();
        $this->actingAs($c)->postJson(route('chat.forward', $open), ['chat' => $private])->assertNotFound();
        $this->actingAs($tech)->postJson(route('chat.forward', $open), ['chat' => $ticketChat])->assertNotFound();
        $this->actingAs($c)->postJson(route('chat.forward', $open), ['user' => $c->id])->assertNotFound();
        $this->actingAs($c)->postJson(route('chat.forward', $open), [])->assertStatus(422);
        $this->assertSame(2, ChatMessage::count());
    }

    public function test_a_forwarded_photo_and_voice_have_their_own_file(): void
    {
        Storage::fake('local');
        $a = $this->user('manager');
        $b = $this->user('staff');
        $direct = app(TeamChat::class)->direct($a, $b)->id;
        $json = ['Accept' => 'application/json'];
        $photo = $this->actingAs($a)->post(route('chat.send', $this->team()), ['photo' => UploadedFile::fake()->image('onu.jpg')], $json)->json('message.id');
        $voice = $this->post(route('chat.send', $this->team()), ['voice' => UploadedFile::fake()->createWithContent('v', "\x1A\x45\xDF\xA3abc"), 'seconds' => 7], $json)->json('message.id');
        ChatMessage::whereKey($voice)->update(['transcript' => 'লাইন কাটা']);

        foreach ([$photo, $voice] as $id) {
            $this->postJson(route('chat.forward', $id), ['chat' => $direct])->assertOk();
            $this->deleteJson(route('chat.destroy', $id))->assertOk();
        }
        [$p, $v] = $this->actingAs($b)->getJson(route('chat.feed', ['c' => $direct, 'after' => 0]))->json('messages');
        $this->get($p['file'])->assertOk();
        $this->assertSame(['seconds' => 7, 'text' => 'লাইন কাটা'], $v['voice']);
        $this->get($v['file'])->assertOk();

        // its file has gone missing: said, and nothing half-made is left
        Storage::disk('local')->delete(ChatMessage::find($p['id'])->file_path);
        $this->postJson(route('chat.forward', $p['id']), ['chat' => $this->team()])->assertStatus(422);
    }
}

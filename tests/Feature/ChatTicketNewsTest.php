<?php

namespace Tests\Feature;

use App\Http\Livewire\TicketManager;
use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TeamChat;
use App\Services\WebPush;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Ticket chat: the ticket's history between the messages, "new ticket" on the phone, one-tap answers, sending again. */
class ChatTicketNewsTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' ' . (++self::$seq), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'created_at' => now()->subYear()]);
    }

    private function technician(array $o = []): array
    {
        $t = Technician::create(['name' => 'Tech ' . (++self::$seq), 'phone' => '01811' . str_pad((string) self::$seq, 6, '0', STR_PAD_LEFT), 'status' => 'active']);

        return [$t, $this->user('technician', $o + ['technician_id' => $t->id])];
    }

    private function ticket(?Technician $tech, string $status = 'in_progress'): Ticket
    {
        self::$seq++;
        $client = Client::create(['name' => 'Karim ' . self::$seq, 'contact' => '01712' . str_pad((string) self::$seq, 6, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'nw' . self::$seq . uniqid(), 'status' => 'Active', 'address' => 'House 7, Zindabazar']);
        $t = new Ticket();
        $t->forceFill(['client_id' => $client->id, 'technician_id' => optional($tech)->id, 'description' => 'net nai', 'priority' => 'high', 'status' => $status, 'opened_at' => now()])->save();

        return $t;
    }

    /** Stands in for the push service and remembers who was told what. */
    private function phones(): object
    {
        $spy = new class extends WebPush {
            public $sent = [];
            public function toUsers(array $userIds, array $payload): int
            {
                $this->sent[] = [$userIds, $payload];

                return count($userIds);
            }
        };
        $this->app->instance(WebPush::class, $spy);

        return $spy;
    }

    public function test_ticket_history_is_part_of_its_chat_and_only_new_lines_are_sent_again(): void
    {
        $boss = $this->user('manager');
        [$tech, $techUser] = $this->technician();
        [, $stranger] = $this->technician();
        $ticket = $this->ticket($tech);
        $this->actingAs($boss);
        $first = $ticket->log('Assigned', 'Technician assigned: ' . $tech->name);
        $c = app(TeamChat::class)->forTicket($ticket);

        $this->actingAs($techUser)->get(route('chat.index', ['c' => $c->id]))->assertOk()->assertSee('Technician assigned: ' . $tech->name);

        $feed = fn ($after) => $this->actingAs($techUser)->getJson(route('chat.feed', ['c' => $c->id, 'after' => 0, 'events' => $after]))->assertOk()->json('events');
        $this->assertSame([$first->id], array_column($feed(0), 'id'));
        $this->assertSame($boss->name, $feed(0)[0]['by']);
        $this->assertSame([], $feed($first->id));

        $closed = $ticket->log('Closed', 'patch cord changed');
        $this->assertSame([['id' => $closed->id, 'what' => 'Closed', 'note' => 'patch cord changed']],
            array_map(fn ($e) => array_intersect_key($e, ['id' => 1, 'what' => 1, 'note' => 1]), $feed($first->id)));

        // history is not a message: nothing becomes unread, and other chats have none of it
        $this->assertSame(0, $this->actingAs($boss)->getJson(route('chat.unread'))->json('unread'));
        $this->assertSame([], $this->getJson(route('chat.feed', ['c' => app(TeamChat::class)->team()->id, 'events' => 0]))->json('events'));
        $this->actingAs($stranger)->getJson(route('chat.feed', ['c' => $c->id, 'events' => 0]))->assertNotFound();
    }

    public function test_the_technician_is_told_about_a_new_ticket_on_the_phone(): void
    {
        $boss = $this->user('manager');
        [$tech, $techUser] = $this->technician();
        [$other, $otherUser] = $this->technician();
        $ticket = $this->ticket(null, 'pending');
        $spy = $this->phones();

        // also without Telegram and SMS
        Livewire::actingAs($boss)->test(TicketManager::class)->set('send_telegram', false)->set('send_sms', false)
            ->set('assign.' . $ticket->id, $tech->id)->call('assignTechnician', $ticket->id);
        $this->app->terminate();
        $this->assertSame([$techUser->id], $spy->sent[0][0]);
        $payload = $spy->sent[0][1];
        $this->assertStringContainsString('#' . $ticket->id, $payload['title']);
        $this->assertStringContainsString('Zindabazar', $payload['body']);
        $this->assertSame('/my-tickets', $payload['url']);
        $this->assertArrayNotHasKey('id', $payload, 'a message id would hide it while a panel page is open');

        $spy->sent = [];
        Livewire::actingAs($boss)->test(TicketManager::class)->set('send_telegram', false)->set('send_sms', false)
            ->set('assign.' . $ticket->id, $other->id)->call('assignTechnician', $ticket->id);
        $this->app->terminate();
        $told = array_merge(...array_column($spy->sent, 0));
        $this->assertContains($otherUser->id, $told);
    }

    public function test_a_switched_off_technician_account_is_not_told(): void
    {
        [$tech, $techUser] = $this->technician();
        $techUser->forceFill(['role' => 'staff'])->save();      // no longer works on tickets of their own
        $spy = $this->phones();
        app(TeamChat::class)->tellTechnician($this->ticket($tech), $this->user('manager'));
        $this->app->terminate();
        $this->assertSame([], $spy->sent);
    }

    public function test_one_tap_answers_are_for_technicians(): void
    {
        $boss = $this->user('manager');
        [$tech, $techUser] = $this->technician();
        $chat = app(TeamChat::class);
        $open = $chat->forTicket($this->ticket($tech));
        $closed = $chat->forTicket($this->ticket($tech, 'closed'));
        $direct = $chat->direct($boss, $techUser);

        $this->assertSame(TeamChat::QUICK_REPLIES, $chat->quickReplies($open, $techUser));
        $this->assertSame(TeamChat::QUICK_REPLIES, $chat->quickReplies($direct, $techUser));
        $this->assertSame([], $chat->quickReplies($closed, $techUser));
        $this->assertSame([], $chat->quickReplies($chat->team(), $techUser));
        $this->assertSame([], $chat->quickReplies($open, $boss));

        $button = '<button type="button">পৌঁছে গেছি</button>';
        $this->actingAs($techUser)->get(route('chat.index', ['c' => $open->id]))->assertOk()->assertSee($button, false);
        $this->actingAs($boss)->get(route('chat.index', ['c' => $open->id]))->assertOk()->assertDontSee($button, false);
    }

    public function test_sending_again_with_the_same_key_makes_one_message(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $team = app(TeamChat::class)->team()->id;
        $send = fn (User $u, array $data) => $this->actingAs($u)->postJson(route('chat.send', $team), $data);
        $key = str_repeat('a1', 16);

        $id = $send($a, ['body' => 'Jacchi', 'key' => $key])->assertOk()->json('message.id');
        $this->assertSame($id, $send($a, ['body' => 'Jacchi', 'key' => $key])->assertOk()->json('message.id'));
        $this->assertSame(1, ChatMessage::count());

        // the key is the sender's own; without a key everything is as before
        $this->assertNotSame($id, $send($b, ['body' => 'Jacchi', 'key' => $key])->assertOk()->json('message.id'));
        $send($a, ['body' => 'Jacchi'])->assertOk();
        $send($a, ['body' => 'Jacchi'])->assertOk();
        $this->assertSame(4, ChatMessage::count());
        $send($a, ['body' => 'x', 'key' => 'no spaces!'])->assertStatus(422);

        // the first try is still running
        $busy = str_repeat('b2', 16);
        Cache::put("chat.sent.{$a->id}.{$busy}", 0, 60);
        $send($a, ['body' => 'Kaj shesh', 'key' => $busy])->assertStatus(409);
        $this->assertSame(4, ChatMessage::count());

        // refused, then corrected: the key is still free
        $fixed = str_repeat('c3', 16);
        $send($a, ['body' => ' ', 'key' => $fixed])->assertStatus(422);
        $send($a, ['body' => 'ok', 'key' => $fixed])->assertOk();
    }

    public function test_a_photo_sent_twice_is_stored_once(): void
    {
        Storage::fake('local');
        $a = $this->user('manager');
        $team = app(TeamChat::class)->team()->id;
        foreach ([1, 2] as $try) {
            $this->actingAs($a)->post(route('chat.send', $team), ['photo' => UploadedFile::fake()->image('a.jpg'), 'key' => str_repeat('d4', 16)], ['Accept' => 'application/json'])->assertOk();
        }
        $this->assertCount(1, Storage::disk('local')->allFiles('chat'));
    }

    public function test_a_message_that_waited_does_not_mark_the_others_as_read(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $team = app(TeamChat::class)->team()->id;
        $this->actingAs($a)->postJson(route('chat.send', $team), ['body' => 'Apni kothay?'])->assertOk();
        $unread = fn () => $this->actingAs($b)->getJson(route('chat.unread'))->json('unread');

        $this->actingAs($b)->postJson(route('chat.send', $team), ['body' => 'sent from another page', 'later' => 1])->assertOk();
        $this->assertSame(1, $unread());
        $this->actingAs($b)->postJson(route('chat.send', $team), ['body' => 'sent in the chat'])->assertOk();
        $this->assertSame(0, $unread());
    }

    public function test_the_outbox_is_on_every_page_of_people_who_may_chat(): void
    {
        [, $techUser] = $this->technician();
        foreach (['chat.index', 'tech.tickets'] as $page) {
            $html = $this->actingAs($techUser)->get(route($page))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'js/chat-outbox.js?v='), $page);
            $this->assertStringContainsString('data-user="' . $techUser->id . '"', $html);
        }
    }
}

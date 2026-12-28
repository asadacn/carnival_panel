<?php

namespace Tests\Feature;

use App\Http\Livewire\TicketManager;
use App\Models\ChatMessage;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\DueBill;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ChatClients;
use App\Services\TeamChat;
use App\Services\WebPush;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Team chat: answers, @mentions, client cards, tickets made from a message. */
class ChatExtrasTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['tickets', 'due_bills', 'clients'] as $t) {
            DB::table($t)->delete();
        }
    }

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' x' . (++self::$seq), 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'is_active' => 1, 'created_at' => now()->subYear()]);
    }

    private function client(array $o = []): Client
    {
        $n = ++self::$seq;

        return Client::create($o + ['name' => "Person $n", 'contact' => '01715' . str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'Home 10', 'username' => (string) (7000000 + $n), 'status' => 'Active']);
    }

    private function send(User $u, int $c, string $body, array $more = []): array
    {
        return $this->actingAs($u)->postJson(route('chat.send', $c), ['body' => $body] + $more)->assertOk()->json('message');
    }

    private function sees(User $u, int $c): array
    {
        return $this->actingAs($u)->getJson(route('chat.feed', ['c' => $c, 'after' => 0]))->assertOk()->json('messages');
    }

    public function test_answering_a_message(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $chat = app(TeamChat::class);
        $team = $chat->team()->id;
        $first = $this->send($a, $team, 'Ke jabe Mirpur?');
        $answer = $this->send($b, $team, 'Ami', ['reply_to' => $first['id']]);
        $this->assertSame(['id' => $first['id'], 'user' => $a->name, 'text' => 'Ke jabe Mirpur?'], $answer['reply']);

        // a message of a private chat cannot be pulled into the group
        $secret = $this->send($a, $chat->direct($a, $b)->id, 'gopon kotha');
        $this->assertNull($this->send($this->user('staff'), $team, 'x', ['reply_to' => $secret['id']])['reply']);

        $this->actingAs($a)->deleteJson(route('chat.destroy', $first['id']))->assertOk();
        $this->assertSame('Message deleted', collect($this->sees($b, $team))->firstWhere('id', $answer['id'])['reply']['text']);
    }

    public function test_mentions_reach_the_right_people(): void
    {
        $sent = [];
        $this->app->instance(WebPush::class, new class($sent) extends WebPush {
            private $log;

            public function __construct(array &$log)
            {
                $this->log = &$log;
            }

            public function toUsers(array $ids, array $payload): int
            {
                $this->log[] = [$ids, $payload['title']];

                return count($ids);
            }
        });
        $boss = $this->user('manager', ['name' => 'Asad Boss']);
        $long = $this->user('staff', ['name' => 'Rafiq Hasan']);
        $short = $this->user('staff', ['name' => 'Rafiq']);
        $chat = app(TeamChat::class);
        $team = $chat->team();

        $m = $this->send($boss, $team->id, 'Shono (@rafiq hasan), taratari');
        $this->assertSame(['Rafiq Hasan'], $m['mentions']);
        $this->assertSame([$long->id], ChatMessage::find($m['id'])->mentionIds());
        $this->assertSame([], $this->send($boss, $team->id, 'mail koro x@Rafiq.com ar @Rafiqul ke')['mentions']);
        $this->assertTrue($this->sees($long, $team->id)[0]['for_me']);
        $this->assertFalse($this->sees($short, $team->id)[0]['for_me']);

        $list = fn ($u) => collect($chat->summaries($u))->firstWhere('id', $team->id)['mention'];
        $this->assertTrue($list($long));
        $this->assertFalse($list($short));

        $sent = [];
        $chat->notify(ChatMessage::find($m['id']), $boss);
        $this->assertSame([[$long->id], 'Asad Boss mentioned you · Office group'], $sent[0]);
        $this->assertNotContains($long->id, $sent[1][0], 'one notification, not two');
        $this->assertContains($short->id, $sent[1][0]);

        // a technician cannot be called into a ticket that is not theirs
        $tech = $this->user('technician', ['name' => 'Onno Tech', 'technician_id' => Technician::create(['name' => 'O', 'phone' => '01711000901', 'status' => 'active'])->id]);
        $t = new Ticket();
        $t->forceFill(['client_id' => $this->client()->id, 'description' => '', 'priority' => 'low', 'status' => 'pending', 'opened_at' => now()])->save();
        $this->assertSame([], $this->send($boss, $chat->forTicket($t)->id, '@Onno Tech dekho')['mentions']);
        $this->assertSame(['Onno Tech'], $this->send($boss, $team->id, '@Onno Tech dekho')['mentions']);
        $this->assertNotNull($tech);
    }

    public function test_what_counts_as_an_id_or_a_phone(): void
    {
        $c = fn ($t) => ChatClients::candidates($t);
        $this->assertSame(['ids' => ['1234567'], 'phones' => ['01712345678']], $c('ID @1234567, +88 01712-345678 e call dao'));
        $this->assertSame(['01712345678'], $c('০১৭১২৩৪৫৬৭৮')['phones']);
        $this->assertSame(['ids' => [], 'phones' => []], $c('kal 500 taka dibe, 10:30 e https://x.com/1234567'));
        $this->assertSame(['karim_uddin'], $c('karim_uddin er net nai')['ids']);
    }

    public function test_client_cards_show_only_what_the_reader_may_know(): void
    {
        $manager = $this->user('manager');
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000902', 'status' => 'active']);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $c = $this->client(['username' => '@5551234', 'gps_location' => '24.9, 89.95']);
        $other = $this->client();
        DueBill::create(['client_id' => $c->id, 'month' => 1, 'year' => 2026, 'bill_date' => now(), 'due_date' => now(), 'amount' => 900, 'paid_amount' => 100, 'status' => 'partially_paid']);
        $t = new Ticket();
        $t->forceFill(['client_id' => $c->id, 'technician_id' => $rafiq->id, 'description' => '', 'priority' => 'low', 'status' => 'in_progress', 'opened_at' => now()])->save();

        $team = app(TeamChat::class)->team()->id;
        $m = $this->send($manager, $team, "5551234 ar {$other->contact} dekho");
        $this->assertSame([$c->id, $other->id], array_column($m['clients'], 'id'));
        $this->assertEquals(800, $m['clients'][0]['due']);
        $this->assertSame($t->id, $m['clients'][0]['ticket']['id']);

        $seen = $this->sees($tech, $team)[0]['clients'];
        $this->assertSame([$c->id], array_column($seen, 'id'), 'only the client of their own open ticket');
        $this->assertNull($seen[0]['due']);
        $this->assertNull($seen[0]['url']);
        $this->assertStringContainsString('24.9,89.95', $seen[0]['map']);
        $t->forceFill(['status' => 'closed'])->save();
        $this->assertSame([], $this->sees($tech, $team)[0]['clients']);
    }

    public function test_a_message_becomes_a_ticket_once(): void
    {
        $staff = $this->user('staff');
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000903', 'status' => 'active']);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $type = ComplainType::create(['name' => 'Slow']);
        $c = $this->client(['name' => 'Karim Uddin']);
        $this->client(['name' => 'Karim']);
        $chat = app(TeamChat::class);
        $team = $chat->team()->id;
        $m = $this->send($tech, $team, 'Karim Uddin er net khub slow');
        $this->assertSame([], $m['clients'], 'a name alone makes no card');

        $this->actingAs($staff);
        $form = Livewire::withQueryParams(['from_chat' => $m['id']])->test(TicketManager::class)
            ->assertSet('selectedClient', $c->id)->assertSet('description', 'Karim Uddin er net khub slow')->assertSee('From team chat');
        $form->set('complain_type_id', $type->id)->set('send_telegram', false)->set('send_sms', false)->call('submitTicket')->assertHasNoErrors()->assertSet('fromChat', null);
        $ticket = Ticket::latest('id')->first();
        $this->assertSame($ticket->id, (int) ChatMessage::find($m['id'])->ticket_id);
        $this->assertTrue($ticket->timeline()->where('action', 'Made from team chat')->exists());

        // the open page learns about it; whoever may not open the ticket sees the number only
        $feed = fn ($u) => $this->actingAs($u)->getJson(route('chat.feed', ['c' => $team, 'after' => $m['id'], 'since' => now()->timestamp]))->json('changed.0');
        $this->assertSame(route('chat.ticket', $ticket->id), $feed($staff)['ticket']['url']);
        $this->assertSame(['id' => $ticket->id, 'url' => null], $feed($tech)['ticket']);

        // a second time: straight to the ticket that is already there
        $this->actingAs($staff);
        Livewire::withQueryParams(['from_chat' => $m['id']])->test(TicketManager::class)->assertSet('showCreateForm', false)->assertSet('q', (string) $ticket->id);

        // nobody reads a private message through the ticket form
        $a = $this->user('manager');
        $b = $this->user('manager');
        $private = $this->send($a, $chat->direct($a, $b)->id, 'gopon kotha');
        $this->actingAs($staff);
        Livewire::withQueryParams(['from_chat' => $private['id']])->test(TicketManager::class)->assertSet('showCreateForm', false)->assertDontSee('gopon kotha')
            ->set('fromChat', $private['id'])->set('showCreateForm', true)->assertDontSee('gopon kotha');
    }

    public function test_which_client_a_message_is_about(): void
    {
        $g = fn ($t) => app(ChatClients::class)->guess($t);
        $a = $this->client(['name' => 'Rahim Mia', 'contact' => '01799000001']);
        $this->client(['name' => 'Rahim Mia', 'contact' => '01799000001']);
        $this->assertSame([null, '01799000001'], array_values($g('01799000001 net nai')), 'two connections: the office picks');
        $this->assertSame([null, 'Rahim Mia'], array_values($g('rahim mia bolche net nai')));
        $this->assertSame($a->id, $g("{$a->username} net nai")['client']->id);
        $this->assertSame([null, ''], array_values($g('sobar net nai')));
        $this->assertSame([null, ''], array_values($g(null)));
    }
}

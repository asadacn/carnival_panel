<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\ChatTask;
use App\Models\Client;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ChatTools;
use App\Services\NoticeSettings;
use App\Services\TeamChat;
use App\Services\WebPush;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/** Team chat: reactions, pins, readers, tasks, search, photos, voice messages as text. */
class ChatToolsTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(TeamChat::DISK);
        $this->app->instance(WebPush::class, new class($this->pushed) extends WebPush {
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
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' t' . (++self::$seq), 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'is_active' => 1, 'created_at' => now()->subYear()]);
    }

    private function team(): int
    {
        return app(TeamChat::class)->team()->id;
    }

    private function send(User $u, int $c, string $body): int
    {
        return $this->actingAs($u)->postJson(route('chat.send', $c), ['body' => $body])->assertOk()->json('message.id');
    }

    private function ticketChat(?Technician $tech = null): int
    {
        $c = Client::create(['name' => 'T' . (++self::$seq), 'contact' => '01716' . str_pad((string) self::$seq, 6, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => uniqid(), 'status' => 'Active']);
        $t = new Ticket();
        $t->forceFill(['client_id' => $c->id, 'technician_id' => optional($tech)->id, 'description' => '', 'priority' => 'low', 'status' => 'in_progress', 'opened_at' => now()])->save();

        return app(TeamChat::class)->forTicket($t)->id;
    }

    private function tech(): array
    {
        $t = Technician::create(['name' => 'Rafiq', 'phone' => '0171100' . str_pad((string) (++self::$seq), 4, '0', STR_PAD_LEFT), 'status' => 'active']);

        return [$this->user('technician', ['technician_id' => $t->id]), $t];
    }

    public function test_last_seen_survives_a_cleared_cache(): void
    {
        [$a, $b] = [$this->user('manager'), $this->user('staff')];
        $this->send($a, $this->team(), 'salam');
        $this->travel(3)->hours();
        \Illuminate\Support\Facades\Cache::flush();
        $p = app(TeamChat::class)->presence([$a->id, $b->id]);
        $this->assertFalse($p[$a->id]['on']);
        $this->assertEqualsWithDelta(3 * 3600, $p[$a->id]['ago'], 5);
        $this->assertNull($p[$b->id]['ago'], 'never here');
    }

    public function test_reactions(): void
    {
        [$a, $b] = [$this->user('manager'), $this->user('staff')];
        $id = $this->send($a, $this->team(), 'Kal chuti');
        $react = fn ($u, $e) => $this->actingAs($u)->postJson(route('chat.react', $id), ['emoji' => $e]);
        $react($a, '👍')->assertOk();
        $this->assertSame([['emoji' => '👍', 'n' => 2, 'mine' => true, 'names' => $a->name . ', ' . $b->name]], $react($b, '👍')->json('message.reactions'));
        $this->assertSame(['👍', '✅'], array_column($react($b, '✅')->json('message.reactions'), 'emoji'), 'one each: the new one replaces the old');
        $this->assertCount(1, $react($b, '✅')->json('message.reactions'), 'again takes it away');
        $react($b, '<b>')->assertStatus(422);

        // a page that is already open hears about it
        $feed = $this->actingAs($b)->getJson(route('chat.feed', ['c' => $this->team(), 'after' => $id, 'since' => now()->timestamp]))->json();
        $this->assertSame([$id], array_column($feed['changed'], 'id'));
        $this->travel(5)->minutes();
        $this->assertSame([], $this->getJson(route('chat.feed', ['c' => $this->team(), 'after' => $id, 'since' => now()->timestamp]))->json('changed'));
    }

    public function test_nobody_touches_messages_of_chats_they_cannot_read(): void
    {
        [$a, $b, $c] = [$this->user('manager'), $this->user('staff'), $this->user('staff')];
        $id = $this->send($a, app(TeamChat::class)->direct($a, $b)->id, 'gopon kotha');
        $this->actingAs($c);
        $this->postJson(route('chat.react', $id), ['emoji' => '👍'])->assertNotFound();
        $this->postJson(route('chat.pin', $id), ['on' => true])->assertNotFound();
        $this->getJson(route('chat.readers', $id))->assertNotFound();
        $this->postJson(route('chat.task', $id), ['title' => 'x', 'user_id' => $c->id])->assertNotFound();
        $this->getJson(route('chat.photos', ChatMessage::find($id)->conversation_id))->assertNotFound();
        $this->assertSame([], $this->getJson(route('chat.search', ['q' => 'gopon']))->json('results'));
        $this->assertCount(1, $this->actingAs($b)->getJson(route('chat.search', ['q' => 'GOPON']))->json('results'));
    }

    public function test_pins_and_who_has_read(): void
    {
        [$a, $b] = [$this->user('manager'), $this->user('staff')];
        [$tech] = $this->tech();
        $team = $this->team();
        foreach (range(1, 6) as $i) {
            $ids[] = $this->send($a, $team, "notice $i");
            $pins = $this->postJson(route('chat.pin', end($ids)), ['on' => true])->assertOk()->json('pins');
            $this->travel(1)->minutes();
        }
        $this->assertCount(ChatTools::MAX_PINS, $pins);
        $this->assertSame('notice 6', $pins[0]['text']);
        $this->assertNotContains($ids[0], array_column($pins, 'id'));
        $this->actingAs($tech)->postJson(route('chat.pin', $ids[1]), ['on' => false])->assertForbidden();

        $this->actingAs($b)->getJson(route('chat.feed', ['c' => $team, 'after' => 0, 'read' => 1]))->assertOk();
        $r = $this->actingAs($a)->getJson(route('chat.readers', $ids[5]))->assertOk()->json();
        $this->assertSame([$b->name], $r['read']);
        $this->assertContains($tech->name, $r['waiting']);
        $this->assertNotContains($a->name, array_merge($r['read'], $r['waiting']));

        // a deleted message leaves the top of the chat
        $this->deleteJson(route('chat.destroy', $ids[5]))->assertOk();
        $this->assertNotContains($ids[5], array_column(app(ChatTools::class)->pins(ChatMessage::find($ids[4])->conversation), 'id'));
    }

    public function test_a_task_from_giving_to_done(): void
    {
        [$boss, $other] = [$this->user('manager'), $this->user('staff')];
        [$tech] = $this->tech();
        $id = $this->send($boss, $this->team(), 'Mirpur splitter bodlao');
        $this->app->terminate();
        $this->pushed = [];
        $give = fn (array $o = []) => $this->actingAs($boss)->postJson(route('chat.task', $id), $o + ['title' => 'Splitter bodlao', 'user_id' => $tech->id, 'due_at' => now()->addHours(2)->format('Y-m-d H:i')]);
        $give(['due_at' => now()->subHour()->format('Y-m-d H:i')])->assertStatus(422);
        $give(['user_id' => 999999])->assertStatus(422);
        $give()->assertOk()->assertJsonPath('message.task.who', $tech->name)->assertJsonPath('message.task.done', false);
        $this->app->terminate();
        $this->assertContains([[$tech->id], $boss->name . ' gave you a task'], $this->pushed);
        $task = ChatTask::first();

        // only at the time, once
        $this->pushed = [];
        $this->assertSame(0, app(ChatTools::class)->remind());
        $this->travel(121)->minutes();
        $this->assertSame(1, app(ChatTools::class)->remind());
        $this->assertSame(0, app(ChatTools::class)->remind());
        $this->assertSame([[[$tech->id], '⏰ Task time: Splitter bodlao']], $this->pushed);

        $list = $this->actingAs($tech)->getJson(route('chat.tasks'))->json('tasks');
        $this->assertSame([true, true], [$list[0]['mine'], $list[0]['late']]);
        $this->assertSame([], $this->actingAs($other)->getJson(route('chat.tasks'))->json('tasks'));
        $this->postJson(route('chat.tasks.done', $task->id), ['done' => true])->assertForbidden();
        $this->deleteJson(route('chat.tasks.drop', $task->id))->assertForbidden();
        $this->actingAs($tech)->deleteJson(route('chat.tasks.drop', $task->id))->assertForbidden();
        $this->postJson(route('chat.tasks.done', $task->id), ['done' => true])->assertOk()->assertJsonPath('message.task.done', true)->assertJsonPath('tasks', 0);
        $this->app->terminate();
        $this->assertContains([[$boss->id], $tech->name . ' finished a task'], $this->pushed);
        $this->actingAs($boss)->deleteJson(route('chat.tasks.drop', $task->id))->assertOk()->assertJsonPath('message.task', null);
    }

    public function test_a_task_goes_only_to_people_of_that_chat(): void
    {
        $boss = $this->user('manager');
        [$mine, $t] = $this->tech();
        [$stranger] = $this->tech();
        $id = $this->send($boss, $this->ticketChat($t), 'dekho');
        $this->postJson(route('chat.task', $id), ['title' => 'x', 'user_id' => $stranger->id])->assertStatus(422);
        $this->postJson(route('chat.task', $id), ['title' => 'x', 'user_id' => $mine->id])->assertOk();
    }

    public function test_search_photos_and_jumping_back(): void
    {
        $boss = $this->user('manager');
        [$tech, $t] = $this->tech();
        $mine = $this->ticketChat($t);
        $theirs = $this->ticketChat();
        $this->send($boss, $mine, 'ONU 50% bodlate hobe');
        $this->send($boss, $theirs, 'ONU thik ache');
        $found = fn ($u, $q) => $this->actingAs($u)->getJson(route('chat.search', ['q' => $q]))->json('results');
        $this->assertCount(2, $found($boss, 'onu'));
        $this->assertCount(1, $found($tech, 'onu'));
        $this->assertCount(1, $found($boss, '0%'), '% is a normal character here');
        $this->assertSame([], $found($boss, 'o'));

        $this->actingAs($boss)->post(route('chat.send', $mine), ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();
        $this->assertCount(1, $this->getJson(route('chat.photos', $mine))->json('photos'));

        $team = $this->team();
        $rows = [];
        foreach (range(1, 700) as $i) {
            $rows[] = ['conversation_id' => $team, 'user_id' => $boss->id, 'body' => "m$i", 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('chat_messages')->insert($rows);
        $ids = ChatMessage::where('conversation_id', $team)->orderBy('id')->pluck('id');
        $back = fn ($to) => $this->getJson(route('chat.older', $team) . "?before={$ids[640]}&to={$to}")->json('messages');
        $near = $back($ids[600]);
        $this->assertSame([$ids[590], $ids[639]], [$near[0]['id'], end($near)['id']]);
        $far = $back($ids[20]);
        $this->assertCount(40, $far);
        $this->assertContains($ids[20], array_column($far, 'id'));
        $this->assertTrue(end($far)['gap']);
        $this->get(route('chat.index', ['c' => $team, 'm' => $ids[20]]))->assertOk()->assertSee('"target":' . $ids[20], false);
    }

    public function test_voice_text_in_urdu_letters_is_asked_again(): void
    {
        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'k']);
        $answers = ['کیراں گھمائیسو نکی؟', 'কিরাং ঘুমাইছো নাকি? router অন', 'ये क्या', 'ये क्या', 'Bhai kemon aso', 'কীتا খবর ভাই, line ঠিক হইছে'];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function () use (&$answers) {
            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['text' => array_shift($answers), 'spoken' => 'bangla'])]]]]]]);
        });
        $boss = $this->user('manager');
        app(NoticeSettings::class)->save(['voice_text' => false]);
        $id = $this->actingAs($boss)->post(route('chat.send', $this->team()), ['voice' => UploadedFile::fake()->createWithContent('v', "\x1A\x45\xDF\xA3abc"), 'seconds' => 4], ['Accept' => 'application/json'])->json('message.id');
        ChatMessage::whereKey($id)->update(['transcript' => 'کیراں']);
        $this->postJson(route('chat.text', $id), ['again' => true])->assertOk()->assertJsonPath('message.voice.text', 'কিরাং ঘুমাইছো নাকি? router অন');
        $this->postJson(route('chat.text', $id), ['again' => true])->assertStatus(422);
        $this->assertStringContainsString('ঘুমাইছো', ChatMessage::find($id)->transcript, 'a bad answer does not replace a good one');
        $this->postJson(route('chat.text', $id), ['again' => true])->assertOk()->assertJsonPath('message.voice.text', 'কীتا খবর ভাই, line ঠিক হইছে');
        $this->assertFalse(ChatTools::wrongScript('লাইন কাটা। ঠিক আছে॥ ONU 5', true));
        $this->assertTrue(ChatTools::wrongScript('Bhai line thik hoise na', true));
        $this->assertFalse(ChatTools::wrongScript('The router is off', false));
        $this->assertFalse(ChatTools::wrongScript('01712345678', true));
    }

    public function test_voice_messages_are_written_out(): void
    {
        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'k']);
        $requests = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($r) use (&$requests) {
            $requests[] = $r->data();

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['text' => 'ক্লায়েন্ট 01712345678 এর লাইন কাটা'])]]]]]]);
        });
        $boss = $this->user('manager');
        [$tech] = $this->tech();
        Client::create(['name' => 'Voice Client', 'contact' => '01712345678', 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'v1', 'status' => 'Active']);
        $speak = fn () => $this->actingAs($tech)->post(route('chat.send', $this->team()), ['voice' => UploadedFile::fake()->createWithContent('v', "\x1A\x45\xDF\xA3abc"), 'seconds' => 4], ['Accept' => 'application/json'])->assertOk()->json('message.id');
        $id = $speak();
        $this->app->terminate();
        $this->assertSame('audio/webm', $requests[0]['contents'][0]['parts'][0]['inlineData']['mimeType']);
        $this->assertSame("\x1A\x45\xDF\xA3abc", base64_decode($requests[0]['contents'][0]['parts'][0]['inlineData']['data']));

        $m = collect($this->actingAs($boss)->getJson(route('chat.feed', ['c' => $this->team(), 'after' => 0]))->json('messages'))->firstWhere('id', $id);
        $this->assertStringContainsString('লাইন কাটা', $m['voice']['text']);
        $this->assertSame('Voice Client', $m['clients'][0]['name'], 'a number that was spoken shows the client too');
        $this->assertCount(1, $this->getJson(route('chat.search', ['q' => 'লাইন']))->json('results'));

        // switched off: only when somebody asks for it
        app(NoticeSettings::class)->save(['voice_text' => false]);
        $id = $speak();
        $n = count($requests);
        $this->app->terminate();
        $this->assertNull(ChatMessage::find($id)->transcript);
        $this->postJson(route('chat.text', $id))->assertOk();
        $this->assertNotNull(ChatMessage::find($id)->transcript);
        $this->assertGreaterThan($n, count($requests));
        config(['services.gemini.api_key' => '']);
        $this->postJson(route('chat.text', $this->send($tech, $this->team(), 'lekha')))->assertStatus(422);
    }
}

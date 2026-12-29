<?php

namespace Tests\Feature;

use App\Http\Livewire\TechTickets;
use App\Http\Livewire\TicketManager;
use App\Models\BillFollowup;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\IspSetting;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\DailyNotices;
use App\Services\NoticeSettings;
use App\Services\RepeatComplaints;
use App\Services\WebPush;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Morning summary, promised payments, repeat complaints, client map. */
class DailyNoticesTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $sms = [];
    private $telegram = [];
    private $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();
        // only what this test makes
        foreach (['tickets', 'due_bills', 'bill_followups', 'clients'] as $t) {
            DB::table($t)->delete();
        }
        DB::table('isp_settings')->where('key', 'like', 'daily_notices%')->delete();
        IspSetting::clearCache();
        config(['services.mram.api_key' => 'k', 'services.mram.sender_id' => 's', 'services.telegram.bot_token' => 't', 'services.telegram.chat_id' => 'owner', 'services.telegram.group_chat_id' => 'team']);
        Http::fake(function ($r) {
            if (strpos($r->url(), 'telegram') !== false) {
                $this->telegram[] = [$r['chat_id'], $r['text']];

                return Http::response(['ok' => true]);
            }
            $this->sms[] = [$r['contacts'], $r['msg']];

            return Http::response('SMS SUBMITTED: ID - x1');
        });
        $this->app->instance(WebPush::class, new class($this->pushed) extends WebPush {
            private $log;

            public function __construct(array &$log)
            {
                $this->log = &$log;
            }

            public function toUsers(array $userIds, array $payload): int
            {
                $this->log[] = [$userIds, $payload];

                return count($userIds);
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
        return User::forceCreate($o + ['name' => ucfirst($role) . ++self::$seq, 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function client(array $o = []): Client
    {
        $n = ++self::$seq;

        return Client::create($o + ['name' => "Notice $n", 'contact' => '01713' . str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'nt' . $n . uniqid(), 'status' => 'Active']);
    }

    private function owes(Client $c, float $amount): DueBill
    {
        return DueBill::create(['client_id' => $c->id, 'month' => now()->month, 'year' => now()->year, 'bill_date' => now()->subDays(9), 'due_date' => now()->subDays(2), 'amount' => $amount, 'paid_amount' => 0, 'status' => 'unpaid']);
    }

    private function promise(Client $c, string $day): void
    {
        BillFollowup::create(['client_id' => $c->id, 'result' => 'promised', 'next_on' => $day, 'due_then' => 1, 'user_id' => null]);
    }

    private function ticket(Client $c, array $o = []): Ticket
    {
        $t = new Ticket();
        $t->forceFill($o + ['client_id' => $c->id, 'description' => 'slow', 'priority' => 'low', 'status' => 'closed', 'opened_at' => now()])->save();

        return $t;
    }

    private function quickBill(Client $c, array $o = []): array
    {
        return $o + ['client_id' => $c->id, 'month' => now()->month, 'year' => now()->year, 'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(), 'amount' => 500, 'send_sms' => 0];
    }

    public function test_a_quick_bill_with_a_pay_day_is_reminded_on_that_day_and_its_note_is_shared(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $this->actingAs($this->user('manager'));
        $c = $this->client();
        $day = now()->addDays(3);

        $made = $this->postJson('/due-bills', $this->quickBill($c, ['pay_on' => $day->toDateString(), 'notes' => 'After salary <b>']))
            ->assertOk()->assertJson(['pay_on' => $day->format('d M Y'), 'notes' => 'After salary <b>'])->json();
        $call = BillFollowup::where('client_id', $c->id)->sole();
        $this->assertSame(['promised', $day->toDateString(), 'After salary <b>', 500.0], [$call->result, $call->next_on->toDateString(), $call->note, $call->due_then]);

        $url = $this->postJson("/due-bills/{$made['bill_id']}/share-invoice", ['channel' => 'whatsapp'])->assertOk()->json('url');
        $this->assertStringContainsString('Note: After salary <b>', urldecode($url));

        $this->travelTo($day->copy()->subDay()->setTime(9, 35));
        $this->assertSame(0, app(DailyNotices::class)->run()['promises']['clients']);
        $this->travelTo($day->copy()->setTime(9, 35));
        $this->assertSame(1, app(DailyNotices::class)->run()['promises']['sms']);
        $this->assertCount(1, $this->sms);
    }

    public function test_note_and_pay_day_of_a_quick_bill_are_optional(): void
    {
        $this->actingAs($this->user('manager'));

        $plain = $this->client();
        $this->postJson('/due-bills', $this->quickBill($plain, ['pay_on' => '', 'notes' => '']))->assertOk()->assertJson(['pay_on' => null, 'notes' => '']);
        $noteOnly = $this->client();
        $this->postJson('/due-bills', $this->quickBill($noteOnly, ['notes' => 'Router rent']))->assertOk()->assertJson(['pay_on' => null, 'notes' => 'Router rent']);
        $this->assertSame(0, BillFollowup::count());

        $wrong = $this->client();
        $this->postJson('/due-bills', $this->quickBill($wrong, ['pay_on' => now()->toDateString()]))->assertStatus(422)->assertJsonValidationErrors('pay_on');
        $this->assertSame(0, DueBill::where('client_id', $wrong->id)->count());
    }

    public function test_promises_go_out_once_on_the_day_to_those_who_still_owe(): void
    {
        $collector = $this->user('manager');
        $staff = $this->user('staff');
        $this->travelTo(now()->setTime(8, 30));
        app(NoticeSettings::class)->save(['summary_push' => false, 'summary_telegram' => false]);

        $today = $this->client();
        $later = $this->client();
        $paid = $this->client();
        $reminded = $this->client();
        foreach ([$today, $later, $paid, $reminded] as $c) {
            $bill = $this->owes($c, 500);
            $this->promise($c, $c->is($later) ? now()->addDay()->toDateString() : now()->toDateString());
            if ($c->is($paid)) {
                $bill->forceFill(['paid_amount' => 500, 'status' => 'paid'])->save();
            }
            if ($c->is($reminded)) {
                $bill->forceFill(['reminder_sent_at' => now()])->save();
            }
        }

        $notices = app(DailyNotices::class);
        $this->assertSame([], $notices->run(), 'before the time');
        $this->travelTo(now()->setTime(9, 32));
        $this->assertSame(['clients' => 2, 'devices' => 1, 'sms' => 1, 'failed' => 0], $this->promises($notices->run(), $collector, $staff));
        $this->assertCount(1, $this->sms);
        $this->assertStringContainsString(substr($today->contact, 1), $this->sms[0][0]);
        $this->assertStringContainsString('৳500', $this->sms[0][1]);
        $this->assertSame([], app(DailyNotices::class)->run(), 'once a day');
        $this->assertCount(1, $this->sms);
        // a scheduler that comes back in the evening stays quiet
        DB::table('isp_settings')->where('key', 'daily_notices_done.promises')->update(['value' => '']);
        $this->travelTo(now()->setTime(20, 0));
        $this->assertSame([], app(DailyNotices::class)->run());
    }

    private function promises(array $out, User $collector, User $staff): array
    {
        [$ids, $payload] = $this->pushed[0];
        $this->assertContains($collector->id, $ids);
        $this->assertNotContains($staff->id, $ids);
        $this->assertSame('/due-bills/call-list', $payload['url']);
        // other test users may collect too
        $out['promises']['devices'] = min(1, $out['promises']['devices']);

        return $out['promises'];
    }

    public function test_morning_summary(): void
    {
        $admin = $this->user('admin');
        $manager = $this->user('manager');
        $before = app(DailyNotices::class)->summary();
        $c = $this->client(['expiration' => now()->toDateString(), 'name' => 'Expiring Today']);
        $this->client(['expiration' => now()->addDay()->toDateString()]);
        $bill = $this->owes($c, 900);
        foreach ([['cash', 400], ['advance', 100]] as [$method, $amount]) {
            DueBillPayment::create(['due_bill_id' => $bill->id, 'client_id' => $c->id, 'payment_date' => now()->subDay()->toDateString(), 'amount' => $amount, 'payment_method' => $method]);
        }
        $this->ticket($c, ['status' => 'pending']);

        $n = app(DailyNotices::class)->summary();
        $this->assertSame(400.0, round($n['collected'] - $before['collected'], 2), 'advance used on a bill is not new money');
        $this->assertSame([1, 1], [$n['open'], $n['expiring']->count()]);

        $this->travelTo(now()->setTime(8, 1));
        $this->assertArrayHasKey('summary', app(DailyNotices::class)->run());
        $this->assertContains($admin->id, $this->pushed[0][0]);
        $this->assertNotContains($manager->id, $this->pushed[0][0]);
        $this->assertStringContainsString('Expiring Today', $this->pushed[0][1]['body']);
        $this->assertSame('owner', $this->telegram[0][0]);
        $this->assertStringContainsString($c->contact, $this->telegram[0][1]);
        $this->assertSame([], app(DailyNotices::class)->run());
    }

    public function test_third_complaint_raises_the_alarm(): void
    {
        $staff = $this->user('staff');
        $c = $this->client();
        $type = ComplainType::create(['name' => 'Slow']);
        $this->ticket($c);
        $this->ticket($c, ['kind' => 'new_connection']);
        $old = $this->ticket($c);
        DB::table('tickets')->where('id', $old->id)->update(['created_at' => now()->subDays(40)]);
        $this->assertNull(app(RepeatComplaints::class)->check($this->ticket($c)->load('client')), 'two that count');
        $this->assertTrue(app(RepeatComplaints::class)->current()->isEmpty());

        $this->actingAs($staff);
        Livewire::test(TicketManager::class)->set('selectedClient', $c->id)->set('complain_type_id', $type->id)->set('priority', 'low')
            ->set('send_telegram', true)->call('submitTicket')->assertHasNoErrors()->assertSee('client keeps complaining');
        $this->app->terminate();
        $alerts = array_values(array_filter($this->telegram, fn ($t) => strpos($t[1], 'বারবার অভিযোগ') !== false));
        $this->assertSame('team', $alerts[0][0]);
        $this->assertStringContainsString($c->name, $alerts[0][1]);
        $this->assertContains($staff->id, $this->pushed[0][0]);
        $this->assertSame(3, app(RepeatComplaints::class)->current()->first()['count']);

        app(NoticeSettings::class)->save(['repeat_on' => false]);
        $this->assertTrue(app(RepeatComplaints::class)->current()->isEmpty());
    }

    public function test_technician_saves_a_location_and_it_shows_on_the_map(): void
    {
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000501', 'status' => 'active']);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $c = $this->client(['name' => 'Map <b>Client</b>']);
        $other = $this->client(['gps_location' => '4563843,325356']);
        $mine = $this->ticket($c, ['technician_id' => $rafiq->id, 'status' => 'in_progress', 'priority' => 'high']);
        $theirs = $this->ticket($other, ['status' => 'in_progress']);

        $this->actingAs($tech);
        $page = Livewire::test(TechTickets::class)->assertSee('save location');
        $page->call('saveLocation', $theirs->id, 24.9, 89.95, 10);
        $page->call('saveLocation', $mine->id, 24.9, 89.95, 900);          // too vague
        $page->call('saveLocation', $mine->id, 51.5, -0.12, 10);           // not here
        $page->call('saveLocation', $mine->id, '1;drop', 89.95, 10);
        $this->assertNull($c->fresh()->gps_location);
        $this->assertSame('4563843,325356', $other->fresh()->gps_location);
        $page->call('saveLocation', $mine->id, 24.8949, 89.95001, 12.4)->assertSee('Location saved');
        $this->assertSame('24.894900, 89.950010', $c->fresh()->gps_location);
        $this->get(route('clients.map'))->assertForbidden();              // technicians do not get the client list

        $this->actingAs($this->user('staff'));
        $this->get(route('clients.map'))->assertOk()->assertSee('1 of 2 clients')->assertSee('89.95001', false)
            ->assertDontSee('<b>Client</b>', false)->assertSee('"down":true', false);
        $this->assertNull(Geo::parse('Mirpur 10'));
    }

    public function test_settings_page(): void
    {
        $form = ['summary_time' => '07:45', 'promise_time' => '10:00', 'repeat_count' => 4, 'repeat_days' => 14, 'summary_push' => 1];
        $this->actingAs($this->user('staff'))->get(route('notices.index'))->assertForbidden();
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('notices.index'))->assertOk()->assertSee('Morning summary');
        $this->post(route('notices.update'), ['summary_time' => '99:99'] + $form)->assertSessionHasErrors('summary_time');
        $this->post(route('notices.update'), $form)->assertSessionHasNoErrors();
        $s = app(NoticeSettings::class)->all();
        $this->assertSame(['07:45', true, false, 4, false], [$s['summary_time'], $s['summary_push'], $s['promise_sms'], $s['repeat_count'], $s['repeat_on']]);
        $this->post(route('notices.test'))->assertSessionHas('nt_ok');
        $this->assertSame([$admin->id], end($this->pushed)[0]);
    }
}

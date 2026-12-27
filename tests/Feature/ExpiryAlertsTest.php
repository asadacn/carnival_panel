<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientExpiryAlert;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\ExpiryAlerts;
use App\Services\ExpiryAlertSettings;
use Carbon\Carbon;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Automatic expiry SMS to ISP clients and its settings page. Gateway and Telegram are faked. */
class ExpiryAlertsTest extends LocalDatabaseTestCase
{
    private $sent = [];
    private $telegram = [];
    private $gatewayAnswer = 'SMS SUBMITTED: ID - abc';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 11:00:00');
        IspSetting::whereIn('key', [ExpiryAlertSettings::KEY, ExpiryAlertSettings::STATE_KEY])->delete();
        IspSetting::clearCache();
        config([
            'services.mram.api_key' => 'k', 'services.mram.sender_id' => 's', 'services.mram.base_url' => 'https://sms.test',
            'services.telegram.bot_token' => 't', 'services.telegram.chat_id' => '1',
        ]);
        Http::swap(new HttpFactory());
        Http::fake(function ($request) {
            if (strpos($request->url(), 'telegram') !== false) {
                $this->telegram[] = $request['text'];

                return Http::response(['ok' => true]);
            }
            $this->sent[] = ['to' => $request['contacts'], 'msg' => $request['msg']];

            return Http::response($this->gatewayAnswer);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name, string $expires, array $more = [], string $updated = '2026-12-09 09:00:00'): Client
    {
        static $n = 100;
        $n++;
        $client = Client::forceCreate($more + [
            'name' => $name, 'username' => 'u' . $n, 'contact' => '01711000' . $n, 'isp_code' => 'carnival',
            'package' => '30 Mbps', 'status' => 'Active', 'expiration' => $expires,
        ]);
        DB::table('clients')->where('id', $client->id)->update(['updated_at' => $updated]);

        return $client;
    }

    private function form(array $on = ['before'], array $more = []): array
    {
        $rules = [];
        foreach (ExpiryAlertSettings::RULES as $key => $r) {
            $rules[$key] = ['days' => $r['days'], 'text' => $r['text']] + (in_array($key, $on, true) ? ['on' => 1] : []);
        }

        return array_replace_recursive([
            'on' => 1, 'rules' => $rules, 'from_hour' => 10, 'to_hour' => 20, 'daily_limit' => 100,
            'isps' => ['carnival', 'bijoy', 'icc'], 'skip_paid' => 1,
        ], $more);
    }

    private function switchOn(array $on = ['before'], array $more = []): void
    {
        app(ExpiryAlertSettings::class)->save($this->form($on, $more), ['carnival', 'bijoy', 'icc']);
    }

    private function runAlerts(bool $force = false): array
    {
        return app(ExpiryAlerts::class)->run($force);
    }

    private function names(): array
    {
        return ClientExpiryAlert::where('status', 'sent')->with('client')->get()->map(fn ($a) => $a->client->name)->sort()->values()->all();
    }

    public function test_nothing_goes_out_until_it_is_switched_on()
    {
        $this->client('Three days', '2026-12-13');
        $this->runAlerts();
        $this->artisan('clients:expiry-sms')->assertExitCode(0);
        $this->assertSame([], $this->sent);
    }

    public function test_each_message_goes_once_on_its_day_and_again_after_a_renewal()
    {
        $c = $this->client('Three days', '2026-12-13');
        $this->client('Four days', '2026-12-14');
        $this->client('Today', '2026-12-10');
        $this->switchOn(['before', 'today']);

        $this->assertSame(2, $this->runAlerts()['sent']);
        $this->assertSame(0, $this->runAlerts()['sent']);
        $this->assertSame(['Three days', 'Today'], $this->names());
        $text = collect($this->sent)->first(fn ($s) => strpos($s['msg'], 'Three days') !== false)['msg'];
        $this->assertStringContainsString($c->username, $text);
        $this->assertStringContainsString('13-12-2026', $text);
        $this->assertStringNotContainsString('{', $text);
        $this->assertDatabaseHas('sms_logs', ['client_id' => $c->id, 'message_type' => 'expiry', 'status' => '1']);

        $c->update(['expiration' => '2027-01-12']);
        Carbon::setTestNow('2027-01-09 11:00:00');
        $this->assertSame(1, $this->runAlerts()['sent']);
        $this->assertSame(2, ClientExpiryAlert::where('client_id', $c->id)->count());
    }

    public function test_closed_deleted_pending_skipped_isp_and_paid_clients_get_nothing()
    {
        $this->client('Closed', '2026-12-13', ['closed_at' => '2026-12-01']);
        $this->client('Deleted', '2026-12-13')->delete();
        $this->client('Pending', '2026-12-13', ['status' => 'Pending']);
        $this->client('Other isp', '2026-12-13', ['isp_code' => 'bijoy']);
        $paid = $this->client('Paid', '2026-12-13');
        $old = $this->client('Paid last month', '2026-12-13');
        foreach ([[$paid, '2026-12-08'], [$old, '2026-11-20']] as [$client, $day]) {
            $bill = DueBill::forceCreate(['client_id' => $client->id, 'month' => 12, 'year' => 2026, 'bill_date' => $day, 'due_date' => $day, 'amount' => 500, 'paid_amount' => 500, 'status' => 'paid']);
            DueBillPayment::forceCreate(['client_id' => $client->id, 'due_bill_id' => $bill->id, 'amount' => 500, 'payment_method' => 'cash', 'payment_date' => $day]);
        }
        $this->switchOn();
        $settings = $this->form();
        $settings['isps'] = ['carnival', 'icc'];
        app(ExpiryAlertSettings::class)->save($settings, ['carnival', 'bijoy', 'icc']);

        $this->runAlerts();
        $this->assertSame(['Paid last month'], $this->names());
    }

    public function test_after_expiry_waits_for_a_client_list_newer_than_the_expiry()
    {
        $this->client('Old list', '2026-12-07', ['isp_code' => 'bijoy', 'status' => 'Expired'], '2026-12-07 09:00:00');
        $this->client('New list', '2026-12-07', ['isp_code' => 'icc', 'status' => 'Expired'], '2026-12-08 09:00:00');
        $this->client('Yesterday', '2026-12-09', ['isp_code' => 'icc', 'status' => 'Expired']);
        $this->client('Long ago', '2026-11-20', ['isp_code' => 'icc', 'status' => 'Expired']);
        $this->switchOn(['after']);

        $this->runAlerts();
        $this->assertSame(['New list'], $this->names());

        // the list is imported two days later: now it is certain that this one did not renew
        DB::table('clients')->where('isp_code', 'bijoy')->update(['updated_at' => '2026-12-12 09:00:00']);
        Carbon::setTestNow('2026-12-12 11:00:00');
        $this->runAlerts();
        $this->assertContains('Old list', $this->names());
    }

    public function test_one_hand_edit_does_not_count_as_a_new_list()
    {
        foreach (range(1, 5) as $i) {
            $this->client('Imported ' . $i, '2027-01-20', [], '2026-12-05 09:00:00');
        }
        $this->client('Edited', '2026-12-07', [], '2026-12-10 09:00:00');
        $this->assertSame('2026-12-05', app(ExpiryAlerts::class)->listUpdatedOn()['carnival']);
        $this->switchOn(['after']);
        $this->assertSame(0, $this->runAlerts()['sent']);
    }

    public function test_sending_hours_and_daily_limit()
    {
        foreach (['A', 'B', 'C'] as $n) {
            $this->client($n, '2026-12-13');
        }
        $this->switchOn(['before'], ['daily_limit' => 2, 'telegram' => 1]);

        Carbon::setTestNow('2026-12-10 09:59:00');
        $this->assertSame(0, $this->runAlerts()['sent']);
        Carbon::setTestNow('2026-12-10 20:00:00');
        $this->assertSame(0, $this->runAlerts()['sent']);
        Carbon::setTestNow('2026-12-10 21:00:00');
        $r = $this->runAlerts(true);   // the button works at any hour
        $this->assertSame([2, 1], [$r['sent'], $r['left']]);
        $this->assertSame(0, $this->runAlerts(true)['sent']);
        $this->assertCount(1, $this->telegram);
        $this->assertStringContainsString('2 sent', $this->telegram[0]);
        $this->assertStringContainsString('Daily limit', $this->telegram[0]);
    }

    public function test_an_empty_sms_balance_stops_the_run_and_it_goes_out_later()
    {
        $this->client('A', '2026-12-13');
        $this->client('B', '2026-12-13');
        $this->client('Bad number', '2026-12-13', ['contact' => '123']);
        $this->switchOn();
        $this->gatewayAnswer = '1007';

        $r = $this->runAlerts();
        $this->assertCount(1, $this->sent);
        $this->assertSame(0, $r['sent']);
        $this->assertStringContainsString('balance', $r['note']);

        $this->gatewayAnswer = 'SMS SUBMITTED: ID - abc';
        Carbon::setTestNow('2026-12-10 11:15:00');
        $this->assertSame(0, $this->runAlerts()['sent']);
        Carbon::setTestNow('2026-12-10 12:01:00');
        $r = $this->runAlerts();
        $this->assertSame([2, 1], [$r['sent'], $r['skipped']]);
        $this->assertSame(['A', 'B'], $this->names());
    }

    public function test_a_lost_gateway_answer_is_not_sent_twice()
    {
        $this->client('A', '2026-12-13');
        $this->switchOn();
        Http::swap(new HttpFactory());
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        });
        $this->assertSame(1, $this->runAlerts()['failed']);
        $this->runAlerts(true);
        $this->assertSame(1, $calls);
    }

    public function test_only_an_admin_opens_and_saves_the_page()
    {
        $manager = User::forceCreate(['name' => 'M', 'email' => 'm' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'manager']);
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'admin']);
        $this->client('Karim Mia', '2026-12-13');

        $this->actingAs($manager)->get(route('expiry-alerts.index'))->assertStatus(403);
        $this->post(route('expiry-alerts.update'), $this->form())->assertStatus(403);

        $this->actingAs($admin)->get(route('expiry-alerts.index'))->assertOk()->assertSee('Karim Mia')->assertSee('Alerts are off');
        $this->post(route('expiry-alerts.run'))->assertSessionHasErrors('run');

        $form = $this->form(['before', 'last'], ['rules' => ['before' => ['days' => 5, 'text' => 'Hi {name}']], 'daily_limit' => 40]);
        $form['isps'] = ['carnival'];
        $this->post(route('expiry-alerts.update'), $form)->assertSessionHasNoErrors()->assertRedirect(route('expiry-alerts.index'));
        $s = new ExpiryAlertSettings();
        $this->assertTrue($s->enabled());
        $this->assertSame(['on' => true, 'days' => 5, 'text' => 'Hi {name}'], $s->rule('before'));
        $this->assertSame(['last', 'before'], $s->activeRules());
        $this->assertSame(40, $s->dailyLimit());
        $this->assertNotContains('carnival', $s->skippedIsps());

        $this->post(route('expiry-alerts.update'), $this->form([]))->assertSessionHasErrors('on');
        $this->post(route('expiry-alerts.update'), $this->form(['before', 'last'], ['rules' => ['last' => ['days' => 3]]]))->assertSessionHasErrors('rules.last.days');
        $this->post(route('expiry-alerts.update'), $this->form(['before'], ['to_hour' => 9]))->assertSessionHasErrors('to_hour');
        $none = $this->form();
        unset($none['isps']);
        $this->post(route('expiry-alerts.update'), $none)->assertSessionHasErrors('isps');
    }

    public function test_test_sms_and_the_scheduled_tasks_page()
    {
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'admin']);
        $this->actingAs($admin);
        $this->post(route('expiry-alerts.test'), ['phone' => '123', 'rule' => 'today'])->assertSessionHasErrors('phone');
        $this->post(route('expiry-alerts.test'), ['phone' => '01711000999', 'rule' => 'today'])->assertSessionHasNoErrors();
        $this->assertSame('8801711000999', $this->sent[0]['to']);
        $this->assertSame(0, ClientExpiryAlert::count());

        $this->get(route('scheduled-tasks.index'))->assertOk()->assertSee('Client expiry SMS')->assertSee('Every 15 minutes');
    }
}

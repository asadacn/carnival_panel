<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\HotspotNotification;
use App\Models\HotspotPayment;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\HotspotNotifier;
use App\Services\HotspotSettings;
use App\Services\MikrotikSyncService;
use Carbon\Carbon;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * Automatic hotspot SMS to clients, owner alerts, package prices, settings page and the monthly report.
 * The SMS gateway and Telegram are faked. Local scratch database only.
 */
class HotspotNotificationsTest extends LocalDatabaseTestCase
{
    private $settings;
    private $notifier;
    private $telegram = [];
    private $telegramOk = true;
    private $smsBodies = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->orWhere('key', 'like', 'hotspot_%')->delete();   // rolled back
        IspSetting::set('payment_number', '01700000000');
        IspSetting::set('payment_methods', 'বিকাশ/নগদ');
        IspSetting::clearCache();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00'));

        config([
            'services.mram.api_key' => 'test-key', 'services.mram.sender_id' => 'TESTSENDER', 'services.mram.base_url' => 'https://sms.test',
            'services.telegram.bot_token' => 'test-bot', 'services.telegram.chat_id' => '-1001',
        ]);
        $this->gateway('SMS SUBMITTED: ID - ok1');

        $this->settings = app(HotspotSettings::class);
        $this->notifier = app(HotspotNotifier::class);
        $this->notifier->telegram = function (string $text, string $chat) {
            $this->telegram[] = [$chat, $text];

            return $this->telegramOk;
        };
        $this->app->instance(HotspotNotifier::class, $this->notifier);

        $this->actingAs(User::forceCreate(['name' => 'Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function gateway(string $body): void
    {
        $this->smsBodies = [];
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => function ($request) use ($body) {
            $this->smsBodies[] = $request->data();

            return Http::response($body, 200);
        }]);
    }

    private function client(string $name, $expires, array $extra = []): HotspotClient
    {
        $macs = $extra['macs'] ?? [];
        unset($extra['macs']);
        $c = HotspotClient::create(array_merge(['name' => $name, 'cable_owner' => 'Company', 'status' => 'active', 'internet_access' => 'auto',
            'contact' => '01711' . str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT), 'expires_at' => $expires ? Carbon::parse($expires) : null], $extra));
        if ($macs) {
            $c->syncDeviceMacs($macs);
        }

        return $c;
    }

    private function smsOn(array $kinds, array $extra = []): void
    {
        $data = ['days_before' => 2, 'from_hour' => 9, 'to_hour' => 21] + $extra;
        foreach (HotspotSettings::SMS_KINDS as $k) {
            $data["{$k}_on"] = in_array($k, $kinds, true);
            $data["{$k}_text"] = $this->settings->template($k);
        }
        $this->settings->saveSms($data);
    }

    public function test_package_price_is_the_fee_when_the_client_has_none(): void
    {
        $this->settings->savePrices([5 => 400, 10 => 600, 20 => '', 0 => 1000]);
        $c = $this->client('Fee Ten', '+5 days', ['speed_mbps' => 10]);
        $own = $this->client('Fee Own', '+5 days', ['speed_mbps' => 10, 'monthly_fee' => 550]);
        $unl = $this->client('Fee Unl', '+5 days');
        $twenty = $this->client('Fee Twenty', '+5 days', ['speed_mbps' => 20]);

        $this->assertSame([600.0, 550.0, 1000.0, null], [$c->effectiveFee(), $own->effectiveFee(), $unl->effectiveFee(), $twenty->effectiveFee()]);
        $this->assertSame(300, app(\App\Services\HotspotRenewalService::class)->suggestedAmount($c, 15));

        $this->get(route('hotspotClients.index'))->assertSee('data-fee="600"', false);
        $this->get(route('hotspotClients.create'))->assertSee('data-price="600"', false)->assertSee('· ৳600', false);
    }

    public function test_expiring_sms_goes_once_and_not_at_night(): void
    {
        $this->settings->savePrices([10 => 600]);
        $soon = $this->client('Soon Rahim', '+2 days', ['speed_mbps' => 10, 'contact' => '01712345678']);
        $this->client('Later Karim', '+5 days');
        $this->client('Stopped', '+1 day', ['status' => 'inactive']);
        $this->client('Always on', '+1 day', ['internet_access' => 'allow']);
        $this->client('No phone', '+1 day', ['contact' => 'n/a']);

        $this->notifier->tick();   // everything is off: nothing goes
        $this->assertSame(0, HotspotNotification::count());

        $this->smsOn(['expiring']);
        Carbon::setTestNow('2026-11-25 22:30:00');   // night
        $this->assertSame([], $this->notifier->tick());

        Carbon::setTestNow('2026-11-26 09:05:00');
        $done = $this->notifier->tick();
        $this->assertSame(1, $done['sms_expiring']);
        $row = HotspotNotification::where('kind', 'sms_expiring')->where('status', 'sent')->sole();
        $this->assertSame($soon->id, $row->hotspot_client_id);
        $this->assertSame('8801712345678', $row->recipient);
        $this->assertStringContainsString('প্রিয় Soon Rahim', $row->message);
        // payment methods / number come from the ISP profile (ISP settings), like the due-bill SMS
        $this->assertStringContainsString('600 টাকা ' . isp_setting('payment_methods', '') . ' ' . isp_setting('payment_number', '') . ' নম্বরে', $row->message);
        $this->assertStringContainsString(Carbon::parse('2026-11-27 10:00:00')->format('d-m-Y'), $row->message);
        $this->assertSame('skipped', HotspotNotification::where('kind', 'sms_expiring')->where('recipient', 'n/a')->value('status'));
        $this->assertSame(1, DB::table('sms_logs')->where('message_type', 'hotspot_expiring')->count());

        $this->notifier->tick();
        $this->assertSame(1, HotspotNotification::where('kind', 'sms_expiring')->where('status', 'sent')->count(), 'once per expiry');

        // renewed to a new date that is again close: a new SMS for the new date
        $soon->update(['expires_at' => Carbon::parse('2026-11-27 20:00:00')]);
        $this->notifier->tick();
        $this->assertSame(2, HotspotNotification::where('kind', 'sms_expiring')->where('status', 'sent')->count());
    }

    public function test_blocked_sms_only_when_the_router_really_blocks(): void
    {
        $gone = $this->client('Gone Today', '-5 hours', ['macs' => ['AA:00:00:00:00:31']]);
        $this->client('Gone Long Ago', '-20 days', ['macs' => ['AA:00:00:00:00:32']]);
        $this->client('Gone No Device', '-5 hours');
        $this->client('Pay Later', '-5 hours', ['macs' => ['AA:00:00:00:00:33'], 'grace_from' => now()->subHour(), 'grace_until' => now()->addDays(2)]);
        $this->smsOn(['blocked']);

        app(MikrotikSyncService::class)->saveSettings(false, 0, 5);   // auto block off: the internet is not really off
        $this->notifier->tick();
        $this->assertSame(0, HotspotNotification::where('kind', 'sms_blocked')->count());

        app(MikrotikSyncService::class)->saveSettings(true, 0, 5);
        $this->notifier->tick();
        $this->assertSame([$gone->id], HotspotNotification::where('kind', 'sms_blocked')->pluck('hotspot_client_id')->all());
        $this->assertStringContainsString('নেট বন্ধ', HotspotNotification::where('kind', 'sms_blocked')->value('message'));
    }

    public function test_gateway_out_of_balance_stops_the_round(): void
    {
        $this->client('A', '+1 day');
        $this->client('B', '+1 day');
        $this->client('C', '+1 day');
        $this->smsOn(['expiring']);
        $this->gateway('1007');

        $this->notifier->tick();
        $rows = HotspotNotification::where('kind', 'sms_expiring')->get();
        $this->assertSame(1, $rows->count(), 'after a balance error the others are not tried');
        $this->assertSame('failed', $rows[0]->status);
        $this->assertStringContainsString('balance', $rows[0]->error);
    }

    public function test_renew_sends_thank_you_sms_unless_unticked(): void
    {
        $c = $this->client('Renew Me', '-1 day', ['monthly_fee' => 500, 'contact' => '01799999999']);
        $this->smsOn(['renewed']);

        $this->get(route('hotspotClients.index'))->assertSee('Send the client a thank-you SMS');
        $this->post(route('hotspotClients.activate', $c->id), ['days' => 30, 'amount' => 500, 'payment_method' => 'bkash', 'skip_sms' => '0'])->assertRedirect();
        $this->assertStringContainsString('Thank-you SMS sent', session('flash_notification')->last()->message);
        $row = HotspotNotification::where('kind', 'sms_renewed')->sole();
        $this->assertStringContainsString('500 টাকা পেয়েছি', $row->message);
        $this->assertStringContainsString(HotspotPayment::latest('id')->first()->expires_after->format('d-m-Y'), $row->message);

        $this->post(route('hotspotClients.activate', $c->id), ['days' => 30, 'amount' => 500, 'payment_method' => 'cash', 'skip_sms' => '1'])->assertRedirect();
        $this->assertSame(1, HotspotNotification::where('kind', 'sms_renewed')->count());
    }

    public function test_router_silent_and_back_alerts(): void
    {
        $this->settings->saveAlerts(['router_on' => 1, 'silent_minutes' => 20, 'summary_hour' => 21, 'owner_phone' => '01811111111']);
        $sync = app(MikrotikSyncService::class);
        $sync->recordCheckIn('', '192.168.10.1', 0);   // check-in at 10:00

        Carbon::setTestNow('2026-11-25 10:15:00');
        $this->notifier->tick();
        $this->assertSame([], $this->telegram);

        Carbon::setTestNow('2026-11-25 10:25:00');
        $this->notifier->tick();
        $this->notifier->tick();
        $this->assertCount(1, $this->telegram, 'once per silence');
        $this->assertSame('-1001', $this->telegram[0][0]);
        $this->assertStringContainsString('Router silent', $this->telegram[0][1]);
        $this->assertSame(1, HotspotNotification::where('kind', 'alert_router')->where('channel', 'sms')->where('recipient', '8801811111111')->count(), 'urgent: owner SMS too');

        Carbon::setTestNow('2026-11-25 10:40:00');
        $sync->recordCheckIn('', '192.168.10.1', 0);
        $this->notifier->tick();
        $this->notifier->tick();
        $this->assertCount(2, $this->telegram);
        $this->assertStringContainsString('Router is back', $this->telegram[1][1]);
    }

    public function test_failed_alert_is_retried_but_not_when_the_problem_is_over(): void
    {
        $this->settings->saveAlerts(['backup_on' => 1, 'router_on' => 1, 'silent_minutes' => 20, 'summary_hour' => 21]);
        IspSetting::set('mikrotik_backup_last_error', '25 Nov: Could not reach SSH');
        $this->telegramOk = false;
        $this->notifier->tick();
        $this->assertSame('failed', HotspotNotification::where('kind', 'alert_backup')->value('status'));

        $this->telegramOk = true;
        Carbon::setTestNow('2026-11-25 10:10:00');
        $this->notifier->tick();
        $this->assertSame('sent', HotspotNotification::where('kind', 'alert_backup')->value('status'));
        $this->assertSame(2, HotspotNotification::where('kind', 'alert_backup')->value('attempts'));

        // a router alert that could not go out, and the router came back meanwhile: dropped
        HotspotNotification::create(['kind' => 'alert_router', 'ref' => 'since:2026-11-25 09:00:00', 'channel' => 'telegram', 'recipient' => '-1001',
            'message' => 'Router silent', 'status' => 'failed', 'attempts' => 1, 'created_at' => now()->subMinutes(30), 'updated_at' => now()->subMinutes(30)]);
        app(MikrotikSyncService::class)->recordCheckIn('', '192.168.10.1', 0);
        Carbon::setTestNow('2026-11-25 10:20:00');
        $this->notifier->tick();
        $this->assertSame('skipped', HotspotNotification::where('kind', 'alert_router')->value('status'));
    }

    public function test_new_device_alert_and_nightly_summary(): void
    {
        $this->settings->saveAlerts(['new_device_on' => 1, 'summary_on' => 1, 'silent_minutes' => 20, 'summary_hour' => 21]);
        $sync = app(MikrotikSyncService::class);
        $sync->savePanelUrl('http://10.10.0.50:8099');
        $sync->setBlockUnknown(true);
        $sync->recordCheckIn("BB:00:00:00:00:77|10.10.0.77|bound|Galaxy-A15\n", '192.168.10.1', 0);
        $paid = $this->client('Paid Today', '+30 days');
        HotspotPayment::create(['hotspot_client_id' => $paid->id, 'amount' => 700, 'payment_method' => 'cash', 'days' => 30, 'paid_at' => now()->subHour(),
            'expires_before' => now(), 'expires_after' => now()->addDays(30)]);
        $this->client('Ends Tomorrow', '2026-11-26 18:00:00');

        $this->notifier->tick();
        $this->assertCount(1, $this->telegram);
        $this->assertStringContainsString('New device blocked', $this->telegram[0][1]);
        $this->assertStringContainsString('Galaxy-A15 · BB:00:00:00:00:77', $this->telegram[0][1]);

        Carbon::setTestNow('2026-11-25 21:03:00');
        $this->notifier->tick();
        $this->notifier->tick();
        $this->assertCount(2, $this->telegram, 'summary once a day');
        $summary = $this->telegram[1][1];
        $this->assertStringContainsString('Collected today: ৳700 (1 renewal)', $summary);
        $this->assertStringContainsString('Expiring tomorrow: 1 (Ends Tomorrow)', $summary);
        $this->assertStringContainsString('New devices waiting: 1', $summary);
    }

    public function test_settings_page_saves_and_tests(): void
    {
        $this->get(route('hotspot.settings'))->assertOk()
            ->assertSee('Automatic SMS to clients')->assertSee('Package prices')->assertSee('Alerts to you')
            ->assertSee('schtasks /create /tn &quot;Carnival panel hotspot checks&quot;', false)
            ->assertSee('class="hs-nav-tab is-active"', false);

        $this->post(route('hotspot.settings.prices'), ['price' => [5 => 400, 10 => 600, 20 => 900, 0 => '']])->assertRedirect();
        $this->assertSame([5 => 400.0, 10 => 600.0, 20 => 900.0, 0 => null], $this->settings->prices());

        $form = ['days_before' => 3, 'from_hour' => 9, 'to_hour' => 20, 'expiring_on' => 1, 'blocked_on' => 0, 'renewed_on' => 1,
            'expiring_text' => 'Hi {name}, ends {date}', 'blocked_text' => HotspotSettings::DEFAULT_TEMPLATES['blocked'], 'renewed_text' => 'Thanks {name}'];
        $this->post(route('hotspot.settings.sms'), $form)->assertRedirect();
        $this->assertTrue($this->settings->smsOn('expiring'));
        $this->assertFalse($this->settings->smsOn('blocked'));
        $this->assertSame('Hi {name}, ends {date}', $this->settings->template('expiring'));
        $this->assertSame(3, $this->settings->daysBefore());
        $this->assertSame('', IspSetting::get('hotspot_sms_blocked_text'), 'the default text is not stored');

        $this->post(route('hotspot.settings.sms'), ['to_hour' => 9, 'from_hour' => 9] + $form)->assertSessionHasErrors('to_hour');

        $this->post(route('hotspot.settings.alerts'), ['router_on' => 1, 'telegram_chat' => 'not a chat', 'silent_minutes' => 20, 'summary_hour' => 21])
            ->assertSessionHasErrors('telegram_chat');
        $this->post(route('hotspot.settings.alerts'), ['router_on' => 1, 'telegram_chat' => '-100222', 'owner_phone' => '01811111111', 'silent_minutes' => 30, 'summary_hour' => 22])
            ->assertRedirect();
        $this->assertSame('-100222', $this->settings->telegramChat());
        $this->assertSame(30, $this->settings->silentMinutes());

        $this->post(route('hotspot.settings.testSms'), ['phone' => '01712345678', 'kind' => 'expiring'])->assertRedirect();
        $this->assertStringContainsString('Test SMS sent', session('flash_notification')->last()->message);
        $this->assertSame('Hi Rahim, ends ' . now()->addDays(2)->format('d-m-Y'), HotspotNotification::where('kind', 'sms_test')->value('message'));

        $this->post(route('hotspot.settings.testAlert'))->assertRedirect();
        $this->assertSame('-100222', $this->telegram[0][0]);
        $this->assertStringContainsString('Test from', $this->telegram[0][1]);

        $this->get(route('hotspot.settings'))->assertSee('SMS: test')->assertSee('Alert: test');
    }

    public function test_sent_messages_list_is_paginated(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            HotspotNotification::create(['kind' => 'sms_expiring', 'ref' => 'page-test-' . $i, 'channel' => 'sms', 'recipient' => '0171000' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'message' => 'Page test message ' . $i . '.', 'status' => 'sent']);
        }

        // newest first: 20..6 on page 1, the rest on page 2, links keep the list in view
        $this->get(route('hotspot.settings'))->assertOk()
            ->assertSee('Page test message 20.')->assertSee('Page test message 6.')
            ->assertDontSee('Page test message 5.')
            ->assertSee('log_page=2#log', false);
        $this->get(route('hotspot.settings', ['log_page' => 2]))->assertOk()
            ->assertSee('Page test message 5.')->assertSee('Page test message 1.')
            ->assertDontSee('Page test message 6.');
    }

    public function test_monthly_report_and_csv(): void
    {
        $a = $this->client('Report Payer', '+20 days', ['speed_mbps' => 10]);
        HotspotPayment::create(['hotspot_client_id' => $a->id, 'amount' => 600, 'payment_method' => 'bkash', 'days' => 30, 'paid_at' => Carbon::parse('2026-11-03 12:00'),
            'expires_before' => now(), 'expires_after' => now()->addDays(30), 'transaction_id' => 'TRX1']);
        HotspotPayment::create(['hotspot_client_id' => $a->id, 'amount' => 400, 'payment_method' => 'cash', 'days' => 30, 'paid_at' => Carbon::parse('2026-10-10 12:00'),
            'expires_before' => now(), 'expires_after' => now()->addDays(30)]);
        $this->client('Report Lapsed', '2026-11-10 12:00:00');

        $this->get(route('hotspot.report'))->assertOk()
            ->assertSee('Collected in November so far')->assertSee('৳600')
            ->assertSee('50%')   // up from ৳400 in October
            ->assertSee('Report Lapsed')->assertSee('Report Payer');
        $this->get(route('hotspot.report', ['month' => '2026-10']))->assertOk()->assertSee('Collected in October')->assertSee('৳400');

        $csv = $this->get(route('hotspot.report.csv', ['month' => '2026-11']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Report Payer', $csv);
        $this->assertStringContainsString('TRX1', $csv);
        $this->assertStringNotContainsString('2026-10-10', $csv);
    }
}

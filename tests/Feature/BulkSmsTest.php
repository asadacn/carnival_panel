<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\SMSLOG;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Services\BulkSmsService;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * Bulk SMS as a campaign: who is messaged, the queue of numbers, small watchable batches, what happens when the
 * gateway refuses (empty balance), resume / retry / cancel, and the older single / selected-clients callers.
 * Every gateway answer is faked; nothing here can send a real SMS.
 */
class BulkSmsTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Test Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));

        config([
            'services.mram.api_key'   => 'test-key',
            'services.mram.sender_id' => 'TESTSENDER',
            'services.mram.base_url'  => 'https://sms.test',
        ]);

        Cache::forget('sms_balance');
        $this->gatewayAnswers('SMS SUBMITTED: ID - batch-ok');
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function gatewayAnswers($body, int $status = 200): void
    {
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => Http::response($body, $status)]);
    }

    private function client(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Bulk Client ' . self::$seq,
            'contact'      => '0171' . str_pad((string) (1000000 + self::$seq), 7, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'bk' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
        ]);
    }

    /** Two active clients with their own numbers, plus noise that must not be messaged twice or at all. */
    private function audience(): array
    {
        $a    = $this->client(['contact' => '01711111111', 'name' => 'Rahim']);
        $b    = $this->client(['contact' => '01744444444', 'name' => 'Karim', 'isp_code' => 'bijoy']);
        $dup  = $this->client(['contact' => '+8801711111111', 'name' => 'Rahim Brother']);   // same number as Rahim, written differently
        $bad  = $this->client(['contact' => '12345', 'name' => 'Bad Number']);
        $this->client(['contact' => '01733333333', 'status' => 'Expired', 'name' => 'Expired Client']);

        return [$a, $b, $dup, $bad];
    }

    private function start(array $extra = []): array
    {
        $res = $this->postJson(route('bulk_sms.start'), $extra + ['client_status' => 'active', 'sms_body' => 'Your internet expires tomorrow.'])->assertOk();

        return $res->json();
    }

    private function statuses(int $campaignId): array
    {
        return SMSLOG::where('campaign_id', $campaignId)->orderBy('id')->pluck('status')->all();
    }

    // ── who will be messaged ─────────────────────────────────────────────────

    public function test_the_preview_counts_the_numbers_that_will_really_be_messaged(): void
    {
        $this->audience();

        $res = $this->getJson(route('bulk_sms.preview', ['client_status' => 'active']))->assertOk();

        $res->assertJson(['count' => 4, 'unique' => 2, 'duplicates' => 1, 'invalid' => 1, 'label' => 'Active']);
        $this->assertCount(2, $res->json('sample'));
        $this->assertSame('Rahim', $res->json('sample.0.name'));
    }

    public function test_a_group_filter_by_isp_and_status_still_works_the_way_it_did(): void
    {
        $this->audience();

        $this->getJson(route('bulk_sms.preview', ['client_status' => 'active', 'isp_code' => ['bijoy']]))->assertJson(['count' => 1, 'unique' => 1, 'isp' => 'Bijoy']);
        $this->getJson(route('bulk_sms.preview', ['client_status' => 'expired']))->assertJson(['count' => 1]);
        $this->getJson(route('bulk_sms.preview', ['client_status' => 'nonsense']))->assertJson(['count' => 0, 'error' => 'Invalid group.']);
        $this->getJson(route('bulk_sms.preview', ['client_status' => 'expired_selected_months']))->assertJson(['error' => 'Choose at least one expired month.']);
    }

    public function test_pasted_numbers_can_be_separated_by_lines_commas_or_semicolons_and_are_matched_to_clients(): void
    {
        $this->client(['contact' => '01711111111', 'name' => 'Known Client']);

        $res = $this->getJson(route('bulk_sms.preview', [
            'client_status'   => 'custom',
            'custom_contacts' => "01711111111, +8801811111111;01911111111\n12345\n01711111111",
        ]))->assertOk();

        $this->assertSame(5, $res->json('count'));
        $this->assertSame(3, $res->json('unique'));
        $this->assertSame(1, $res->json('duplicates'));
        $this->assertSame(1, $res->json('invalid'));
        $this->assertSame('Known Client', $res->json('sample.0.name'), 'a pasted number that belongs to a client shows the client');
    }

    // ── the campaign ─────────────────────────────────────────────────────────

    public function test_starting_a_campaign_queues_every_unique_valid_number_and_sends_nothing(): void
    {
        $this->audience();

        $data = $this->start();

        $this->assertTrue($data['success']);
        $this->assertSame(2, $data['campaign']['total']);
        $this->assertSame(2, $data['campaign']['pending']);
        $this->assertSame(['duplicates' => 1, 'invalid' => 1], $data['skipped']);
        $this->assertSame(['pending', 'pending'], $this->statuses($data['campaign']['id']));

        $log = SMSLOG::where('campaign_id', $data['campaign']['id'])->first();
        $this->assertSame('bulk', $log->message_type);
        $this->assertSame('Your internet expires tomorrow.', $log->sms);
        $this->assertSame(1, $log->sms_count);

        $campaign = SmsCampaign::findOrFail($data['campaign']['id']);
        $this->assertSame('processing', $campaign->status);
        $this->assertSame('active', $campaign->target_group);

        Http::assertNothingSent();
    }

    public function test_starting_with_nobody_to_send_to_says_so(): void
    {
        $this->postJson(route('bulk_sms.start'), ['client_status' => 'active', 'sms_body' => 'Hi'])
            ->assertStatus(422)->assertJson(['success' => false, 'message' => 'No contacts found for the selected group.']);

        $this->postJson(route('bulk_sms.start'), ['client_status' => 'custom', 'sms_body' => 'Hi', 'custom_contacts' => '12345'])
            ->assertStatus(422)->assertJson(['success' => false]);

        $this->postJson(route('bulk_sms.start'), ['client_status' => 'active'])->assertStatus(422);   // no message
        $this->assertSame(0, SmsCampaign::count());
    }

    public function test_a_batch_sends_and_finishes_the_campaign(): void
    {
        $this->audience();
        $id = $this->start()['campaign']['id'];

        $res = $this->postJson(route('bulk_sms.batch', $id))->assertOk();

        $res->assertJson(['success' => true, 'sent' => 2, 'failed' => 0, 'pending' => 0, 'halted' => false]);
        $this->assertSame('completed', $res->json('campaign.status'));
        $this->assertSame(100, $res->json('campaign.percent'));
        $this->assertSame(['1', '1'], $this->statuses($id));

        $log = SMSLOG::where('campaign_id', $id)->first();
        $this->assertSame('batch-ok', $log->gateway_message_id);
        $this->assertNotNull($log->sent_at);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request['contacts'] === '8801711111111+8801744444444';
        });

        $campaign = SmsCampaign::findOrFail($id);
        $this->assertSame('completed', $campaign->status);
        $this->assertSame(2, $campaign->successful_count);
        $this->assertNotNull($campaign->sent_at);
    }

    public function test_a_big_campaign_goes_out_in_batches_with_progress(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->client();
        }
        $id = $this->start()['campaign']['id'];

        $first = $this->postJson(route('bulk_sms.batch', $id))->json();
        $this->assertSame(BulkSmsService::BATCH_SIZE, $first['processed']);
        $this->assertSame(70, $first['pending']);
        $this->assertSame(41, $first['campaign']['percent']);
        $this->assertSame('processing', $first['campaign']['status']);

        $this->assertSame(0, $this->postJson(route('bulk_sms.batch', $id))->json('pending') - 20);
        $last = $this->postJson(route('bulk_sms.batch', $id))->json();
        $this->assertSame(0, $last['pending']);
        $this->assertSame('completed', $last['campaign']['status']);
        $this->assertSame(120, $last['campaign']['sent']);

        Http::assertSentCount(3);
    }

    // ── when the gateway refuses ─────────────────────────────────────────────

    public function test_an_empty_balance_stops_the_campaign_and_keeps_the_rest_waiting_until_it_is_topped_up(): void
    {
        $this->audience();
        $id = $this->start()['campaign']['id'];

        $this->gatewayAnswers('1007');
        $halted = $this->postJson(route('bulk_sms.batch', $id))->assertOk()->json();

        $this->assertTrue($halted['halted']);
        $this->assertSame('balance', $halted['kind']);
        $this->assertStringContainsString('Not enough SMS balance', $halted['error']);
        $this->assertSame(0, $halted['sent']);
        $this->assertSame(2, $halted['pending']);
        $this->assertSame(['pending', 'pending'], $this->statuses($id), 'refused numbers are not failed and not "sent": they wait');
        $this->assertSame('processing', $halted['campaign']['status']);

        // it shows up as something to continue
        $this->getJson(route('bulk_sms.unfinished'))->assertJson(['campaign' => ['id' => $id, 'pending' => 2]]);

        // the balance is topped up: resume
        $this->gatewayAnswers('SMS SUBMITTED: ID - after-topup');
        $resumed = $this->postJson(route('bulk_sms.batch', $id))->json();

        $this->assertSame(2, $resumed['sent']);
        $this->assertSame('completed', $resumed['campaign']['status']);
        $this->assertSame(['1', '1'], $this->statuses($id));
        $this->assertNull($this->getJson(route('bulk_sms.unfinished'))->json('campaign'));
    }

    public function test_a_refusal_of_the_batch_itself_fails_it_with_the_reason_and_it_can_be_retried(): void
    {
        $this->audience();
        $id = $this->start()['campaign']['id'];

        $this->gatewayAnswers('1012');
        $failed = $this->postJson(route('bulk_sms.batch', $id))->json();

        $this->assertFalse($failed['halted']);
        $this->assertSame(2, $failed['failed']);
        $this->assertSame('failed', $failed['campaign']['status']);
        $this->assertSame(['0', '0'], $this->statuses($id));
        $this->assertStringContainsString('rejected the mobile number', SMSLOG::where('campaign_id', $id)->first()->error_message);

        $show = $this->getJson(route('bulk_sms.campaign', $id))->assertOk();
        $this->assertStringContainsString('rejected the mobile number', $show->json('last_error'));

        $this->postJson(route('bulk_sms.retry', $id))->assertJson(['success' => true, 'requeued' => 2]);
        $this->assertSame(['pending', 'pending'], $this->statuses($id));
        $this->assertNull(SMSLOG::where('campaign_id', $id)->first()->error_message);

        $this->gatewayAnswers('SMS SUBMITTED: ID - second-try');
        $done = $this->postJson(route('bulk_sms.batch', $id))->json();
        $this->assertSame('completed', $done['campaign']['status']);
        $this->assertSame(2, SmsCampaign::findOrFail($id)->successful_count);
        $this->assertSame(0, SmsCampaign::findOrFail($id)->failed_count);
    }

    public function test_one_refused_number_does_not_take_the_rest_of_its_batch_down(): void
    {
        // the gateway refuses a whole request when one number in it is bad, and does not say which
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => function ($request) {
            return strpos($request['contacts'], '8801799999999') !== false
                ? Http::response('1012', 200)
                : Http::response('SMS SUBMITTED: ID - ok-' . substr(md5($request['contacts']), 0, 6), 200);
        }]);

        for ($i = 0; $i < 11; $i++) {
            $this->client();
        }
        $this->client(['contact' => '01799999999', 'name' => 'Refused Number']);

        $id  = $this->start()['campaign']['id'];
        $out = $this->postJson(route('bulk_sms.batch', $id))->assertOk()->json();

        $this->assertSame(11, $out['sent']);
        $this->assertSame(1, $out['failed']);
        $this->assertFalse($out['halted']);
        $this->assertSame('partially_failed', $out['campaign']['status']);
        $this->assertLessThanOrEqual(BulkSmsService::MAX_CALLS_PER_BATCH, Http::recorded()->count());

        $failed = SMSLOG::where('campaign_id', $id)->where('status', '0')->get();
        $this->assertCount(1, $failed);
        $this->assertSame('01799999999', $failed->first()->contact);
        $this->assertStringContainsString('rejected the mobile number', $failed->first()->error_message);
        $this->assertSame(11, SMSLOG::where('campaign_id', $id)->where('status', '1')->whereNotNull('gateway_message_id')->count());

        // retrying the bad number alone fails once, quickly, and touches nobody else
        $this->postJson(route('bulk_sms.retry', $id))->assertJson(['requeued' => 1]);
        $again = $this->postJson(route('bulk_sms.batch', $id))->json();
        $this->assertSame(0, $again['sent']);
        $this->assertSame(1, $again['failed']);
        $this->assertSame(11, SMSLOG::where('campaign_id', $id)->where('status', '1')->count());
    }

    public function test_a_batch_full_of_refused_numbers_stops_hunting_and_leaves_nothing_hanging(): void
    {
        $this->gatewayAnswers('1012');   // every number is refused

        for ($i = 0; $i < 30; $i++) {
            $this->client();
        }

        $id  = $this->start()['campaign']['id'];
        $out = $this->postJson(route('bulk_sms.batch', $id))->assertOk()->json();

        $this->assertSame(0, $out['sent']);
        $this->assertSame(30, $out['failed']);
        $this->assertSame(0, $out['pending']);
        $this->assertSame('failed', $out['campaign']['status']);
        // the cap keeps one request short; a little over is the second half of the last split
        $this->assertLessThanOrEqual(BulkSmsService::MAX_CALLS_PER_BATCH + 6, Http::recorded()->count());
        $this->assertSame(30, SMSLOG::where('campaign_id', $id)->where('status', '0')->whereNotNull('error_message')->count());
    }

    public function test_when_the_balance_runs_out_half_way_through_a_split_the_untried_half_keeps_waiting(): void
    {
        $answers = ['1012', 'SMS SUBMITTED: ID - first-half', '1007'];
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => Http::sequence()->push($answers[0], 200)->push($answers[1], 200)->push($answers[2], 200)]);

        for ($i = 0; $i < 4; $i++) {
            $this->client();
        }

        $id  = $this->start()['campaign']['id'];
        $out = $this->postJson(route('bulk_sms.batch', $id))->assertOk()->json();

        // call 1 (all four): refused for a number. call 2 (first two): sent. call 3 (last two): no balance.
        $this->assertSame(2, $out['sent']);
        $this->assertTrue($out['halted']);
        $this->assertSame('balance', $out['kind']);
        $this->assertSame(['1', '1', 'pending', 'pending'], $this->statuses($id));
        $this->assertSame('processing', SmsCampaign::findOrFail($id)->status);
    }

    public function test_retry_only_touches_failed_numbers_and_cancel_fails_what_is_waiting(): void
    {
        $this->audience();
        $id = $this->start()['campaign']['id'];

        // one number already went out
        $first = SMSLOG::where('campaign_id', $id)->orderBy('id')->first();
        $first->update(['status' => '1']);

        $this->postJson(route('bulk_sms.retry', $id))->assertJson(['requeued' => 0]);
        $this->assertSame('1', $first->fresh()->status);

        $this->postJson(route('bulk_sms.cancel', $id))->assertJson(['success' => true, 'cancelled' => 1]);
        $this->assertSame(['1', '0'], $this->statuses($id));
        $this->assertSame('Cancelled before it was sent.', SMSLOG::where('campaign_id', $id)->orderByDesc('id')->first()->error_message);
        $this->assertSame('partially_failed', SmsCampaign::findOrFail($id)->status);
        $this->assertNull($this->getJson(route('bulk_sms.unfinished'))->json('campaign'));
    }

    // ── two tabs, closed tabs ────────────────────────────────────────────────

    public function test_numbers_claimed_by_another_request_are_not_sent_twice_but_abandoned_ones_are_taken_back(): void
    {
        $this->audience();
        $this->client(['contact' => '01755555555']);
        $id   = $this->start()['campaign']['id'];
        $rows = SMSLOG::where('campaign_id', $id)->orderBy('id')->get();
        $this->assertCount(3, $rows);

        // row 0 is being sent right now by another tab; row 1 was claimed ten minutes ago by a request that died
        $rows[0]->update(['status' => 'sending']);
        $rows[1]->update(['status' => 'sending']);
        DB::table('sms_logs')->where('id', $rows[1]->id)->update(['updated_at' => now()->subMinutes(10)]);

        $res = $this->postJson(route('bulk_sms.batch', $id))->json();

        $this->assertSame(2, $res['sent'], 'the waiting number and the abandoned one');
        $this->assertSame(1, $res['pending'], 'the fresh claim is left alone');
        $this->assertSame(['sending', '1', '1'], $this->statuses($id));

        Http::assertSent(function ($request) {
            return strpos($request['contacts'], '8801711111111') === false;   // the claimed number was not sent again
        });
    }

    // ── the older callers ────────────────────────────────────────────────────

    public function test_the_clients_list_dialog_sends_to_ticked_clients_once_per_number_and_says_what_it_did(): void
    {
        [$a, $b, $dup, $bad] = $this->audience();

        $res = $this->postJson(route('bulk_sms'), ['sms' => 'Hello', 'clients' => [$a->id, $b->id, $dup->id, $bad->id]])->assertOk();

        $this->assertTrue($res->json('success'));
        $this->assertStringContainsString('SMS sent to 2 client(s).', $res->json('message'));
        $this->assertStringContainsString('2 skipped', $res->json('message'));
        Http::assertSentCount(1);
    }

    public function test_the_clients_list_dialog_shows_the_gateways_reason_and_leaves_nothing_hanging(): void
    {
        [$a, $b] = $this->audience();
        $this->gatewayAnswers('1007');

        $res = $this->postJson(route('bulk_sms'), ['sms' => 'Hello', 'clients' => [$a->id, $b->id]])->assertOk();

        $this->assertFalse($res->json('success'));
        $this->assertStringContainsString('Not enough SMS balance', $res->json('message'));

        $campaign = SmsCampaign::firstOrFail();
        $this->assertSame('failed', $campaign->status);
        $this->assertSame(['0', '0'], $this->statuses($campaign->id), 'a dialog has nobody to resume it: failed, with the reason, not "sent"');
        $this->assertStringContainsString('Not enough SMS balance', SMSLOG::where('campaign_id', $campaign->id)->first()->error_message);
        $this->assertNull($this->getJson(route('bulk_sms.unfinished'))->json('campaign'));
    }

    public function test_the_old_form_post_still_works_and_reports_a_stop_clearly(): void
    {
        $this->audience();

        $this->post(route('bulk_sms'), ['client_status' => 'active', 'sms_body' => 'Hi all'])->assertRedirect();
        $this->assertSame(['1', '1'], $this->statuses(SmsCampaign::firstOrFail()->id));

        $this->gatewayAnswers('1007');
        $this->post(route('bulk_sms'), ['client_status' => 'active', 'sms_body' => 'Hi again'])->assertRedirect();
        $second = SmsCampaign::orderByDesc('id')->firstOrFail();
        $this->assertSame(['pending', 'pending'], $this->statuses($second->id), 'refused numbers wait: they can be resumed');
        $this->assertStringContainsString('Stopped: Not enough SMS balance', session('flash_notification')->last()['message'] ?? '');   // the notifier keeps both requests' messages in one test
    }

    public function test_one_sms_reports_the_gateways_reason_and_is_logged_as_failed(): void
    {
        $client = $this->client(['contact' => '01711111111']);

        $this->postJson(route('solo_sms'), ['client_id' => $client->id, 'sms' => 'Hi'])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('1', SMSLOG::where('client_id', $client->id)->first()->status);

        $this->gatewayAnswers('1007');
        $res = $this->postJson(route('solo_sms'), ['client_id' => $client->id, 'sms' => 'Hi again'])->assertOk();
        $this->assertFalse($res->json('success'));
        $this->assertStringContainsString('Not enough SMS balance', $res->json('message'));
        $this->assertSame('0', SMSLOG::where('sms', 'Hi again')->first()->status);
    }

    public function test_a_test_sms_goes_to_any_number_and_is_logged(): void
    {
        $this->postJson(route('sms.test'), ['number' => '12345', 'sms' => 'Test'])->assertStatus(422);

        $this->postJson(route('sms.test'), ['number' => '01911223344', 'sms' => 'Test message'])
            ->assertOk()->assertJson(['success' => true]);

        $log = SMSLOG::where('sms', 'Test message')->firstOrFail();
        $this->assertSame('test', $log->client_identifier);
        $this->assertSame('1', $log->status);

        $this->gatewayAnswers('1007');
        $this->postJson(route('sms.test'), ['number' => '01911223344', 'sms' => 'Test message'])
            ->assertOk()->assertJson(['success' => false]);
    }

    public function test_the_balance_endpoint_says_when_it_is_low(): void
    {
        config(['sms.low_balance' => 50]);

        $this->gatewayAnswers('Your Balance is:BDT 343.88');
        $this->getJson(route('sms.balance', ['fresh' => 1]))->assertOk()->assertJson(['balance' => '343.88', 'low' => false]);

        $this->gatewayAnswers('Your Balance is:BDT 16.52');
        $this->getJson(route('sms.balance', ['fresh' => 1]))->assertJson(['balance' => '16.52', 'low' => true]);

        $this->gatewayAnswers('nonsense');
        $this->getJson(route('sms.balance', ['fresh' => 1]))->assertJson(['balance' => 'N/A', 'low' => false]);
    }
}

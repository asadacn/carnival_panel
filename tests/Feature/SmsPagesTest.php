<?php

namespace Tests\Feature;

use App\Models\IspSetting;
use App\Models\SMSLOG;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Services\BulkSmsService;
use App\Services\VoiceLibrary;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * The bulk communications page and the SMS log as the staff see them. Gateway answers are faked.
 */
class SmsPagesTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Page Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));

        config(['services.mram.api_key' => 'test-key', 'services.mram.sender_id' => 'TEST', 'services.mram.base_url' => 'https://sms.test']);

        // the built-in voice list and an empty history, whatever the scratch database already holds (rolled back with the test)
        DB::table('isp_settings')->whereIn('key', ['voice_broadcasts', 'voice_campaign_history'])->delete();
        Cache::forget(IspSetting::CACHE_KEY);
        Cache::forget('sms_balance');

        Http::swap(new HttpFactory());
        Http::fake(['sms.test/miscapi/*' => Http::response('Your Balance is:BDT 343.88', 200), 'sms.test/*' => Http::response('SMS SUBMITTED: ID - x', 200)]);
    }

    private function campaignWithLogs(array $statuses, array $errors = []): SmsCampaign
    {
        $campaign = SmsCampaign::create([
            'user_id' => auth()->id(), 'title' => 'Active (3)', 'target_group' => 'active', 'message_template' => 'Hello there',
            'total_recipients' => count($statuses), 'status' => 'processing',
        ]);

        foreach ($statuses as $i => $status) {
            SMSLOG::create([
                'campaign_id' => $campaign->id, 'user_id' => auth()->id(), 'contact' => '0171100000' . $i, 'sms' => 'Hello there',
                'character_count' => 11, 'sms_count' => 1, 'message_type' => 'bulk', 'encoding' => 'unicode', 'gateway' => 'mram',
                'status' => $status, 'error_message' => $errors[$i] ?? null,
            ]);
        }

        return $campaign;
    }

    // ── the bulk page ────────────────────────────────────────────────────────

    public function test_the_bulk_page_shows_the_balance_the_saved_voice_messages_and_the_new_controls(): void
    {
        $this->get(route('create_bulk_sms'))
            ->assertOk()
            ->assertSee('SMS balance: ৳343.88')
            ->assertSee('id="sms-balance-chip"', false)
            ->assertSee('id="unfinished-banner"', false)
            ->assertSee('id="btn_send_test"', false)
            ->assertSee('#1679 — Carnival Expiring Tomorrow Audio')
            ->assertSee('#1678 — Carnival Expired Today Audio')
            ->assertSee('value="9610990410"', false)
            ->assertSee('async function startSmsCampaign', false)
            ->assertSee('id="voice_history"', false);
    }

    public function test_the_voice_list_on_the_page_is_the_one_the_staff_keep(): void
    {
        VoiceLibrary::addBroadcast(4242, 'November offer');
        VoiceLibrary::removeBroadcast(1678);
        config(['services.elitcall.caller_id' => '9611111111']);

        $this->get(route('create_bulk_sms'))
            ->assertOk()
            ->assertSee('#4242 — November offer')
            ->assertSee('#1679 — Carnival Expiring Tomorrow Audio')
            ->assertDontSee('Carnival Expired Today Audio')
            ->assertSee('value="9611111111"', false);
    }

    public function test_the_price_per_part_reaches_the_page_only_when_it_is_set(): void
    {
        config(['sms.rate_per_part' => null]);
        $this->get(route('create_bulk_sms'))->assertOk()->assertSee('var RATE = null;', false);

        config(['sms.rate_per_part' => 0.35]);
        $this->get(route('create_bulk_sms'))->assertOk()->assertSee('var RATE = 0.35;', false);
    }

    // ── the SMS log ──────────────────────────────────────────────────────────

    public function test_the_log_shows_why_a_message_failed_and_marks_queued_ones_as_waiting(): void
    {
        $this->campaignWithLogs(['1', '0', 'pending'], [1 => 'Not enough SMS balance: top up the SMS account (code 1007).']);

        $this->get(route('sms_log'))
            ->assertOk()
            ->assertSee('Not enough SMS balance: top up the SMS account (code 1007).')
            ->assertSee('Waiting');

        $this->get(route('sms_log', ['status' => 'pending']))->assertOk()->assertSee('01711000002')->assertDontSee('01711000001');
        $this->get(route('sms_log', ['status' => 'failed']))->assertOk()->assertSee('01711000001')->assertDontSee('01711000002');
    }

    public function test_a_campaign_has_its_own_page_with_resume_and_retry(): void
    {
        $campaign = $this->campaignWithLogs(['1', '0', 'pending']);
        $other    = $this->campaignWithLogs(['1']);
        $other->update(['title' => 'Another campaign']);

        $res = $this->get(route('sms_log', ['campaign_id' => $campaign->id]))->assertOk();

        $res->assertSee('Bulk campaign #' . $campaign->id)
            ->assertSee('Resume sending')
            ->assertSee('Retry 1 failed')
            ->assertSee(e(route('create_bulk_sms', ['resume' => $campaign->id, 'retry' => 1])), false)
            ->assertSee('01711000002')
            ->assertDontSee('Another campaign');

        // finished and clean: nothing to resume or retry
        $clean = $this->campaignWithLogs(['1', '1']);
        $this->get(route('sms_log', ['campaign_id' => $clean->id]))->assertOk()->assertDontSee('Resume sending')->assertDontSee('failed</a>', false);

        // the filter form keeps the campaign while other filters change
        $res->assertSee('name="campaign_id" value="' . $campaign->id . '"', false);
    }

    public function test_the_bulk_page_can_be_opened_to_continue_a_campaign(): void
    {
        $campaign = $this->campaignWithLogs(['1', 'pending']);

        $this->get(route('create_bulk_sms', ['resume' => $campaign->id]))->assertOk()->assertSee('function openFromLink', false);
        $this->getJson(route('bulk_sms.campaign', $campaign->id))->assertJson(['campaign' => ['pending' => 1, 'sent' => 1]]);
        $this->assertSame(BulkSmsService::PENDING, SMSLOG::where('campaign_id', $campaign->id)->where('status', 'pending')->first()->status);
    }

    public function test_the_shared_counter_counts_unicode(): void
    {
        $js = file_get_contents(public_path('js/sms_counter.min.js'));

        $this->assertStringContainsString('every SMS goes out as unicode', $js);
        $this->assertStringContainsString('length > 70 ? 67 : 70', $js);
        $this->assertStringContainsString('input.smscounter', $js, 'the count must follow pasted / dictated text, not only keyup');
    }
}

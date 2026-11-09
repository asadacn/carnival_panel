<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\IspSetting;
use App\Models\User;
use App\Services\VoiceLibrary;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * Voice SMS (Elit Call broadcasts): the voice messages the staff keep, starting a campaign without leaving the page,
 * the history of started campaigns, and what is shown when the API says no. Every API answer is faked.
 */
class VoiceCampaignTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Voice Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));

        config([
            'services.elitcall.key'      => 'voice-key',
            'services.elitcall.base_url' => 'https://call.test',
        ]);

        // the built-in voice list and an empty history, whatever the scratch database already holds (rolled back with the test)
        DB::table('isp_settings')->whereIn('key', ['voice_broadcasts', 'voice_campaign_history'])->delete();
        Cache::forget(IspSetting::CACHE_KEY);
    }

    private function callApiAnswers($body, int $status): void
    {
        Http::swap(new HttpFactory());
        Http::fake(['call.test/*' => Http::response($body, $status)]);
    }

    private function client(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Voice Client ' . self::$seq,
            'contact'      => '0181' . str_pad((string) (2000000 + self::$seq), 7, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'vc' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
        ]);
    }

    private function campaign(array $extra = [])
    {
        return $this->postJson(route('bulk_voice_campaign'), $extra + [
            'broadcast_id'   => 1679,
            'campaign_title' => 'Nov reminder',
            'sender'         => '9610990410',
            'client_status'  => 'active',
        ]);
    }

    // ── the voice messages ───────────────────────────────────────────────────

    public function test_the_list_starts_with_the_two_audios_that_used_to_be_written_into_the_page(): void
    {
        $this->assertSame([
            ['id' => 1679, 'name' => 'Carnival Expiring Tomorrow Audio'],
            ['id' => 1678, 'name' => 'Carnival Expired Today Audio'],
        ], VoiceLibrary::broadcasts());
    }

    public function test_voice_messages_can_be_added_renamed_and_removed_and_it_sticks(): void
    {
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 4242, 'name' => '  Offer   November '])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(
            ['Carnival Expiring Tomorrow Audio', 'Carnival Expired Today Audio', 'Offer November'],
            array_column(VoiceLibrary::broadcasts(), 'name')
        );

        // the same id again is a rename, not a second entry
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 4242, 'name' => 'Offer Dec']);
        $this->assertCount(3, VoiceLibrary::broadcasts());
        $this->assertSame('Offer Dec', VoiceLibrary::broadcastName(4242));

        // no name: it still gets a readable one
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 77]);
        $this->assertSame('Voice message #77', VoiceLibrary::broadcastName(77));

        $this->deleteJson(route('voice.broadcasts.destroy', 4242))->assertOk();
        $this->deleteJson(route('voice.broadcasts.destroy', 77));
        $this->deleteJson(route('voice.broadcasts.destroy', 1679));
        $this->deleteJson(route('voice.broadcasts.destroy', 1678))->assertOk()->assertJson(['broadcasts' => []]);

        $this->assertSame([], VoiceLibrary::broadcasts(), 'an emptied list stays empty: the old defaults do not come back');
    }

    public function test_a_voice_message_needs_a_numeric_id(): void
    {
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 'abc'])->assertStatus(422);
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 0])->assertStatus(422);
        $this->postJson(route('voice.broadcasts.store'), ['broadcast_id' => 5, 'name' => str_repeat('x', 81)])->assertStatus(422);
    }

    // ── starting a campaign ──────────────────────────────────────────────────

    public function test_a_campaign_starts_without_leaving_the_page_rings_each_number_once_and_is_remembered(): void
    {
        $this->client(['contact' => '01711111111']);
        $this->client(['contact' => '+8801711111111']);   // the same person's number, written differently
        $this->client(['contact' => '01744444444']);
        $this->client(['contact' => '12345']);            // not a mobile number
        $this->client(['contact' => '01733333333', 'status' => 'Expired']);
        $this->callApiAnswers(['campaign_id' => 555, 'total_calls' => 2], 201);

        $res = $this->campaign()->assertOk();

        $res->assertJson(['success' => true, 'campaign_id' => 555, 'count' => 2]);
        $this->assertStringContainsString('2 skipped', $res->json('message'));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://call.test/api/send-broadcast-campaign'
                && $request['numbers'] === ['8801711111111', '8801744444444']
                && $request['broadcast_id'] === 1679
                && $request['sender'] === '9610990410'
                && strpos($request['title'], 'Nov reminder') === 0;
        });

        $history = VoiceLibrary::history();
        $this->assertCount(1, $history);
        $this->assertSame(555, $history[0]['campaign_id']);
        $this->assertSame(2, $history[0]['count']);
        $this->assertSame('Carnival Expiring Tomorrow Audio', $history[0]['broadcast_name']);
        $this->assertSame('Voice Staff', $history[0]['by']);
        $this->assertSame($history, $res->json('history'));
    }

    public function test_the_history_keeps_the_latest_fifteen_newest_first(): void
    {
        $this->client(['contact' => '01711111111']);
        $this->callApiAnswers(['campaign_id' => 1, 'total_calls' => 1], 201);

        for ($i = 1; $i <= 17; $i++) {
            $this->callApiAnswers(['campaign_id' => $i, 'total_calls' => 1], 201);
            $this->campaign()->assertOk();
        }

        $history = VoiceLibrary::history();
        $this->assertCount(15, $history);
        $this->assertSame(17, $history[0]['campaign_id']);
        $this->assertSame(3, $history[14]['campaign_id']);
    }

    public function test_when_the_api_says_no_the_reason_is_shown_and_nothing_is_remembered(): void
    {
        $this->client(['contact' => '01711111111']);
        $this->callApiAnswers(['detail' => 'Broadcast is not approved'], 422);

        $res = $this->campaign()->assertStatus(422);

        $this->assertFalse($res->json('success'));
        $this->assertStringContainsString('Broadcast is not approved', $res->json('message'));
        $this->assertSame([], VoiceLibrary::history());
    }

    public function test_an_unset_api_key_is_explained(): void
    {
        $this->client(['contact' => '01711111111']);
        config(['services.elitcall.key' => '']);
        Http::swap(new HttpFactory());
        Http::fake();

        $res = $this->campaign()->assertStatus(422);

        $this->assertStringContainsString('ELITCALL_API_KEY', $res->json('message'));
        Http::assertNothingSent();
    }

    public function test_a_campaign_with_nobody_valid_to_call_is_refused_before_the_api(): void
    {
        $this->client(['contact' => '12345']);
        Http::swap(new HttpFactory());
        Http::fake();

        $this->campaign()->assertStatus(422)->assertJson(['success' => false]);
        $this->campaign(['client_status' => 'expired'])->assertStatus(422);
        $this->campaign(['client_status' => 'custom', 'custom_contacts' => ''])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_pasted_numbers_work_for_voice_too(): void
    {
        $this->callApiAnswers(['campaign_id' => 9, 'total_calls' => 2], 201);

        $this->campaign(['client_status' => 'custom', 'custom_contacts' => "01711111111\n01811111111, 01711111111"])
            ->assertOk()->assertJson(['count' => 2]);
    }

    public function test_the_old_form_post_still_redirects_and_hands_the_campaign_id_to_the_tracker(): void
    {
        $this->client(['contact' => '01711111111']);
        $this->callApiAnswers(['campaign_id' => 321, 'total_calls' => 1], 201);

        $this->post(route('bulk_voice_campaign'), [
            'broadcast_id' => 1679, 'campaign_title' => 'Old way', 'sender' => '9610990410', 'client_status' => 'active',
        ])->assertRedirect()->assertSessionHas('voice_campaign_id', 321);
    }

    // ── the tracker ──────────────────────────────────────────────────────────

    public function test_the_tracker_passes_the_live_status_through(): void
    {
        $this->callApiAnswers(['campaign' => ['title' => 'Nov', 'status' => 'processing'], 'stats' => ['total_calls' => 2, 'answered_calls' => 1]], 200);

        $this->getJson(route('bulk_voice_campaign.status', 555))
            ->assertOk()->assertJson(['success' => true, 'data' => ['stats' => ['answered_calls' => 1]]]);

        $this->callApiAnswers(['detail' => 'Not found'], 404);
        $this->getJson(route('bulk_voice_campaign.status', 556))->assertStatus(400)->assertJson(['success' => false]);
    }
}

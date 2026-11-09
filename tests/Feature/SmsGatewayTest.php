<?php

namespace Tests\Feature;

use App\Models\SMSLOG;
use App\Models\User;
use App\Services\SmsGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * How the SMS gateway's answers are read. The bug these tests pin down: the gateway answers HTTP 200 with a bare
 * "1007" when it refuses a message (empty SMS balance), and the old helper recorded that as "sent".
 * No test ever calls the real gateway: every answer is faked.
 */
class SmsGatewayTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mram.api_key'   => 'test-key',
            'services.mram.sender_id' => 'TESTSENDER',
            'services.mram.base_url'  => 'https://sms.test',
        ]);

        Cache::forget('sms_balance');
    }

    /** Make the gateway answer with this body (replaces the catch-all fake of the base class). */
    private function gatewayAnswers($body, int $status = 200): void
    {
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => Http::response($body, $status)]);
    }

    private function send($contacts = '01712345678', string $message = 'Hello'): array
    {
        return app(SmsGateway::class)->send($contacts, $message);
    }

    // ── what an answer means ─────────────────────────────────────────────────

    public function test_a_submitted_answer_is_a_success_and_keeps_the_message_id(): void
    {
        $this->gatewayAnswers('SMS SUBMITTED: ID - bw-rdC30022476a12345');

        $result = $this->send();

        $this->assertTrue($result['ok']);
        $this->assertSame('bw-rdC30022476a12345', $result['message_id']);
        $this->assertNull($result['error']);
        $this->assertSame(1, $result['submitted']);
    }

    public function test_a_bare_error_code_is_a_failure_not_a_success(): void
    {
        $this->gatewayAnswers('1007');

        $result = $this->send();

        $this->assertFalse($result['ok'], 'a refusal must never be reported as sent (the local log holds dozens of these)');
        $this->assertSame('balance', $result['kind']);
        $this->assertSame('1007', $result['code']);
        $this->assertTrue($result['systemic'], 'an empty balance affects every message, so a campaign has to stop');
        $this->assertStringContainsString('Not enough SMS balance', $result['error']);
        $this->assertStringContainsString('1007', $result['error'], 'the raw code is always shown too');

        $this->assertFalse(sms('01712345678', 'Hello'), 'the old helper, used all over the panel, is fixed through the same path');
    }

    public function test_codes_come_with_or_without_text_and_unknown_ones_are_still_failures(): void
    {
        $this->gatewayAnswers('1007: Balance Insufficient');
        $this->assertSame('balance', $this->send()['kind']);

        $this->gatewayAnswers('1012');
        $number = $this->send();
        $this->assertSame('number', $number['kind']);
        $this->assertFalse($number['systemic'], 'one bad number must not stop a whole campaign');

        $this->gatewayAnswers('1099');
        $unknown = $this->send();
        $this->assertFalse($unknown['ok']);
        $this->assertSame('unknown', $unknown['kind']);
        $this->assertStringContainsString('1099', $unknown['error']);
    }

    public function test_the_words_error_and_failed_are_still_failures(): void
    {
        $this->gatewayAnswers('Error: something went wrong');
        $this->assertFalse($this->send()['ok']);

        $this->gatewayAnswers('Request failed');
        $this->assertFalse($this->send()['ok']);
    }

    public function test_a_gateway_outage_is_systemic_and_a_lost_answer_is_not_claimed_either_way(): void
    {
        $this->gatewayAnswers('Service Unavailable', 503);
        $down = $this->send();
        $this->assertFalse($down['ok']);
        $this->assertSame('server', $down['kind']);
        $this->assertTrue($down['systemic']);

        Http::swap(new HttpFactory());
        Http::fake(['sms.test/*' => function () {
            throw new ConnectionException('cURL error 28: timed out');
        }]);
        $lost = $this->send();
        $this->assertFalse($lost['ok']);
        $this->assertSame('network', $lost['kind']);
        $this->assertFalse($lost['systemic'], 'it may have been delivered: do not retry blindly');
        $this->assertStringContainsString('may or may not', $lost['error']);
    }

    public function test_an_answer_of_unknown_shape_that_is_not_a_refusal_still_counts_as_sent(): void
    {
        $this->gatewayAnswers('');

        $this->assertTrue($this->send()['ok'], 'as before: only refusals are failures');
    }

    // ── numbers ──────────────────────────────────────────────────────────────

    public function test_numbers_are_normalised_each_is_sent_once_and_bad_ones_are_reported(): void
    {
        $this->gatewayAnswers('SMS SUBMITTED: ID - x');

        $result = $this->send(['01712345678', '+8801712345678', '1712345678', '12345', ' ', '01812345678'], 'Hi');

        $this->assertSame(2, $result['submitted']);
        $this->assertSame(['12345'], $result['invalid']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://sms.test/smsapi'
                && $request['contacts'] === '8801712345678+8801812345678'
                && $request['type'] === 'unicode'
                && $request['senderid'] === 'TESTSENDER'
                && $request['msg'] === 'Hi';
        });
    }

    public function test_nothing_is_sent_when_the_gateway_is_not_set_up_or_there_is_nobody_to_send_to(): void
    {
        $this->gatewayAnswers('SMS SUBMITTED: ID - x');

        config(['services.mram.api_key' => '']);
        $unset = $this->send();
        $this->assertSame('config', $unset['kind']);
        $this->assertTrue($unset['systemic']);

        config(['services.mram.api_key' => 'test-key']);
        $nobody = $this->send('12345');
        $this->assertSame('number', $nobody['kind']);
        $this->assertSame('content', $this->send('01712345678', '   ')['kind']);

        Http::assertNothingSent();
    }

    // ── size of a message ────────────────────────────────────────────────────

    public function test_parts_follow_the_unicode_rule_the_gateway_is_charged_by(): void
    {
        $this->assertSame(1, SmsGateway::parts(str_repeat('a', 70)));
        $this->assertSame(2, SmsGateway::parts(str_repeat('a', 71)), 'English text is sent as unicode too: 70 per part, not 160');
        $this->assertSame(2, SmsGateway::parts(str_repeat('a', 134)));
        $this->assertSame(3, SmsGateway::parts(str_repeat('a', 135)));
        $this->assertSame(1, SmsGateway::parts('আপনার মেয়াদ শেষ'));
        $this->assertSame(2, SmsGateway::length('😀'), 'an emoji is two characters to the phone');
    }

    // ── the log ──────────────────────────────────────────────────────────────

    public function test_the_log_keeps_the_gateways_reason_and_message_id(): void
    {
        $this->actingAs(User::forceCreate(['name' => 'Staff', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('x')]));

        $this->gatewayAnswers('SMS SUBMITTED: ID - abc-1');
        $this->assertTrue(logSms('01712345678', 'Hello', 'unicode', null, 'cn1', 'bill'));

        $this->gatewayAnswers('1007');
        $this->assertFalse(logSms('01712345678', 'Hello again', 'unicode', null, 'cn1', 'bill'));

        $sent   = SMSLOG::where('sms', 'Hello')->firstOrFail();
        $failed = SMSLOG::where('sms', 'Hello again')->firstOrFail();

        $this->assertSame('1', $sent->status);
        $this->assertSame('abc-1', $sent->gateway_message_id);
        $this->assertNull($sent->error_message);

        $this->assertSame('0', $failed->status);
        $this->assertStringContainsString('Not enough SMS balance', $failed->error_message);
        $this->assertSame('1007', $failed->gateway_response['response']);
    }

    // ── balance ──────────────────────────────────────────────────────────────

    public function test_the_balance_is_read_cached_and_a_failed_lookup_is_not_cached(): void
    {
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/miscapi/*' => Http::response('Your Balance is:BDT 1,343.88', 200)]);

        $this->assertSame('1343.88', sms_balance());
        $this->assertSame('1343.88', sms_balance(), 'second call comes from the cache');
        Http::assertSentCount(1);

        Cache::forget('sms_balance');
        Http::swap(new HttpFactory());
        Http::fake(['sms.test/miscapi/*' => Http::response('', 500)]);
        $this->assertSame('N/A', sms_balance());

        Http::swap(new HttpFactory());
        Http::fake(['sms.test/miscapi/*' => Http::response('Your Balance is:BDT 20', 200)]);
        $this->assertSame('20', sms_balance(), 'it recovers as soon as the gateway does');
    }
}

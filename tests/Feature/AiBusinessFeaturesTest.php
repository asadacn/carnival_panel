<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DueBill;
use App\Models\IspSetting;
use App\Models\SMSLOG;
use App\Models\User;
use App\Services\AiClient;
use App\Services\BusinessSnapshot;
use App\Services\ChurnReport;
use App\Services\ReminderTone;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/**
 * Churn tracker, AI reminder tone, dashboard "Ask AI" and the monthly AI summary.
 * The AI call is replaced by FakeAiClient; nothing reaches the network.
 */
class AiBusinessFeaturesTest extends LocalDatabaseTestCase
{
    /** @var FakeAiClient */
    private $ai;

    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'test-key']);
        $this->ai = new FakeAiClient();
        $this->app->instance(AiClient::class, $this->ai);
        IspSetting::clearCache();
    }

    private function user(string $role = 'admin'): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'), 'role' => $role,
        ]);
    }

    private function client(string $name, array $o = []): Client
    {
        self::$seq++;

        return Client::create($o + [
            'name' => $name, 'contact' => '0171500' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT), 'isp_code' => 'carnival',
            'package' => 'Home 10', 'username' => 'ch' . self::$seq . uniqid(), 'address' => 'Mirpur', 'status' => 'Active',
            'billing_type' => 'prepaid', 'expiration' => now()->addDays(20)->toDateString(),
        ]);
    }

    private function bill(Client $client, int $monthsAgo, float $amount = 1000): DueBill
    {
        $d = now()->startOfMonth()->subMonthsNoOverflow($monthsAgo);

        return DueBill::create([
            'client_id' => $client->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d->toDateString(),
            'due_date' => $d->copy()->addDays(10)->toDateString(), 'amount' => $amount, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);
    }

    // ── churn ────────────────────────────────────────────────────────────────

    public function test_churn_groups_clients_and_the_page_lists_them(): void
    {
        $this->client('Active Anis');
        $this->client('Risky Rumi', ['expiration' => now()->addDays(3)->toDateString()]);
        $lapsed = $this->client('Lapsed Lima', ['status' => 'Expired', 'expiration' => now()->subDays(5)->toDateString()]);
        $this->client('Lost Liton', ['status' => 'Expired', 'expiration' => now()->subDays(60)->toDateString()]);
        $this->client('Closed Kamal', ['status' => 'Expired', 'expiration' => now()->subDays(5)->toDateString(), 'closed_at' => now()]);
        $this->bill($lapsed, 0, 1200);

        $s = app(ChurnReport::class)->summary();
        $this->assertSame([2, 1, 1, 1, 1], [$s['active'], $s['lapsed'], $s['lost'], $s['at_risk'], $s['closed_this_month']]);

        $this->actingAs($this->user('admin'));
        $this->get(route('reports.churn'))->assertOk()
            ->assertSee('Lapsed Lima')->assertSee('৳1,200 due')->assertSee('Expired 5 days ago')
            ->assertDontSee('Lost Liton')->assertDontSee('Closed Kamal');
        $this->get(route('reports.churn', ['group' => 'lost']))->assertOk()->assertSee('Lost Liton')->assertDontSee('Lapsed Lima');
        $this->get(route('reports.churn', ['group' => 'at_risk']))->assertOk()->assertSee('Risky Rumi')->assertSee('Expires in 3 days');
    }

    public function test_staff_cannot_open_churn_tone_or_ask(): void
    {
        $this->actingAs($this->user('staff'));
        $this->get(route('reports.churn'))->assertForbidden();
        $this->get(route('reminder-tone.edit'))->assertForbidden();
        $this->postJson(route('dashboard.ask'), ['question' => 'collection koto?'])->assertForbidden();
        $this->assertSame(0, $this->ai->calls);
    }

    // ── snapshot ─────────────────────────────────────────────────────────────

    public function test_the_numbers_sent_to_the_ai_have_no_client_details(): void
    {
        $c = $this->client('Secret Sohel', ['contact' => '01799887766', 'address' => 'House 9, Hidden Road']);
        $this->bill($c, 0, 1500);

        $json = json_encode(app(BusinessSnapshot::class)->forQuestions(), JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('"bills_for_month_amount":1500', $json);
        foreach (['Secret Sohel', '01799887766', 'Hidden Road', $c->username] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
    }

    // ── dashboard ask ────────────────────────────────────────────────────────

    public function test_dashboard_ask_answers_from_the_numbers(): void
    {
        $this->bill($this->client('Paying Polash'), 0, 2500);
        $this->ai->answer = ['answer' => 'এই মাসে বিল হয়েছে ৳2,500।', 'follow_ups' => ['Gotomash?', '', 'Kon ISP?', 'x', 'y']];

        $this->actingAs($this->user('admin'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Ask AI about the business');

        $this->postJson(route('dashboard.ask'), ['question' => 'ei mashe bill koto?'])
            ->assertOk()
            ->assertJson(['ok' => true, 'answer' => 'এই মাসে বিল হয়েছে ৳2,500।', 'follow_ups' => ['Gotomash?', 'Kon ISP?', 'x']]);

        $this->assertStringContainsString('ei mashe bill koto?', $this->ai->lastPrompt);
        $this->assertStringContainsString('"bills_for_month_amount":2500', $this->ai->lastPrompt);
        $this->assertStringNotContainsString('Paying Polash', $this->ai->lastPrompt);
        $this->assertSame('think', $this->ai->lastDepth);
    }

    public function test_dashboard_ask_without_key_or_answer_says_so(): void
    {
        $this->actingAs($this->user('admin'));

        $this->ai->answer = null;
        $this->postJson(route('dashboard.ask'), ['question' => 'collection koto?'])->assertStatus(422)->assertJson(['ok' => false]);
        $this->postJson(route('dashboard.ask'), ['question' => ''])->assertStatus(422);

        config(['services.gemini.api_key' => '']);
        $this->ai->forceOff = true;
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Ask AI about the business');
        $this->postJson(route('dashboard.ask'), ['question' => 'collection koto?'])->assertStatus(422)->assertJsonFragment(['message' => 'AI is switched off (no API key).']);
    }

    // ── reminder tone ────────────────────────────────────────────────────────

    public function test_reminder_tone_is_written_by_ai_saved_and_used_by_bill_count(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get(route('reminder-tone.edit'))->assertOk()->assertSee('Write with AI');

        $this->ai->answer = ['first' => 'বিলটি দিতে ভুলে যাননি তো?', 'second' => 'দুই মাসের বিল বাকি, দ্রুত পরিশোধ করুন।', 'long' => 'তিন মাসের বেশি বাকি, সংযোগ বন্ধ হতে পারে।'];
        $this->postJson(route('reminder-tone.generate'), ['hint' => 'bKash shohoj'])
            ->assertOk()->assertJsonPath('lines.second', 'দুই মাসের বিল বাকি, দ্রুত পরিশোধ করুন।');
        $this->assertStringContainsString('bKash shohoj', $this->ai->lastPrompt);
        $this->assertSame('', app(ReminderTone::class)->line('first'), 'nothing is saved until Save');

        $this->post(route('reminder-tone.update'), ['lines' => array_merge($this->ai->answer, ['second' => ''])])
            ->assertRedirect(route('reminder-tone.edit'));
        IspSetting::clearCache();

        config(['services.mram.api_key' => 'key', 'services.mram.sender_id' => 'sender']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response('OK', 200)]);

        $one = $this->client('One Bill');
        $this->assertTrue($this->bill($one, 0)->sendReminder());
        $sms = SMSLOG::where('client_id', $one->id)->value('sms');
        $this->assertMatchesRegularExpression('/^\X+ One Bill,\R+বিলটি দিতে ভুলে যাননি তো\?\R/u', $sms);

        $two = $this->client('Two Bills');
        $this->bill($two, 1);
        $this->assertTrue($this->bill($two, 0)->sendReminder());
        $lines = preg_split('/\R+/u', SMSLOG::where('client_id', $two->id)->value('sms'));
        $this->assertStringStartsWith('গ্রাহক আইডি', $lines[1], 'empty line = no tone');

        $three = $this->client('Three Bills');
        $this->bill($three, 2);
        $this->bill($three, 1);
        $this->assertTrue($this->bill($three, 0)->sendReminder());
        $this->assertStringContainsString('সংযোগ বন্ধ হতে পারে', SMSLOG::where('client_id', $three->id)->value('sms'));
    }

    public function test_reminder_tone_ai_failure_is_reported(): void
    {
        $this->actingAs($this->user('admin'));
        $this->ai->answer = null;

        $this->postJson(route('reminder-tone.generate'))->assertStatus(422)->assertJson(['ok' => false]);
    }

    // ── monthly summary ──────────────────────────────────────────────────────

    public function test_monthly_summary_is_sent_to_telegram(): void
    {
        config(['services.telegram.bot_token' => 'bot', 'services.telegram.chat_id' => '123']);
        Http::swap(new HttpFactory());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        $this->ai->answer = ['summary' => "📊 অক্টোবর ২০২৬\n💰 কালেকশন ৳1,000"];

        $this->artisan('ai:monthly-summary')->assertExitCode(0);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org') && $r['chat_id'] === '123' && str_contains($r['text'], 'কালেকশন ৳1,000'));
        $this->assertStringContainsString('"month":"' . now()->subMonthNoOverflow()->format('F Y') . '"', $this->ai->lastPrompt);
    }

    public function test_monthly_summary_falls_back_to_plain_numbers(): void
    {
        $this->ai->answer = null;

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('ai:monthly-summary', ['--month' => '2026-10', '--dry-run' => true]));
        $out = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('October 2026 summary', $out);
        $this->assertStringContainsString('plain numbers', $out);

        $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('ai:monthly-summary', ['--month' => 'oct']));
    }
}

/** AiClient with the network call replaced by a canned answer. */
class FakeAiClient extends AiClient
{
    public $answer = null;
    public $calls = 0;
    public $lastPrompt = '';
    public $lastDepth = null;
    public $forceOff = false;

    public function enabled(): bool
    {
        return !$this->forceOff && parent::enabled();
    }

    public function ask(string $system, string $prompt, array $schema, string $purpose, string $depth = 'quick', array $files = []): ?array
    {
        $this->calls++;
        $this->lastPrompt = $prompt;
        $this->lastDepth = $depth;

        return $this->answer;
    }
}

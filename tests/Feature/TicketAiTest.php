<?php

namespace Tests\Feature;

use App\Http\Livewire\TicketManager;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\SMSLOG;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketAi;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/**
 * AI on the ticket screen (App\Services\TicketAi). The Claude call is replaced by a fake,
 * so these tests never reach the network; they check what is sent and what the screen does
 * with the answer, including when the AI is off or fails.
 */
class TicketAiTest extends LocalDatabaseTestCase
{
    /** @var FakeTicketAi */
    private $ai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name' => 'Desk', 'email' => 'ai' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
        ]));

        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'test-key', 'services.anthropic.api_key' => '']);
        $this->ai = new FakeTicketAi();
        $this->app->instance(TicketAi::class, $this->ai);
    }

    private function client(): Client
    {
        return Client::create([
            'name' => 'Rahim Uddin', 'contact' => '01713009999', 'isp_code' => 'carnival', 'package' => 'Home 10',
            'username' => 'ai' . uniqid(), 'address' => 'Mirpur 10', 'status' => 'Active', 'billing_type' => 'prepaid',
        ]);
    }

    public function test_ai_picks_the_complaint_type_and_priority_from_the_details(): void
    {
        $down = ComplainType::create(['name' => 'No internet']);
        ComplainType::create(['name' => 'Slow speed']);
        $this->ai->answer = ['complain_type_id' => $down->id, 'priority' => 'high', 'reason' => 'Red LOS light means the line is down.'];

        $form = Livewire::test(TicketManager::class)->set('showCreateForm', true)
            ->assertSee('AI: pick type')
            ->set('description', 'sokal theke net nai, onu te lal bati jolche')
            ->call('aiSuggest')
            ->assertSet('complain_type_id', (string) $down->id)
            ->assertSet('priority', 'high')
            ->assertSee('AI picked')
            ->assertSee('Red LOS light');

        // what went to the model: the complaint and the type list, never the client's details
        $this->assertStringContainsString('onu te lal bati', $this->ai->lastPrompt);
        $this->assertStringContainsString("{$down->id}: No internet", $this->ai->lastPrompt);
        $this->assertSame([$down->id, $down->id + 1], $this->ai->lastSchema['properties']['complain_type_id']['anyOf'][0]['enum']);

        $form->call('resetForm')->assertSet('aiSuggestion', null);
    }

    public function test_an_unknown_type_from_the_model_is_ignored_and_priority_still_set(): void
    {
        $type = ComplainType::create(['name' => 'No internet']);
        $this->ai->answer = ['complain_type_id' => 99999, 'priority' => 'low', 'reason' => 'Billing question'];

        Livewire::test(TicketManager::class)->set('showCreateForm', true)
            ->set('complain_type_id', (string) $type->id)
            ->set('description', 'bill koto ashbe ei mashe?')
            ->call('aiSuggest')
            ->assertSet('complain_type_id', (string) $type->id)
            ->assertSet('priority', 'low')
            ->assertSee('no matching type');
    }

    public function test_ai_needs_some_details_and_failures_leave_the_form_alone(): void
    {
        ComplainType::create(['name' => 'No internet']);

        Livewire::test(TicketManager::class)->set('showCreateForm', true)
            ->set('description', '')
            ->call('aiSuggest')
            ->assertHasErrors('description');
        $this->assertSame(0, $this->ai->calls, 'no request without details');

        $this->ai->answer = null; // API error / refusal
        Livewire::test(TicketManager::class)->set('showCreateForm', true)
            ->set('description', 'net slow')
            ->set('priority', 'medium')
            ->call('aiSuggest')
            ->assertSet('priority', 'medium')
            ->assertSet('aiSuggestion', null)
            ->assertDispatchedBrowserEvent('tk-toast', fn ($e, $d) => $d['type'] === 'warning');
    }

    public function test_with_no_api_key_the_ai_buttons_are_hidden(): void
    {
        config(['services.gemini.api_key' => '']);
        ComplainType::create(['name' => 'No internet']);

        Livewire::test(TicketManager::class)->set('showCreateForm', true)->assertSee('Details')->assertDontSee('AI: pick type');
        $this->assertNull((new TicketAi())->suggest('net nai', [['id' => 1, 'name' => 'No internet']]));
    }

    public function test_close_sms_is_drafted_from_the_note_and_the_edited_text_is_sent(): void
    {
        config(['services.mram.api_key' => 'key', 'services.mram.sender_id' => 'sender']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response('OK', 200)]);

        $client = $this->client();
        $ticket = new Ticket();
        $ticket->forceFill([
            'client_id' => $client->id, 'complain_type_id' => ComplainType::create(['name' => 'No internet'])->id,
            'description' => 'net nai', 'priority' => 'high', 'status' => 'in_progress', 'opened_at' => now(),
        ])->save();

        $this->ai->answer = ['sms' => "আপনার লাইনের প্যাচ কর্ড বদলে দেওয়া হয়েছে, টিকেট (#{$ticket->id}) সমাধান হয়েছে। ধন্যবাদ।"];
        $list = Livewire::test(TicketManager::class);
        $draft = $list->call('aiCloseSms', $ticket->id, 'patch cord change korsi')->payload['effects']['returns'] ?? null;
        $this->assertStringContainsString('প্যাচ কর্ড', json_encode($draft, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString("Ticket number: {$ticket->id}", $this->ai->lastPrompt);
        $this->assertStringContainsString('patch cord change korsi', $this->ai->lastPrompt);
        $this->assertStringNotContainsString('Rahim', $this->ai->lastPrompt, 'the client name is not sent');
        $this->assertStringNotContainsString('01713009999', $this->ai->lastPrompt, 'the phone is not sent');

        // staff edits the draft and closes: that exact text goes out
        $list->call('closeTicket', $ticket->id, 'patch cord change korsi', "  টিকেট (#{$ticket->id}) সমাধান হয়েছে।\n ধন্যবাদ।  ");
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertSame("টিকেট (#{$ticket->id}) সমাধান হয়েছে। ধন্যবাদ।", SMSLOG::where('client_id', $client->id)->value('sms'));
    }

    public function test_closing_with_an_empty_sms_box_sends_the_standard_text(): void
    {
        config(['services.mram.api_key' => 'key', 'services.mram.sender_id' => 'sender']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response('OK', 200)]);

        $client = $this->client();
        $ticket = new Ticket();
        $ticket->forceFill([
            'client_id' => $client->id, 'complain_type_id' => ComplainType::create(['name' => 'No internet'])->id,
            'description' => 'x', 'priority' => 'medium', 'status' => 'pending', 'opened_at' => now(),
        ])->save();

        Livewire::test(TicketManager::class)->call('closeTicket', $ticket->id, 'done', '   ');

        $this->assertSame("আপনার টিকেট (#{$ticket->id}) সমাধান সম্পন্ন হয়েছে। ধন্যবাদ!", SMSLOG::where('client_id', $client->id)->value('sms'));
        $this->assertSame(0, $this->ai->calls);
    }

    public function test_gemini_request_and_answer(): void
    {
        config(['services.gemini.model' => 'gemini-3.5-flash-lite']);
        Http::swap(new HttpFactory());
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates'    => [['content' => ['parts' => [
                    ['text' => 'thinking…', 'thought' => true],
                    ['text' => '{"complain_type_id": 7, "priority": "high", "reason": "Line is down"}'],
                ]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 20],
            ], 200),
        ]);

        $pick = (new TicketAi())->suggest('net nai', [['id' => 7, 'name' => 'No internet']]);
        $this->assertSame(['complain_type_id' => 7, 'priority' => 'high', 'reason' => 'Line is down'], $pick);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
                && $request->header('x-goog-api-key') === ['test-key']
                && str_contains($body['contents'][0]['parts'][0]['text'], 'net nai')
                && $body['generationConfig']['responseMimeType'] === 'application/json'
                && $body['generationConfig']['responseJsonSchema']['properties']['priority']['enum'] === ['low', 'medium', 'high']
                && $body['generationConfig']['thinkingConfig']['thinkingLevel'] === 'minimal';
        });
    }

    public function test_gemini_errors_and_empty_answers_give_null(): void
    {
        Http::swap(new HttpFactory());
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['error' => ['message' => 'API key not valid']], 400)
            ->push(['candidates' => [['finishReason' => 'SAFETY']]], 200);

        $ai = new TicketAi();
        $this->assertNull($ai->suggest('net nai', [['id' => 7, 'name' => 'No internet']]));
        $this->assertNull($ai->suggest('net nai', [['id' => 7, 'name' => 'No internet']]));
    }

    public function test_close_sms_fixes_a_wrong_ya_phala(): void
    {
        $ai = new FakeTicketAi();
        $ai->answer = ['sms' => "আপনার প্য়াচ কর্ড বদলানো হয়েছে।"];
        $ticket = new Ticket();
        $ticket->id = 5;
        $ticket->setRelation('complainType', new ComplainType(['name' => 'No internet']));

        $this->assertSame('আপনার প্যাচ কর্ড বদলানো হয়েছে।', $ai->closeSms($ticket, 'patch cord'));
    }

    public function test_anthropic_can_still_be_chosen(): void
    {
        config(['services.ai.provider' => 'anthropic', 'services.gemini.api_key' => '', 'services.anthropic.api_key' => 'k']);
        $ai = new TicketAi();
        $this->assertSame('anthropic', $ai->provider());
        $this->assertTrue($ai->enabled());
    }
}

/** TicketAi with the network call replaced by a canned answer. */
class FakeTicketAi extends TicketAi
{
    public $answer = null;
    public $calls = 0;
    public $lastPrompt = '';
    public $lastSchema = [];

    protected function ask(string $system, string $prompt, array $schema, string $purpose): ?array
    {
        $this->calls++;
        $this->lastPrompt = $prompt;
        $this->lastSchema = $schema;

        return $this->answer;
    }
}

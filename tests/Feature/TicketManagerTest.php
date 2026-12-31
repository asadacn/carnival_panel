<?php

namespace Tests\Feature;

use App\Http\Livewire\TechnicianManager;
use App\Http\Livewire\TicketManager;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\SMSLOG;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/**
 * The ticket screen (Livewire): finding, creating, assigning, closing and reopening tickets.
 * Runs on the local scratch database only (see LocalDatabaseTestCase).
 */
class TicketManagerTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    /** @var ComplainType */
    private $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Desk Manager',
            'email'    => 'desk' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));

        $this->type = ComplainType::create(['name' => 'Internet down']);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function client(string $name = null, array $o = []): Client
    {
        self::$seq++;

        return Client::create($o + [
            'name'         => $name ?? 'Client ' . self::$seq,
            'contact'      => '0171300' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'tk' . self::$seq . uniqid(),
            'address'      => 'Mirpur ' . self::$seq,
            'status'       => 'Active',
            'billing_type' => 'prepaid',
        ]);
    }

    private function tech(string $name = null, array $o = []): Technician
    {
        self::$seq++;

        return Technician::create($o + [
            'name'   => $name ?? 'Tech ' . self::$seq,
            'phone'  => '0181400' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
    }

    private function ticket(Client $client, array $o = []): Ticket
    {
        $ticket = new Ticket();
        $ticket->forceFill($o + [
            'client_id'        => $client->id,
            'complain_type_id' => $this->type->id,
            'description'      => 'No internet since morning',
            'priority'         => 'medium',
            'status'           => 'pending',
            'opened_at'        => now(),
        ])->save();

        return $ticket;
    }

    /** Every toast the last action produced. */
    private function toasts($component): array
    {
        return collect(data_get($component->payload, 'effects.dispatches', []))
            ->where('event', 'tk-toast')
            ->pluck('data')
            ->values()
            ->all();
    }

    private function lastToast($component): array
    {
        $toasts = $this->toasts($component);
        $this->assertNotEmpty($toasts, 'the action should have shown a toast');

        return end($toasts);
    }

    /** SMS and Telegram both configured and answering OK. */
    private function messagesDeliver(): void
    {
        config([
            'services.mram.api_key'          => 'key',
            'services.mram.sender_id'        => 'sender',
            'services.telegram.bot_token'    => 'bot-token',
            'services.telegram.group_chat_id' => '-100123',
        ]);

        Http::swap(new HttpFactory());
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
            '*'                  => Http::response('OK', 200),
        ]);
    }

    // ── finding tickets ──────────────────────────────────────────────────────

    public function test_the_default_list_shows_open_tickets_and_the_chips_count_everything(): void
    {
        $tech = $this->tech();
        $this->ticket($this->client('Alpha Pending'));
        $this->ticket($this->client('Beta Progress'), ['status' => 'in_progress', 'technician_id' => $tech->id, 'assigned_at' => now()]);
        $this->ticket($this->client('Gamma Closed'), ['status' => 'closed', 'closed_at' => now(), 'technician_id' => $tech->id]);

        Livewire::test(TicketManager::class)
            ->assertSee('Alpha Pending')
            ->assertSee('Beta Progress')
            ->assertDontSee('Gamma Closed')
            ->assertViewHas('counts', function ($c) {
                return $c['all'] === 3 && $c['active'] === 2 && $c['pending'] === 1 && $c['progress'] === 1
                    && $c['closed'] === 1 && $c['unassigned'] === 1 && $c['overdue'] === 0;
            });
    }

    public function test_the_status_chips_filter_the_list(): void
    {
        $tech = $this->tech();
        $this->ticket($this->client('Pending Pat'));
        $this->ticket($this->client('Progress Pam'), ['status' => 'in_progress', 'technician_id' => $tech->id, 'assigned_at' => now()]);
        $this->ticket($this->client('Closed Cal'), ['status' => 'closed', 'closed_at' => now()]);
        $this->ticket($this->client('Resolved Rex'), ['status' => 'resolved']);

        $list = Livewire::test(TicketManager::class);

        $list->call('setStatus', 'pending')->assertSee('Pending Pat')->assertDontSee('Progress Pam')->assertDontSee('Closed Cal');
        $list->call('setStatus', 'progress')->assertSee('Progress Pam')->assertDontSee('Pending Pat');
        $list->call('setStatus', 'unassigned')->assertSee('Pending Pat')->assertDontSee('Progress Pam');
        // "resolved" counts as closed: it must not disappear from every filter
        $list->call('setStatus', 'closed')->assertSee('Closed Cal')->assertSee('Resolved Rex')->assertDontSee('Pending Pat');
        $list->call('setStatus', 'all')->assertSee('Pending Pat')->assertSee('Closed Cal')->assertSee('Resolved Rex');
    }

    public function test_search_finds_tickets_by_client_name_phone_id_ticket_number_or_text(): void
    {
        $rahim = $this->client('Rahim Uddin', ['contact' => '01799887766', 'username' => 'rahim-77']);
        $karim = $this->client('Karim Mia', ['contact' => '01655443322', 'username' => 'karim-22']);
        $t1 = $this->ticket($rahim, ['description' => 'Router light is red']);
        $t2 = $this->ticket($karim, ['description' => 'Slow speed at night']);

        $list = Livewire::test(TicketManager::class);

        $list->set('q', 'Rahim')->assertSee('Rahim Uddin')->assertDontSee('Karim Mia');
        $list->set('q', '01655443322')->assertSee('Karim Mia')->assertDontSee('Rahim Uddin');
        $list->set('q', 'rahim-77')->assertSee('Rahim Uddin')->assertDontSee('Karim Mia');
        // digits are matched as a ticket number AND inside phone numbers, so only the match itself is certain
        $list->set('q', (string) $t2->id)->assertSee('Karim Mia');
        // tickets are shown as "#12", so typing "#12" must work too
        $list->set('q', '#' . $t2->id)->assertSee('Karim Mia')->assertSee("#{$t2->id}");
        $list->set('q', 'light is red')->assertSee('Rahim Uddin')->assertDontSee('Karim Mia');
        $list->set('q', 'nobody-by-this-name')->assertDontSee('Rahim Uddin')->assertSee('No ticket matches');
    }

    public function test_search_treats_percent_and_underscore_as_plain_text(): void
    {
        $this->ticket($this->client('Plain Person'), ['description' => 'speed 50 mbps']);

        Livewire::test(TicketManager::class)->set('q', '%')->assertDontSee('Plain Person');
    }

    public function test_priority_technician_and_type_filters(): void
    {
        $rafiq = $this->tech('Rafiq');
        $other = ComplainType::create(['name' => 'Cable cut']);

        $this->ticket($this->client('High Hana'), ['priority' => 'high', 'technician_id' => $rafiq->id, 'status' => 'in_progress', 'assigned_at' => now()]);
        $this->ticket($this->client('Low Lia'), ['priority' => 'low']);
        $this->ticket($this->client('Cable Cora'), ['complain_type_id' => $other->id]);

        $list = Livewire::test(TicketManager::class);

        $list->set('priorityFilter', 'high')->assertSee('High Hana')->assertDontSee('Low Lia');
        $list->set('priorityFilter', '')->set('technicianFilter', (string) $rafiq->id)->assertSee('High Hana')->assertDontSee('Low Lia');
        $list->set('technicianFilter', 'none')->assertSee('Low Lia')->assertSee('Cable Cora')->assertDontSee('High Hana');
        $list->set('technicianFilter', '')->set('typeFilter', (string) $other->id)->assertSee('Cable Cora')->assertDontSee('Low Lia');
        $list->call('resetFilters')->assertSet('typeFilter', '')->assertSee('Low Lia')->assertSee('High Hana');
    }

    public function test_sorting_puts_the_most_urgent_and_longest_waiting_first(): void
    {
        $this->ticket($this->client('Low Old'), ['priority' => 'low', 'created_at' => now()->subHours(5)]);
        $this->ticket($this->client('High New'), ['priority' => 'high', 'created_at' => now()->subHour()]);
        $this->ticket($this->client('Medium Mid'), ['priority' => 'medium', 'created_at' => now()->subHours(3)]);
        $this->ticket($this->client('High Older'), ['priority' => 'high', 'created_at' => now()->subHours(2)]);

        $list = Livewire::test(TicketManager::class);

        $list->set('sort', 'priority')->assertSeeInOrder(['High Older', 'High New', 'Medium Mid', 'Low Old']);
        $list->set('sort', 'oldest')->assertSeeInOrder(['Low Old', 'Medium Mid', 'High Older', 'High New']);
        $list->set('sort', 'newest')->assertSeeInOrder(['High New', 'High Older', 'Medium Mid', 'Low Old']);
    }

    public function test_odd_filter_values_from_the_url_fall_back_to_safe_ones(): void
    {
        Livewire::test(TicketManager::class)
            ->set('status', 'hack')->assertSet('status', 'active')
            ->set('sort', 'drop table')->assertSet('sort', 'newest')
            ->set('perPage', 999)->assertSet('perPage', 15)
            ->set('perPage', '25')->assertSet('perPage', 25)
            ->set('priorityFilter', 'urgent!')->assertSet('priorityFilter', '')
            ->set('technicianFilter', '1 OR 1=1')->assertSet('technicianFilter', '')
            ->set('typeFilter', 'abc')->assertSet('typeFilter', '');
    }

    public function test_the_page_size_is_respected(): void
    {
        $client = $this->client();
        foreach (range(1, 12) as $i) {
            $this->ticket($client);
        }

        Livewire::test(TicketManager::class)
            ->set('perPage', 10)
            ->assertViewHas('tickets', function ($p) {
                return $p->count() === 10 && $p->total() === 12;
            });
    }

    public function test_tickets_of_a_deleted_client_still_show(): void
    {
        $gone = $this->client('Deleted Dan');
        $this->ticket($gone);
        $gone->delete(); // soft delete: this used to break the whole page

        Livewire::test(TicketManager::class)
            ->assertSee('Deleted Dan')
            ->assertSee('deleted client')
            ->set('q', 'Deleted Dan')
            ->assertSee('Deleted Dan');
    }

    public function test_a_repeat_client_is_flagged(): void
    {
        $client = $this->client('Again Anna');
        foreach (range(1, 3) as $i) {
            $this->ticket($client);
        }

        Livewire::test(TicketManager::class)->assertSee('3 in 30 days');
    }

    // ── creating tickets ─────────────────────────────────────────────────────

    public function test_the_form_asks_for_a_client_and_a_complain_type(): void
    {
        Livewire::test(TicketManager::class)
            ->set('showCreateForm', true)
            ->call('submitTicket')
            ->assertHasErrors(['selectedClient', 'complain_type_id']);

        $this->assertSame(0, Ticket::count());
    }

    public function test_complain_type_is_a_search_box_that_lists_every_type_and_shows_the_pick(): void
    {
        $other = ComplainType::create(['name' => 'Fiber Cut']);

        Livewire::test(TicketManager::class)
            ->set('showCreateForm', true)
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('data-id="' . $this->type->id . '" data-name="' . e($this->type->name) . '"')
            ->assertSeeHtml('data-id="' . $other->id . '" data-name="Fiber Cut"')
            ->set('complain_type_id', (string) $other->id)
            ->assertSeeHtml('value="Fiber Cut"');
    }

    public function test_client_search_offers_matches_and_typing_again_drops_the_pick(): void
    {
        $rahim = $this->client('Rahim Uddin', ['contact' => '01711223344']);
        $this->ticket($rahim); // an open ticket

        $form = Livewire::test(TicketManager::class)->set('showCreateForm', true);

        // (his open ticket is also in the list below, so look for the dropdown itself)
        $form->set('clientSearch', 'R')->assertDontSeeHtml('class="tk-results"');          // too short to search
        $form->set('clientSearch', 'Rahi')->assertSeeHtml('class="tk-results"')->assertSee('1 open');
        $form->set('clientSearch', 'Zzzz')->assertSee('No client found');
        $form->call('selectClient', $rahim->id)
            ->assertSet('selectedClient', $rahim->id)
            ->assertSet('clientSearch', 'Rahim Uddin')
            ->assertSee('already has 1 open ticket');
        $form->set('clientSearch', 'someone else')->assertSet('selectedClient', null);
    }

    public function test_a_client_with_only_closed_tickets_gets_no_duplicate_warning(): void
    {
        $client = $this->client('Calm Carl');
        $this->ticket($client, ['status' => 'closed', 'closed_at' => now()]);

        Livewire::test(TicketManager::class)
            ->set('showCreateForm', true)
            ->call('selectClient', $client->id)
            ->assertDontSee('already has')
            ->assertSee('1 earlier ticket, none open');
    }

    public function test_creating_a_ticket_records_it_and_warns_when_messages_could_not_be_delivered(): void
    {
        $client = $this->client('Karim Mia');

        $form = Livewire::test(TicketManager::class)
            ->set('showCreateForm', true)
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->set('priority', 'high')
            ->set('description', 'Router light is red')
            ->call('submitTicket')
            ->assertHasNoErrors()
            ->assertSet('showCreateForm', false)
            ->assertSet('selectedClient', null)
            ->assertSet('description', '')
            ->assertSet('priority', 'medium');

        $ticket = Ticket::firstOrFail();
        $this->assertSame('pending', $ticket->status);
        $this->assertSame('high', $ticket->priority);
        $this->assertSame($client->id, $ticket->client_id);
        $this->assertNull($ticket->technician_id);

        $created = TicketTimeline::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('Ticket Created', $created->action);
        $this->assertSame('Desk Manager', $created->performed_by);
        $this->assertSame('Router light is red', $created->note);

        // the client SMS went through logSms(): it is in the SMS log, marked as a ticket message
        $sms = SMSLOG::where('client_id', $client->id)->firstOrFail();
        $this->assertSame('ticket', $sms->message_type);
        $this->assertStringContainsString("#{$ticket->id}", $sms->sms);

        // in this test setup nothing can be delivered, and the screen must say so instead of staying quiet
        $toast = $this->lastToast($form);
        $this->assertSame('warning', $toast['type']);
        $this->assertStringContainsString("Ticket #{$ticket->id} created", $toast['message']);
        $this->assertStringContainsString('SMS', $toast['message']);
        $this->assertStringContainsString('Telegram group is not configured', $toast['message']);

        // the share popup gets everything it needs
        $form->assertDispatchedBrowserEvent('ticket-created', function ($event, $data) use ($ticket, $client) {
            return $data['id'] === $ticket->id && $data['client'] === 'Karim Mia'
                && $data['priority'] === 'High' && $data['type'] === 'Internet down'
                && $data['contact'] === $client->contact;
        });
    }

    public function test_when_everything_is_delivered_the_toast_is_a_plain_success(): void
    {
        $this->messagesDeliver();
        $client = $this->client();

        $form = Livewire::test(TicketManager::class)
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->call('submitTicket');

        $toast = $this->lastToast($form);
        $this->assertSame('success', $toast['type']);
        $this->assertSame(1, SMSLOG::where('client_id', $client->id)->where('status', '1')->count());
        Http::assertSent(function ($request) {
            return strpos($request->url(), 'api.telegram.org') !== false && $request['chat_id'] === '-100123';
        });
    }

    public function test_notifications_can_be_switched_off(): void
    {
        $this->messagesDeliver();
        $client = $this->client();

        $form = Livewire::test(TicketManager::class)
            ->set('send_sms', false)
            ->set('send_telegram', false)
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->call('submitTicket');

        $this->assertSame(0, SMSLOG::count());
        Http::assertNothingSent();
        $this->assertSame('success', $this->lastToast($form)['type']);
        $this->assertSame(1, Ticket::count());
    }

    public function test_a_ticket_can_be_created_and_assigned_in_one_step(): void
    {
        $this->messagesDeliver();
        $client = $this->client();
        $rafiq = $this->tech('Rafiq', ['telegram_id' => '555111']);

        $form = Livewire::test(TicketManager::class)
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->set('priority', 'high')
            ->set('new_technician_id', (string) $rafiq->id)
            ->call('submitTicket')
            ->assertHasNoErrors();

        $ticket = Ticket::firstOrFail();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertSame($rafiq->id, $ticket->technician_id);
        $this->assertNotNull($ticket->assigned_at);
        $this->assertSame(['Ticket Created', 'Assigned'], TicketTimeline::where('ticket_id', $ticket->id)->orderBy('id')->pluck('action')->all());

        // one SMS to the client, and it is the "technician on the way" one, not a second "received" one
        $sms = SMSLOG::where('client_id', $client->id)->get();
        $this->assertCount(1, $sms);
        $this->assertStringContainsString('Rafiq', $sms->first()->sms);

        // Telegram: the team group and the technician
        Http::assertSentCount(3); // 1 SMS + 2 Telegram
        Http::assertSent(function ($request) {
            return strpos($request->url(), 'api.telegram.org') !== false && $request['chat_id'] === '555111';
        });
        $this->assertStringContainsString('Rafiq', $this->lastToast($form)['message']);
        $this->assertSame('success', $this->lastToast($form)['type']);
    }

    public function test_an_inactive_technician_cannot_be_picked_when_creating(): void
    {
        $client = $this->client();
        $off = $this->tech('Gone Gary', ['status' => 'inactive']);

        Livewire::test(TicketManager::class)
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->set('new_technician_id', (string) $off->id)
            ->call('submitTicket')
            ->assertHasErrors('new_technician_id');

        $this->assertSame(0, Ticket::count());
    }

    public function test_a_new_ticket_is_shown_even_if_the_list_was_filtered(): void
    {
        $client = $this->client('Fresh Fiona');

        Livewire::test(TicketManager::class)
            ->set('status', 'closed')
            ->set('q', 'nothing')
            ->call('selectClient', $client->id)
            ->set('complain_type_id', $this->type->id)
            ->call('submitTicket')
            ->assertSet('status', 'active')
            ->assertSet('q', '')
            ->assertSee('Fresh Fiona');
    }

    // ── working on a ticket ──────────────────────────────────────────────────

    public function test_assigning_moves_the_ticket_to_in_progress_and_tells_the_client(): void
    {
        $client = $this->client();
        $ticket = $this->ticket($client, ['priority' => 'high']);
        $rafiq = $this->tech('Rafiq');

        $list = Livewire::test(TicketManager::class)
            ->set("assign.{$ticket->id}", (string) $rafiq->id)
            ->call('assignTechnician', $ticket->id);

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertSame($rafiq->id, $ticket->technician_id);
        $this->assertNotNull($ticket->assigned_at);

        $line = TicketTimeline::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('Assigned', $line->action);
        $this->assertStringContainsString('Rafiq', $line->note);
        $this->assertStringContainsString('ETA: 1 hour', $line->note);

        $sms = SMSLOG::where('client_id', $client->id)->firstOrFail();
        $this->assertStringContainsString('Rafiq', $sms->sms);
        $this->assertStringContainsString($rafiq->phone, $sms->sms);

        $list->assertSet('highlight', $ticket->id);
        $this->assertStringContainsString('assigned to Rafiq', $this->lastToast($list)['message']);
    }

    public function test_a_technician_without_telegram_is_reported(): void
    {
        $this->messagesDeliver();
        $ticket = $this->ticket($this->client());
        $rafiq = $this->tech('Rafiq'); // no telegram_id

        $list = Livewire::test(TicketManager::class)
            ->set("assign.{$ticket->id}", (string) $rafiq->id)
            ->call('assignTechnician', $ticket->id);

        $toast = $this->lastToast($list);
        $this->assertSame('warning', $toast['type']);
        $this->assertStringContainsString('Rafiq has no Telegram ID', $toast['message']);
        $this->assertSame('in_progress', $ticket->fresh()->status);
    }

    public function test_assigning_needs_a_real_active_technician_and_an_open_ticket(): void
    {
        $ticket = $this->ticket($this->client());
        $off = $this->tech('Gone Gary', ['status' => 'inactive']);
        $closed = $this->ticket($this->client(), ['status' => 'closed', 'closed_at' => now()]);
        $on = $this->tech('Active Amy');

        $list = Livewire::test(TicketManager::class);

        $list->call('assignTechnician', $ticket->id);
        $this->assertSame('warning', $this->lastToast($list)['type']);

        $list->set("assign.{$ticket->id}", (string) $off->id)->call('assignTechnician', $ticket->id);
        $this->assertSame('error', $this->lastToast($list)['type']);

        $list->set("assign.{$closed->id}", (string) $on->id)->call('assignTechnician', $closed->id);
        $this->assertStringContainsString('closed', $this->lastToast($list)['message']);

        $this->assertSame('pending', $ticket->fresh()->status);
        $this->assertSame('closed', $closed->fresh()->status);
        $this->assertSame(0, TicketTimeline::count());
    }

    public function test_reassigning_keeps_track_of_who_had_it(): void
    {
        $ticket = $this->ticket($this->client());
        $a = $this->tech('First Fahim');
        $b = $this->tech('Second Sumon');

        $list = Livewire::test(TicketManager::class)
            ->set("assign.{$ticket->id}", (string) $a->id)->call('assignTechnician', $ticket->id)
            ->call('startReassign', $ticket->id)->assertSet("reassigning.{$ticket->id}", true)
            ->set("assign.{$ticket->id}", (string) $b->id)->call('assignTechnician', $ticket->id)
            ->assertSet('reassigning', []);

        $this->assertSame($b->id, $ticket->fresh()->technician_id);
        $last = TicketTimeline::where('ticket_id', $ticket->id)->orderByDesc('id')->first();
        $this->assertSame('Reassigned', $last->action);
        $this->assertStringContainsString('(Previously: First Fahim)', $last->note);

        // picking the same technician again changes nothing
        $before = TicketTimeline::count();
        $list->set("assign.{$ticket->id}", (string) $b->id)->call('assignTechnician', $ticket->id);
        $this->assertSame($before, TicketTimeline::count());
        $this->assertSame('info', $this->lastToast($list)['type']);
    }

    public function test_closing_records_the_time_the_note_and_tells_the_client(): void
    {
        $client = $this->client();
        $tech = $this->tech();
        $ticket = $this->ticket($client, ['status' => 'in_progress', 'technician_id' => $tech->id, 'assigned_at' => now()]);

        $list = Livewire::test(TicketManager::class)->call('closeTicket', $ticket->id, 'Replaced the patch cord');

        $ticket->refresh();
        $this->assertSame('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at, 'closing must record closed_at (analytics reads it)');
        $this->assertNotNull($ticket->resolution_minutes);

        $line = TicketTimeline::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('Closed', $line->action);
        $this->assertSame('Replaced the patch cord', $line->note);

        $this->assertSame(1, SMSLOG::where('client_id', $client->id)->where('message_type', 'ticket')->count());

        // a second click does nothing
        $list->call('closeTicket', $ticket->id, '');
        $this->assertSame('info', $this->lastToast($list)['type']);
        $this->assertSame(1, TicketTimeline::where('ticket_id', $ticket->id)->count());
    }

    public function test_closing_without_a_note_still_says_what_happened(): void
    {
        $ticket = $this->ticket($this->client());

        Livewire::test(TicketManager::class)->set('send_sms', false)->call('closeTicket', $ticket->id);

        $this->assertSame('Status changed from pending to closed.', TicketTimeline::firstOrFail()->note);
        $this->assertSame(0, SMSLOG::count());
    }

    public function test_reopening_puts_the_ticket_back_in_the_active_list(): void
    {
        $tech = $this->tech();
        $withTech = $this->ticket($this->client('Has Tech'), ['status' => 'closed', 'closed_at' => now(), 'technician_id' => $tech->id]);
        $without = $this->ticket($this->client('No Tech'), ['status' => 'closed', 'closed_at' => now()]);

        $list = Livewire::test(TicketManager::class)->assertDontSee('Has Tech');

        $list->call('reopenTicket', $withTech->id)->call('reopenTicket', $without->id)
            ->assertSee('Has Tech')->assertSee('No Tech');

        $withTech->refresh();
        $without->refresh();
        $this->assertSame('in_progress', $withTech->status);
        $this->assertNull($withTech->closed_at);
        $this->assertNotNull($withTech->assigned_at, 'the technician clock restarts');
        $this->assertSame('pending', $without->status);
        $this->assertSame('Reopened', TicketTimeline::where('ticket_id', $without->id)->firstOrFail()->action);

        // reopening an open ticket is a no-op
        $list->call('reopenTicket', $without->id);
        $this->assertSame('info', $this->lastToast($list)['type']);
    }

    public function test_notes_go_to_the_history_and_the_panel_stays_open(): void
    {
        $ticket = $this->ticket($this->client());

        $list = Livewire::test(TicketManager::class)
            ->call('toggleTimeline', $ticket->id)
            ->assertSet("expanded.{$ticket->id}", true)
            ->set("notes.{$ticket->id}", 'Called the client, will visit at 5pm')
            ->call('addNote', $ticket->id)
            ->assertSet("expanded.{$ticket->id}", true)
            ->assertSee('Called the client, will visit at 5pm')
            ->assertSee('Comment Added');

        $this->assertSame('Comment Added', TicketTimeline::firstOrFail()->action);
        $this->assertArrayNotHasKey($ticket->id, $list->get('notes'));

        $list->call('toggleTimeline', $ticket->id)->assertDontSee('Called the client');
    }

    public function test_an_empty_note_is_refused(): void
    {
        $ticket = $this->ticket($this->client());

        $list = Livewire::test(TicketManager::class)->set("notes.{$ticket->id}", '   ')->call('addNote', $ticket->id);

        $this->assertSame('warning', $this->lastToast($list)['type']);
        $this->assertSame(0, TicketTimeline::count());
    }

    public function test_deleting_a_ticket_removes_it_and_its_history(): void
    {
        $ticket = $this->ticket($this->client('Doomed Dave'));
        $ticket->log('Comment Added', 'x');

        $list = Livewire::test(TicketManager::class)->assertSee('Doomed Dave')->call('deleteTicket', $ticket->id);

        $list->assertDontSee('Doomed Dave');
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, TicketTimeline::count());
        $this->assertSame('success', $this->lastToast($list)['type']);
    }

    public function test_acting_on_a_ticket_that_is_gone_does_not_crash(): void
    {
        $list = Livewire::test(TicketManager::class);

        foreach (['closeTicket', 'reopenTicket', 'deleteTicket', 'addNote'] as $action) {
            $list->set('notes.99999', 'hello')->call($action, 99999);
            $this->assertSame('error', $this->lastToast($list)['type'], $action);
        }

        $list->set('assign.99999', '1')->call('assignTechnician', 99999);
        $this->assertSame('error', $this->lastToast($list)['type']);
    }

    // ── overdue and workload ─────────────────────────────────────────────────

    public function test_overdue_tickets_are_flagged_filtered_and_counted(): void
    {
        $tech = $this->tech();
        // high priority is promised within 1 hour: assigned 3 hours ago = 2 hours late
        $late = $this->ticket($this->client('Late Lina'), ['priority' => 'high', 'status' => 'in_progress', 'technician_id' => $tech->id, 'assigned_at' => now()->subHours(3)]);
        // low priority is promised within 2 hours: assigned 30 minutes ago = fine
        $fine = $this->ticket($this->client('Fine Fahad'), ['priority' => 'low', 'status' => 'in_progress', 'technician_id' => $tech->id, 'assigned_at' => now()->subMinutes(30)]);
        // closed tickets are never overdue
        $this->ticket($this->client('Done Dina'), ['priority' => 'high', 'status' => 'closed', 'closed_at' => now(), 'technician_id' => $tech->id, 'assigned_at' => now()->subDays(2)]);

        $this->assertSame(120, $late->fresh()->overdue_minutes);
        $this->assertSame(0, $fine->fresh()->overdue_minutes);
        $this->assertEqualsWithDelta(90, $fine->fresh()->minutes_left, 1);

        Livewire::test(TicketManager::class)
            ->assertSee('Overdue 2h')
            ->assertViewHas('counts', function ($c) {
                return $c['overdue'] === 1;
            })
            ->call('setStatus', 'overdue')
            ->assertSee('Late Lina')
            ->assertDontSee('Fine Fahad')
            ->assertDontSee('Done Dina');
    }

    public function test_the_assign_list_shows_how_busy_each_technician_is(): void
    {
        $busy = $this->tech('Busy Babul');
        $this->tech('Free Faruk');
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'in_progress', 'assigned_at' => now()]);
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'pending']);
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'closed', 'closed_at' => now()]);
        $unassigned = $this->ticket($this->client('Needs Help'));

        Livewire::test(TicketManager::class)
            ->assertSee('Busy Babul — 2 open')
            ->assertSee('Free Faruk — 0 open');
    }

    // ── technicians page and analytics ───────────────────────────────────────

    public function test_a_technician_with_tickets_cannot_be_deleted_only_deactivated(): void
    {
        $withTickets = $this->tech('Has History');
        $without = $this->tech('Brand New');
        $this->ticket($this->client(), ['technician_id' => $withTickets->id, 'status' => 'closed', 'closed_at' => now()]);

        Livewire::test(TechnicianManager::class)
            ->assertSee('Has History')
            ->call('delete', $withTickets->id)
            ->assertSee('cannot be deleted')
            ->call('delete', $without->id);

        $this->assertNotNull(Technician::find($withTickets->id));
        $this->assertNull(Technician::find($without->id));
        $this->assertSame(1, Ticket::where('technician_id', $withTickets->id)->count(), 'the old ticket keeps its technician');
    }

    public function test_the_technician_list_shows_open_and_total_tickets(): void
    {
        $tech = $this->tech('Counted Chan');
        $this->ticket($this->client(), ['technician_id' => $tech->id, 'status' => 'in_progress', 'assigned_at' => now()]);
        $this->ticket($this->client(), ['technician_id' => $tech->id, 'status' => 'closed', 'closed_at' => now()]);

        Livewire::test(TechnicianManager::class)
            ->assertViewHas('technicians', function ($techs) {
                $t = $techs->firstWhere('name', 'Counted Chan');

                return (int) $t->open_tickets === 1 && (int) $t->total_tickets === 2;
            });
    }

    public function test_technicians_page_counts_overdue_and_closed_this_month_and_filters(): void
    {
        $busy = $this->tech('Late Lutfor');
        $idle = $this->tech('Idle Imran', ['status' => 'inactive']);
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'in_progress', 'priority' => 'high', 'assigned_at' => now()->subHours(3)]);
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'closed', 'closed_at' => now()]);
        $this->ticket($this->client(), ['technician_id' => $busy->id, 'status' => 'closed', 'closed_at' => now()->subMonthsNoOverflow(2)]);

        Livewire::test(TechnicianManager::class)
            ->assertViewHas('stats', fn ($s) => $s['active'] === 1 && $s['inactive'] === 1 && $s['overdue'] === 1 && $s['closed'] === 1)
            ->assertViewHas('technicians', function ($techs) {
                $t = $techs->firstWhere('name', 'Late Lutfor');

                return (int) $t->overdue_tickets === 1 && (int) $t->closed_this_month === 1 && (int) $t->total_tickets === 3;
            })
            ->call('setStatusFilter', 'inactive')
            ->assertSee('Idle Imran')->assertDontSee('Late Lutfor')
            ->call('clearFilters')
            ->set('search', 'lutfor')
            ->assertSee('Late Lutfor')->assertDontSee('Idle Imran');
    }

    public function test_technician_form_adds_edits_and_toggles_status(): void
    {
        $lw = Livewire::test(TechnicianManager::class)
            ->call('create')->assertSet('showForm', true)
            ->call('store')->assertHasErrors(['name' => 'required', 'phone' => 'required'])
            ->set('name', 'Form Farid')->set('phone', '01700000999')
            ->call('store')->assertHasNoErrors()->assertSet('showForm', false)->assertSee('Technician added');

        $tech = Technician::where('phone', '01700000999')->firstOrFail();
        $lw->call('edit', $tech->id)->assertSet('isEdit', true)->assertSet('showForm', true)
            ->set('telegram_id', '12345')->call('update')->assertHasNoErrors();
        $this->assertSame('12345', $tech->fresh()->telegram_id);

        $lw->call('toggleStatus', $tech->id);
        $this->assertSame('inactive', $tech->fresh()->status);
        $lw->call('toggleStatus', $tech->id);
        $this->assertSame('active', $tech->fresh()->status);
    }

    public function test_analytics_average_resolution_time_now_works(): void
    {
        $ticket = $this->ticket($this->client(), ['opened_at' => now()->subHours(5)]);

        Livewire::test(TicketManager::class)->set('send_sms', false)->call('closeTicket', $ticket->id);

        $this->get(route('tickets.analytics'))
            ->assertOk()
            ->assertViewHas('avgResolutionHours', function ($hours) {
                return $hours !== null && $hours >= 4.9 && $hours <= 5.1;
            });
    }

    public function test_analytics_falls_back_to_the_last_update_for_tickets_closed_before_closed_at_existed(): void
    {
        $ticket = $this->ticket($this->client(), [
            'status'     => 'closed',
            'opened_at'  => now()->subHours(10),
            'closed_at'  => null,
            'created_at' => now()->subHours(10),
            'updated_at' => now()->subHours(6), // closed 4 hours after it was opened
        ]);

        $this->get(route('tickets.analytics'))
            ->assertOk()
            ->assertViewHas('avgResolutionHours', function ($hours) {
                return $hours >= 3.9 && $hours <= 4.1;
            });
    }

    public function test_the_page_itself_renders_for_a_logged_in_user_and_guests_are_sent_to_login(): void
    {
        $this->get(route('tickets.live'))->assertOk()->assertSee('Ticket Management')->assertSee('livewire');

        auth()->logout();
        $this->get(route('tickets.live'))->assertRedirect(route('login'));
    }

    public function test_opening_a_ticket_from_a_client_row_prefills_the_form(): void
    {
        $client = $this->client('Prefilled Pia');

        $this->get(route('tickets.live', ['client_id' => $client->id, 'client_name' => $client->name]))
            ->assertOk()
            ->assertSee('Prefilled Pia')
            ->assertSee('New ticket');
    }
}

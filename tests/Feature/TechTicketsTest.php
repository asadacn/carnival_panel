<?php

namespace Tests\Feature;

use App\Http\Livewire\TechTickets;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\InventoryItem;
use App\Models\SMSLOG;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Technician accounts: the phone page with only their own tickets. */
class TechTicketsTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    /** @var Technician */
    private $me;

    /** @var Technician */
    private $other;

    /** @var User */
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = Technician::create(['name' => 'Rafiq Hasan', 'phone' => '01711' . random_int(100000, 999999), 'status' => 'active']);
        $this->other = Technician::create(['name' => 'Sumon Ali', 'phone' => '01811' . random_int(100000, 999999), 'status' => 'active']);
        $this->user = User::forceCreate([
            'name' => 'Rafiq', 'email' => 'tech' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass'),
            'role' => 'technician', 'technician_id' => $this->me->id,
        ]);

        config(['services.mram.api_key' => 'key', 'services.mram.sender_id' => 'sender', 'services.gemini.api_key' => '']);
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response('OK', 200)]);
    }

    private function ticket(Technician $tech, array $o = []): Ticket
    {
        self::$seq++;
        $client = Client::create([
            'name' => 'Client ' . self::$seq . ' ' . $tech->name, 'contact' => '0171700' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code' => 'carnival', 'package' => 'Home 10', 'username' => 'tt' . self::$seq . uniqid(), 'address' => 'Mirpur 10',
            'gps_location' => '23.8069,90.3687', 'status' => 'Active', 'billing_type' => 'prepaid',
        ]);
        $t = new Ticket();
        $t->forceFill($o + [
            'client_id' => $client->id, 'complain_type_id' => ComplainType::firstOrCreate(['name' => 'No internet'])->id,
            'description' => 'net nai', 'priority' => 'high', 'status' => 'in_progress', 'technician_id' => $tech->id,
            'assigned_at' => now()->subMinutes(20), 'opened_at' => now()->subMinutes(30),
        ])->save();

        return $t->fresh('client');
    }

    public function test_a_technician_lands_on_my_tickets_and_sees_only_their_own(): void
    {
        $mine = $this->ticket($this->me);
        $theirs = $this->ticket($this->other);
        $this->ticket($this->me, ['status' => 'closed', 'closed_at' => now()->subDays(2)]);

        $this->actingAs($this->user);
        $this->get(route('dashboard'))->assertRedirect(route('tech.tickets'));
        $this->get(route('tickets.live'))->assertForbidden();
        $this->get(route('clients.index'))->assertForbidden();

        $this->get(route('tech.tickets'))->assertOk()
            ->assertSee('Hi, Rafiq')
            ->assertSee($mine->client->name)
            ->assertDontSee($theirs->client->name)
            ->assertSee('google.com/maps/search/?api=1&amp;query=23.8069,90.3687', false)
            ->assertSee('My Tickets')
            ->assertDontSee('id="navSearchInput"', false);
    }

    public function test_office_roles_cannot_open_my_tickets(): void
    {
        $staff = User::forceCreate(['name' => 'Desk', 'email' => 'desk' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff']);
        $this->actingAs($staff)->get(route('tech.tickets'))->assertForbidden();
    }

    public function test_an_unlinked_technician_account_is_told_what_to_do(): void
    {
        $this->user->forceFill(['technician_id' => null])->save();
        $this->actingAs($this->user)->get(route('tech.tickets'))->assertOk()->assertSee('not linked to a technician');
    }

    public function test_close_note_and_supplies_on_my_ticket(): void
    {
        $t = $this->ticket($this->me);
        $item = InventoryItem::create(['name' => 'Patch cord', 'category' => 'connector', 'unit' => 'pcs', 'low_stock_at' => 2]);
        app(InventoryService::class)->stockIn($item, 10);
        $this->actingAs($this->user);

        $page = Livewire::test(TechTickets::class)
            ->call('arrived', $t->id)
            ->set("note.{$t->id}", 'fiber thik ache, patch cord kharap')
            ->call('addNote', $t->id)
            ->set("supplyItem.{$t->id}", $item->id)->set("supplyQty.{$t->id}", '1')
            ->call('useSupply', $t->id)
            ->assertSee('1 pcs Patch cord');

        $this->assertSame(9.0, (float) $item->fresh()->stock);
        $this->assertSame(['Technician arrived', 'Comment Added', 'Supplies used'],
            TicketTimeline::where('ticket_id', $t->id)->orderBy('id')->pluck('action')->all());

        // a note is needed to close
        $page->call('openPanel', $t->id, 'close')->call('close', $t->id)->assertHasErrors("closeNote.{$t->id}");
        $this->assertSame('in_progress', $t->fresh()->status);

        $page->set("closeNote.{$t->id}", 'patch cord bodlaisi')
            ->set("closeSms.{$t->id}", 'আপনার লাইন ঠিক করা হয়েছে। ধন্যবাদ।')
            ->call('close', $t->id)
            ->set('tab', 'done')
            ->assertSee($t->client->name);

        $this->assertSame('closed', $t->fresh()->status);
        $this->assertNotNull($t->fresh()->closed_at);
        $this->assertSame('patch cord bodlaisi', TicketTimeline::where('ticket_id', $t->id)->where('action', 'Closed')->value('note'));
        $this->assertSame('আপনার লাইন ঠিক করা হয়েছে। ধন্যবাদ।', SMSLOG::where('client_id', $t->client_id)->value('sms'));
    }

    public function test_closing_without_sms(): void
    {
        $t = $this->ticket($this->me);
        $this->actingAs($this->user);

        Livewire::test(TechTickets::class)
            ->call('openPanel', $t->id, 'close')
            ->set("sendSms.{$t->id}", false)
            ->set("closeNote.{$t->id}", 'done')
            ->call('close', $t->id);

        $this->assertSame('closed', $t->fresh()->status);
        $this->assertSame(0, SMSLOG::where('client_id', $t->client_id)->count());
    }

    public function test_someone_elses_ticket_cannot_be_touched(): void
    {
        $theirs = $this->ticket($this->other);
        $item = InventoryItem::create(['name' => 'Connector', 'category' => 'connector', 'unit' => 'pcs']);
        app(InventoryService::class)->stockIn($item, 5);
        $this->actingAs($this->user);

        Livewire::test(TechTickets::class)
            ->call('arrived', $theirs->id)
            ->set("note.{$theirs->id}", 'hello')->call('addNote', $theirs->id)
            ->set("supplyItem.{$theirs->id}", $item->id)->set("supplyQty.{$theirs->id}", '2')->call('useSupply', $theirs->id)
            ->set("closeNote.{$theirs->id}", 'closing it')->call('close', $theirs->id)
            ->assertDispatchedBrowserEvent('mt-toast', fn ($e, $d) => $d['type'] === 'error');

        $this->assertSame('in_progress', $theirs->fresh()->status);
        $this->assertSame(0, TicketTimeline::where('ticket_id', $theirs->id)->count());
        $this->assertSame(5.0, (float) $item->fresh()->stock);
    }

    public function test_users_page_links_a_technician_account(): void
    {
        $admin = User::forceCreate(['name' => 'Boss', 'email' => 'boss' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('users.index'))->assertOk()->assertSee('Which technician is this?')->assertSee('Sumon Ali');

        $this->post(route('users.store'), [
            'name' => 'Sumon', 'email' => 'sumon@example.test', 'role' => 'technician', 'password' => 'long-password-1',
        ])->assertSessionHasErrors('technician_id');

        $this->post(route('users.store'), [
            'name' => 'Sumon', 'email' => 'sumon@example.test', 'role' => 'technician', 'technician_id' => $this->other->id, 'password' => 'long-password-1',
        ])->assertSessionHasNoErrors();
        $sumon = User::where('email', 'sumon@example.test')->firstOrFail();
        $this->assertSame($this->other->id, (int) $sumon->technician_id);

        // another role drops the link
        $this->put(route('users.update', $sumon->id), ['name' => 'Sumon', 'email' => 'sumon@example.test', 'role' => 'staff'])->assertSessionHasNoErrors();
        $this->assertNull($sumon->fresh()->technician_id);
    }
}

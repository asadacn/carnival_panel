<?php

namespace Tests\Feature;

use App\Http\Livewire\TicketManager;
use App\Models\Client;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\InventoryService;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

class InventoryAndNewConnectionTest extends LocalDatabaseTestCase
{
    private function user(string $role = 'admin'): User
    {
        return User::forceCreate(['name' => ucfirst($role) . ' User', 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function item(array $o = []): InventoryItem
    {
        return InventoryItem::create($o + ['name' => 'Drop cable ' . uniqid(), 'category' => 'cable', 'unit' => 'meter', 'low_stock_at' => 50]);
    }

    private function client(array $o = []): Client
    {
        return Client::create($o + ['name' => 'Rahim', 'contact' => '01711111111', 'isp_code' => 'carnival', 'username' => 'u' . uniqid(), 'status' => 'Active', 'address' => 'Bazar']);
    }

    // ── inventory ─────────────────────────────────────────────────────────────

    public function test_stock_moves_keep_a_ledger_and_refuse_more_than_in_stock()
    {
        $this->actingAs($this->user());
        $svc = app(InventoryService::class);
        $item = $this->item();
        $ticket = Ticket::create(['client_id' => $this->client()->id, 'description' => '', 'priority' => 'medium', 'status' => 'pending']);

        $svc->stockIn($item, 100, 12.5, 'bought');
        $use = $svc->useOnTicket($ticket, $item, 30);
        $this->assertSame(70.0, $item->fresh()->stock);
        $this->assertSame(-30.0, $use->quantity);
        $this->assertSame($ticket->client_id, $use->client_id);
        $this->assertSame(12.5, $item->fresh()->unit_cost);

        try {
            $svc->useOnTicket($ticket, $item, 71);
            $this->fail('should refuse');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Only 70 meter', $e->getMessage());
        }
        $this->assertSame(70.0, $item->fresh()->stock);

        $svc->returnUse($use);
        $this->assertSame(100.0, $item->fresh()->stock);
        $this->expectException(\RuntimeException::class);
        $svc->returnUse($use); // only once
    }

    public function test_count_correction_and_low_stock()
    {
        $this->actingAs($this->user());
        $svc = app(InventoryService::class);
        $item = $this->item();
        $svc->stockIn($item, 100);

        $m = $svc->adjustTo($item, 40, 'monthly count');
        $this->assertSame(-60.0, $m->quantity);
        $this->assertTrue($item->fresh()->isLow());
        $this->assertNull($svc->adjustTo($item->fresh(), 40));
        $this->assertSame(2, InventoryMovement::where('inventory_item_id', $item->id)->count()); // stock in + one correction
    }

    public function test_stock_in_value_goes_to_investments_when_ticked()
    {
        $this->actingAs($this->user('manager'));
        \Illuminate\Support\Facades\DB::table('investments')->delete();
        $cable = $this->item(['name' => 'Drop cable 2 core', 'unit_cost' => 11]);

        // ticked: 300 m × ৳12 = ৳3,600 as a "Fiber" investment
        $this->post(route('inventory.stock-in', $cable->id), ['quantity' => 300, 'unit_cost' => 12, 'note' => 'from Bogura', 'add_investment' => 1])
            ->assertSessionHas('inventory_ok');
        $inv = \App\Models\Investment::firstOrFail();
        $this->assertSame(3600, $inv->amount);
        $this->assertSame('Fiber', $inv->type);
        $this->assertSame('300 meter Drop cable 2 core', $inv->purpose);
        $this->assertStringStartsWith('[inventory:', $inv->description);

        // not ticked: stock only
        $this->post(route('inventory.stock-in', $cable->id), ['quantity' => 50, 'unit_cost' => 12]);
        $this->assertSame(1, \App\Models\Investment::count());
        $this->assertSame(350.0, $cable->fresh()->stock);

        // ticked without a price: the item's last price is used
        $onu = $this->item(['name' => 'ONU', 'category' => 'onu', 'unit' => 'pcs', 'unit_cost' => 1500]);
        $this->post(route('inventory.stock-in', $onu->id), ['quantity' => 2, 'add_investment' => 1]);
        $this->assertSame(3000, \App\Models\Investment::where('type', 'Hardware')->value('amount'));

        // ticked, no price anywhere: refused, nothing changes
        $x = $this->item(['name' => 'Free gift', 'category' => 'other', 'unit' => 'pcs']);
        $this->post(route('inventory.stock-in', $x->id), ['quantity' => 2, 'add_investment' => 1])->assertSessionHasErrorsIn('in', 'unit_cost');
        $this->assertSame(0.0, $x->fresh()->stock);

        // opening stock only when ticked
        $this->post(route('inventory.store'), ['name' => 'Splitter 1x8', 'category' => 'splitter', 'unit' => 'pcs', 'opening_stock' => 4, 'unit_cost' => 250, 'form' => 'create']);
        $this->assertSame(0, \App\Models\Investment::where('type', 'Splitter/TJ')->count());
        $this->post(route('inventory.store'), ['name' => 'Splitter 1x4', 'category' => 'splitter', 'unit' => 'pcs', 'opening_stock' => 4, 'unit_cost' => 200, 'add_investment' => 1, 'form' => 'create']);
        $this->assertSame(800, \App\Models\Investment::where('type', 'Splitter/TJ')->value('amount'));

        $this->get(route('inventory.show', $cable->id))->assertOk()->assertSee('৳3,600 in Investments (Fiber)');
    }

    public function test_inventory_pages_for_managers_only()
    {
        $this->actingAs($this->user('manager'));
        $this->post(route('inventory.store'), ['name' => 'ONU BDCOM', 'category' => 'onu', 'unit' => 'pcs', 'opening_stock' => 10, 'unit_cost' => 1500, 'form' => 'create'])
            ->assertRedirect(route('inventory.index'));
        $onu = InventoryItem::where('name', 'ONU BDCOM')->firstOrFail();
        $this->assertSame(10.0, $onu->stock);

        $this->post(route('inventory.stock-in', $onu->id), ['quantity' => 5])->assertSessionHas('inventory_ok');
        $this->post(route('inventory.adjust', $onu->id), ['counted' => 14, 'note' => 'one broken'])->assertSessionHas('inventory_ok');
        $this->assertSame(14.0, $onu->fresh()->stock);

        $this->get(route('inventory.index'))->assertOk()->assertSee('ONU BDCOM')->assertSee('Latest movements');
        $this->get(route('inventory.show', $onu->id))->assertOk()->assertSee('one broken');

        $this->actingAs($this->user('staff'));
        $this->get(route('inventory.index'))->assertStatus(403);
        $this->post(route('inventory.stock-in', $onu->id), ['quantity' => 5])->assertStatus(403);
    }

    public function test_inventory_item_can_be_edited_without_changing_stock()
    {
        $this->actingAs($this->user('manager'));
        $item = $this->item(['name' => 'Original item']);
        app(InventoryService::class)->stockIn($item, 12);

        $this->post(route('inventory.update', $item->id), [
            '_method' => 'PUT',
            'name' => 'Updated item',
            'category' => 'router',
            'unit' => 'pcs',
            'low_stock_at' => 4,
            'unit_cost' => 250,
            'sku' => 'RT-01',
            'note' => 'Updated note',
            'form' => 'edit:' . $item->id,
        ])->assertRedirect(route('inventory.index'))->assertSessionHas('inventory_ok');

        $item->refresh();
        $this->assertSame('Updated item', $item->name);
        $this->assertSame('router', $item->category);
        $this->assertSame('pcs', $item->unit);
        $this->assertSame(12.0, $item->stock);
        $this->assertSame(4.0, $item->low_stock_at);
        $this->assertSame(250.0, $item->unit_cost);
        $this->assertSame('RT-01', $item->sku);
        $this->assertSame('Updated note', $item->note);
    }

    public function test_ticket_screen_uses_and_returns_supplies()
    {
        $this->actingAs($this->user('staff'));
        $item = $this->item(['name' => 'Patch cord']);
        app(InventoryService::class)->stockIn($item, 10);
        $ticket = Ticket::create(['client_id' => $this->client()->id, 'description' => 'no link', 'priority' => 'medium', 'status' => 'pending']);

        Livewire::test(TicketManager::class)
            ->call('toggleSupplies', $ticket->id)
            ->assertSee('Patch cord')
            ->set("supplyItem.{$ticket->id}", $item->id)
            ->set("supplyQty.{$ticket->id}", '2')
            ->call('useSupply', $ticket->id)
            ->assertDispatchedBrowserEvent('tk-toast');

        $this->assertSame(8.0, $item->fresh()->stock);
        $this->assertTrue(TicketTimeline::where('ticket_id', $ticket->id)->where('action', 'Supplies used')->exists());

        $use = InventoryMovement::where('ticket_id', $ticket->id)->where('type', 'used')->firstOrFail();
        Livewire::test(TicketManager::class)->call('returnSupply', $use->id);
        $this->assertSame(10.0, $item->fresh()->stock);

        // more than in stock: nothing taken
        Livewire::test(TicketManager::class)
            ->set("supplyItem.{$ticket->id}", $item->id)->set("supplyQty.{$ticket->id}", '50')->call('useSupply', $ticket->id);
        $this->assertSame(10.0, $item->fresh()->stock);
    }

    // ── new connection ────────────────────────────────────────────────────────

    public function test_new_connection_ticket_creates_a_pending_client_without_an_id()
    {
        $this->actingAs($this->user('staff'));

        foreach (['Karim', 'Selim'] as $name) {
            Livewire::test(TicketManager::class)
                ->set('showCreateForm', true)
                ->set('ticketKind', 'new_connection')
                ->set('nc_name', $name)
                ->set('nc_contact', '0171-2345678')
                ->set('nc_address', 'Paschim Bazar')
                ->set('nc_isp', 'carnival')
                ->set('description', 'wants 20 Mbps')
                ->call('submitTicket')
                ->assertHasNoErrors();
        }

        $karim = Client::where('name', 'Karim')->firstOrFail();
        $this->assertSame('Pending', $karim->status);
        $this->assertNull($karim->username);
        $this->assertSame('01712345678', $karim->contact);
        $ticket = Ticket::where('client_id', $karim->id)->firstOrFail();
        $this->assertTrue($ticket->isNewConnection());
        $this->assertNull($ticket->complain_type_id);
        $this->assertSame(2, Client::pending()->whereNull('username')->count(), 'two pending clients without an ID are fine');

        // the card asks for the ID
        Livewire::test(TicketManager::class)->assertSee('Customer ID pending')->assertSee('New connection');
    }

    public function test_customer_id_then_close_makes_the_client_active()
    {
        $this->actingAs($this->user('staff'));
        $taken = $this->client(['username' => 'CAR-100']);
        $client = Client::create(['name' => 'Nasrin', 'contact' => '01722222222', 'isp_code' => 'carnival', 'username' => '', 'status' => 'Pending']);
        $this->assertNull($client->fresh()->username);
        $ticket = Ticket::create(['client_id' => $client->id, 'kind' => 'new_connection', 'description' => '', 'priority' => 'medium', 'status' => 'pending']);

        // duplicate refused
        Livewire::test(TicketManager::class)->set("customerId.{$ticket->id}", 'CAR-100')->call('saveCustomerId', $ticket->id);
        $this->assertNull($client->fresh()->username);

        Livewire::test(TicketManager::class)->set("customerId.{$ticket->id}", 'CAR-200')->call('saveCustomerId', $ticket->id);
        $this->assertSame('CAR-200', $client->fresh()->username);
        $this->assertSame('Pending', $client->fresh()->status, 'still being installed');

        Livewire::test(TicketManager::class)->call('closeTicket', $ticket->id, 'installed');
        $this->assertSame('Active', $client->fresh()->status);
    }

    public function test_closing_first_then_adding_the_id_from_the_profile_activates()
    {
        $this->actingAs($this->user('staff'));
        $client = Client::create(['name' => 'Rafiq', 'contact' => '01733333333', 'isp_code' => 'carnival', 'status' => 'Pending']);
        $ticket = Ticket::create(['client_id' => $client->id, 'kind' => 'new_connection', 'description' => '', 'priority' => 'medium', 'status' => 'pending']);

        Livewire::test(TicketManager::class)->call('closeTicket', $ticket->id);
        $this->assertSame('Pending', $client->fresh()->status, 'no ID yet');

        $this->postJson(route('clients.customer-id', $client->id), ['username' => 'CAR-300'])
            ->assertOk()->assertJson(['success' => true, 'status' => 'Active']);
        $this->get(route('clients.show', $client->id))->assertOk();
    }

    public function test_taken_id_with_the_same_phone_merges_the_new_connection_into_that_client()
    {
        $this->actingAs($this->user('staff'));
        $old = $this->client(['name' => 'Nirob Mia', 'username' => '1357354', 'contact' => '+8801745359930', 'address' => null, 'status' => 'Active']);
        $new = Client::create(['name' => 'Nirob Mia', 'contact' => '01745359930', 'isp_code' => 'carnival', 'status' => 'Pending', 'address' => 'Go-Hati road', 'package' => '60 Mbps']);
        $ticket = Ticket::create(['client_id' => $new->id, 'kind' => 'new_connection', 'description' => '', 'priority' => 'medium', 'status' => 'pending']);
        $item = $this->item();
        app(InventoryService::class)->stockIn($item, 100);
        app(InventoryService::class)->useOnTicket($ticket, $item, 25);

        $this->post(route('clients.customer-id', $new->id), ['username' => '1357354'])
            ->assertRedirect(route('clients.show', $old->id))
            ->assertSessionHas('customer_id_ok');

        $this->assertSoftDeleted('clients', ['id' => $new->id]);
        $this->assertSame($old->id, $ticket->fresh()->client_id);
        $this->assertSame($old->id, InventoryMovement::where('ticket_id', $ticket->id)->value('client_id'));
        $old->refresh();
        $this->assertSame('Go-Hati road', $old->address, 'empty fields are filled from the new record');
        $this->assertSame('Active', $old->status);
        $this->assertStringContainsString('merged here', $old->comment);

        // merged into an Expired client: closing the install ticket makes it Active
        $old->forceFill(['status' => 'Expired'])->save();
        Livewire::test(TicketManager::class)->call('closeTicket', $ticket->id);
        $this->assertSame('Active', $old->fresh()->status);
    }

    public function test_taken_id_with_another_phone_is_refused_with_the_owner_named()
    {
        $this->actingAs($this->user('staff'));
        $this->client(['name' => 'Karim', 'username' => 'CAR-9', 'contact' => '01811111111']);
        $new = Client::create(['name' => 'Selim', 'contact' => '01922222222', 'isp_code' => 'carnival', 'status' => 'Pending']);
        $ticket = Ticket::create(['client_id' => $new->id, 'kind' => 'new_connection', 'description' => '', 'priority' => 'medium', 'status' => 'pending']);

        $this->from(route('clients.show', $new->id))->post(route('clients.customer-id', $new->id), ['username' => 'CAR-9'])
            ->assertSessionHasErrorsIn('customerId', 'username');
        $this->assertNull($new->fresh()->username);
        $this->assertFalse($new->fresh()->trashed());

        // ticket card: same rule
        Livewire::test(TicketManager::class)->set("customerId.{$ticket->id}", 'CAR-9')->call('saveCustomerId', $ticket->id);
        $this->assertFalse($new->fresh()->trashed());

        // same phone on the ticket card: merged
        $new->forceFill(['contact' => '01811-111111'])->save();
        Livewire::test(TicketManager::class)->set("customerId.{$ticket->id}", 'CAR-9')->call('saveCustomerId', $ticket->id);
        $this->assertTrue($new->fresh()->trashed());
        $this->assertSame(Client::where('username', 'CAR-9')->value('id'), $ticket->fresh()->client_id);
    }

    public function test_client_form_accepts_the_status_it_offers()
    {
        $this->actingAs($this->user('admin'));
        \Illuminate\Support\Facades\DB::table('isps')->updateOrInsert(['isp_code' => 'carnival'], ['isp_name' => 'Carnival', 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('clients.store'), [
            'name' => 'Form Client', 'username' => 'form-' . uniqid(), 'password' => 'secret12', 'isp_code' => 'carnival',
            'onu_owner' => 'client', 'cable_owner' => 'company', 'billing_type' => 'prepaid', 'status' => 'Active',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Active', Client::where('name', 'Form Client')->value('status'));
    }
}

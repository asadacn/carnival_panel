<?php

namespace Tests\Feature;

use App\Models\CardSeller;
use App\Models\HotspotZone;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class HotspotZoneListTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('hotspot_zones')->delete();
        DB::table('card_sellers')->delete();
        $this->actingAs(User::forceCreate(['name' => 'Admin', 'email' => 'zn' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'admin']));
    }

    public function test_the_list_shows_every_zone_field()
    {
        $seller = CardSeller::create(['name' => 'Karim Store', 'contact' => '01799999999', 'store_title' => 'Karim Telecom', 'address' => 'Bazar']);
        HotspotZone::create([
            'zone_id' => 'Z-07', 'zone_title' => 'Paschim Bazar Gate', 'status' => 'Enable',
            'device_brand' => 'TP-Link', 'device_mac' => 'AA:BB:CC:DD:EE:01', 'device_serial' => 'SN-777',
            'onu_brand' => 'BDCOM', 'onu_mac' => 'AA:BB:CC:DD:EE:02', 'card_seller' => (string) $seller->id,
            'has_ups' => 1, 'usp_model' => 'Mini UPS 12V', 'usp_adapter' => '12V 2A', 'gps_location' => '24.89, 89.95',
        ]);
        HotspotZone::create(['zone_id' => 'Z-08', 'zone_title' => 'School <b>Road</b>', 'status' => 'Disable']);

        $this->get(route('hotspotZones.index'))
            ->assertOk()
            ->assertSee('Paschim Bazar Gate')
            ->assertSee('AA:BB:CC:DD:EE:01')     // router MAC
            ->assertSee('SN-777')                // router serial
            ->assertSee('Karim Store')           // seller name, not the id
            ->assertSee('01799999999')
            ->assertSee('Mini UPS 12V')
            ->assertSee('12V 2A')
            ->assertSee('google.com/maps', false)
            ->assertSee('School &lt;b&gt;Road&lt;/b&gt;', false)   // escaped
            ->assertSee('Missing: router MAC, router serial, ONU MAC, card seller, GPS');
    }

    public function test_zone_and_client_forms_offer_get_my_location()
    {
        $this->get(route('hotspotZones.create'))->assertOk()->assertSee('data-gps-fetch', false)->assertSee('name="gps_location"', false);

        $z = HotspotZone::create(['zone_id' => 'Z-5', 'zone_title' => 'B', 'status' => 'Enable', 'gps_location' => '24.111111, 89.222222']);
        $this->get(route('hotspotZones.edit', $z->id))->assertOk()->assertSee('value="24.111111, 89.222222"', false)->assertSee('data-gps-fetch', false);
    }

    public function test_card_sellers_live_under_hotspot_not_in_the_main_menu()
    {
        $sellers = route('cardSellers.index');

        // main sidebar no longer has its own Card sellers item
        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="' . $sellers . '"', false);

        // it is a tab in the Hotspot tab bar, active on the card sellers page
        $this->get($sellers)->assertOk()
            ->assertSee('hs-nav', false)
            ->assertSee('Card sellers');
        $this->get(route('hotspotZones.index'))->assertOk()->assertSee('href="' . $sellers . '"', false);
    }

    public function test_has_ups_from_the_old_form_values_saves_as_a_number()
    {
        $z = HotspotZone::create(['zone_id' => 'Z-1', 'zone_title' => 'A', 'status' => 'Enable', 'has_ups' => 'Enable']);
        $this->assertSame(1, (int) DB::table('hotspot_zones')->where('id', $z->id)->value('has_ups'));
        $this->assertTrue($z->fresh()->hasUps());

        $z->update(['has_ups' => 'Disable']);
        $this->assertFalse($z->fresh()->hasUps());
    }

    public function test_saving_the_form_keeps_ups_model_and_stamps_gps_time()
    {
        $this->post(route('hotspotZones.store'), [
            'zone_id' => 'Z-9', 'zone_title' => 'Kacha Bazar', 'status' => 'Enable',
            'has_ups' => '1', 'usp_model' => 'APC 600', 'gps_location' => '24.9, 89.9',
        ])->assertRedirect(route('hotspotZones.index'));

        $z = HotspotZone::where('zone_id', 'Z-9')->firstOrFail();
        $this->assertSame('APC 600', $z->usp_model);
        $this->assertTrue($z->hasUps());
        $this->assertNotNull($z->gps_updated_at);

        $stamp = $z->gps_updated_at;
        $this->put(route('hotspotZones.update', $z->id), [
            'zone_id' => 'Z-9', 'zone_title' => 'Kacha Bazar North', 'status' => 'Enable', 'has_ups' => '0', 'gps_location' => '24.9, 89.9',
        ]);
        $z->refresh();
        $this->assertSame('Kacha Bazar North', $z->zone_title);
        $this->assertFalse($z->hasUps());
        $this->assertEquals($stamp, $z->gps_updated_at, 'same GPS text keeps its time');
    }
}

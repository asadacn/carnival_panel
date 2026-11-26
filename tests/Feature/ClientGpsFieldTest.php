<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class ClientGpsFieldTest extends LocalDatabaseTestCase
{
    public function test_client_form_has_the_gps_field_with_get_my_location()
    {
        $this->actingAs(User::forceCreate(['name' => 'A', 'email' => 'g' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'staff']));

        $this->get(route('clients.create'))
            ->assertOk()
            ->assertSee('name="gps_location"', false)
            ->assertSee('data-gps-fetch', false);

        $id = DB::table('clients')->insertGetId([
            'name' => 'Rahim', 'username' => 'rahim-gps', 'contact' => '01700000000', 'package' => 'Home 20', 'status' => 'Active',
            'isp_code' => 'carnival', 'gps_location' => '25.215500, 89.890100', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('clients.edit', $id))
            ->assertOk()
            ->assertSee('value="25.215500, 89.890100"', false);
    }
}

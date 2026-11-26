<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\LocalDatabaseTestCase;

class DashboardPageTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        DB::table('packages')->delete();
        DB::table('packages')->insert([
            ['title' => 'Home 20', 'price' => 600, 'isp_code' => 'carnival', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('clients')->insert([
            'name' => 'Rahim Uddin', 'username' => 'rahim01', 'contact' => '01700000001', 'package' => 'Home 20',
            'status' => 'Active', 'isp_code' => 'carnival', 'expiration' => now('Asia/Dhaka')->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        return User::forceCreate([
            'name' => 'Asad ' . ucfirst($role), 'email' => $role . uniqid() . '@example.test',
            'password' => Hash::make('secret-pass'), 'role' => $role, 'is_active' => true,
        ]);
    }

    public function test_admin_sees_the_new_dashboard_with_money_and_commission()
    {
        $this->actingAs($this->user('admin'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('cv-hero', false)
            ->assertSee('Asad')
            ->assertSee('Clients by package')
            ->assertSee('Commission is password protected')
            ->assertSee('Needs attention')
            ->assertSee('Rahim Uddin')          // expired today list
            ->assertSee('/ month');
    }

    public function test_staff_sees_operations_but_no_revenue_or_commission()
    {
        $this->actingAs($this->user('staff'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Needs attention')
            ->assertSee('Rahim Uddin')
            ->assertDontSee('Commission is password protected')
            ->assertDontSee('/ month')
            ->assertDontSee('passwordModal', false)
            ->assertDontSee('Bulk SMS');        // quick action hidden without sms.bulk

        $this->postJson(route('dashboard.commission'), ['password' => 'secret-pass', 'totalRevenue' => 600])
            ->assertStatus(403);
    }

    public function test_commission_unlock_still_works_for_admin()
    {
        $this->actingAs($this->user('admin'));

        $this->postJson(route('dashboard.commission'), ['password' => 'secret-pass', 'totalRevenue' => 1000])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->postJson(route('dashboard.commission'), ['password' => 'wrong', 'totalRevenue' => 1000])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }
}

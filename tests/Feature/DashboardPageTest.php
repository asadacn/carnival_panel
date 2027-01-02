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

    /** The header numbers are the same live figures as the Bills page, and do not wait for the 10 minute cache. */
    public function test_the_first_numbers_are_the_live_bill_figures()
    {
        $this->actingAs($this->user('admin'));
        DB::table('due_bill_payments')->delete();
        DB::table('due_bills')->delete();
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['To collect', '৳0', 'Collected today', 'Expired today', 'Active clients', 'Clients by package'], false);

        DB::table('due_bills')->insert([
            'client_id' => DB::table('clients')->where('username', 'rahim01')->value('id'), 'month' => 12, 'year' => 2026,
            'amount' => 125600, 'paid_amount' => 600, 'status' => 'partially_paid', 'bill_date' => '2026-12-01', 'due_date' => '2026-12-10',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(125000.0, \App\Services\DueBillListQuery::stats([])['open_due']);
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['To collect', '৳1,25,000', '1 unpaid bill, 1 overdue'], false);
    }

    public function test_pages_load_the_panel_look_before_the_phone_layout()
    {
        $this->actingAs($this->user('admin'));
        $version = \App\Support\AssetVersion::current();

        $this->get('/areas')->assertOk()->assertSeeInOrder(['css/panel.css?v=' . $version, 'css/mobile.css?v=' . $version], false);
        $this->assertFileExists(public_path('css/panel.css'));
    }

    /** Admin only: everyone else is taken to the page their work is on, and the menu does not offer it. */
    public function test_nobody_but_an_admin_sees_the_dashboard()
    {
        foreach (['manager' => 'due-bills.index', 'staff' => 'clients.index', 'technician' => 'tech.tickets'] as $role => $home) {
            $this->actingAs($this->user($role));
            $this->get(route('dashboard'))->assertRedirect(route($home));
            $this->getJson(route('dashboard'))->assertStatus(403);
            $this->postJson(route('dashboard.commission'), ['password' => 'secret-pass', 'totalRevenue' => 600])->assertStatus(403);
            $this->postJson(route('dashboard.ask'), ['question' => 'collection koto?'])->assertStatus(403);
        }

        $this->actingAs($this->user('manager'));
        $this->get(route('due-bills.index'))->assertOk()->assertDontSee('href="' . route('dashboard') . '"', false);
        $this->get(route('users.index'))->assertStatus(403)->assertSee(route('due-bills.index'))->assertDontSee('Go to dashboard');

        $this->actingAs($this->user('admin'));
        $this->get(route('due-bills.index'))->assertOk()->assertSee('href="' . route('dashboard') . '"', false);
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

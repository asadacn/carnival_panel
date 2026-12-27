<?php

namespace Tests\Feature;

use App\Models\Technician;
use App\Models\User;
use App\Support\AssetVersion;
use Illuminate\Support\Facades\Hash;
use Tests\LocalDatabaseTestCase;

/** The phone layout: its files reach every page, desktop is left alone, and the bottom bar follows the role. */
class MobileLayoutTest extends LocalDatabaseTestCase
{
    private function login(string $role, array $extra = []): void
    {
        $this->actingAs(User::forceCreate(array_merge([
            'name' => 'Mobile ' . $role, 'email' => 'mobile' . uniqid() . '@example.test',
            'password' => Hash::make('secret-pass'), 'role' => $role, 'is_active' => true,
        ], $extra)));
    }

    private function bottomBar(string $html): string
    {
        return preg_match('/<nav class="m-nav.*?<\/nav>/s', $html, $m) ? $m[0] : '';
    }

    public function test_pages_load_the_phone_styles_only_for_small_screens()
    {
        $this->login('admin');
        $version = AssetVersion::current();

        $this->get('/areas')->assertOk()
            ->assertSee('css/mobile.css?v=' . $version . '" media="(max-width: 767.98px)"', false)
            ->assertSee('js/mobile-tables.js?v=' . $version, false)
            ->assertSee('width=device-width, initial-scale=1', false)
            ->assertDontSee('user-scalable=no', false);

        $this->assertFileExists(public_path('css/mobile.css'));
        $this->assertFileExists(public_path('js/mobile-tables.js'));
    }

    public function test_bottom_bar_has_only_the_pages_the_role_may_open()
    {
        foreach (['admin', 'manager', 'staff'] as $role) {
            $this->login($role);
            $bar = $this->bottomBar($this->get('/clients')->assertOk()->getContent());

            $this->assertNotSame('', $bar, $role);
            $this->assertStringContainsString('data-toggle="sidebar"', $bar);

            foreach (['clients.view' => 'clients.index', 'billing.collect' => 'due-bills.index', 'tickets.handle' => 'tickets.live'] as $ability => $route) {
                $this->assertSame(
                    auth()->user()->can($ability),
                    str_contains($bar, 'href="' . route($route) . '"'),
                    "$role / $route"
                );
            }
        }
    }

    public function test_bottom_bar_marks_the_open_page()
    {
        $this->login('admin');
        $bar = $this->bottomBar($this->get('/clients')->getContent());

        $this->assertStringContainsString('href="' . route('clients.index') . '" class="is-active"', $bar);
        $this->assertSame(1, substr_count($bar, 'is-active'));
    }

    public function test_technician_page_has_the_phone_styles_but_no_bottom_bar()
    {
        $tech = Technician::create(['name' => 'Rafiq Hasan', 'phone' => '01711' . random_int(100000, 999999), 'status' => 'active']);
        $this->login('technician', ['technician_id' => $tech->id]);

        $html = $this->get(route('tech.tickets'))->assertOk()->assertSee('css/mobile.css', false)->getContent();
        $this->assertSame('', $this->bottomBar($html));
        $this->assertStringNotContainsString('has-m-nav', $html);
    }
}

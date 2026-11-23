<?php

namespace Tests\Feature;

use App\Models\HotspotClient;
use App\Models\HotspotPayment;
use App\Models\IspSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Hotspot overview page (one left-menu entry) and the tab bar shared by every hotspot page.
 * Local scratch database only.
 */
class HotspotHubTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('isp_settings')->where('key', 'like', 'mikrotik_%')->delete();   // rolled back
        IspSetting::clearCache();
        Carbon::setTestNow(Carbon::parse('2026-11-24 10:00:00'));
        $this->actingAs(User::forceCreate(['name' => 'Rafiq Hasan', 'email' => 'staff' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name, $expires, array $extra = []): HotspotClient
    {
        return HotspotClient::create(array_merge(['name' => $name, 'cable_owner' => 'Company', 'status' => 'active',
            'internet_access' => 'auto', 'expires_at' => $expires ? Carbon::parse($expires) : null, 'monthly_fee' => 500], $extra));
    }

    public function test_overview_groups_clients_and_shows_money(): void
    {
        $this->client('Hub Fine', '+20 days');
        $soon = $this->client('Hub Soon', '+2 days');
        $this->client('Hub Gone', '-3 days');
        $this->client('Hub Never', null);
        $this->client('Hub Stopped', '-3 days', ['status' => 'inactive']);
        $this->client('Hub Off', '+20 days', ['internet_access' => 'block']);
        $this->client('Hub Later', '-1 day', ['grace_from' => now()->subHour(), 'grace_until' => now()->addDays(2)]);
        $paid = $this->client('Hub Paid', '+30 days');
        HotspotPayment::create(['hotspot_client_id' => $paid->id, 'amount' => 700, 'payment_method' => 'bkash', 'days' => 30, 'paid_at' => now()->subHour(),
            'expires_before' => now()->subDay(), 'expires_after' => now()->addDays(30)]);

        $groups = app(\App\Services\HotspotHubService::class)->clientGroups();
        $names = fn ($k) => $groups[$k]->pluck('name')->filter(fn ($n) => strpos($n, 'Hub ') === 0)->values()->all();
        $this->assertSame(['Hub Soon'], $names('expiring'));
        $this->assertSame(['Hub Gone', 'Hub Never'], $names('expired'), 'not the inactive one, not "always off"');
        $this->assertSame(['Hub Later'], $names('payLater'));

        $this->get(route('hotspot.hub'))->assertOk()
            ->assertSee('Good morning, Rafiq')
            ->assertSee('Needs attention')
            ->assertSee('Hub Soon')->assertSee('Hub Gone')->assertSee('Hub Later')
            ->assertDontSee('Hub Stopped')->assertDontSee('Hub Fine')
            ->assertSee('data-action="' . route('hotspotClients.activate', $soon->id) . '"', false)
            ->assertSee('Latest collections')->assertSee('৳700')
            ->assertSee('Everything hotspot')
            ->assertSee('id="hsRenewModal"', false);
    }

    public function test_one_menu_entry_and_tab_bar_on_every_hotspot_page(): void
    {
        $client = $this->client('Hub Tab', '-1 day');

        foreach ([route('hotspot.hub'), route('hotspotClients.index'), route('hotspotClients.show', $client->id), route('hotspotPayments.index'),
                  route('mikrotik.index'), route('mikrotik.dashboard'), route('hotspotZones.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('class="hs-nav"', $html, $url);
            $this->assertStringNotContainsString('href="' . route('hotspotPayments.index') . '"><i class="fa fa-coins"></i>', $html, 'old menu items are gone');
        }

        // the active tab and the badge for clients waiting for a renewal
        $this->get(route('hotspotClients.index'))
            ->assertSee('<a href="' . route('hotspotClients.index') . '" class="hs-nav-tab is-active"', false)
            ->assertSee('hs-nav-badge hs-nav-badge-red', false);

        // other pages have no tab bar
        $this->get(route('packages.index'))->assertDontSee('class="hs-nav"', false);
    }
}

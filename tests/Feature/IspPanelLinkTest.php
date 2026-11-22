<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Isp;
use App\Models\IspSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * "Client panel link" (ISP Settings): where a click on a customer ID goes, per ISP.
 * Stored in the isp_settings key-value table (key client_panel_url.<isp_code>), so no migration is needed.
 * Runs on the local scratch database only.
 */
class IspPanelLinkTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::forceCreate([
            'name'     => 'Test Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]));

        DB::table('isps')->delete();   // rolled back after the test
        DB::table('isp_settings')->where('key', 'like', 'client_panel_url.%')->delete();
        Isp::clearCache();
        IspSetting::clearCache();
    }

    /** An ISP profile; $panelUrl false = its panel link was never set, null / '' = set to "no link". */
    private function isp(string $code, $panelUrl = false, bool $default = false): Isp
    {
        $isp = Isp::create([
            'isp_code' => $code, 'isp_name' => ucfirst($code) . ' Net', 'currency_symbol' => '৳', 'is_default' => $default,
        ]);
        Isp::clearCache();

        if ($panelUrl !== false) {
            Isp::setClientPanelTemplate($code, $panelUrl);
        }

        return $isp;
    }

    private function client(string $isp, string $username): Client
    {
        self::$seq++;

        return Client::create([
            'name' => 'Panel Client ' . self::$seq, 'contact' => '0171700' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code' => $isp, 'package' => 'Home 10', 'username' => $username,
            'status' => 'Active', 'billing_type' => 'prepaid',
        ]);
    }

    public function test_the_link_comes_from_the_clients_isp_with_the_id_filled_in()
    {
        $this->isp('carnival', 'https://report.example.test/user?id={id}', true);
        $this->isp('bijoy', 'https://self.example.test/pay/{id}');

        $this->assertSame('https://report.example.test/user?id=cn-001', $this->client('carnival', 'cn-001')->isp_panel_url);
        $this->assertSame('https://self.example.test/pay/bj%20001%2F2', $this->client('bijoy', 'bj 001/2')->isp_panel_url);   // URL-encoded
    }

    public function test_an_isp_without_a_link_leaves_ids_unlinked()
    {
        $this->isp('carnival', 'https://report.example.test/user?id={id}', true);
        $this->isp('icc', null);

        $this->assertNull($this->client('icc', 'icc-01')->isp_panel_url);
        $this->assertNull(Client::ispPanelUrl('carnival', '  '));   // no customer ID, no link
    }

    public function test_an_unknown_isp_code_uses_the_default_isps_link()
    {
        $this->isp('carnival', 'https://report.example.test/user?id={id}', true);

        $this->assertSame('https://report.example.test/user?id=x-1', Client::ispPanelUrl('nosuchisp', 'x-1'));
    }

    public function test_quick_search_and_the_clients_list_use_the_setting()
    {
        $this->isp('bijoy', 'https://self.example.test/pay/{id}', true);
        $client = $this->client('bijoy', 'bjq' . uniqid());

        $result = $this->getJson(route('clients.quick-search', ['q' => $client->username]))->assertOk()->json('results.0');
        $this->assertSame('https://self.example.test/pay/' . $client->username, $result['panel_url']);

        $html = view('clients.partials.row.client', ['client' => $client])->render();
        $this->assertStringContainsString('href="https://self.example.test/pay/' . $client->username . '"', $html);
    }

    public function test_clients_index_and_closed_lists_link_ids_with_the_setting()
    {
        $this->isp('carnival', 'https://report.example.test/u/{id}', true);
        $this->isp('icc', null);
        $linked   = $this->client('carnival', 'cnx' . uniqid());
        $unlinked = $this->client('icc', 'iccx' . uniqid());
        $closed   = $this->client('carnival', 'cnc' . uniqid());
        $closed->forceFill(['closed_at' => now()->subDay()])->save();

        $rows = function (string $route, string $q) {
            $this->app->forgetInstance('datatables.request');   // yajra keeps its request as a singleton
            $query = http_build_query(['draw' => 1, 'start' => 0, 'length' => 50, 'search' => ['value' => $q]]);

            return collect($this->getJson(route($route) . '?' . $query, ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()->json('data'))->keyBy('id');
        };

        $index = $rows('clients.index', 'x');
        $this->assertStringContainsString('href="https://report.example.test/u/' . $linked->username . '"', $index[$linked->id]['client_cell']);
        $this->assertStringContainsString('is-panel-link', $index[$linked->id]['client_cell']);
        $this->assertStringNotContainsString('is-panel-link', $index[$unlinked->id]['client_cell']);   // no link set for icc
        $this->assertStringNotContainsString('report.example.test', $index[$unlinked->id]['client_cell']);
        $this->assertStringContainsString($unlinked->username, $index[$unlinked->id]['client_cell']);

        $closedRows = $rows('clients.closed', 'cnc');
        $this->assertStringContainsString('href="https://report.example.test/u/' . $closed->username . '"', $closedRows[$closed->id]['client_cell']);
    }

    public function test_isps_without_a_saved_link_keep_the_links_the_app_always_used()
    {
        $this->isp('carnival', false, true);
        $this->isp('bijoy');

        $this->assertSame('https://reportpanel.carnival.com.bd/zonecrm/user_details.php?carnivalid=cn-1', $this->client('carnival', 'cn-1')->isp_panel_url);
        $this->assertSame('https://selfcare.bijoy.net/pay/bj-1', $this->client('bijoy', 'bj-1')->isp_panel_url);
    }

    public function test_adding_an_isp_with_an_empty_link_keeps_the_default_link()
    {
        $this->isp('carnival', false, true);

        $this->post(route('isp-settings.store'), ['isp_code' => 'newnet', 'isp_name' => 'New Net', 'client_panel_url' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('isp-settings.store'), ['isp_code' => 'linknet', 'isp_name' => 'Link Net', 'client_panel_url' => 'https://link.example.test/{id}'])
            ->assertSessionHasNoErrors();

        $this->assertSame(Isp::DEFAULT_PANEL_URLS['default'], Isp::clientPanelTemplate('newnet'));
        $this->assertSame('https://link.example.test/{id}', Isp::clientPanelTemplate('linknet'));
    }

    public function test_settings_page_saves_the_link()
    {
        $isp = $this->isp('carnival', false, true);

        $this->post(route('isp-settings.update', $isp->id), [
            'isp_code' => 'carnival', 'isp_name' => 'Carnival Net',
            'client_panel_url' => '  https://panel.example.test/c/{id}  ',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('https://panel.example.test/c/{id}', Isp::clientPanelTemplate('carnival'));

        $this->post(route('isp-settings.update', $isp->id), [
            'isp_code' => 'carnival', 'isp_name' => 'Carnival Net', 'client_panel_url' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Isp::clientPanelTemplate('carnival'));   // emptied = IDs are not linked
    }

    public function test_settings_page_refuses_a_link_without_the_id_or_not_a_web_address()
    {
        $isp = $this->isp('carnival', 'https://ok.example.test/{id}', true);

        foreach (['https://panel.example.test/c/', 'panel.example.test/{id}', 'javascript:alert(1)//{id}'] as $bad) {
            $this->post(route('isp-settings.update', $isp->id), [
                'isp_code' => 'carnival', 'isp_name' => 'Carnival Net', 'client_panel_url' => $bad,
            ])->assertSessionHasErrors('client_panel_url');
        }

        $this->assertSame('https://ok.example.test/{id}', Isp::clientPanelTemplate('carnival'));
    }
}

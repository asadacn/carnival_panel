<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * Navbar quick client search (GET /ajax/clients-quick-search). Runs on the local scratch database only.
 */
class ClientQuickSearchTest extends LocalDatabaseTestCase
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
    }

    private function client(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Quick Client ' . self::$seq,
            'contact'      => '0171900' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'qs' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
            'expiration'   => now()->addDays(10),
        ]);
    }

    private function search(string $q)
    {
        return $this->getJson(route('clients.quick-search', ['q' => $q]))->assertOk();
    }

    public function test_short_terms_return_nothing()
    {
        $this->client(['name' => 'Ab']);

        $this->search('a')->assertJson(['total' => 0, 'results' => []]);
    }

    public function test_guests_cannot_search()
    {
        auth()->logout();

        $this->getJson(route('clients.quick-search', ['q' => 'abc']))->assertStatus(401);
    }

    public function test_finds_by_phone_however_it_is_typed()
    {
        $c = $this->client(['name' => 'Phone Person', 'contact' => '01712345678']);

        foreach (['+880 1712-345678', '01712345678', '712345'] as $q) {
            $ids = array_column($this->search($q)->json('results'), 'id');
            $this->assertContains($c->id, $ids, "search '{$q}'");
        }
    }

    public function test_exact_customer_id_comes_first_and_closed_clients_last()
    {
        $tag = 'zxq' . uniqid();
        $closed = $this->client(['name' => "Closed {$tag}", 'closed_at' => now()->subDay()]);
        $open   = $this->client(['name' => "Open {$tag}"]);
        $exact  = $this->client(['name' => 'Someone Else', 'username' => $tag]);

        $results = $this->search($tag)->json('results');

        $this->assertSame([$exact->id, $open->id, $closed->id], array_column($results, 'id'));
        $this->assertSame('Closed', $results[2]['state']);
    }

    public function test_result_carries_state_due_and_links_but_no_secrets()
    {
        $tag = 'dueq' . uniqid();
        $c = $this->client(['name' => "Due {$tag}", 'expiration' => now()->subDays(3), 'password' => 'pppoe-secret']);

        DB::table('due_bills')->insert([
            'client_id' => $c->id, 'month' => 10, 'year' => 2026, 'amount' => 500, 'paid_amount' => 200,
            'bill_date' => '2026-10-01', 'due_date' => '2026-10-10', 'status' => 'partially_paid', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->search($tag);
        $row = $response->json('results.0');

        $this->assertSame($c->id, $row['id']);
        $this->assertSame('Expired', $row['state']);
        $this->assertEquals(300, $row['due']);
        $this->assertSame(route('clients.show', $c->id), $row['url']);
        $this->assertArrayNotHasKey('password', $row);
        $this->assertStringNotContainsString('pppoe-secret', $response->getContent());
        $this->assertStringContainsString('q=' . $tag, $response->json('list_url'));
    }

    public function test_each_result_links_to_the_clients_page_in_its_isp_panel()
    {
        // ISP Settings "Client panel link" for both ISPs
        \App\Models\Isp::setClientPanelTemplate('carnival', 'https://reportpanel.carnival.com.bd/zonecrm/user_details.php?carnivalid={id}');
        \App\Models\Isp::setClientPanelTemplate('bijoy', 'https://selfcare.bijoy.net/pay/{id}');

        $tag = 'panel' . uniqid();
        $carnival = $this->client(['name' => "Carnival {$tag}", 'isp_code' => 'carnival', 'username' => "cn-{$tag}"]);
        $bijoy    = $this->client(['name' => "Bijoy {$tag}", 'isp_code' => 'bijoy', 'username' => "bj {$tag}"]);

        $byId = collect($this->search($tag)->json('results'))->keyBy('id');

        $this->assertSame('https://reportpanel.carnival.com.bd/zonecrm/user_details.php?carnivalid=cn-' . $tag, $byId[$carnival->id]['panel_url']);
        $this->assertSame('https://selfcare.bijoy.net/pay/bj%20' . $tag, $byId[$bijoy->id]['panel_url']);   // the ID is URL-encoded
    }

    public function test_limits_rows_but_reports_total()
    {
        $tag = 'many' . uniqid();
        for ($i = 0; $i < 11; $i++) {
            $this->client(['name' => "Many {$tag} {$i}"]);
        }

        $response = $this->search($tag);

        $this->assertCount(8, $response->json('results'));
        $this->assertSame(11, $response->json('total'));
    }

    public function test_deleted_clients_are_not_found()
    {
        $tag = 'gone' . uniqid();
        $this->client(['name' => "Gone {$tag}"])->delete();

        $this->search($tag)->assertJson(['total' => 0]);
    }
}

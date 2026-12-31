<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ComplainType;
use App\Models\DueBill;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ClientPortal;
use App\Services\FieldCollections;
use App\Services\ActivityRecorder;
use App\Support\Roles;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Saving where a client lives: collector at the house, client in the portal, office on the map. */
class ClientLocationTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        // the change log waits for commits, and the base test keeps one transaction open: hide that one
        DB::connection()->setTransactionManager(new DatabaseTransactionsManager());
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function client(array $o = []): Client
    {
        $n = ++self::$seq;

        return Client::create($o + ['name' => 'Place Client ' . $n, 'contact' => '0171500' . str_pad($n, 4, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'pl' . $n . uniqid(), 'status' => 'Active']);
    }

    private function complaint(Client $c): Ticket
    {
        $type = ComplainType::firstOrCreate(['name' => 'No Internet']);

        return Ticket::create(['client_id' => $c->id, 'complain_type_id' => $type->id, 'description' => 'x', 'priority' => 'high', 'status' => 'pending', 'opened_at' => now()]);
    }

    private function inPortal(string $phone)
    {
        return $this->withCookie(ClientPortal::COOKIE, json_encode(['phone' => '88' . $phone, 'at' => time()]));
    }

    public function test_a_collector_saves_the_house_of_their_own_client_only(): void
    {
        $rafi = $this->user('collector');
        [$mine, $other] = [$this->client(), $this->client()];
        app(FieldCollections::class)->assign([$mine->id], $rafi->id, $rafi->id);
        $d = now()->subMonth()->startOfMonth();
        DueBill::create(['client_id' => $mine->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d, 'due_date' => $d->copy()->addDays(9), 'amount' => 500, 'paid_amount' => 0, 'status' => 'unpaid']);
        $save = fn (Client $c, $lat, $lng, $acc) => $this->actingAs($rafi)->postJson(route('collection.location', $c->id), ['lat' => $lat, 'lng' => $lng, 'accuracy' => $acc]);

        $this->actingAs($rafi)->get(route('collection.mine'))->assertOk()->assertSee('আমি বাসায় আছি: লোকেশন সেভ করুন')->assertDontSee('data-map target', false);
        $save($other, 24.9, 89.95, 10)->assertForbidden();
        $save($mine, 24.9, 89.95, 450)->assertStatus(422)->assertJsonFragment(['message' => 'লোকেশন ঠিকমতো পাওয়া যায়নি (প্রায় 450 মিটার এদিক-ওদিক)। খোলা জায়গায় গিয়ে আবার চাপুন।']);
        $save($mine, 51.5, -0.12, 10)->assertStatus(422);
        $save($mine, 24.9, 89.95, null)->assertStatus(422);
        $save($mine, [1], 'x', 10)->assertStatus(422);
        $this->assertNull($mine->fresh()->gps_location);
        $save($mine, 24.9012345, 89.95, 12.5)->assertOk()->assertJson(['at' => '24.901235, 89.950000']);
        $this->assertSame('24.901235, 89.950000', $mine->fresh()->gps_location);
        $this->assertNull($other->fresh()->gps_location);
        $this->get(route('collection.mine'))->assertSee('data-map target', false)->assertSee('লোকেশন ভুল?');
        $this->actingAs($this->user('staff'))->postJson(route('collection.location', $mine->id), ['lat' => 24, 'lng' => 90, 'accuracy' => 5])->assertForbidden();
    }

    public function test_a_client_gives_their_own_location_once(): void
    {
        $c = $this->client(['contact' => '01715990001', 'gps_location' => 'near the mosque']);
        $second = $this->client(['contact' => '01715990001']);
        $closed = $this->client(['contact' => '01715990001']);
        $closed->forceFill(['closed_at' => now()])->save();
        $other = $this->client(['contact' => '01715990002']);
        $send = fn (Client $x, array $o = []) => $this->post(route('portal.location'), $o + ['c' => $x->id, 'lat' => 24.9, 'lng' => 89.95, 'accuracy' => 20]);

        $send($c)->assertRedirect(route('portal.login'));      // not signed in
        $this->inPortal('01715990001');
        $this->get(route('portal.home', ['c' => $c->id]))->assertOk()->assertSee('আমি বাসায় আছি, লোকেশন দিন')->assertSee('js/locate.js', false);
        $this->get(route('portal.home', ['c' => $closed->id]))->assertOk()->assertDontSee('id="place"', false);
        $send($other)->assertNotFound();
        $send($closed)->assertNotFound();
        $send($c, ['accuracy' => 700])->assertSessionHasErrorsIn('place', 'place');
        $send($c, ['lat' => ''])->assertSessionHasErrorsIn('place', 'place');
        $this->assertSame('near the mosque', $c->fresh()->gps_location);

        $send($c)->assertRedirect(route('portal.home', ['c' => $c->id]) . '#place')->assertSessionHas('portal_place');
        $this->assertSame('24.900000, 89.950000', $c->fresh()->gps_location);
        $this->assertNull($second->fresh()->gps_location);
        app(ActivityRecorder::class)->flush();
        $this->assertSame(1, DB::table('activity_logs')->where('client_id', $c->id)->whereNull('user_id')->where('title', 'like', '%client portal%')->count());
        $this->get(route('portal.home', ['c' => $c->id]))->assertSee('লোকেশন আমাদের কাছে আছে')->assertDontSee('placeForm', false);

        // what is saved stays, whoever saved it
        $send($c, ['lat' => 23.7])->assertRedirect();
        $this->assertSame('24.900000, 89.950000', $c->fresh()->gps_location);

        // with a complaint running it is asked where the complaint is shown
        $this->complaint($second);
        $html = $this->get(route('portal.home', ['c' => $second->id]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'id="place"'));
        $this->assertGreaterThan(strpos($html, 'id="help"'), strpos($html, 'id="place"'));
    }

    public function test_the_office_puts_clients_on_the_map(): void
    {
        $a = $this->client(['name' => 'Aklima Begum', 'address' => 'Zindabazar', 'gps_location' => '24.900000, 89.950000']);
        $b = $this->client(['name' => 'Babul 100% Mia', 'address' => 'Amberkhana']);
        $old = $this->client(['name' => 'Chan Mia', 'address' => 'Bondor', 'gps_location' => '4563843,325356', 'isp_code' => 'bijoy']);
        $urgent = $this->client(['name' => 'Dulal', 'address' => 'Zoo road']);
        $gone = $this->client(['name' => 'Emon']);
        $gone->forceFill(['closed_at' => now()])->save();
        $this->complaint($urgent);
        $this->actingAs($this->user('staff'));

        $this->get(route('clients.map'))->assertOk()->assertSee('1 of 4 clients on the map (25%)')->assertSee('id="cmList"', false);
        $names = fn (array $q = []) => array_column($this->getJson(route('clients.map.missing', $q))->assertOk()->json('rows'), 'name');
        $this->assertSame(['Dulal', 'Babul 100% Mia', 'Chan Mia'], $names(), 'open ticket first, then by address');
        $this->assertSame(['Chan Mia'], $names(['isp' => 'bijoy']));
        $this->assertSame(['Babul 100% Mia'], $names(['q' => 'mia amber']));
        $this->assertSame(['Babul 100% Mia'], $names(['q' => '100%']));
        $this->assertSame([], $names(['q' => 'aklima']));
        $this->assertSame('No Internet', $this->getJson(route('clients.map.missing', ['q' => 'dulal']))->assertJson(['count' => 1])->json('rows.0.ticket.type'));

        $this->postJson(route('clients.location', $b->id), ['lat' => 10, 'lng' => 10])->assertStatus(422);
        $this->postJson(route('clients.location', $gone->id), ['lat' => 24.9, 'lng' => 89.9])->assertNotFound();
        $this->postJson(route('clients.location', $b->id), ['lat' => 24.91, 'lng' => 89.96])->assertOk()->assertJson(['point' => ['id' => $b->id, 'lat' => 24.91, 'lng' => 89.96, 'ticket' => null]]);
        $this->postJson(route('clients.location', $a->id), ['lat' => 24.92, 'lng' => 89.97])->assertOk();      // moved
        $this->assertSame('24.920000, 89.970000', $a->fresh()->gps_location);
        $this->assertSame(['Dulal', 'Chan Mia'], $names());
        $this->get(route('clients.map'))->assertSee('2 of 4 clients on the map (50%)');
        app(ActivityRecorder::class)->flush();
        $this->assertTrue(DB::table('activity_logs')->where('client_id', $b->id)->where('changes', 'like', '%gps_location%')->exists(), 'the change log knows who did it');

        foreach (['collector', 'technician'] as $role) {
            $this->actingAs($this->user($role))->postJson(route('clients.location', $b->id), ['lat' => 24.9, 'lng' => 89.9])->assertForbidden();
            $this->getJson(route('clients.map.missing'))->assertForbidden();
        }
    }

    public function test_who_may_only_look_gets_no_tools(): void
    {
        $this->client(['gps_location' => '24.900000, 89.950000']);
        DB::table('panel_roles')->updateOrInsert(['role' => 'solo'], ['is_custom' => true, 'label' => 'Solo', 'permissions' => json_encode(['clients.view' => true])]);
        Roles::flush();
        $this->actingAs($this->user('solo'));
        $this->get(route('clients.map'))->assertOk()->assertSee('id="cmMap"', false)->assertDontSee('id="cmList"', false);
        Client::query()->update(['gps_location' => null]);
        $this->get(route('clients.map'))->assertOk()->assertSee('No client has a saved location yet')->assertDontSee('id="cmMap"', false);
    }
}

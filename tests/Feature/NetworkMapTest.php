<?php

namespace Tests\Feature;

use App\Http\Livewire\TechTickets;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\DueBill;
use App\Models\NetworkPoint;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Services\OutageWatch;
use App\Support\Geo;
use App\Support\RoutePlan;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Boxes and poles on the client map, the box behind an outage, unpaid bills on the map, and a technician's route. */
class NetworkMapTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $down;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NetworkPoint::query()->delete();
        $this->down = ComplainType::create(['name' => 'No Internet']);
        config(['services.telegram.bot_token' => 'bot', 'services.telegram.chat_id' => '111', 'services.telegram.group_chat_id' => '', 'services.mram.api_key' => '', 'services.mram.sender_id' => '']);
        Http::swap(new HttpFactory());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        DB::connection()->setTransactionManager(new DatabaseTransactionsManager());   // the change log waits for commits
    }

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role), 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function client(?NetworkPoint $box = null, ?string $at = null, array $o = []): Client
    {
        $n = ++self::$seq;

        return Client::forceCreate($o + ['name' => 'Map Client ' . $n, 'contact' => '0171600' . str_pad($n, 4, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'nm' . $n . uniqid(),
            'status' => 'Active', 'gps_location' => $at, 'network_point_id' => optional($box)->id]);
    }

    private function box(string $name, ?NetworkPoint $from = null, string $type = 'splitter', array $o = []): NetworkPoint
    {
        return NetworkPoint::create($o + ['name' => $name, 'type' => $type, 'lat' => 24.9, 'lng' => 89.95, 'parent_id' => optional($from)->id]);
    }

    private function noNet(Client $c, array $o = []): Ticket
    {
        return Ticket::create($o + ['client_id' => $c->id, 'complain_type_id' => $this->down->id, 'description' => 'x', 'priority' => 'medium', 'status' => 'pending', 'opened_at' => now()]);
    }

    public function test_boxes_are_added_changed_and_only_deleted_when_empty(): void
    {
        $this->actingAs($this->user('staff'));
        $facts = ['type' => 'olt', 'name' => 'OLT-1', 'lat' => 24.9, 'lng' => 89.95];
        $olt = $this->postJson(route('network-points.store'), $facts)->assertOk()->json('id');
        $this->postJson(route('network-points.store'), $facts)->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(route('network-points.store'), ['name' => 'X', 'lat' => 1] + $facts)->assertStatus(422);
        $this->postJson(route('network-points.store'), ['name' => 'X', 'type' => 'tree'] + $facts)->assertStatus(422);
        $this->postJson(route('network-points.store'), ['name' => 'X', 'parent_id' => 999999] + $facts)->assertStatus(422);
        $sp = $this->postJson(route('network-points.store'), ['name' => 'SP-1', 'type' => 'splitter', 'ports' => 8, 'parent_id' => $olt] + $facts)->assertOk()->json('id');

        // a line cannot run in a circle
        $this->postJson(route('network-points.update', $olt), ['type' => 'olt', 'name' => 'OLT-1', 'parent_id' => $sp])->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson(route('network-points.update', $olt), ['type' => 'olt', 'name' => 'OLT-1', 'parent_id' => $olt])->assertStatus(422);
        $this->postJson(route('network-points.update', $sp), ['type' => 'splitter', 'name' => 'SP-1', 'ports' => 4, 'parent_id' => $olt, 'note' => 'beside the mosque'])->assertOk();
        $this->postJson(route('network-points.move', $sp), ['lat' => 24.95, 'lng' => 89.99, 'name' => 'ignored'])->assertOk();
        $p = NetworkPoint::find($sp);
        $this->assertSame(['SP-1', 4, 'beside the mosque', 24.95], [$p->name, $p->ports, $p->note, $p->lat]);

        [$a, $b, $gone] = [$this->client(), $this->client(), $this->client(null, null, ['closed_at' => now()])];
        $boxes = $this->postJson(route('network-points.connect', $sp), ['add' => [$a->id, $b->id, $gone->id, 999999]])->assertOk()->json('boxes');
        $this->assertSame([2, 2], [collect($boxes)->firstWhere('id', $sp)['clients'], collect($boxes)->firstWhere('id', $sp)['used']]);
        $this->assertSame([0, 1], [collect($boxes)->firstWhere('id', $olt)['clients'], collect($boxes)->firstWhere('id', $olt)['used']]);
        $this->assertNull($gone->fresh()->network_point_id);
        app(ActivityRecorder::class)->flush();
        $this->assertTrue(DB::table('activity_logs')->where('subject', 'network_point')->where('title', 'like', '%SP-1: connected ' . $a->name . '%')->exists());
        $this->get(route('clients.map.box', $sp))->assertOk()->assertJsonCount(2, 'rows')->assertJson(['rows' => [['name' => $a->name, 'placed' => false]]]);

        // taking off only what really hangs there
        $other = $this->box('SP-2');
        $b->forceFill(['network_point_id' => $other->id])->save();
        $this->postJson(route('network-points.connect', $sp), ['remove' => [$b->id]])->assertOk();
        $this->assertSame($other->id, (int) $b->fresh()->network_point_id);

        $this->deleteJson(route('network-points.destroy', $sp))->assertStatus(422)->assertJson(['message' => 'It still has 1 clients. Move them to another box first.']);
        $this->deleteJson(route('network-points.destroy', $olt))->assertStatus(422);
        $this->postJson(route('network-points.connect', $sp), ['remove' => [$a->id]])->assertOk();
        $this->deleteJson(route('network-points.destroy', $sp))->assertOk();
        $this->assertNull(NetworkPoint::find($sp));

        $pole = $this->box('P-1', null, 'pole');
        $this->postJson(route('network-points.connect', $pole->id), ['add' => [$a->id]])->assertStatus(422);
        $this->postJson(route('network-points.update', $other->id), ['type' => 'pole', 'name' => 'SP-2'])->assertStatus(422);
        $this->get(route('clients.show', $b->id))->assertOk()->assertSee('Splitter box SP-2');

        foreach (['collector', 'technician'] as $role) {
            $this->actingAs($this->user($role))->postJson(route('network-points.store'), ['name' => 'Y'] + $facts)->assertForbidden();
            $this->getJson(route('clients.map.box', $other->id))->assertForbidden();
        }
    }

    public function test_an_outage_names_the_box(): void
    {
        $olt = $this->box('OLT-1', null, 'olt');
        [$s1, $s2] = [$this->box('SP-1', $olt), $this->box('SP-2', $olt)];
        $a = collect(range(1, 5))->map(fn () => $this->client($s1));
        $b = collect(range(1, 8))->map(fn () => $this->client($s2));
        $free = $this->client(null, null, ['isp_code' => 'bijoy']);     // the ISP group has its own test
        $watch = fn () => (new OutageWatch())->current();

        $this->noNet($a[0]);
        $this->noNet($free);
        $this->assertSame([], $watch(), 'one client on a box says nothing');
        $this->noNet($a[1]);
        $this->assertSame([], $watch(), 'two of five is not half');
        $last = $this->noNet($a[2]);
        $now = $watch();
        $this->assertSame([['box:' . $s1->id, 'Splitter box SP-1', 3]], array_map(fn ($g) => [$g['key'], $g['label'], $g['clients']], $now), 'the splitter, not the OLT behind it');

        // the alert says where to look
        $this->assertTrue((new OutageWatch())->check($last)['alerted']);
        $text = Http::recorded(fn ($r) => str_contains($r->url(), 'api.telegram.org'))->first()[0]['text'];
        $this->assertStringContainsString('Splitter box SP-1', $text);
        $this->assertStringContainsString('query=24.9,89.95', $text);

        // a client of that box who opens the portal hears about it, one of the other box does not
        $this->assertNotNull((new OutageWatch())->around($a[4]));
        $this->assertNull((new OutageWatch())->around($b[0]));

        $this->actingAs($this->user('manager'));
        $this->get(route('clients.map'))->assertOk()->assertSee('data-box="' . $s1->id . '"', false);
        $boxes = app(\App\Http\Controllers\ClientMapController::class)->boxes()->keyBy('id');
        $this->assertSame([true, 3, false], [$boxes[$s1->id]['alert'], $boxes[$s1->id]['down'], $boxes[$s2->id]['alert']]);
        $this->get(route('tickets.live'))->assertOk()->assertSee('They all hang on this box')->assertSee(route('clients.map', ['box' => $s1->id]), false);

        // both splitters: the trouble is where they come together
        foreach ([0, 1, 2] as $i) {
            $this->noNet($b[$i]);
        }
        $now = $watch();
        $this->assertSame([['box:' . $olt->id, 6]], array_map(fn ($g) => [$g['key'], $g['clients']], $now));
        $this->assertSame(['box:' . $olt->id], [(new OutageWatch())->around($b[7])['key']]);
    }

    public function test_two_clients_are_enough_on_a_small_box_and_a_loop_does_no_harm(): void
    {
        [$x, $y] = [$this->box('A'), $this->box('B')];
        $x->update(['parent_id' => $y->id]);
        DB::table('network_points')->where('id', $y->id)->update(['parent_id' => $x->id]);
        [$c, $d] = [$this->client($x), $this->client($x)];
        $this->client($x);
        $this->noNet($c);
        $this->noNet($d);
        $this->noNet($d);   // the same client twice counts once
        $groups = (new OutageWatch())->current();
        $this->assertLessThanOrEqual(1, count($groups));
        DB::table('network_points')->update(['parent_id' => null]);
        $this->assertSame([['box:' . $x->id, 2]], array_map(fn ($g) => [$g['key'], $g['clients']], (new OutageWatch())->current()));
    }

    public function test_unpaid_bills_on_the_map_and_giving_an_area_to_a_collector(): void
    {
        $c = $this->client(null, '24.900000, 89.950000');
        $paid = $this->client(null, '24.910000, 89.950000');
        foreach ([[500, 0], [300, 100]] as $i => [$amount, $gave]) {
            $d = now()->startOfMonth()->subMonths($i);
            DueBill::create(['client_id' => $c->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d, 'due_date' => $d->copy()->addDays(9), 'amount' => $amount, 'paid_amount' => $gave, 'status' => $gave ? 'partially_paid' : 'unpaid']);
        }
        $rafi = $this->user('collector', ['name' => 'Rafi Collector']);
        $this->actingAs($this->user('manager'));
        $points = fn () => collect($this->get(route('clients.map'))->assertOk()->viewData('points'))->keyBy('id');
        $this->assertEquals([700, 2, null], [$points()[$c->id]['due'], $points()[$c->id]['bills'], $points()[$c->id]['with']]);
        $this->assertEquals(0, $points()[$paid->id]['due']);
        $this->get(route('clients.map'))->assertSee('Rafi Collector');

        $this->postJson(route('field-collection.assign'), ['to' => $rafi->id, 'ids' => [$c->id]])->assertOk()->assertExactJson(['count' => 1]);
        $this->assertSame($rafi->id, (int) $points()[$c->id]['with']);
        $this->postJson(route('field-collection.assign'), ['to' => 999999, 'ids' => [$c->id]])->assertStatus(422);
        $this->postJson(route('clients.location', $c->id), ['lat' => 24.92, 'lng' => 89.95])->assertOk()->assertJson(['point' => ['due' => 700, 'with' => $rafi->id]]);

        // whoever does not collect money does not hand out clients
        $this->actingAs($this->user('staff'));
        $this->get(route('clients.map'))->assertOk()->assertDontSee('cmWhoGets')->assertDontSee('Rafi Collector');
    }

    public function test_the_shortest_way(): void
    {
        $this->assertEqualsWithDelta(1112, Geo::metres(24.9, 89.95, 24.91, 89.95), 2);
        $this->assertEqualsWithDelta(1009, Geo::metres(24.9, 89.95, 24.9, 89.96), 2);
        $stops = ['far' => [24.93, 89.95], 'near' => [24.901, 89.95], 'mid' => [24.915, 89.95]];
        $way = RoutePlan::order([24.9, 89.95], $stops);
        $this->assertSame(['near', 'mid', 'far'], array_keys($way));
        $this->assertEqualsWithDelta(Geo::metres(24.9, 89.95, 24.93, 89.95), array_sum($way), 1);
        $this->assertSame([], RoutePlan::order([24.9, 89.95], []));

        // the same as trying every order
        mt_srand(7);
        for ($n = 0; $n < 15; $n++) {
            $s = [];
            for ($i = 0; $i < 6; $i++) {
                $s[] = [24.9 + mt_rand(-50, 50) / 1000, 89.95 + mt_rand(-50, 50) / 1000];
            }
            $best = $this->best([24.9, 89.95], $s);
            $got = RoutePlan::order([24.9, 89.95], $s);
            $this->assertCount(6, $got);
            $this->assertEqualsWithDelta($best, array_sum($got), 1);
        }
        // many stops on one road, mixed up: up the road, no way back
        $road = [];
        foreach ([7, 2, 14, 5, 1, 11, 9, 3, 13, 6, 12, 4, 10, 8] as $i) {
            $road[$i] = [24.9 + $i / 1000, 89.95];
        }
        $this->assertSame(range(1, 14), array_keys(RoutePlan::order([24.9, 89.95], $road)));
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=3,4&waypoints=1%2C2', RoutePlan::googleUrl([[1, 2], [3, 4]]));
        $this->assertSame(9, substr_count(rawurldecode(RoutePlan::googleUrl(array_fill(0, 14, [1, 2]))), '|') + 1);
        $this->assertNull(RoutePlan::googleUrl([]));
    }

    private function best(array $at, array $left): float
    {
        $min = $left ? INF : 0;
        foreach ($left as $k => $p) {
            $rest = $left;
            unset($rest[$k]);
            $min = min($min, Geo::metres($at[0], $at[1], $p[0], $p[1]) + $this->best($p, $rest));
        }

        return $min;
    }

    public function test_a_technician_plans_the_way_and_saves_a_box(): void
    {
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000777', 'status' => 'active']);
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $mine = ['technician_id' => $rafiq->id, 'status' => 'in_progress'];
        $far = $this->noNet($this->client(null, '24.930000, 89.950000', ['name' => 'Far House']), ['priority' => 'high'] + $mine);
        $none = $this->noNet($this->client(null, null, ['name' => 'Unknown House']), ['priority' => 'high'] + $mine);
        $near = $this->noNet($this->client(null, '24.901000, 89.950000', ['name' => 'Near House']), ['priority' => 'low'] + $mine);
        $theirs = $this->noNet($this->client());
        $this->actingAs($tech);

        $page = Livewire::test(TechTickets::class)->assertSee('Plan my route')->assertSeeInOrder(['Far House', 'Near House']);
        $page->call('planRoute', 24.9, 89.95)->assertSeeInOrder(['2 stops', 'Near House', 'Far House', 'Unknown House'])->assertSee('1 without a saved location')
            ->assertSee('destination=24.93,89.95&amp;waypoints=24.901%2C89.95', false);
        $page->call('clearRoute')->assertSee('Plan my route')->assertSeeInOrder(['Far House', 'Near House']);
        $page->call('planRoute', 51.5, 0)->assertSee('Plan my route');

        $page->call('saveBox', 24.9, 89.95, 10);                                        // no name
        $page->set('boxName', 'SP-9')->call('saveBox', 24.9, 89.95, 400);               // too vague
        $this->assertSame(0, NetworkPoint::count());
        $page->call('saveBox', 24.9012341, 89.95, 10);
        $box = NetworkPoint::firstOrFail();
        $this->assertSame(['splitter', 'SP-9', 24.901234], [$box->type, $box->name, $box->lat]);
        $page->set('boxName', 'SP-9')->call('saveBox', 24.91, 89.95, 10);
        $page->set('boxType', 'tower')->set('boxName', 'T')->call('saveBox', 24.91, 89.95, 10);
        $this->assertSame(1, NetworkPoint::count());

        $page->assertSee('SP-9 (26 m)');
        $page->call('setBox', $near->id, $box->id)->assertSee('Box saved');
        $page->call('setBox', $theirs->id, $box->id);
        $this->assertSame([$box->id, null], [(int) $near->client->fresh()->network_point_id, $theirs->client->fresh()->network_point_id]);
        $page->call('setBox', $near->id, 999999);
        $this->assertSame($box->id, (int) $near->client->fresh()->network_point_id);
        $page->call('setBox', $near->id, '');
        $this->assertNull($near->client->fresh()->network_point_id);
    }
}

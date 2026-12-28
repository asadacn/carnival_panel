<?php

namespace Tests\Feature;

use App\Models\BillFollowup;
use App\Models\CashClosing;
use App\Models\Client;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\FieldCollection;
use App\Models\FieldHandover;
use App\Models\User;
use App\Services\CashBox;
use App\Services\FieldCollections;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\LocalDatabaseTestCase;

/** Collectors on the road: only their own clients, cash with an SMS receipt, handing in, and the office cash box. */
class FieldCollectionTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $sms = [];
    private $rafi;
    private $manager;

    protected function setUp(): void
    {
        parent::setUp();
        CashClosing::query()->delete();
        config(['services.mram.api_key' => 'k', 'services.mram.sender_id' => 's']);
        Http::fake(function ($request) {
            $this->sms[] = (string) $request['msg'];

            return Http::response('SMS SUBMITTED: ID - test123', 200);
        });
        $this->rafi = $this->user('collector', 'Rafi');
        $this->manager = $this->user('manager', 'Mina');
    }

    private function user(string $role, string $name): User
    {
        return User::forceCreate(['name' => $name, 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function client(?User $collector, array $bills = [500], array $o = []): Client
    {
        $n = ++self::$seq;
        $c = Client::create($o + ['name' => 'Road Client ' . $n, 'contact' => '0171300' . str_pad($n, 4, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'rd' . $n . uniqid(), 'status' => 'Active']);
        foreach ($bills as $i => $amount) {
            $d = now()->startOfMonth()->subMonths($i + 1);
            DueBill::create(['client_id' => $c->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d, 'due_date' => $d->copy()->addDays(9), 'amount' => $amount, 'paid_amount' => 0, 'status' => 'unpaid']);
        }
        if ($collector) {
            app(FieldCollections::class)->assign([$c->id], $collector->id, $collector->id);
        }

        return $c;
    }

    private function pay(Client $c, $amount, array $more = [])
    {
        return $this->actingAs($this->rafi)->post(route('collection.pay', $c->id), $more + ['amount' => $amount, 'token' => (string) Str::uuid()]);
    }

    public function test_a_collector_sees_and_touches_only_their_own_clients(): void
    {
        $mine = $this->client($this->rafi);
        $other = $this->client($this->user('collector', 'Sumi'));
        $free = $this->client(null);
        $this->assertSame('collection.mine', Roles::homeRoute($this->rafi));
        $this->actingAs($this->rafi)->get(route('collection.mine'))->assertOk()->assertSee($mine->name)->assertDontSee($other->name)->assertDontSee($free->name);
        $this->pay($other, 500)->assertForbidden();
        $this->post(route('collection.visit', $other->id), ['result' => 'later', 'next_on' => now()->toDateString()])->assertForbidden();
        foreach (['clients.index', 'due-bills.index', 'dashboard', 'field-collection.index', 'field-collection.clients', 'cash-closing.index'] as $route) {
            $this->assertContains($this->get(route($route))->getStatusCode(), [302, 403], $route);
        }
        $this->assertSame(0, DueBillPayment::count());
        $this->actingAs($this->manager)->get(route('collection.mine'))->assertForbidden();
    }

    public function test_cash_pays_the_bills_and_the_client_hears_about_it(): void
    {
        $c = $this->client($this->rafi, [500, 300]);
        $this->pay($c, 400)->assertSessionHas('mc_ok');
        $p = DueBillPayment::orderBy('id')->get();
        $this->assertSame([[300.0, 'cash', $this->rafi->id], [100.0, 'cash', $this->rafi->id]], $p->map(fn ($x) => [(float) $x->amount, $x->payment_method, (int) $x->received_by])->all(), 'oldest bill first');
        // the chat badge asks in between: the message is still there afterwards
        $this->get(route('chat.unread'))->assertOk();
        $this->get(route('collection.mine'))->assertSee('এখনো বাকি ৳400');
        $this->get(route('collection.mine'))->assertDontSee('জমা হয়েছে');
        $this->get(route('collection.mine', ['done' => FieldCollection::value('id')]))->assertSee('৳400 জমা হয়েছে');
        $this->assertCount(1, $this->sms);
        $this->assertStringContainsString('নগদ ৳400', $this->sms[0]);
        $this->assertStringContainsString('কালেক্টর: Rafi', $this->sms[0]);
        $this->assertStringContainsString('বাকি: ৳400', $this->sms[0]);

        // more than is due: only when ticked
        $this->pay($c, 450)->assertSessionHas('mc_bad');
        $this->assertSame(2, DueBillPayment::count());
        $token = (string) Str::uuid();
        $this->pay($c, 450, ['extra' => 1, 'token' => $token])->assertSessionHas('mc_ok');
        // the same form twice (bad signal, double tap)
        $this->pay($c, 450, ['extra' => 1, 'token' => $token])->assertSessionHas('mc_ok');
        $this->assertSame([2, 3, 2], [FieldCollection::count(), DueBillPayment::count(), count($this->sms)]);
        $this->assertSame(850.0, app(FieldCollections::class)->cashOf($this->rafi->id), 'the advance is in the pocket too');
        $this->get(route('collection.mine'))->assertSee('৳850')->assertSee('কোনো ক্লায়েন্টের বিল বাকি নেই');
    }

    public function test_a_visit_without_money_goes_on_the_call_list(): void
    {
        $c = $this->client($this->rafi);
        $this->actingAs($this->rafi)->post(route('collection.visit', $c->id), ['result' => 'nope', 'next_on' => now()->toDateString()])->assertSessionHasErrors('result');
        $this->post(route('collection.visit', $c->id), ['result' => 'promised', 'next_on' => now()->addDays(3)->toDateString(), 'note' => 'Beton pele'])->assertSessionHas('mc_ok');
        $this->assertSame([$c->id, 'promised', $this->rafi->id], [(int) BillFollowup::value('client_id'), BillFollowup::value('result'), (int) BillFollowup::value('user_id')]);
        $this->get(route('collection.mine'));     // shows the message with the name once
        $this->get(route('collection.mine'))->assertDontSee($c->name);
        $this->get(route('collection.mine', ['list' => 'later']))->assertSee($c->name);
        $this->actingAs($this->manager)->get(route('due-bills.call-list', ['list' => 'later']))->assertSee($c->name);
    }

    public function test_handing_in(): void
    {
        $c = $this->client($this->rafi);
        $this->pay($c, 500);
        $take = route('field-collection.receive', $this->rafi->id);
        $this->post($take, ['amount' => 500])->assertForbidden();
        $this->actingAs($this->manager)->get(route('field-collection.index'))->assertOk()->assertSee('Rafi')->assertSee('৳500');
        $this->post($take, ['amount' => 600])->assertSessionHas('fc_bad');
        $this->post($take, ['amount' => 450, 'note' => '50 short'])->assertSessionHas('fc_ok');
        $this->post($take, ['amount' => 450])->assertSessionHas('fc_bad');
        $this->assertSame(50.0, app(FieldCollections::class)->cashOf($this->rafi->id));
        $this->actingAs($this->rafi)->get(route('collection.mine'))->assertSee('৳450')->assertSee('Mina');

        // nobody takes over their own cash
        $this->rafi->forceFill(['role' => 'admin'])->save();
        $this->actingAs($this->rafi->fresh())->post($take, ['amount' => 50])->assertSessionHas('fc_bad');
        $this->delete(route('field-collection.undo', FieldHandover::value('id')))->assertSessionHas('fc_ok');
        $this->assertSame(500.0, app(FieldCollections::class)->cashOf($this->rafi->id));

        // the office deletes a wrong payment: it is not in the pocket any more
        DueBillPayment::first()->delete();
        $this->assertSame(0.0, app(FieldCollections::class)->cashOf($this->rafi->id));
    }

    public function test_the_cash_box_counts_it_when_it_is_handed_in(): void
    {
        $box = app(CashBox::class);
        $box->start(Carbon::today(), 1000, $this->manager->id);
        $c = $this->client($this->rafi);
        $this->pay($c, 600, ['extra' => 1]);
        $this->assertSame(1000.0, $box->position($box->last(), Carbon::today())['expected'], 'still on the road');
        $this->actingAs($this->user('admin', 'Boss'))->get(route('cash-closing.index'))->assertSee('Collectors still hold');

        $this->travel(1)->days();
        $this->actingAs($this->manager)->post(route('field-collection.receive', $this->rafi->id), ['amount' => 600]);
        $p = $box->position($box->last(), Carbon::today());
        $this->assertSame([600.0, 1600.0], [$p['cash_in'], $p['expected']]);
        $this->assertSame([['name' => 'Rafi', 'in' => 600.0, 'out' => 0.0]], $p['people']);
        $box->close(Carbon::today(), ['counted' => 1600], $this->manager->id);
        $this->assertSame(0.0, $box->lateChanges($box->last()));
    }

    public function test_giving_clients_to_collectors(): void
    {
        $a = $this->client(null, [500], ['address' => 'House 1, Mirpur 10']);
        $b = $this->client(null, [], ['address' => 'House 2, Mirpur 10']);
        $d = $this->client(null, [500], ['address' => 'Savar']);
        $url = route('field-collection.assign');
        $this->actingAs($this->manager)->get(route('field-collection.clients', ['q' => 'mirpur']))->assertOk()->assertSee($a->name)->assertSee($b->name)->assertDontSee($d->name);
        $this->get(route('field-collection.clients', ['who' => 'none', 'due' => 1]))->assertSee($a->name)->assertDontSee($b->name);
        $this->post($url, ['to' => $this->rafi->id])->assertSessionHasErrors('ids');
        $this->post($url, ['to' => $this->manager->id, 'ids' => [$a->id]])->assertSessionHasErrors('to');
        $this->post($url, ['to' => $this->rafi->id, 'all' => 1, 'q' => 'mirpur'])->assertSessionHas('fc_ok');
        $ids = app(FieldCollections::class)->clientIds($this->rafi->id);
        sort($ids);
        $this->assertSame([$a->id, $b->id], $ids);
        $sumi = $this->user('collector', 'Sumi');
        $this->post($url, ['to' => $sumi->id, 'ids' => [$a->id]]);
        $this->assertSame([[$b->id], [$a->id]], [app(FieldCollections::class)->clientIds($this->rafi->id), app(FieldCollections::class)->clientIds($sumi->id)]);
        $this->post($url, ['to' => 'none', 'ids' => [$a->id]]);
        $this->assertSame(1, DB::table('field_assignments')->count());
        $this->actingAs($this->rafi)->post($url, ['to' => $this->rafi->id, 'ids' => [$d->id]])->assertForbidden();
    }
}

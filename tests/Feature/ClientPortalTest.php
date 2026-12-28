<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ComplainType;
use App\Models\DueBill;
use App\Models\Isp;
use App\Models\IspSetting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ClientPortal;
use App\Services\PaymentGuide;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Client portal: sign-in by SMS code, only your own bills, complaints, bKash / Nagad steps per ISP. */
class ClientPortalTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('isps')->delete();
        DB::table('isp_settings')->where('key', 'like', 'pay_guide.%')->delete();
        $this->isp('carnival', true, '01770000001');
        $this->isp('bijoy', false, '01770000002');
        config(['services.mram.api_key' => 'k', 'services.mram.sender_id' => 's']);
        Http::fake(function ($request) {
            // one test is many requests in one app, so its after-the-answer work runs again: count each SMS once
            $this->sms = array_values(array_unique(array_merge($this->sms, [$request['contacts'] . '|' . $request['msg']])));

            return Http::response('SMS SUBMITTED: ID - test123', 200);
        });
    }

    private function isp(string $code, bool $default, string $number): Isp
    {
        $isp = Isp::create(['isp_code' => $code, 'isp_name' => ucfirst($code) . ' Net', 'currency_symbol' => '৳', 'is_default' => $default,
            'payment_number' => $number, 'payment_methods' => 'বিকাশ/নগদ', 'billing_phone' => $number]);
        Isp::clearCache();
        IspSetting::clearCache();

        return $isp;
    }

    private function client(string $phone, array $o = []): Client
    {
        return Client::create($o + ['name' => 'Portal Client ' . (++self::$seq), 'contact' => $phone, 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'pc' . self::$seq . uniqid(), 'status' => 'Active', 'password' => 'pppoe-secret']);
    }

    private function bill(Client $c, float $amount, int $monthsAgo = 0, float $paid = 0): DueBill
    {
        $d = now()->startOfMonth()->subMonths($monthsAgo);

        return DueBill::create(['client_id' => $c->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d, 'due_date' => $d->copy()->addDays(9), 'amount' => $amount, 'paid_amount' => $paid, 'status' => $paid >= $amount ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid')]);
    }

    private function lastCode(): string
    {
        $this->assertNotEmpty($this->sms, 'an SMS went out');
        preg_match('/(\d{6})।/u', end($this->sms), $m);

        return $m[1];
    }

    /** Signs in for real and keeps the cookie for the next requests. */
    private function signIn(string $phone): void
    {
        $this->post(route('portal.code'), ['phone' => $phone])->assertRedirect(route('portal.login'))->assertSessionHasNoErrors();
        $res = $this->post(route('portal.verify'), ['code' => $this->lastCode()])->assertRedirect(route('portal.home'));
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === ClientPortal::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        // decrypted, without the prefix Laravel puts in front of a cookie value
        $this->withCookie(ClientPortal::COOKIE, strstr(decrypt($cookie->getValue(), false), '{'));
    }

    public function test_sign_in_with_the_code_and_see_only_your_own_connections(): void
    {
        $mine = $this->client('01711000001');
        $second = $this->client('+8801711000001', ['isp_code' => 'bijoy']);
        $other = $this->client('01711000002');
        $this->bill($mine, 800, 1);
        $this->bill($mine, 800, 0, 300);

        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));
        $this->signIn('01711-000001');
        $this->assertStringStartsWith('8801711000001|', $this->sms[0]);

        $page = $this->get(route('portal.home'))->assertOk()->assertSee($mine->name)->assertSee($second->username)->assertSee('৳1,300')
            ->assertDontSee($other->name)->assertDontSee('pppoe-secret');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->get(route('portal.home', ['c' => $second->id]))->assertOk()->assertSee('Bijoy Net');
        $this->get(route('portal.home', ['c' => $other->id]))->assertNotFound();
        // a client is not a panel user
        $this->get(route('clients.index'))->assertRedirect(route('login'));

        // the code is not readable in the SMS log
        $log = DB::table('sms_logs')->where('message_type', 'portal_code')->latest('id')->first();
        $this->assertStringContainsString('******', $log->sms);
        $this->assertStringNotContainsString($this->lastCode(), $log->sms);

        // the number moves to somebody else: the old phone is out at once
        Client::whereIn('id', [$mine->id, $second->id])->update(['contact' => '01711000009']);
        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));
    }

    public function test_an_unknown_number_gets_the_same_answer_and_no_sms(): void
    {
        $this->client('01711000001');
        $this->post(route('portal.code'), ['phone' => '01799999999'])->assertRedirect(route('portal.login'))->assertSessionHasNoErrors();
        $this->get(route('portal.login'))->assertSee('01799999999')->assertSee('কোডটি লিখুন');
        $this->assertSame([], $this->sms);
        $this->post(route('portal.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->post(route('portal.code'), ['phone' => '12'])->assertSessionHasErrors('phone');
    }

    public function test_codes_are_limited(): void
    {
        $this->client('01711000001');
        $send = fn () => $this->post(route('portal.code'), ['phone' => '01711000001']);
        $send()->assertSessionHasNoErrors();
        $send()->assertSessionHasErrors('phone');       // one a minute
        $this->assertCount(1, $this->sms);

        // five wrong tries burn the code
        $code = $this->lastCode();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < ClientPortal::TRIES; $i++) {
            $this->post(route('portal.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post(route('portal.verify'), ['code' => $code])->assertSessionHasErrors('code');

        // a day's worth of codes for one number
        for ($i = 1; $i < ClientPortal::PER_PHONE_DAY; $i++) {
            $this->travel(2)->minutes();
            $send()->assertSessionHasNoErrors();
        }
        $this->travel(2)->minutes();
        $send()->assertSessionHasErrors('phone');
        $this->assertCount(ClientPortal::PER_PHONE_DAY, $this->sms);

        // old code
        $code = $this->lastCode();
        $this->travel(6)->minutes();
        $this->post(route('portal.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->travelBack();
    }

    public function test_code_works_only_in_the_browser_that_asked(): void
    {
        $this->client('01711000001');
        $this->post(route('portal.code'), ['phone' => '01711000001']);
        $code = $this->lastCode();
        $this->flushSession();
        $this->post(route('portal.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_complaint_becomes_a_ticket(): void
    {
        $c = $this->client('01711000001');
        $other = $this->client('01711000002');
        ComplainType::create(['name' => 'No Internet']);
        $type = ComplainType::create(['name' => 'ইন্টারনেট নেই / No Internet']);
        $this->signIn('01711000001');

        $this->post(route('portal.complain'), ['c' => $other->id, 'problem' => 'slow'])->assertNotFound();
        $this->post(route('portal.complain'), ['c' => $c->id, 'problem' => 'hack'])->assertSessionHasErrors('problem');
        $this->post(route('portal.complain'), ['c' => $c->id, 'problem' => 'no_internet', 'details' => 'sokal theke <b>net</b> nai'])->assertSessionHasNoErrors();

        $t = Ticket::where('client_id', $c->id)->firstOrFail();
        $this->assertSame([$type->id, 'high', 'pending'], [(int) $t->complain_type_id, $t->priority, $t->status]);
        $this->assertStringContainsString('sokal theke', $t->description);
        $this->assertSame('Client portal', $t->timeline()->first()->performed_by);
        $this->get(route('portal.home'))->assertSee('#' . $t->id)->assertDontSee('অভিযোগ পাঠান');

        // one at a time
        $this->post(route('portal.complain'), ['c' => $c->id, 'problem' => 'slow'])->assertSessionHasErrors('problem');
        $this->assertSame(1, Ticket::where('client_id', $c->id)->count());
    }

    public function test_payment_steps_follow_the_isp(): void
    {
        $c = $this->client('01711000001');
        $b = $this->client('01711000001', ['isp_code' => 'bijoy']);
        $this->bill($c, 650);
        $guide = app(PaymentGuide::class);

        // nothing saved: the ISP's payment number
        $steps = $guide->forClient(Isp::forCode('carnival'), $c->username, 650);
        $this->assertSame(['bkash', 'nagad'], array_keys($steps));
        $this->assertStringContainsString('01770000001', implode(' ', $steps['bkash']['steps_text']));
        $this->assertStringContainsString($c->username, implode(' ', $steps['bkash']['steps_text']));

        $admin = User::forceCreate(['name' => 'Boss', 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => 'admin']);
        $bijoy = Isp::forCode('bijoy');
        $save = fn (array $pay) => $this->actingAs($admin)->post(route('isp-settings.update', $bijoy->id), ['isp_code' => 'bijoy', 'isp_name' => 'Bijoy Net', 'pay' => $pay]);
        $save(['bkash' => ['on' => 1, 'type' => 'payment', 'number' => '0177']])->assertSessionHasErrors('pay.bkash.number');
        $save(['bkash' => ['on' => 1, 'type' => 'payment', 'number' => '']])->assertSessionHasErrors('pay.bkash.number');
        $save(['nagad' => ['on' => 1, 'type' => 'bill_pay', 'biller' => '']])->assertSessionHasErrors('pay.nagad.biller');
        $save(['bkash' => ['on' => 1, 'type' => 'bill_pay', 'number' => '', 'biller' => 'Bijoy Online'], 'nagad' => ['on' => 0]])->assertSessionHasNoErrors();
        $this->get(route('isp-settings.index', ['isp_id' => $bijoy->id]))->assertOk()->assertSee('How clients pay')->assertSee('Bijoy Online');
        auth()->logout();

        $this->signIn('01711000001');
        $this->get(route('portal.home', ['c' => $c->id]))->assertSee('01770000001')->assertSee('৳650')->assertSee('Nagad)');
        $this->get(route('portal.home', ['c' => $b->id]))->assertSee('Bijoy Online')->assertSee('Pay Bill')->assertDontSee('*167#')->assertDontSee('01770000001');

        // own wording
        $guide->save($bijoy, ['bkash' => ['on' => 1, 'type' => 'payment', 'number' => '01810000003', 'steps' => "Send {amount} to {number}\n\nRef {id}"]]);
        $this->assertSame(['Send ৳500 to 01810000003', 'Ref bj1'], $guide->forClient($bijoy, 'bj1', 500)['bkash']['steps_text']);
        $this->get('/')->assertOk()->assertSee(route('portal.login'));
    }
}

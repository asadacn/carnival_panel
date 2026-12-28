<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Isp;
use App\Models\IspSetting;
use App\Models\PaymentClaim;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\TicketRating;
use App\Models\User;
use App\Services\AiClient;
use App\Services\ClientPortal;
use App\Services\DueBillService;
use App\Services\NoticeSettings;
use App\Services\PaymentClaims;
use App\Services\PortalHelper;
use App\Services\TicketCloser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Portal: TrxIDs the office approves, stars after a closed ticket, and the first answer to a complaint. */
class PortalExtrasTest extends LocalDatabaseTestCase
{
    private static $seq = 0;
    private $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('isps')->delete();
        DB::table('isp_settings')->whereIn('key', [NoticeSettings::KEY, 'pay_guide.carnival'])->delete();
        Isp::create(['isp_code' => 'carnival', 'isp_name' => 'Carnival Net', 'currency_symbol' => '৳', 'is_default' => true, 'payment_number' => '01770000001', 'payment_methods' => 'বিকাশ/নগদ']);
        Isp::clearCache();
        IspSetting::clearCache();
        config(['services.mram.api_key' => 'k', 'services.mram.sender_id' => 's', 'services.gemini.api_key' => '', 'services.anthropic.api_key' => '', 'app.url' => 'http://localhost']);
        Http::fake(function ($request) {
            $this->sms[] = (string) $request['msg'];

            return Http::response('SMS SUBMITTED: ID - test123', 200);
        });
    }

    private function client(array $o = []): Client
    {
        $n = ++self::$seq;

        return Client::create($o + ['name' => 'Extra Client ' . $n, 'contact' => '0171200' . str_pad($n, 4, '0', STR_PAD_LEFT), 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'ex' . $n . uniqid(), 'status' => 'Active']);
    }

    private function as(Client $c): self
    {
        return $this->withCookie(ClientPortal::COOKIE, json_encode(['phone' => '88' . $c->contact, 'at' => time()]));
    }

    private function bill(Client $c, float $amount, int $monthsAgo = 0): DueBill
    {
        $d = now()->startOfMonth()->subMonths($monthsAgo);

        return DueBill::create(['client_id' => $c->id, 'month' => $d->month, 'year' => $d->year, 'bill_date' => $d, 'due_date' => $d->copy()->addDays(9), 'amount' => $amount, 'paid_amount' => 0, 'status' => 'unpaid']);
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => uniqid() . '@example.test', 'password' => 'x', 'role' => $role]);
    }

    private function paid(Client $c, string $trx, $amount, string $method = 'bkash')
    {
        return $this->as($c)->post(route('portal.paid'), ['c' => $c->id, 'method' => $method, 'trx_id' => $trx, 'amount' => $amount, 'sender' => $c->contact]);
    }

    public function test_trx_ids_are_read_out_of_what_people_type(): void
    {
        $this->assertSame('9A7B6C5D4E', PaymentClaims::cleanTrx(' 9a7b 6c5d-4e '));
        $this->assertSame('9A7B6C5D4E', PaymentClaims::cleanTrx('Send Money Tk 500.00 to 01770000001 successful. Fee Tk 5.00. Balance Tk 12.00. TrxID 9A7B6C5D4E at 29/12/2026 10:15'));
        $this->assertSame('71KQ2B8X', PaymentClaims::cleanTrx("Amount: Tk 500\nTxnID: 71KQ2B8X\nBalance: 3"));
        foreach (['01712345678', '500', '', 'abc', 'আমি টাকা দিয়েছি', '<script>alert(1)</script>'] as $bad) {
            $this->assertNull(PaymentClaims::cleanTrx($bad), $bad);
        }
    }

    public function test_a_reported_payment_pays_the_oldest_bill_only_after_approval(): void
    {
        $c = $this->client();
        $old = $this->bill($c, 800, 1);
        $new = $this->bill($c, 800);
        $this->as($c)->get(route('portal.home'))->assertOk()->assertSee('TrxID দিন');

        $this->paid($c, '9a7b6c5d4e', '১,৮০০')->assertSessionHasNoErrors()->assertSessionHas('portal_paid');
        $claim = PaymentClaim::firstOrFail();
        $this->assertSame(['9A7B6C5D4E', '1800.00', 'pending', $c->contact], [$claim->trx_id, $claim->amount, $claim->status, $claim->sender]);
        $this->assertSame(0, DueBillPayment::count(), 'nothing is paid yet');
        $this->as($c)->get(route('portal.home'))->assertSee('অফিস মিলিয়ে দেখছে')->assertSee('৳1,600');
        $this->paid($c, '9A7B6C5D4E', 1800);
        $this->assertSame(1, PaymentClaim::count(), 'sent twice, kept once');

        // who may approve
        $approve = route('payment-claims.approve', $claim->id);
        $this->actingAs($this->user('staff'))->post($approve, ['amount' => 1800])->assertForbidden();
        $this->actingAs($this->user('manager'))->get(route('payment-claims.index'))->assertOk()->assertSee('9A7B6C5D4E')->assertSee($c->name);
        $this->post($approve, ['amount' => 1800, 'sms' => 1])->assertSessionHas('pc_ok');

        $this->assertSame(['paid', 'paid'], [$old->fresh()->status, $new->fresh()->status]);
        $this->assertSame([[800.0, 'bkash', '9A7B6C5D4E'], [800.0, 'bkash', '9A7B6C5D4E']], DueBillPayment::orderBy('id')->get()->map(fn ($p) => [(float) $p->amount, $p->payment_method, $p->transaction_id])->all());
        $this->assertSame($old->id, (int) DueBillPayment::orderBy('id')->value('due_bill_id'));
        $this->assertEquals(200, ClientWalletTransaction::where('client_id', $c->id)->where('type', 'received')->value('amount'), 'the rest is advance');
        $this->assertCount(1, $this->sms, 'one SMS for both bills');
        $this->assertStringContainsString('কোনো বিল বাকি নেই', $this->sms[0]);

        // approved twice: nothing more is booked
        $this->post($approve, ['amount' => 1800])->assertSessionHas('pc_bad');
        $this->assertSame(2, DueBillPayment::count());
        $this->paid($c, '9A7B6C5D4E', 1800);
        $this->assertSame(1, PaymentClaim::count(), 'a used TrxID is refused');
    }

    public function test_the_office_can_correct_the_amount(): void
    {
        $c = $this->client();
        $bill = $this->bill($c, 800);
        $this->paid($c, 'AAAA1111BB', 800);
        $this->actingAs($this->user('manager'))->post(route('payment-claims.approve', PaymentClaim::value('id')), ['amount' => 500])->assertSessionHas('pc_ok');
        $this->assertSame(['500.00', 'partially_paid'], [$bill->fresh()->paid_amount, $bill->fresh()->status]);
        $this->assertSame([], $this->sms, 'the box was not ticked');
    }

    public function test_one_trx_id_is_never_booked_for_two_clients_or_twice(): void
    {
        [$a, $b] = [$this->client(), $this->client()];
        $this->bill($a, 500);
        $bill = $this->bill($b, 500);
        $this->paid($a, 'SAME1234AB', 500);
        $this->paid($b, 'SAME1234AB', 500);
        [$first, $second] = PaymentClaim::orderBy('id')->pluck('id')->all();
        $this->actingAs($this->user('manager'))->get(route('payment-claims.index'))->assertSee('The same TrxID was given for ' . $b->name);
        $this->post(route('payment-claims.approve', $first), ['amount' => 500])->assertSessionHas('pc_ok');
        $this->post(route('payment-claims.approve', $second), ['amount' => 500])->assertSessionHas('pc_bad');
        $this->assertSame(1, DueBillPayment::count());

        // rejected with a reason the client reads
        $this->post(route('payment-claims.reject', $second), ['reason' => 'other', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('payment-claims.reject', $second), ['reason' => 'not_found', 'sms' => 1])->assertSessionHas('pc_ok');
        $this->assertStringContainsString('মেলেনি', end($this->sms));
        auth()->logout();
        $this->as($b)->get(route('portal.home'))->assertSee('কোনো টাকা পাওয়া যায়নি');

        // the office had already typed it in from the bKash app: only the claim is closed
        $this->paid($b, 'TYPED1234X', 500);
        $this->actingAs($this->user('manager'));
        app(DueBillService::class)->collect($bill, ['amount' => 500, 'payment_method' => 'bkash', 'transaction_id' => 'typed1234x'], ['send_sms' => false]);
        $this->get(route('payment-claims.index'))->assertSee('Already in the books for this client');
        $this->post(route('payment-claims.approve', PaymentClaim::latest('id')->value('id')), ['amount' => 500])->assertSessionHas('pc_ok');
        $this->assertSame(2, DueBillPayment::count());
        $this->assertSame('approved', PaymentClaim::latest('id')->value('status'));
    }

    public function test_bad_reports_are_refused(): void
    {
        [$c, $other] = [$this->client(), $this->client()];
        $bag = fn ($res) => $res->assertSessionHasErrors('paid', null, 'paid');
        $bag($this->paid($c, '01712345678', 500));
        $bag($this->paid($c, 'GOOD1234AB', 'onek'));
        $bag($this->paid($c, 'GOOD1234AB', -5));
        $bag($this->paid($c, 'GOOD1234AB', 500, 'cash'));
        $this->as($c)->post(route('portal.paid'), ['c' => $other->id, 'method' => 'bkash', 'trx_id' => 'GOOD1234AB', 'amount' => 5])->assertNotFound();
        $this->assertSame(0, PaymentClaim::count());
        foreach (['GOOD1234A1', 'GOOD1234A2', 'GOOD1234A3'] as $t) {
            $this->paid($c, $t, 500);
        }
        $bag($this->paid($c, 'GOOD1234A4', 500));
        $this->assertSame(PaymentClaims::MAX_PENDING, PaymentClaim::count());
    }

    private function ticket(Client $c, ?Technician $t = null): Ticket
    {
        return Ticket::create(['client_id' => $c->id, 'description' => 'net nai', 'priority' => 'high', 'status' => 'pending', 'opened_at' => now(), 'technician_id' => optional($t)->id]);
    }

    public function test_the_solved_sms_asks_for_stars(): void
    {
        $tech = Technician::create(['name' => 'Rafiq', 'phone' => '01800000001', 'status' => 'active']);
        $c = $this->client();
        $ticket = $this->ticket($c, $tech);
        app(TicketCloser::class)->close($ticket);
        $this->assertStringNotContainsString('/r/', end($this->sms), 'no link to localhost');
        $this->assertSame(0, TicketRating::count());

        config(['app.url' => 'https://panel.example.com']);
        $ticket->forceFill(['status' => 'pending'])->save();
        app(TicketCloser::class)->close($ticket, 'ok', 'Apnar line thik hoyeche.');
        $row = TicketRating::firstOrFail();
        $this->assertSame("Apnar line thik hoyeche.\nসেবা কেমন লাগল? https://panel.example.com/r/{$row->token}", str_replace("\r", '', end($this->sms)));

        // no sign-in, and nothing private on the page
        $this->get(route('rating.show', $row->token))->assertOk()->assertSee('Rafiq')->assertDontSee($c->name)->assertDontSee($c->contact);
        $this->get('/r/' . str_repeat('x', 10))->assertNotFound();
        $this->get('/r/' . strtr($row->token, array_combine(array_merge(range('a', 'z'), range('A', 'Z')), array_merge(range('A', 'Z'), range('a', 'z')))))->assertNotFound();
        $this->post(route('rating.store', $row->token), ['stars' => 9])->assertSessionHasErrors('stars');
        $this->post(route('rating.store', $row->token), ['stars' => 2, 'comment' => 'Deri <b>kore</b> esheche'])->assertRedirect();
        $this->post(route('rating.store', $row->token), ['stars' => 5]);
        $this->assertSame([2, $tech->id], [$row->fresh()->stars, (int) $row->fresh()->technician_id], 'the first answer stays');
        $this->assertSame('Client rating', $ticket->timeline()->latest('id')->value('action'));

        $this->actingAs($this->user('manager'))->get(route('tickets.ratings'))->assertOk()->assertSee('Rafiq')->assertSee('Deri &lt;b&gt;kore', false);
        $this->actingAs($this->user('staff'))->get(route('tickets.ratings'))->assertForbidden();

        // switched off
        app(NoticeSettings::class)->save(['rating_sms' => false]);
        app(TicketCloser::class)->close($this->ticket($c, $tech));
        $this->assertStringNotContainsString('/r/', end($this->sms));
        $this->travel(20)->days();
        $late = TicketRating::create(['ticket_id' => $this->closedLongAgo($c)->id, 'client_id' => $c->id, 'token' => 'abcdefghij']);
        $this->get(route('rating.show', $late->token))->assertSee('সময় শেষ');
    }

    private function closedLongAgo(Client $c): Ticket
    {
        $t = $this->ticket($c);
        $t->forceFill(['status' => 'closed', 'closed_at' => now()->subDays(15)])->save();

        return $t;
    }

    public function test_rating_from_the_portal(): void
    {
        [$c, $other] = [$this->client(), $this->client()];
        $mine = $this->ticket($c);
        $mine->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $theirs = $this->ticket($other);
        $theirs->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->as($c)->get(route('portal.home'))->assertSee(route('portal.rate', $mine->id));
        $this->as($c)->get(route('portal.rate', $theirs->id))->assertNotFound();
        $this->as($c)->get(route('portal.rate', $mine->id))->assertRedirect(route('rating.show', TicketRating::value('token')));
        $this->post(route('rating.store', TicketRating::value('token')), ['stars' => 5]);
        $this->as($c)->get(route('portal.home'))->assertDontSee('কাজ কেমন হয়েছে জানান');
    }

    private function check(Client $c, string $problem, string $details = '')
    {
        return $this->as($c)->withCredentials()->postJson(route('portal.check'), ['c' => $c->id, 'problem' => $problem, 'details' => $details])->assertOk()->json('answer');
    }

    public function test_first_answer_without_ai_and_the_ticket_after_it(): void
    {
        $c = $this->client(['expiration' => now()->addDays(5)]);
        $this->assertStringContainsString('১ মিনিট', implode(' ', $this->check($c, 'slow', 'net khub slow')['checks']));
        $this->assertNull($this->check($c, 'move'));
        $this->assertSame(0, Ticket::count(), 'asking makes no ticket');

        $this->as($c)->post(route('portal.complain'), ['c' => $c->id, 'problem' => 'slow', 'tried' => '1'])->assertSessionHasNoErrors();
        $note = Ticket::firstOrFail()->timeline()->where('action', 'Client was asked to check first')->value('note');
        $this->assertStringContainsString('রাউটার', $note);
        $this->assertNull($this->check($c, 'slow'), 'one is open already');

        $gone = $this->client(['expiration' => now()->subDays(2)]);
        $this->assertStringContainsString('মেয়াদ শেষ', $this->check($gone, 'no_internet')['message']);
    }

    public function test_first_answer_knows_about_an_outage(): void
    {
        DB::table('areas')->insert(['area' => 'Mirpur', 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < 3; $i++) {
            $this->ticket($this->client(['address' => 'House ' . $i . ', Mirpur']));
        }
        $this->assertStringContainsString('আপনার এলাকা', $this->check($this->client(['address' => 'Mirpur 2']), 'no_internet')['message']);
        $this->assertStringNotContainsString('আপনার এলাকা', $this->check($this->client(['address' => 'Savar']), 'no_internet')['message']);
    }

    public function test_first_answer_from_the_ai(): void
    {
        $fake = new class extends AiClient {
            public $asked = [];
            public $answer;
            public function enabled(): bool { return true; }
            public function ask(string $system, string $prompt, array $schema, string $purpose, string $depth = 'quick', array $files = []): ?array { $this->asked[] = $prompt; return $this->answer; }
        };
        $this->app->instance(AiClient::class, $fake);
        $c = $this->client();

        $fake->answer = ['can_check' => true, 'message' => 'টিভিতে সমস্যা হচ্ছে বুঝেছি।', 'checks' => ['টিভির ওয়াইফাই বন্ধ করে আবার চালু করুন।']];
        $this->assertSame(['টিভির ওয়াইফাই বন্ধ করে আবার চালু করুন।'], $this->check($c, 'slow', 'tv te net slow, call 01712-345678')['checks']);
        $this->assertStringNotContainsString('345678', $fake->asked[0]);
        $this->assertStringNotContainsString($c->name, $fake->asked[0]);

        // a reset wipes the router: that line is left out
        $fake->answer['checks'] = ['রাউটারের রিসেট বাটন চাপুন।', 'রাউটারের কাছে গিয়ে দেখুন।'];
        $this->assertSame(['রাউটারের কাছে গিয়ে দেখুন।'], $this->check($c, 'slow', 'slow')['checks']);
        $fake->answer = null;
        $this->assertNotEmpty($this->check($c, 'slow', 'slow')['checks']);
        $fake->answer = ['can_check' => false, 'message' => '', 'checks' => []];
        $this->assertNull($this->check($c, 'no_internet', 'tar chire rastay pore ache'));

        // only the picked problem: no AI needed; switched off: never asked
        $n = count($fake->asked);
        $this->check($c, 'slow');
        app(NoticeSettings::class)->save(['portal_ai' => false]);
        $this->check($c, 'slow', 'slow');
        $this->assertCount($n, $fake->asked);
        $this->assertFalse(PortalHelper::isSafe('কল করুন 01712345678'));
        $this->assertFalse(PortalHelper::isSafe('Restart the router'));
    }
}

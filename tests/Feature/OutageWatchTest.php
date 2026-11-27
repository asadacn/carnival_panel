<?php

namespace Tests\Feature;

use App\Http\Livewire\TicketManager;
use App\Models\Client;
use App\Models\ComplainType;
use App\Models\Ticket;
use App\Models\User;
use App\Services\OutageWatch;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\LocalDatabaseTestCase;

/** Several "no internet" tickets from one area in a short time: banner + one Telegram alert. */
class OutageWatchTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    /** @var ComplainType */
    private $down;

    /** @var ComplainType */
    private $slow;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->actingAs(User::forceCreate(['name' => 'Desk', 'email' => 'o' . uniqid() . '@example.test', 'password' => bcrypt('secret-pass')]));
        $this->down = ComplainType::create(['name' => 'No internet']);
        $this->slow = ComplainType::create(['name' => 'Slow speed']);

        foreach (['Mirpur', 'Mirpur 10', 'Uttara'] as $a) {
            DB::table('areas')->insert(['area' => $a, 'created_at' => now(), 'updated_at' => now()]);
        }

        config(['services.telegram.bot_token' => 'bot', 'services.telegram.chat_id' => '111', 'services.telegram.group_chat_id' => '-222',
            'services.mram.api_key' => '', 'services.mram.sender_id' => '']);
        Http::swap(new HttpFactory());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
    }

    private function client(string $address, string $isp = 'carnival'): Client
    {
        self::$seq++;

        return Client::create([
            'name' => 'Client ' . self::$seq, 'contact' => '0171600' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT), 'isp_code' => $isp,
            'package' => 'Home 10', 'username' => 'ow' . self::$seq . uniqid(), 'address' => $address, 'status' => 'Active', 'billing_type' => 'prepaid',
        ]);
    }

    private function ticket(Client $c, ?ComplainType $type = null, array $o = []): Ticket
    {
        $t = new Ticket();
        $t->forceFill($o + [
            'client_id' => $c->id, 'complain_type_id' => ($type ?? $this->down)->id, 'description' => '', 'priority' => 'medium',
            'status' => 'pending', 'opened_at' => now(),
        ])->save();

        return $t;
    }

    private function telegramCount(): int
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), 'api.telegram.org') && str_contains((string) $r['text'], 'লাইন ডাউন'))->count();
    }

    public function test_areas_are_found_in_the_address_longest_name_first(): void
    {
        $w = new OutageWatch();
        $this->assertSame(['area:mirpur 10', 'Mirpur 10'], $w->groupFor($this->client('House 4, Road 2, mirpur 10, Dhaka')));
        $this->assertSame(['area:mirpur', 'Mirpur'], $w->groupFor($this->client('Mirpur 2, Dhaka')));
        $this->assertSame('isp:bijoy', $w->groupFor($this->client('Gazipur sadar', 'bijoy'))[0]);
    }

    public function test_which_tickets_mean_no_internet(): void
    {
        $w = new OutageWatch();
        $c = $this->client('Uttara');

        $this->assertTrue($w->isDownTicket($this->ticket($c)));
        $this->assertTrue($w->isDownTicket($this->ticket($c, $this->slow, ['priority' => 'high'])));
        $this->assertTrue($w->isDownTicket($this->ticket($c, $this->slow, ['description' => 'sokal theke net nai'])));
        $this->assertTrue($w->isDownTicket($this->ticket($c, $this->slow, ['description' => 'অনু তে লাল বাতি'])));
        $this->assertFalse($w->isDownTicket($this->ticket($c, $this->slow, ['description' => 'youtube buffer kore'])));
        $this->assertFalse($w->isDownTicket($this->ticket($c, $this->down, ['kind' => Ticket::KIND_NEW_CONNECTION])));
    }

    public function test_three_clients_in_one_area_raise_one_alert_and_a_banner(): void
    {
        $types = ComplainType::orderBy('name')->get();
        $make = function (string $address) {
            $c = $this->client($address);

            return Livewire::test(TicketManager::class)
                ->set('selectedClient', $c->id)
                ->set('complain_type_id', (string) $this->down->id)
                ->call('submitTicket');
        };

        $make('Road 3, Mirpur 10');
        $make('Mirpur 10, Block C');
        // other area and a slow-speed ticket do not count
        $this->ticket($this->client('Uttara sector 7'));
        $this->ticket($this->client('Mirpur 10'), $this->slow);
        $this->assertSame(0, $this->telegramCount());

        $third = $make('Senpara, Mirpur 10');
        $warning = collect(data_get($third->payload, 'effects.dispatches', []))->where('event', 'tk-toast')->pluck('data')->first(fn ($d) => $d['type'] === 'warning' && str_contains($d['message'], 'outage'));
        $this->assertNotNull($warning);
        $this->assertStringContainsString('Possible line outage in Mirpur 10: 3 clients', $warning['message']);
        $this->assertStringContainsString('Telegram alert sent', $warning['message']);
        $this->assertSame(2, $this->telegramCount(), 'owner chat and team group, once each');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org') && $r['chat_id'] === '111' && str_contains($r['text'], '3 জন ক্লায়েন্ট'));

        // fourth one: banner grows, no second alert
        $make('Mirpur 10');
        $this->assertSame(2, $this->telegramCount());

        Livewire::test(TicketManager::class)
            ->assertSee('Possible line outage: Mirpur 10')
            ->assertSee('4 clients without internet')
            ->assertDontSee('Possible line outage: Uttara');
    }

    public function test_old_tickets_do_not_count_and_the_same_client_counts_once(): void
    {
        $a = $this->client('Uttara');
        $this->ticket($a);
        $this->ticket($a);
        $this->ticket($this->client('Uttara'));
        $this->ticket($this->client('Uttara'), null, ['created_at' => now()->subHours(2)]);

        $this->assertSame([], (new OutageWatch())->current());

        $this->ticket($this->client('Uttara'));
        $this->assertSame(3, (new OutageWatch())->current()[0]['clients']);
    }

    public function test_telegram_switched_off_on_the_screen_sends_no_alert(): void
    {
        $this->ticket($this->client('Uttara'));
        $this->ticket($this->client('Uttara'));
        $c = $this->client('Uttara');

        Livewire::test(TicketManager::class)
            ->set('send_telegram', false)
            ->set('selectedClient', $c->id)
            ->set('complain_type_id', (string) $this->down->id)
            ->call('submitTicket')
            ->assertSee('Possible line outage: Uttara');

        $this->assertSame(0, $this->telegramCount());
    }
}

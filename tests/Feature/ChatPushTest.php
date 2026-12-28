<?php

namespace Tests\Feature;

use App\Models\Technician;
use App\Models\Ticket;
use App\Models\Client;
use App\Models\User;
use App\Services\TeamChat;
use App\Services\WebPush;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Chat notifications by web push: keys, encryption a browser can read, who gets one, dead devices. */
class ChatPushTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::swap(new HttpFactory());
    }

    private function user(string $role, array $o = []): User
    {
        return User::forceCreate($o + ['name' => ucfirst($role) . ' ' . (++self::$seq), 'email' => $role . uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'created_at' => now()->subYear()]);
    }

    /** A pretend browser: its own P-256 key and auth secret, like PushSubscription.toJSON(). */
    private function device(): array
    {
        $cfg = DIRECTORY_SEPARATOR === '\\' && is_file(dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf') ? ['config' => dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'] : [];
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + $cfg);
        $ec = openssl_pkey_get_details($key)['ec'];
        $public = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

        return ['key' => $key, 'public' => $public, 'auth' => random_bytes(16)];
    }

    private function subscribe(User $u, array $device, string $endpoint): void
    {
        $this->actingAs($u)->postJson(route('chat.push.store'), [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => WebPush::b64($device['public']), 'auth' => WebPush::b64($device['auth'])],
        ])->assertOk();
    }

    /** What the browser does with the body (RFC 8291), written separately from WebPush::encrypt. */
    private function decrypt(string $body, array $device): string
    {
        $salt = substr($body, 0, 16);
        $idLen = ord($body[20]);
        $serverPublic = substr($body, 21, $idLen);
        $data = substr($body, 21 + $idLen);
        $shared = openssl_pkey_derive(openssl_pkey_get_public(WebPush::pointToPem($serverPublic)), $device['key'], 32);
        $prkKey = hash_hmac('sha256', $shared, $device['auth'], true);
        $ikm = substr(hash_hmac('sha256', "WebPush: info\0" . $device['public'] . $serverPublic . "\x01", $prkKey, true), 0, 32);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
        $plain = openssl_decrypt(substr($data, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($data, -16));
        $this->assertNotFalse($plain, 'the device could not open the message');
        $this->assertSame("\x02", substr($plain, -1), 'last record delimiter');

        return substr($plain, 0, -1);
    }

    public function test_a_message_reaches_the_other_persons_phone_and_they_can_read_it(): void
    {
        $this->assertTrue(WebPush::ready());
        $a = $this->user('manager', ['name' => 'Nila']);
        $b = $this->user('staff');
        $phone = $this->device();
        $this->subscribe($b, $phone, 'https://fcm.googleapis.com/fcm/send/abc123');
        $this->subscribe($a, $this->device(), 'https://fcm.googleapis.com/fcm/send/mine');
        $this->assertSame(2, DB::table('push_subscriptions')->count());

        Http::fake(['*' => Http::response('', 201)]);
        $chat = app(TeamChat::class);
        $conv = $chat->direct($a, $b);
        $m = $chat->send($a, $conv, 'Router ta kothay rakhsen?');
        $this->assertSame(1, $chat->notify($m, $a), 'only the other person, not the sender');

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) use ($phone, $conv) {
            if ($r->url() !== 'https://fcm.googleapis.com/fcm/send/abc123') {
                return false;
            }
            $this->assertSame('aes128gcm', $r->header('Content-Encoding')[0]);
            $this->assertSame('86400', $r->header('TTL')[0]);

            // VAPID: a JWT for the push service, signed with the panel key
            $this->assertMatchesRegularExpression('/^vapid t=([^,]+), k=(.+)$/', $r->header('Authorization')[0]);
            preg_match('/^vapid t=([^,]+), k=(.+)$/', $r->header('Authorization')[0], $mm);
            [$h, $p, $sig] = explode('.', $mm[1]);
            $claims = json_decode(WebPush::unb64($p), true);
            $this->assertSame('https://fcm.googleapis.com', $claims['aud']);
            $this->assertGreaterThan(time(), $claims['exp']);
            $raw = WebPush::unb64($sig);
            $int = fn ($x) => (ord(ltrim($x, "\0")[0] ?? "\0") & 0x80 ? "\0" : '') . ltrim($x, "\0");
            $r1 = $int(substr($raw, 0, 32));
            $s1 = $int(substr($raw, 32));
            $seq = "\x02" . chr(strlen($r1)) . $r1 . "\x02" . chr(strlen($s1)) . $s1;
            $der = "\x30" . chr(strlen($seq)) . $seq;
            $this->assertSame(1, openssl_verify($h . '.' . $p, $der, WebPush::pointToPem(WebPush::unb64($mm[2])), OPENSSL_ALGO_SHA256));

            $msg = json_decode($this->decrypt($r->body(), $phone), true);
            $this->assertSame('Nila', $msg['title']);
            $this->assertSame('Router ta kothay rakhsen?', $msg['body']);
            $this->assertSame('/chat?c=' . $conv->id, $msg['url']);

            return true;
        });
    }

    public function test_sending_from_the_page_notifies_and_a_dead_push_service_does_not_break_it(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $this->subscribe($b, $this->device(), 'https://fcm.googleapis.com/fcm/send/abc');
        $tries = 0;
        Http::fake(function () use (&$tries) {
            $tries++;
            throw new \Illuminate\Http\Client\ConnectionException('down');
        });
        $this->actingAs($a)->postJson(route('chat.send', app(TeamChat::class)->team()->id), ['body' => 'hello'])->assertOk();
        $this->assertSame(1, $tries);
        $this->assertSame(1, DB::table('push_subscriptions')->count(), 'kept: the service was down, not the phone gone');
    }

    public function test_who_gets_a_notification(): void
    {
        $chat = app(TeamChat::class);
        $rafiq = Technician::create(['name' => 'Rafiq', 'phone' => '01711000201', 'status' => 'active']);
        $sumon = Technician::create(['name' => 'Sumon', 'phone' => '01711000202', 'status' => 'active']);
        $staff = $this->user('staff');
        $manager = $this->user('manager');
        $tech = $this->user('technician', ['technician_id' => $rafiq->id]);
        $otherTech = $this->user('technician', ['technician_id' => $sumon->id]);
        $off = $this->user('staff', ['is_active' => 0]);

        $this->assertEqualsCanonicalizing([$manager->id, $tech->id, $otherTech->id], $chat->recipients($chat->team(), $staff));

        $client = Client::create(['name' => 'Karim', 'contact' => '01712000001', 'isp_code' => 'carnival', 'package' => 'P', 'username' => 'cp' . uniqid(), 'status' => 'Active']);
        $t = new Ticket();
        $t->forceFill(['client_id' => $client->id, 'technician_id' => $rafiq->id, 'description' => 'x', 'priority' => 'high', 'status' => 'in_progress', 'opened_at' => now()])->save();
        $conv = $chat->forTicket($t);
        $this->assertEqualsCanonicalizing([$manager->id, $tech->id], $chat->recipients($conv, $staff));

        // closed: only its technician and those who took part
        $t->forceFill(['status' => 'closed'])->save();
        $conv->refresh();
        $chat->send($staff, $conv, 'done?');
        $this->assertEqualsCanonicalizing([$staff->id], $chat->recipients($conv->fresh(), $tech));
        $this->assertEqualsCanonicalizing([$staff->id, $tech->id], $chat->recipients($conv->fresh(), $manager));
        $this->assertNotContains($off->id, $chat->recipients($chat->team(), $staff));
    }

    public function test_a_forgotten_device_is_removed_and_bad_subscriptions_are_refused(): void
    {
        $a = $this->user('manager');
        $b = $this->user('staff');
        $this->subscribe($b, $this->device(), 'https://updates.push.services.mozilla.com/wpush/v2/gone');
        Http::fake(['*' => Http::response('', 410)]);
        $chat = app(TeamChat::class);
        $m = $chat->send($a, $chat->team(), 'hello');
        $this->assertSame(0, $chat->notify($m, $a));
        $this->assertSame(0, DB::table('push_subscriptions')->count());

        $this->actingAs($b)->postJson(route('chat.push.store'), ['endpoint' => 'http://evil.test/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertStatus(422);
        $this->actingAs($b)->postJson(route('chat.push.store'), ['endpoint' => 'https://fcm.googleapis.com/x'])->assertStatus(422);

        // the same phone, signed in as someone else, belongs to them now
        $d = $this->device();
        $this->subscribe($a, $d, 'https://fcm.googleapis.com/fcm/send/shared');
        $this->subscribe($b, $d, 'https://fcm.googleapis.com/fcm/send/shared');
        $this->assertSame([$b->id], DB::table('push_subscriptions')->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($b)->deleteJson(route('chat.push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/shared'])->assertOk();
        $this->assertSame(0, DB::table('push_subscriptions')->count());
    }

    public function test_signing_out_stops_the_notifications_on_that_device(): void
    {
        $a = $this->user('staff');
        $this->subscribe($a, $this->device(), 'https://fcm.googleapis.com/fcm/send/this-phone');
        $this->subscribe($a, $this->device(), 'https://fcm.googleapis.com/fcm/send/other-phone');
        $this->actingAs($a)->post('/logout', ['push_endpoint' => 'https://fcm.googleapis.com/fcm/send/this-phone'])->assertRedirect();
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/other-phone'], DB::table('push_subscriptions')->pluck('endpoint')->all());
    }

    public function test_an_old_settings_cache_never_replaces_the_keys(): void
    {
        $key = WebPush::keyForPage();
        \Illuminate\Support\Facades\Cache::put(\App\Models\IspSetting::CACHE_KEY, ['isp_name' => 'x'], 3600);
        $this->assertSame($key, WebPush::keyForPage());
    }

    public function test_only_real_push_services_are_accepted(): void
    {
        $this->assertTrue(WebPush::isPushService('https://web.push.apple.com/abc'));
        $this->assertFalse(WebPush::isPushService('https://127.0.0.1/abc'));
        $this->assertFalse(WebPush::isPushService('https://evilgoogleapis.com/abc'));
        $this->assertFalse(WebPush::isPushService('http://fcm.googleapis.com/abc'));
    }

    public function test_the_page_gets_the_key_and_the_service_worker_shows_pushes(): void
    {
        $this->actingAs($this->user('staff'));
        $key = WebPush::keyForPage();
        $this->assertSame(65, strlen(WebPush::unb64($key)));
        $this->assertSame($key, WebPush::keyForPage(), 'made once, then kept');
        $this->get(route('clients.index'))->assertOk()->assertSee('data-push-key="' . $key . '"', false);
        $this->get('/sw.js')->assertOk()->assertSee("addEventListener('push'", false);
    }
}

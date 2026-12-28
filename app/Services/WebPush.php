<?php

namespace App\Services;

use App\Models\IspSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Web push without a library: VAPID (RFC 8292) to say who sends, and the message encrypted for
 * the device (RFC 8291, aes128gcm). The phone's browser wakes the service worker, which shows the
 * notification even when the panel is closed.
 *
 * The key pair is made once and kept in isp_settings (the hosted panel and the office PC share the
 * database, so both must sign with the same key). Changing it means every device subscribes again.
 */
class WebPush
{
    private const SETTING = 'webpush_secret_keys';      // "secret" keeps it out of the activity log

    private static $ready;

    public static function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = Schema::hasTable('push_subscriptions') && function_exists('openssl_pkey_derive');
        }

        return self::$ready;
    }

    /** The public key the browser needs to subscribe (base64url, 65-byte point). */
    public function publicKey(): string
    {
        return $this->keys()['public'];
    }

    /** For the page: the key, or '' when push cannot work here (not migrated, no EC support). */
    public static function keyForPage(): string
    {
        if (!static::ready()) {
            return '';
        }
        try {
            return app(static::class)->publicKey();
        } catch (\Throwable $e) {
            Log::warning('Web push keys unavailable', ['error' => $e->getMessage()]);

            return '';
        }
    }

    /** @return array{public: string, private: string} */
    private function keys(): array
    {
        $saved = json_decode((string) IspSetting::get(self::SETTING), true);
        if (!empty($saved['public']) && !empty($saved['private'])) {
            return $saved;
        }
        // The settings cache can be an hour old (each server has its own), so ask the database before
        // making keys, and never overwrite: a new pair would silence every phone already subscribed.
        $value = IspSetting::where('key', self::SETTING)->value('value');
        if (!$value) {
            $key = $this->newKey();
            if (!openssl_pkey_export($key, $pem, null, $this->opensslConfig())) {
                throw new RuntimeException('Could not save the push key: ' . openssl_error_string());
            }
            DB::table('isp_settings')->insertOrIgnore([
                'key' => self::SETTING, 'value' => json_encode(['public' => self::b64($this->rawPublic($key)), 'private' => $pem]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $value = IspSetting::where('key', self::SETTING)->value('value');      // whoever was first
        }
        IspSetting::clearCache();

        return json_decode((string) $value, true);
    }

    /** Only the push services of real browsers: the panel posts to this address itself. */
    public static function isPushService(string $endpoint): bool
    {
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        return parse_url($endpoint, PHP_URL_SCHEME) === 'https'
            && (bool) preg_match('/(^|\.)(googleapis\.com|push\.services\.mozilla\.com|notify\.windows\.com|push\.apple\.com)$/', $host);
    }

    /** Signed out on this device: it must not keep showing that person's messages. */
    public static function forget(string $endpoint): void
    {
        if ($endpoint !== '' && static::ready()) {
            DB::table('push_subscriptions')->where('endpoint_hash', hash('sha256', $endpoint))->delete();
        }
    }

    // ── Sending ──────────────────────────────────────────────────────────────

    /**
     * Sends $payload (title, body, url, tag) to every device of these users.
     * Devices the push service has forgotten (404 / 410) are removed.
     *
     * @return int how many devices accepted it
     */
    public function toUsers(array $userIds, array $payload): int
    {
        if (!static::ready() || !$userIds) {
            return 0;
        }
        $subs = DB::table('push_subscriptions')->whereIn('user_id', $userIds)->get();
        $ok = 0;
        foreach ($subs as $sub) {
            try {
                $status = $this->send($sub, $payload);
            } catch (\Throwable $e) {
                Log::warning('Web push failed', ['subscription' => $sub->id, 'error' => $e->getMessage()]);
                continue;
            }
            if ($status === 404 || $status === 410) {
                DB::table('push_subscriptions')->where('id', $sub->id)->delete();
            } elseif ($status >= 200 && $status < 300) {
                $ok++;
                DB::table('push_subscriptions')->where('id', $sub->id)->update(['last_sent_at' => now()]);
            } else {
                Log::warning('Web push refused', ['subscription' => $sub->id, 'status' => $status]);
            }
        }

        return $ok;
    }

    /** @return int HTTP status of the push service */
    public function send(object $sub, array $payload): int
    {
        $body = $this->encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::unb64($sub->p256dh), self::unb64($sub->auth));
        $parts = parse_url($sub->endpoint);
        $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $response = Http::withHeaders([
            'TTL'              => '86400',
            'Urgency'          => 'high',
            'Content-Encoding' => 'aes128gcm',
            'Authorization'    => 'vapid t=' . $this->jwt($audience) . ', k=' . $this->publicKey(),
        ])->timeout(10)->withBody($body, 'application/octet-stream')->post($sub->endpoint);

        return $response->status();
    }

    /** VAPID token: who is sending, signed with the panel's private key (ES256). */
    private function jwt(string $audience): string
    {
        $url = (string) config('app.url');
        $subject = str_starts_with($url, 'https://') ? rtrim($url, '/') : 'mailto:push@' . (parse_url($url, PHP_URL_HOST) ?: 'panel.local');
        $input = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.'
            . self::b64(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($input, $der, $this->keys()['private'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the push token.');
        }

        return $input . '.' . self::b64(self::derToRaw($der));
    }

    /** RFC 8291: encrypt the message so only that device can read it. */
    public function encrypt(string $plain, string $uaPublic, string $authSecret): string
    {
        $local = $this->newKey();
        $localPublic = $this->rawPublic($local);
        $shared = openssl_pkey_derive(openssl_pkey_get_public(self::pointToPem($uaPublic)), $local, 32);
        if ($shared === false) {
            throw new RuntimeException('Could not agree on a key with the device.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $localPublic, $authSecret);
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        return $salt . pack('N', 4096) . chr(strlen($localPublic)) . $localPublic . $cipher . $tag;
    }

    // ── Key helpers ──────────────────────────────────────────────────────────

    private function newKey()
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + $this->opensslConfig());
        if ($key === false) {
            throw new RuntimeException('OpenSSL cannot make EC keys here: ' . openssl_error_string());
        }

        return $key;
    }

    /** Windows PHP needs to be told where openssl.cnf is; Linux hosting finds its own. */
    private function opensslConfig(): array
    {
        if (getenv('OPENSSL_CONF') || DIRECTORY_SEPARATOR !== '\\') {
            return [];
        }
        $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';

        return is_file($cnf) ? ['config' => $cnf] : [];
    }

    private function rawPublic($key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** A raw P-256 point (65 bytes) as a PEM public key. */
    public static function pointToPem(string $point): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** openssl_sign gives a DER sequence; JWT wants r and s as 32 bytes each. */
    public static function derToRaw(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7f : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = substr($der, $pos + 2, $len);
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }

        return $out;
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (4 - strlen($text) % 4) % 4));
    }
}

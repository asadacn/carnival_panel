<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign-in of the client portal: mobile number, then a code by SMS. Not related to panel users.
 *
 * - The answer is the same whether or not the number belongs to a client, so nobody can find out who our clients are.
 * - The code only works in the browser that asked for it, for 5 minutes and 5 tries.
 * - Signed in = an encrypted cookie with the phone number (30 days, so clients do not need a paid SMS every visit).
 *   Which clients it opens is looked up on every request: change the number on a client and the old phone is out.
 */
class ClientPortal
{
    public const COOKIE = 'client_portal';
    public const DAYS = 30;
    public const CODE_MINUTES = 5;
    public const TRIES = 5;
    public const RESEND_SECONDS = 60;

    /** Every SMS costs money: limits per number, per connection and for everyone together. */
    public const PER_PHONE_DAY = 6;
    public const PER_IP_HOUR = 30;
    public const ALL_PER_DAY = 300;

    private const SESSION = 'client_portal_login';

    /** Every connection registered on this number (one person often has several). */
    public function clients(string $phone): Collection
    {
        return Client::where('contact', 'like', '%' . substr($phone, -10))
            ->orderByRaw('closed_at IS NOT NULL')->orderBy('id')->get()
            ->filter(fn (Client $c) => SmsGateway::normalize($c->contact) === $phone)->values();
    }

    /** Null when the code step can start, else the message to show. $phone is 8801XXXXXXXXX. */
    public function start(Request $request, string $phone): ?string
    {
        if (RateLimiter::tooManyAttempts('portal-wait:' . $phone, 1)) {
            $wait = RateLimiter::availableIn('portal-wait:' . $phone);

            return "একটু আগেই কোড পাঠানো হয়েছে। {$wait} সেকেন্ড পর আবার চেষ্টা করুন।";
        }
        $limits = [
            ['portal-phone:' . $phone, self::PER_PHONE_DAY, 86400],
            ['portal-ip:' . $request->ip(), self::PER_IP_HOUR, 3600],
        ];
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return 'অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন অথবা অফিসে কল করুন।';
            }
        }
        RateLimiter::hit('portal-wait:' . $phone, self::RESEND_SECONDS);
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        $token = Str::random(40);
        $request->session()->put(self::SESSION, ['token' => $token, 'phone' => $phone]);
        $client = $this->clients($phone)->first();

        if ($client) {
            if (RateLimiter::tooManyAttempts('portal-all', self::ALL_PER_DAY)) {
                Log::error('Client portal: the daily limit of login SMS is reached', ['limit' => self::ALL_PER_DAY]);
            } else {
                RateLimiter::hit('portal-all', 86400);
                $code = (string) random_int(100000, 999999);
                Cache::put('portal-code:' . $token, Hash::make($code), now()->addMinutes(self::CODE_MINUTES));
                // after the answer: the page takes equally long for a number we do not know
                app()->terminating(fn () => $this->sendCode($client, $phone, $code));
            }
        }

        return null;
    }

    private function sendCode(Client $client, string $phone, string $code): void
    {
        try {
            // staff can read the SMS log, so the code itself is not written there
            app(SmsGateway::class)->sendAndLog($phone, self::codeText($code), $client->id, $client->username, 'portal_code', SmsGateway::TYPE_UNICODE, self::codeText('******'));
        } catch (\Throwable $e) {
            Log::error('Client portal: login SMS failed: ' . $e->getMessage(), ['client_id' => $client->id]);
        }
    }

    /** One SMS part (70 characters). */
    public static function codeText(string $code): string
    {
        return "আপনার লগইন কোড {$code}। ৫ মিনিট কার্যকর। কাউকে দেবেন না।";
    }

    /** The number waiting for its code in this browser. */
    public function waitingPhone(Request $request): ?string
    {
        return $request->session()->get(self::SESSION . '.phone');
    }

    /** Signs in and returns true, or false for a wrong / old code. */
    public function verify(Request $request, string $code): bool
    {
        $login = $request->session()->get(self::SESSION);
        if (!$login) {
            return false;
        }
        $key = 'portal-code:' . $login['token'];
        $tries = 'portal-try:' . $login['token'];
        if (RateLimiter::hit($tries, self::CODE_MINUTES * 60) > self::TRIES) {
            Cache::forget($key);
        }
        $hash = Cache::get($key);
        if (!$hash || !Hash::check($code, $hash)) {
            return false;
        }

        Cache::forget($key);
        $request->session()->forget(self::SESSION);
        $request->session()->regenerate();
        Cookie::queue(cookie(self::COOKIE, json_encode(['phone' => $login['phone'], 'at' => time()]), self::DAYS * 1440, null, null, $request->isSecure(), true, false, 'lax'));

        return true;
    }

    /** 8801XXXXXXXXX of the signed-in client, or null. */
    public function phone(Request $request): ?string
    {
        $data = json_decode((string) $request->cookie(self::COOKIE), true);
        if (!is_array($data) || (int) ($data['at'] ?? 0) < time() - self::DAYS * 86400) {
            return null;
        }

        return SmsGateway::normalize($data['phone'] ?? '');
    }

    public function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }
}

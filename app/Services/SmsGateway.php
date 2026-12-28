<?php

namespace App\Services;

use App\Models\SMSLOG;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The one place that talks to the SMS gateway (MRAM) and works out what its answer means.
 *
 * Why this exists: the gateway answers HTTP 200 even when it refuses a message. A refusal is just a bare
 * number in the body ("1007"), a success is "SMS SUBMITTED: ID - ...". The old sms() helper only looked for the
 * words "error" / "failed", so every refusal was recorded as "sent" and nobody was told (the local log holds dozens
 * of "1007" answers that were reported as delivered while the SMS balance was almost empty).
 *
 * send() returns a result array instead of a bare true / false:
 *   ok         bool         the gateway accepted the message
 *   submitted  int          how many valid numbers were handed over
 *   invalid    string[]     numbers that were dropped because they are not valid mobile numbers
 *   message_id string|null  the gateway's id for the submission
 *   code       string|null  the gateway's error code, when it gave one
 *   kind       string|null  why it failed: balance | auth | sender | ip | limit | config | server | number | content | spam | network | unknown
 *   systemic   bool         true when no message can go through until something is fixed (balance, login, sender id ...)
 *   error      string|null  a sentence a person can act on
 *   raw        string|null  the gateway's answer, as it came
 *   status     int          HTTP status (0 when there was no answer)
 */
class SmsGateway
{
    public const TYPE_UNICODE = 'unicode';

    /** Failures that will repeat for every message: a campaign stops and keeps the rest waiting instead of failing them. */
    private const SYSTEMIC_KINDS = ['balance', 'auth', 'sender', 'ip', 'limit', 'config', 'server'];

    /** What the gateway's error codes mean (the code is always shown next to the text, so a wrong guess cannot hide it). */
    private const CODES = [
        '1002' => ['sender',  'The sender ID is not registered on the SMS account'],
        '1004' => ['spam',    'The gateway flagged the message as spam'],
        '1007' => ['balance', 'Not enough SMS balance: top up the SMS account'],
        '1008' => ['content', 'The message text is empty'],
        '1010' => ['auth',    'The SMS account login was refused'],
        '1011' => ['auth',    'The SMS account user was refused'],
        '1012' => ['number',  'The gateway rejected the mobile number'],
        '1013' => ['limit',   'The gateway request limit was reached: wait a moment and try again'],
        '1015' => ['content', 'The gateway refused the message content'],
        '1016' => ['ip',      "This server's IP address is not allowed on the SMS account"],
    ];

    // ── Numbers ───────────────────────────────────────────────────────────────

    /** 01712345678 / +8801712345678 / 1712345678 -> 8801712345678, or null when it is not a mobile number. */
    public static function normalize($raw): ?string
    {
        $number = preg_replace('/\D/', '', (string) $raw);

        if (strpos($number, '01') === 0) {
            $number = '88' . $number;
        } elseif (strpos($number, '1') === 0) {
            $number = '880' . $number;
        }

        return preg_match('/^8801\d{9}$/', $number) ? $number : null;
    }

    /**
     * Split a list of numbers into the valid ones (normalised, each once) and the invalid ones (as given).
     *
     * @param  string|array|\Illuminate\Support\Collection $contacts
     * @return array{0: string[], 1: string[]}
     */
    public static function partition($contacts): array
    {
        if ($contacts instanceof \Illuminate\Support\Collection) {
            $contacts = $contacts->all();
        }
        if (is_string($contacts)) {
            $contacts = [$contacts];
        }

        $valid   = [];
        $invalid = [];

        foreach ((array) $contacts as $raw) {
            $number = self::normalize($raw);
            if ($number === null) {
                if (trim((string) $raw) !== '') {
                    $invalid[] = trim((string) $raw);
                }
            } else {
                $valid[$number] = $number;   // keyed: the same number twice is sent (and paid for) once
            }
        }

        return [array_values($valid), $invalid];
    }

    // ── Size of a message ─────────────────────────────────────────────────────

    /** Characters the way the phone counts them (UTF-16 units): an emoji is 2. */
    public static function length(string $text): int
    {
        return (int) (strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2);
    }

    /**
     * SMS parts one message costs. Every message of this panel goes out as unicode, so the limit is 70
     * characters for a single part and 67 per part once it needs more. (The page counter used to count English text
     * by the cheaper 160-character rule, so it promised half the parts the gateway actually charged.)
     */
    public static function parts(string $text): int
    {
        $length = self::length($text);

        return $length <= 70 ? 1 : (int) ceil($length / 67);
    }

    // ── Sending ───────────────────────────────────────────────────────────────

    /**
     * @param string|array|\Illuminate\Support\Collection $contacts
     */
    public function send($contacts, string $message, string $type = self::TYPE_UNICODE): array
    {
        $result = [
            'ok' => false, 'submitted' => 0, 'invalid' => [], 'message_id' => null, 'code' => null,
            'kind' => null, 'systemic' => false, 'error' => null, 'raw' => null, 'status' => 0,
        ];

        list($numbers, $invalid) = self::partition($contacts);
        $result['invalid'] = $invalid;

        $apiKey   = trim((string) config('services.mram.api_key'));
        $senderId = trim((string) config('services.mram.sender_id'));

        if ($apiKey === '' || $senderId === '') {
            Log::error('SMS request rejected before API call', [
                'has_api_key' => $apiKey !== '', 'has_senderid' => $senderId !== '', 'contact_count' => count($numbers),
            ]);

            return self::failed($result, 'config', 'The SMS gateway is not set up: MRAM_API_KEY / MRAM_SENDER_ID are missing in .env.');
        }

        if (!$numbers) {
            return self::failed($result, 'number', 'No valid mobile number (it has to look like 01XXXXXXXXX).');
        }

        if (trim($message) === '') {
            return self::failed($result, 'content', 'The message text is empty.');
        }

        try {
            $response = Http::timeout(20)->asForm()->post(self::endpoint('/smsapi'), [
                'api_key'  => $apiKey,
                'type'     => $type,
                'contacts' => implode('+', $numbers),   // one request for many numbers, as the gateway expects
                'senderid' => $senderId,
                'msg'      => $message,
            ]);
        } catch (\Throwable $e) {
            Log::error('SMS exception: ' . $e->getMessage(), ['contact_count' => count($numbers)]);

            // The request may have reached the gateway before the answer got lost: do not claim either way.
            return self::failed($result, 'network', 'The SMS gateway did not answer (network problem or timeout). The message may or may not have gone out: check the SMS log before sending it again.');
        }

        $body = (string) $response->body();
        $result['raw']       = $body;
        $result['status']    = $response->status();
        $result['submitted'] = count($numbers);

        $verdict = self::interpret($body, $response->status());
        $result  = array_merge($result, $verdict);

        if ($verdict['ok']) {
            Log::info('SMS API response', ['contact_count' => count($numbers), 'status' => $response->status(), 'response' => $body]);
        } else {
            Log::error('SMS API failed', ['contact_count' => count($numbers), 'status' => $response->status(), 'response' => $body]);
        }

        return $result;
    }

    /**
     * send() plus the sms_logs row: the log keeps the gateway's reason and message id, not a generic "failed".
     *
     * @param int|null    $clientId
     * @param string|null $username    shown in the log as the client's ID
     * @param string      $messageType single | bill | bill_payment | reminder | wallet | ticket | ...
     */
    public function sendAndLog($contacts, string $message, $clientId = null, ?string $username = null, string $messageType = 'single', string $type = self::TYPE_UNICODE, ?string $logText = null): array
    {
        $result = $this->send($contacts, $message, $type);

        try {
            $log = new SMSLOG();
            $log->client_id          = $clientId;
            $log->client_identifier  = $username;
            $log->user_id            = auth()->id();
            $log->contact            = is_array($contacts) ? implode(',', $contacts) : (string) $contacts;
            $log->sms                = $logText ?? $message;   // $logText: what may be shown in the SMS log (login codes)
            $log->character_count    = mb_strlen($message, 'UTF-8');
            $log->sms_count          = self::parts($message);
            $log->message_type       = $messageType;
            $log->encoding           = $type;
            $log->gateway            = 'mram';
            $log->gateway_message_id = $result['message_id'];
            $log->gateway_response   = ['response' => $result['raw'], 'code' => $result['code']];
            $log->status             = $result['ok'] ? '1' : '0';
            $log->error_message      = $result['ok'] ? null : ($result['error'] ?: 'Gateway dispatch failed');
            $log->sent_at            = $result['ok'] ? now() : null;
            $log->save();
        } catch (\Throwable $e) {
            Log::error('SMS log persistence failed: ' . $e->getMessage());
        }

        return $result;
    }

    /**
     * Work out what the gateway's answer means.
     *
     * @return array{ok: bool, message_id: ?string, code: ?string, kind: ?string, systemic: bool, error: ?string}
     */
    public static function interpret(string $body, int $status): array
    {
        $text = trim($body);

        $verdict = ['ok' => false, 'message_id' => null, 'code' => null, 'kind' => null, 'systemic' => false, 'error' => null];

        if ($status >= 500) {
            return self::mark($verdict, 'server', 'The SMS gateway has a problem on its side (HTTP ' . $status . '). Nothing was sent: try again in a few minutes.');
        }

        if (stripos($text, 'SMS SUBMITTED') !== false) {
            $verdict['ok'] = true;
            if (preg_match('/ID\s*-\s*([A-Za-z0-9._\-]+)/', $text, $m)) {
                $verdict['message_id'] = $m[1];
            }

            return $verdict;
        }

        // A bare number ("1007") or "1007: text": the gateway's error code.
        if (preg_match('/^(\d{3,5})\s*(?:[:\-].*)?$/s', $text, $m)) {
            $code = $m[1];
            list($kind, $meaning) = self::CODES[$code] ?? ['unknown', 'The SMS gateway refused the request'];

            return self::mark($verdict, $kind, $meaning . ' (code ' . $code . ').', $code);
        }

        if ($status < 200 || $status >= 300) {
            return self::mark($verdict, 'unknown', 'The SMS gateway answered with HTTP ' . $status . '.');
        }

        if (stripos($text, 'error') !== false || stripos($text, 'failed') !== false) {
            return self::mark($verdict, 'unknown', 'The SMS gateway said: ' . self::shorten($text));
        }

        // An answer we do not know the shape of, but it is not a refusal: keep treating it as accepted.
        $verdict['ok'] = true;

        return $verdict;
    }

    /** Current SMS balance in BDT as the gateway reports it, or null when it cannot be read. */
    public function balance(): ?string
    {
        $apiKey = trim((string) config('services.mram.api_key'));
        if ($apiKey === '') {
            return null;
        }

        foreach (['/miscapi/' . $apiKey . '/getBalance', '/miscapi/' . $apiKey . '/balance'] as $path) {
            try {
                $response = Http::timeout(10)->get(self::endpoint($path));
                if (!$response->successful()) {
                    continue;
                }

                $body = trim((string) $response->body());
                if (preg_match('/BDT\s*([\d,.]+)/i', $body, $m)) {
                    return str_replace(',', '', $m[1]);
                }
                if (is_numeric($body)) {
                    return $body;
                }
            } catch (\Throwable $e) {
                Log::warning('SMS balance API exception', ['error' => $e->getMessage()]);   // never log the URL: it carries the API key
            }
        }

        return null;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public static function endpoint(string $path): string
    {
        $base = rtrim((string) (config('services.mram.base_url') ?: 'https://sms.mram.com.bd'), '/');

        return $base . $path;
    }

    private static function failed(array $result, string $kind, string $error): array
    {
        return array_merge($result, self::mark(['ok' => false, 'message_id' => null, 'code' => null, 'kind' => null, 'systemic' => false, 'error' => null], $kind, $error));
    }

    private static function mark(array $verdict, string $kind, string $error, ?string $code = null): array
    {
        $verdict['ok']       = false;
        $verdict['kind']     = $kind;
        $verdict['systemic'] = in_array($kind, self::SYSTEMIC_KINDS, true);
        $verdict['error']    = $error;
        $verdict['code']     = $code;

        return $verdict;
    }

    private static function shorten(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return mb_strlen($text) > 160 ? mb_substr($text, 0, 160) . '…' : $text;
    }
}

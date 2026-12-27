<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientExpiryAlert;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic SMS to ISP clients about their expiry date: some days before, on the day, some days
 * after. (Hotspot clients have their own, see HotspotNotifier.)
 *
 * run() is started every 15 minutes by the scheduler ("clients:expiry-sms") and sends what is due
 * today and not sent yet. The client_expiry_alerts row is made BEFORE sending and is unique per
 * client + rule + expiry date, so nothing goes out twice.
 *
 * The client list is imported from the ISP panels every few days, so an old expiry date does not
 * prove that somebody has not renewed. "After expiry" therefore waits until the list of that ISP was
 * updated later than the expiry date.
 */
class ExpiryAlerts
{
    const AFTER_WINDOW_DAYS = 7;        // "after" may go this many days late (it waits for a fresh client list)
    const PAID_WITHIN_DAYS = 7;         // a payment this long before the expiry counts as "already paid"
    const BULK_UPDATE_CLIENTS = 5;      // this many clients changed on one day = the list was imported
    const HALT_MINUTES = 60;
    const MAX_NETWORK_FAILURES = 3;

    private $settings;
    private $sms;
    private $ready;

    public function __construct(ExpiryAlertSettings $settings, SmsGateway $sms)
    {
        $this->settings = $settings;
        $this->sms = $sms;
    }

    /** False until the client_expiry_alerts migration has run: then nothing is sent. */
    public function ready(): bool
    {
        if ($this->ready === null) {
            try {
                $this->ready = Schema::hasTable('client_expiry_alerts');
            } catch (\Throwable $e) {
                $this->ready = false;
            }
        }

        return $this->ready;
    }

    // ── who ───────────────────────────────────────────────────────────────────

    /** Clients this rule is about today, whether or not they already got the SMS. */
    public function clientsFor(string $rule, ?Carbon $now = null): Collection
    {
        $today = ($now ?: Carbon::now())->copy()->startOfDay();
        $days = $this->settings->rule($rule)['days'];

        if ($rule !== 'after') {
            return $this->audience()->whereDate('expiration', $today->copy()->addDays($days)->toDateString())
                ->orderBy('name')->get();
        }

        $fresh = $this->listUpdatedOn();

        return $this->audience()
            ->whereDate('expiration', '<=', $today->copy()->subDays($days)->toDateString())
            ->whereDate('expiration', '>=', $today->copy()->subDays($days + self::AFTER_WINDOW_DAYS)->toDateString())
            ->orderByDesc('expiration')->orderBy('name')->get()
            ->filter(fn (Client $c) => ($fresh[$c->isp_code] ?? '') > $c->expiration->toDateString())
            ->values();
    }

    /** Clients of clientsFor() that still have to get the SMS. */
    public function dueFor(string $rule, ?Carbon $now = null): Collection
    {
        $clients = $this->clientsFor($rule, $now);
        if ($clients->isEmpty() || !$this->ready()) {
            return $clients;
        }
        $done = ClientExpiryAlert::where('rule', $rule)->where('status', '!=', 'waiting')
            ->whereIn('client_id', $clients->pluck('id'))->get(['client_id', 'expires_on'])
            ->mapWithKeys(fn ($a) => [$a->client_id . '|' . $a->expires_on->toDateString() => true]);

        return $clients->reject(fn ($c) => isset($done[$c->id . '|' . $c->expiration->toDateString()]))->values();
    }

    /** About how many clients a rule reaches a day, from the expiry dates of the coming week. */
    public function perDay(string $rule): int
    {
        if ($rule === 'after') {
            $from = Carbon::today()->subDays(7);
            $to = Carbon::today()->subDay();
            $n = $this->audience()->whereDate('expiration', '>=', $from)->whereDate('expiration', '<=', $to)->count();
        } else {
            $from = Carbon::today()->addDays($this->settings->rule($rule)['days']);
            $n = $this->audience()->whereDate('expiration', '>=', $from)->whereDate('expiration', '<=', $from->copy()->addDays(6))->count();
        }

        return (int) ceil($n / 7);
    }

    private function audience(): Builder
    {
        $query = Client::query()->notClosed()->whereIn('status', ['Active', 'Expired'])->whereNotNull('expiration');

        if ($skip = $this->settings->skippedIsps()) {
            $query->whereNotIn('isp_code', $skip);
        }
        if ($this->settings->skipPaid()) {
            $query->whereDoesntHave('dueBillPayments', fn ($q) => $q->whereRaw(
                'due_bill_payments.payment_date >= DATE_SUB(clients.expiration, INTERVAL ' . self::PAID_WITHIN_DAYS . ' DAY)'
            ));
        }

        return $query;
    }

    /** isp_code => day its client list was last imported (one hand edit does not count when the list is big). */
    public function listUpdatedOn(): array
    {
        $days = Client::query()->notClosed()->whereNotNull('updated_at')
            ->groupBy('isp_code', DB::raw('DATE(updated_at)'))
            ->get(['isp_code', DB::raw('DATE(updated_at) as day'), DB::raw('COUNT(*) as n')]);

        $out = [];
        foreach ($days->groupBy('isp_code') as $isp => $rows) {
            $bulk = $rows->filter(fn ($r) => $r->n >= self::BULK_UPDATE_CLIENTS);
            $out[$isp] = (string) ($bulk->isNotEmpty() ? $bulk : $rows)->max('day');
        }

        return $out;
    }

    // ── text ──────────────────────────────────────────────────────────────────

    public function render(string $text, Client $client, ?float $fee = null, ?Carbon $now = null): string
    {
        $isp = $client->isp_code;
        $days = $client->expiration ? abs((int) ($now ?: Carbon::now())->copy()->startOfDay()->diffInDays($client->expiration->copy()->startOfDay(), false)) : 0;

        $text = strtr($text, [
            '{name}'    => (string) $client->name,
            '{id}'      => (string) $client->username,
            '{date}'    => $client->expiration ? $client->expiration->format('d-m-Y') : '',
            '{days}'    => (string) $days,
            '{package}' => (string) $client->package,
            '{fee}'     => $fee ? number_format($fee) . ' টাকা' : 'বিল',
            '{methods}' => (string) isp_setting('payment_methods', config('sms.payment_methods', ''), $isp),
            '{number}'  => (string) isp_setting('payment_number', config('sms.payment_number', ''), $isp),
            '{isp}'     => (string) isp_name($isp),
        ]);

        return trim(preg_replace('/[ \t]{2,}/u', ' ', $text));
    }

    // ── sending ───────────────────────────────────────────────────────────────

    /**
     * Send what is due. $force = the "Send now" button: any hour, and also after a gateway problem.
     * Returns ['sent' => n, 'failed' => n, 'skipped' => n, 'left' => n, 'note' => string|null].
     */
    public function run(bool $force = false, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'left' => 0, 'note' => null];

        if (!$this->ready() || !$this->settings->enabled()) {
            return ['note' => $this->ready() ? 'Switched off' : 'The client_expiry_alerts table is missing'] + $result;
        }
        if (!$force) {
            [$from, $to] = $this->settings->hours();
            if ($now->hour < $from || $now->hour >= $to) {
                return ['note' => 'Outside the sending hours'] + $result;
            }
            $halted = $this->settings->state()['halted_until'] ?? null;
            if ($halted && $now->lt(Carbon::parse($halted))) {
                return ['note' => 'Waiting after a gateway problem'] + $result;
            }
        }

        $room = $this->settings->dailyLimit() - $this->sentToday($now);
        $halt = null;
        $networkFailures = 0;

        foreach ($this->settings->activeRules() as $rule) {
            $clients = $this->dueFor($rule, $now);
            $text = $this->settings->rule($rule)['text'];
            $fees = strpos($text, '{fee}') !== false ? app(DueBillService::class)->packagePrices($clients) : [];

            foreach ($clients as $client) {
                if ($halt || $room <= 0) {
                    $result['left']++;
                    continue;
                }
                $alert = $this->claim($rule, $client, $this->render($text, $client, $fees[$client->id] ?? null, $now));
                if (!$alert) {
                    continue;   // another run has it
                }
                if (!SmsGateway::normalize($client->contact)) {
                    $alert->update(['status' => 'skipped', 'error' => 'No valid mobile number']);
                    $result['skipped']++;
                    continue;
                }

                $sms = $this->sms->sendAndLog($client->contact, $alert->message, $client->id, $client->username, 'expiry');
                if ($sms['ok']) {
                    $alert->update(['status' => 'sent', 'sent_at' => $now, 'error' => null]);
                    $result['sent']++;
                    $room--;
                    $networkFailures = 0;
                    continue;
                }

                $error = mb_substr((string) $sms['error'], 0, 250);
                if (!empty($sms['systemic'])) {
                    // balance / login problem: nothing went out and the rest would fail too, so try again later
                    $alert->update(['status' => 'waiting', 'error' => $error]);
                    $result['left']++;
                    $halt = $error;
                    continue;
                }
                $alert->update(['status' => 'failed', 'error' => $error]);
                $result['failed']++;
                if ($sms['kind'] === 'network' && ++$networkFailures >= self::MAX_NETWORK_FAILURES) {
                    $halt = $error;
                }
            }
        }

        if ($halt) {
            $result['note'] = $halt;
        } elseif ($result['left']) {
            $result['note'] = 'Daily limit of ' . $this->settings->dailyLimit() . ' messages reached';
        }
        $this->finish($result, $halt, $now);

        return $result;
    }

    public function sentToday(?Carbon $now = null): int
    {
        return $this->ready() ? ClientExpiryAlert::whereDate('sent_at', ($now ?: Carbon::now())->toDateString())->count() : 0;
    }

    /** Take this message: a new row, or one that was waiting for the gateway. Null when somebody else has it. */
    private function claim(string $rule, Client $client, string $message): ?ClientExpiryAlert
    {
        $key = ['client_id' => $client->id, 'rule' => $rule, 'expires_on' => $client->expiration->toDateString()];
        $values = ['status' => 'sending', 'message' => $message, 'recipient' => mb_substr((string) $client->contact, 0, 60)];

        try {
            return ClientExpiryAlert::create($key + $values);
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
        }
        $taken = ClientExpiryAlert::where($key)->where('status', 'waiting')->update($values);

        return $taken ? ClientExpiryAlert::where($key)->first() : null;
    }

    /** Remember the run for the settings page and tell the office (when switched on). */
    private function finish(array $result, ?string $halt, Carbon $now): void
    {
        $state = $this->settings->state();
        $changes = [
            'ran_at'       => $now->toDateTimeString(),
            'halted_until' => $halt ? $now->copy()->addMinutes(self::HALT_MINUTES)->toDateTimeString() : null,
            'note'         => $result['note'],
        ];

        // one message when something was sent, one a day about a problem (it would repeat every hour)
        $today = $now->toDateString();
        $problem = $result['note'] !== null && ($state['warned_on'] ?? null) !== $today;
        if ($this->settings->telegramOn() && ($result['sent'] || $result['failed'] || $problem)) {
            $lines = ['📅 Expiry SMS: ' . $result['sent'] . ' sent' . ($result['failed'] ? ', ' . $result['failed'] . ' failed' : '')
                . ($result['skipped'] ? ', ' . $result['skipped'] . ' without a valid number' : '') . '.'];
            if ($result['note']) {
                $lines[] = '⚠️ ' . $result['note'] . ($result['left'] ? ' (' . $result['left'] . ' not sent)' : '');
            }
            sendTelegram(implode("\n", $lines));
        }
        if ($result['note'] !== null) {
            $changes['warned_on'] = $today;
        }

        $this->settings->saveState($changes);
    }
}

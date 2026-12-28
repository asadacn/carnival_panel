<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBillPayment;
use App\Models\IspSetting;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Two things that go out by themselves once a day (command "panel:notices", every 5 minutes):
 *
 * - promises: clients who said "I will pay on that day" (Billing → Call list): the collectors get a
 *   notification and the client an SMS. Clients who have paid since are off the call list and get nothing.
 * - the morning summary: yesterday's collection, tickets, who expires today.
 *
 * The day is claimed in the database before anything is sent, so two schedulers never send twice.
 */
class DailyNotices
{
    /** Too late in the day is worse than not at all (scheduler was off in the morning). */
    public const LATE_HOURS = 3;

    private const CLAIM = 'daily_notices_done.';
    private const NAMES_IN_TELEGRAM = 40;

    private $settings;
    private $calls;
    private $push;
    private $sms;

    public function __construct(NoticeSettings $settings, BillCallList $calls, WebPush $push, SmsGateway $sms)
    {
        $this->settings = $settings;
        $this->calls = $calls;
        $this->push = $push;
        $this->sms = $sms;
    }

    /** What was sent now: ['summary' => [...], 'promises' => [...]]; parts that were not due are missing. */
    public function run(): array
    {
        $s = $this->settings->all();
        $out = [];
        if (($s['summary_push'] || $s['summary_telegram']) && $this->isTime($s['summary_time']) && $this->claim('summary')) {
            $out['summary'] = $this->sendSummary();
        }
        if (($s['promise_push'] || $s['promise_sms']) && $this->calls->ready() && $this->isTime($s['promise_time']) && $this->claim('promises')) {
            $out['promises'] = $this->sendPromises();
        }

        return $out;
    }

    private function isTime(string $time): bool
    {
        $at = Carbon::today()->setTimeFromTimeString($time);

        return now()->betweenIncluded($at, $at->copy()->addHours(self::LATE_HOURS));
    }

    private function claim(string $what): bool
    {
        $key = self::CLAIM . $what;
        DB::table('isp_settings')->insertOrIgnore(['key' => $key, 'value' => '', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('isp_settings')->where('key', $key)->where('value', '<>', now()->toDateString())
            ->update(['value' => now()->toDateString(), 'updated_at' => now()]) === 1;
    }

    // ── Promises ─────────────────────────────────────────────────────────────

    /** Call list rows of clients who promised to pay today and still owe. */
    public function promisedToday(): Collection
    {
        if (!$this->calls->ready()) {
            return collect();
        }

        return $this->calls->rows()->filter(fn ($r) => $r['call'] && $r['call']->result === 'promised' && $r['call']->next_on->isToday())->values();
    }

    private function sendPromises(): array
    {
        $s = $this->settings->all();
        $rows = $this->promisedToday();
        $out = ['clients' => $rows->count(), 'devices' => 0, 'sms' => 0, 'failed' => 0];
        if ($rows->isEmpty()) {
            return $out;
        }

        if ($s['promise_push']) {
            // everyone who collects, and whoever wrote the promise down (if they still may)
            $out['devices'] = $this->push->toUsers(NoticeSettings::usersWith('billing.collect'), [
                'title' => "আজ {$rows->count()} জন টাকা দেবে বলেছে",
                'body'  => $rows->take(5)->map(fn ($r) => $r['client']->name . ' ৳' . PaymentGuide::money($r['due']))->implode(', ')
                    . ($rows->count() > 5 ? ' ও আরও ' . ($rows->count() - 5) . ' জন' : '') . '। মোট ৳' . PaymentGuide::money($rows->sum('due')),
                'url'   => route('due-bills.call-list', [], false),
                'tag'   => 'promises-' . now()->toDateString(),
            ]);
        }

        if ($s['promise_sms']) {
            foreach ($rows as $r) {
                // already reminded today by hand or by the bill reminder: one SMS a day is enough
                if ($r['reminded_at'] && Carbon::parse($r['reminded_at'])->isToday()) {
                    continue;
                }
                if (!SmsGateway::normalize($r['client']->contact)) {
                    continue;
                }
                $sent = $this->sms->sendAndLog($r['client']->contact, $this->promiseText($r['client'], $r['due']), $r['client']->id, $r['client']->username, 'promise');
                if ($sent['ok']) {
                    $out['sms']++;
                    $r['bills']->each(fn ($b) => $b->forceFill(['reminder_sent_at' => now()])->save());
                } else {
                    $out['failed']++;
                    if ($sent['systemic']) {
                        Log::error('Promise SMS stopped: ' . $sent['error']);
                        break;      // no balance / wrong key: the others would fail too
                    }
                }
            }
        }

        return $out;
    }

    public function promiseText(Client $client, float $due): string
    {
        $isp = $client->isp_code;
        $number = trim((string) isp_setting('payment_number', '', $isp));
        $pay = $number !== '' ? "\n" . isp_setting('payment_methods', 'বিকাশ/নগদ', $isp) . ": {$number}" . ($client->username ? " (রেফারেন্স: {$client->username})" : '') : '';

        return "প্রিয় {$client->name}, আপনি আজ বিল পরিশোধ করবেন বলেছিলেন। বাকি: ৳" . PaymentGuide::money($due) . '।' . $pay
            . "\nপরিশোধ করে থাকলে ধন্যবাদ।\n- " . isp_name($isp);
    }

    // ── Morning summary ──────────────────────────────────────────────────────

    public function summary(): array
    {
        $day = Carbon::yesterday()->toDateString();
        $bills = DueBillPayment::query()->whereIn('payment_method', DueBillPayment::CASH_METHODS)->where(DB::raw(DueBillPayment::countedOnSql()), $day);
        $advance = Schema::hasTable('client_wallet_transactions')
            ? (float) ClientWalletTransaction::query()->active()->where('type', ClientWalletTransaction::TYPE_RECEIVED)->whereDate('txn_date', $day)->sum('amount') : 0.0;
        $hotspot = Schema::hasTable('hotspot_payments')
            ? (float) DB::table('hotspot_payments')->whereNull('deleted_at')->whereDate('paid_at', $day)->sum('amount') : 0.0;
        $billSum = (float) (clone $bills)->sum('amount');
        $promised = $this->promisedToday();

        return [
            'collected'  => round($billSum + $advance + $hotspot, 2),
            'bills'      => round($billSum, 2),
            'bill_count' => (clone $bills)->count(),
            'advance'    => round($advance, 2),
            'hotspot'    => round($hotspot, 2),
            'open'       => Ticket::query()->active()->count(),
            'unassigned' => Ticket::query()->active()->whereNull('technician_id')->count(),
            'opened'     => Ticket::whereDate('created_at', $day)->count(),
            'closed'     => Ticket::whereIn('status', Ticket::STATUS_GROUPS['closed'])->whereDate('closed_at', $day)->count(),
            'expiring'   => Client::active()->notClosed()->whereDate('expiration', Carbon::today())->orderBy('name')->get(['id', 'name', 'username', 'contact', 'isp_code']),
            'promised'   => $promised->count(),
            'promised_due' => round($promised->sum('due'), 2),
        ];
    }

    /** Short enough for a phone notification. */
    public function summaryPush(array $n): array
    {
        $names = $n['expiring']->take(3)->pluck('name')->implode(', ');

        return [
            'title' => 'গতকাল আদায় ৳' . PaymentGuide::money($n['collected']),
            'body'  => "টিকেট বাকি {$n['open']} টি" . ($n['unassigned'] ? " ({$n['unassigned']} টি কাউকে দেওয়া হয়নি)" : '')
                . "\nআজ মেয়াদ শেষ {$n['expiring']->count()} জন" . ($names !== '' ? ": {$names}" . ($n['expiring']->count() > 3 ? '...' : '') : '')
                . ($n['promised'] ? "\nআজ টাকা দেবে বলেছে {$n['promised']} জন, ৳" . PaymentGuide::money($n['promised_due']) : ''),
            'url'   => route('dashboard', [], false),
            'tag'   => 'summary-' . now()->toDateString(),
        ];
    }

    public function summaryText(array $n): string
    {
        $m = fn ($v) => '৳' . PaymentGuide::money($v);
        $lines = [
            '☀️ সকালের সারাংশ, ' . now()->format('d-m-Y'), '',
            '💰 গতকাল আদায়: ' . $m($n['collected']),
            "   বিল {$m($n['bills'])} ({$n['bill_count']} টি), অগ্রিম/জামানত {$m($n['advance'])}, হটস্পট {$m($n['hotspot'])}",
            "🎫 টিকেট বাকি: {$n['open']} টি, কাউকে দেওয়া হয়নি {$n['unassigned']} টি",
            "   গতকাল নতুন {$n['opened']} টি, সমাধান {$n['closed']} টি",
        ];
        if ($n['promised']) {
            $lines[] = "🤝 আজ টাকা দেবে বলেছে: {$n['promised']} জন, {$m($n['promised_due'])}";
        }
        $lines[] = "📅 আজ মেয়াদ শেষ: {$n['expiring']->count()} জন";
        foreach ($n['expiring']->take(self::NAMES_IN_TELEGRAM) as $c) {
            $lines[] = '   • ' . Str::limit($c->name, 30) . ' (' . ($c->username ?: '-') . ') ' . $c->contact;
        }
        if ($n['expiring']->count() > self::NAMES_IN_TELEGRAM) {
            $lines[] = '   ও আরও ' . ($n['expiring']->count() - self::NAMES_IN_TELEGRAM) . ' জন';
        }

        return implode("\n", $lines);
    }

    private function sendSummary(): array
    {
        $n = $this->summary();
        $out = ['devices' => 0, 'telegram' => null];
        if ($this->settings->get('summary_push')) {
            $out['devices'] = $this->push->toUsers(NoticeSettings::usersWith('dashboard.view'), $this->summaryPush($n));
        }
        if ($this->settings->get('summary_telegram') && trim((string) config('services.telegram.chat_id')) !== '') {
            $out['telegram'] = (bool) sendTelegram($this->summaryText($n));
        }

        return $out;
    }

    /** Days on which each part last went out, for the settings page. */
    public function lastRuns(): array
    {
        $rows = DB::table('isp_settings')->whereIn('key', [self::CLAIM . 'summary', self::CLAIM . 'promises'])->get()->keyBy('key');

        return collect(['summary', 'promises'])->mapWithKeys(function ($k) use ($rows) {
            $row = $rows->get(self::CLAIM . $k);

            return [$k => $row && $row->value !== '' ? Carbon::parse($row->updated_at) : null];
        })->all();
    }
}

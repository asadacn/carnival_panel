<?php

namespace App\Services;

use App\Models\HotspotClient;
use App\Models\HotspotNotification;
use App\Models\HotspotPayment;
use App\Models\IspSetting;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic hotspot messages.
 *
 * Client SMS: "expires in N days", "internet off" (when the router blocks), "renewed, thank you".
 * Owner alerts (Telegram, urgent ones also SMS to the owner's phone): router silent / back, internet
 * line down / back, backup failed, new device blocked, nightly summary.
 *
 * tick() does the checking. It runs from the "hotspot:tick" command, which is started in the
 * background from router check-ins and hotspot page loads (at most every few minutes), and from
 * Windows Task Scheduler if that is set up (needed to notice a silent router).
 * Every message is a hotspot_notifications row made BEFORE sending (kind + ref unique), so nothing
 * goes out twice. Nothing is sent unless switched on in Hotspot > Settings.
 */
class HotspotNotifier
{
    const KEY_LAST_TICK = 'hotspot_tick_last';
    const KEY_LAST_TICK_FROM = 'hotspot_tick_last_from';
    const KEY_WAN_DOWN_SINCE = 'hotspot_wan_down_since';
    const TICK_EVERY_MINUTES = 5;
    const BLOCKED_SMS_WITHIN_DAYS = 3;   // "internet off" SMS only for packages that ended recently
    const ALERT_RETRIES = 3;

    /** @var callable|null test hook: fn (string $text, string $chat): bool */
    public $telegram;

    private $settings;
    private $sync;
    private $sms;
    private $ready;
    private $smsStopped;

    public function __construct(HotspotSettings $settings, MikrotikSyncService $sync, SmsGateway $sms)
    {
        $this->settings = $settings;
        $this->sync = $sync;
        $this->sms = $sms;
    }

    /** False until the hotspot_notifications migration has run: then nothing is sent. */
    public function ready(): bool
    {
        if ($this->ready === null) {
            try {
                $this->ready = Schema::hasTable('hotspot_notifications');
            } catch (\Throwable $e) {
                $this->ready = false;
            }
        }

        return $this->ready;
    }

    public function lastTick(): ?Carbon
    {
        $v = IspSetting::get(self::KEY_LAST_TICK);

        return $v ? Carbon::parse($v) : null;
    }

    // ── checking ─────────────────────────────────────────────────────────────

    /** One round of checks. Returns what happened: [kind => count]. */
    public function tick(?Carbon $now = null, string $from = 'manual'): array
    {
        $now = $now ?: Carbon::now();
        $done = [];
        if (!$this->ready()) {
            return $done;
        }
        IspSetting::set(self::KEY_LAST_TICK, $now->toDateTimeString());
        IspSetting::set(self::KEY_LAST_TICK_FROM, $from);
        $this->smsStopped = false;

        foreach (['clientSms', 'routerAlerts', 'wanAlerts', 'backupAlerts', 'newDeviceAlerts', 'summary', 'retryAlerts'] as $step) {
            try {
                foreach ($this->{$step}($now) as $kind => $n) {
                    $done[$kind] = ($done[$kind] ?? 0) + $n;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $done;
    }

    /** Start "hotspot:tick" in the background when something is switched on and the last run is old. */
    public function kickIfDue(string $from): bool
    {
        if (!$this->ready() || !$this->settings->anythingOn() || app()->runningUnitTests()) {
            return false;
        }
        $last = $this->lastTick();
        if ($last && $last->greaterThan(Carbon::now()->subMinutes(self::TICK_EVERY_MINUTES))) {
            return false;
        }
        if (!Cache::add('hotspot_tick_starting', 1, 120)) {
            return false;
        }

        return BackgroundArtisan::start('hotspot:tick --from=' . preg_replace('/[^a-z\-]/', '', $from));
    }

    // ── client SMS ───────────────────────────────────────────────────────────

    private function clientSms(Carbon $now): array
    {
        $done = [];
        [$fromHour, $toHour] = $this->settings->smsHours();
        if ($now->hour < $fromHour || $now->hour >= $toHour) {
            return $done;   // no SMS at night; they go out the next morning
        }
        $grace = $this->sync->graceHours();

        if ($this->settings->smsOn('expiring')) {
            $until = $now->copy()->addDays($this->settings->daysBefore())->endOfDay();
            $clients = HotspotClient::query()
                ->where(fn ($q) => $q->whereNull('internet_access')->orWhere('internet_access', HotspotClient::ACCESS_AUTO))
                ->where('status', '!=', 'inactive')
                ->where('expires_at', '>', $now)->where('expires_at', '<=', $until)
                ->get();
            foreach ($clients as $c) {
                if ($c->onExtension($now)) {
                    continue;
                }
                $row = $this->clientMessage('sms_expiring', $c, $c->expires_at->timestamp, $this->render('expiring', $c));
                if ($row && $row->status === 'sent') {
                    $done['sms_expiring'] = ($done['sms_expiring'] ?? 0) + 1;
                }
            }
        }

        // "internet off" only when the router really blocks (auto block on), for packages that ended recently
        if ($this->settings->smsOn('blocked') && $this->sync->enabled()) {
            $clients = HotspotClient::query()
                ->where(fn ($q) => $q->whereNull('internet_access')->orWhere('internet_access', HotspotClient::ACCESS_AUTO))
                ->where('status', '!=', 'inactive')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $now)
                ->where('expires_at', '>=', $now->copy()->subDays(self::BLOCKED_SMS_WITHIN_DAYS))
                ->where(fn ($q) => $q->has('devices')->orWhere(fn ($q) => $q->whereNotNull('ip_address')->where('ip_address', '!=', '')))
                ->get();
            foreach ($clients as $c) {
                if ($c->internetAllowed($grace, $now)) {
                    continue;   // still in grace / on pay later
                }
                $row = $this->clientMessage('sms_blocked', $c, $c->expires_at->timestamp, $this->render('blocked', $c));
                if ($row && $row->status === 'sent') {
                    $done['sms_blocked'] = ($done['sms_blocked'] ?? 0) + 1;
                }
            }
        }

        return $done;
    }

    /** "Renewed, thank you" right after a renewal (any hour: someone just took the money). */
    public function renewed(HotspotPayment $payment): ?HotspotNotification
    {
        if (!$this->ready() || !$this->settings->smsOn('renewed') || !$payment->client) {
            return null;
        }
        $client = $payment->client;
        $text = $this->render('renewed', $client, [
            'amount' => number_format((float) $payment->amount),
            'date'   => $payment->expires_after ? $payment->expires_after->format('d-m-Y') : null,
        ]);

        try {
            return $this->clientMessage('sms_renewed', $client, 'p' . $payment->id, $text, true);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Fill a template for one client. */
    public function render(string $kind, HotspotClient $client, array $extra = []): string
    {
        $fee = $client->effectiveFee();
        $values = [
            '{name}'    => $client->name,
            '{date}'    => $extra['date'] ?? ($client->expires_at ? $client->expires_at->format('d-m-Y') : ''),
            '{fee}'     => $fee !== null ? number_format($fee) . ' টাকা' : 'বিল',
            '{amount}'  => $extra['amount'] ?? '',
            '{methods}' => (string) isp_setting('payment_methods', config('sms.payment_methods', '')),
            '{number}'  => (string) isp_setting('payment_number', config('sms.payment_number', '')),
            '{isp}'     => (string) isp_name(),
        ];

        $text = strtr($extra['template'] ?? $this->settings->template($kind), $values);

        return trim(preg_replace('/[ \t]{2,}/u', ' ', $text));
    }

    /** Send one client SMS once. Returns the row when it was sent (or tried) now, null when it was already done. */
    private function clientMessage(string $kind, HotspotClient $client, $ref, string $text, bool $force = false): ?HotspotNotification
    {
        if ($this->smsStopped && !$force) {
            return null;
        }
        $phone = SmsGateway::normalize($client->contact);
        $row = $this->claim($kind, 'c' . $client->id . ':' . $ref, $client->id, 'sms', $phone ?: (string) $client->contact, $text);
        if (!$row) {
            return null;
        }
        if (!$phone) {
            $row->update(['status' => 'skipped', 'error' => 'No valid mobile number']);

            return $row;
        }

        $result = $this->sms->sendAndLog($phone, $text, null, 'hotspot #' . $client->id, 'hotspot_' . substr($kind, 4));
        $row->update([
            'status'   => $result['ok'] ? 'sent' : 'failed',
            'error'    => $result['ok'] ? null : mb_substr((string) $result['error'], 0, 250),
            'attempts' => 1,
            'sent_at'  => $result['ok'] ? Carbon::now() : null,
        ]);
        if (!$result['ok'] && !empty($result['systemic'])) {
            $this->smsStopped = true;   // balance / login problem: the rest would fail the same way
        }

        return $row;
    }

    // ── owner alerts ─────────────────────────────────────────────────────────

    private function routerAlerts(Carbon $now): array
    {
        if (!$this->settings->alertOn('router') || !($last = $this->sync->lastSyncAt())) {
            return [];
        }
        $ref = 'since:' . $last->toDateTimeString();

        if ($last->lessThan($now->copy()->subMinutes($this->settings->silentMinutes()))) {
            $text = "⚠️ Router silent\nNo check-in from the MikroTik since " . $last->format('d M, h:i A') . ' (' . $last->diffForHumans($now, true) . ").\n"
                . "Blocking / unblocking and data counting wait until it is back. Check the router, its power, and this PC's network.";

            return $this->alert('alert_router', $ref, $text, true) ? ['alert_router' => 1] : [];
        }

        // back: the newest "silent" alert was about an earlier check-in
        $open = HotspotNotification::where('kind', 'alert_router')->where('status', 'sent')->orderByDesc('id')->first();
        $openRef = $open ? preg_replace('/\|sms$/', '', $open->ref) : null;   // the owner-SMS copy has "|sms" at the end
        if ($open && $openRef !== $ref) {
            $since = Carbon::parse(substr($openRef, 6));
            $text = "✅ Router is back\nChecking in again (last silent from " . $since->format('d M, h:i A') . ', ' . $since->diffForHumans($last, true) . ').';
            if ($this->alert('alert_router_back', $openRef, $text, true)) {
                return ['alert_router_back' => 1];
            }
        }

        return [];
    }

    /** PPPoE uplink state from the router API. While it is down this PC usually has no internet either. */
    private function wanAlerts(Carbon $now): array
    {
        $usage = app(MikrotikUsageService::class);
        if (!$this->settings->alertOn('wan') || !$usage->apiConfigured() || !$this->sync->routerOnline()) {
            return [];
        }

        $down = null;
        try {
            $api = $usage->api();
            $rows = $api->command('/interface/pppoe-client/print', ['.proplist' => 'name,running,disabled']);
            $api->close();
            foreach ($rows as $r) {
                if (($r['disabled'] ?? 'false') !== 'true' && ($r['running'] ?? 'false') !== 'true') {
                    $down = $r['name'] ?? 'pppoe';
                }
            }
            if (!$rows) {
                return [];   // no PPPoE uplink on this router
            }
        } catch (\Throwable $e) {
            return [];
        }

        $since = IspSetting::get(self::KEY_WAN_DOWN_SINCE);
        if ($down !== null) {
            if (!$since) {
                IspSetting::set(self::KEY_WAN_DOWN_SINCE, $now->toDateTimeString());
                $since = $now->toDateTimeString();
            }
            $text = "🔴 Internet line down\n{$down} is not connected since " . Carbon::parse($since)->format('d M, h:i A') . '. Clients have no internet. Call the upstream provider.';

            return $this->alert('alert_wan', 'down:' . $since, $text, true) ? ['alert_wan' => 1] : [];
        }

        if ($since) {
            IspSetting::set(self::KEY_WAN_DOWN_SINCE, '');
            $s = Carbon::parse($since);
            $text = "🟢 Internet line back\nThe PPPoE line was down from " . $s->format('d M, h:i A') . ' to ' . $now->format('h:i A') . ' (' . $s->diffForHumans($now, true) . ').';

            return $this->alert('alert_wan_back', 'down:' . $since, $text, true) ? ['alert_wan_back' => 1] : [];
        }

        return [];
    }

    private function backupAlerts(Carbon $now): array
    {
        if (!$this->settings->alertOn('backup')) {
            return [];
        }
        $backups = app(MikrotikBackupService::class);
        $error = $backups->lastError();
        $ok = $backups->lastOk();
        if (!$error || ($ok && $ok->greaterThan($now->copy()->subHours(26)))) {
            return [];
        }
        $text = "💾 Router backup failed\n" . $error . "\nLast good backup: " . ($ok ? $ok->format('d M, h:i A') : 'none') . '.';

        return $this->alert('alert_backup', $now->toDateString(), $text) ? ['alert_backup' => 1] : [];
    }

    private function newDeviceAlerts(Carbon $now): array
    {
        if (!$this->settings->alertOn('new_device') || !$this->sync->blockUnknown() || !$this->sync->enabled()) {
            return [];
        }
        $n = 0;
        foreach ($this->sync->unknownDevices($now) as $mac => $d) {
            if (empty($d['online'])) {
                continue;
            }
            $text = "🔒 New device blocked\n" . ($d['host'] ?: 'no name') . " · {$mac}" . ($d['ip'] ? " · {$d['ip']}" : '')
                . "\nIt has no internet until you link it to a client or allow it (Hotspot > Auto block).";
            if ($this->alert('alert_new_device', $mac . ':' . $d['first_seen'], $text)) {
                $n++;
            }
        }

        return $n ? ['alert_new_device' => $n] : [];
    }

    private function summary(Carbon $now): array
    {
        if (!$this->settings->alertOn('summary') || $now->hour < $this->settings->summaryHour()) {
            return [];
        }

        return $this->alert('alert_summary', $now->toDateString(), $this->summaryText($now)) ? ['alert_summary' => 1] : [];
    }

    public function summaryText(Carbon $now): string
    {
        $renewals = app(HotspotRenewalService::class);
        $today = $renewals->totals($now->copy()->startOfDay(), $now->copy()->endOfDay());
        $month = $renewals->totals($now->copy()->startOfMonth(), $now->copy()->endOfDay());
        $groups = app(HotspotHubService::class)->clientGroups($now);
        $tomorrow = $groups['all']->filter(fn ($c) => $c->expires_at && $c->expires_at->isSameDay($now->copy()->addDay())
            && ($c->internet_access ?: 'auto') === 'auto' && $c->status !== 'inactive');
        $last = $this->sync->lastSyncAt();
        $backupOk = app(MikrotikBackupService::class)->lastOk();

        $lines = [
            '📊 ' . isp_name() . ' hotspot · ' . $now->format('d M Y'),
            'Collected today: ৳' . number_format($today['total']) . ' (' . $today['count'] . ' renewal' . ($today['count'] == 1 ? '' : 's') . ')',
            'This month: ৳' . number_format($month['total']),
            'Expiring tomorrow: ' . $tomorrow->count() . ($tomorrow->count() ? ' (' . $tomorrow->take(6)->pluck('name')->implode(', ') . ($tomorrow->count() > 6 ? ', …' : '') . ')' : ''),
            'Internet off, to renew: ' . $groups['expired']->count(),
            'On pay later: ' . $groups['payLater']->count(),
        ];
        if ($this->sync->blockUnknown()) {
            $lines[] = 'New devices waiting: ' . count($this->sync->unknownDevices($now));
        }
        $lines[] = 'Router: ' . ($this->sync->routerOnline() ? 'online' : 'SILENT') . ($last ? ', last check ' . $last->format('h:i A') : '')
            . ' · Backup: ' . ($backupOk ? $backupOk->format('d M h:i A') : 'none');

        return implode("\n", $lines);
    }

    /** Failed owner alerts are tried again a few times (the internet may have been down). */
    private function retryAlerts(Carbon $now): array
    {
        $n = 0;
        $rows = HotspotNotification::where('kind', 'like', 'alert_%')->where('status', 'failed')
            ->where('attempts', '<', self::ALERT_RETRIES)->where('updated_at', '<=', $now->copy()->subMinutes(4))
            ->where('created_at', '>=', $now->copy()->subDay())->orderBy('id')->limit(10)->get();
        foreach ($rows as $row) {
            // a problem that is already over: do not send the stale alert ("back" covers it)
            if (($row->kind === 'alert_router' && $this->sync->routerOnline())
                || ($row->kind === 'alert_wan' && !IspSetting::get(self::KEY_WAN_DOWN_SINCE))) {
                $row->update(['status' => 'skipped', 'error' => 'Over before it could be sent']);
                continue;
            }
            if ($this->deliver($row)) {
                $n++;
            }
        }

        return $n ? ['retried' => $n] : [];
    }

    /** One owner alert, once: Telegram, plus SMS to the owner's phone for urgent ones. */
    private function alert(string $kind, string $ref, string $text, bool $urgent = false): bool
    {
        $sent = false;
        if ($this->settings->telegramReady()) {
            $row = $this->claim($kind, $ref, null, 'telegram', $this->settings->telegramChat(), $text);
            if ($row && $this->deliver($row)) {
                $sent = true;
            }
        }
        $phone = SmsGateway::normalize($this->settings->ownerPhone());
        if ($urgent && $phone) {
            $row = $this->claim($kind, $ref . '|sms', null, 'sms', $phone, $text);
            if ($row && $this->deliver($row)) {
                $sent = true;
            }
        }

        return $sent;
    }

    private function deliver(HotspotNotification $row): bool
    {
        $ok = false;
        $error = null;
        try {
            if ($row->channel === 'telegram') {
                $ok = $this->telegram ? (bool) ($this->telegram)($row->message, (string) $row->recipient) : (bool) sendTelegram($row->message, $row->recipient);
                $error = $ok ? null : 'Telegram did not accept the message (no internet, or wrong bot token / chat id).';
            } else {
                $result = $this->sms->sendAndLog($row->recipient, $row->message, null, 'hotspot alert', 'hotspot_alert');
                $ok = (bool) $result['ok'];
                $error = $ok ? null : (string) $result['error'];
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $row->update([
            'status'   => $ok ? 'sent' : 'failed',
            'error'    => $error ? mb_substr($error, 0, 250) : null,
            'attempts' => $row->attempts + 1,
            'sent_at'  => $ok ? Carbon::now() : null,
        ]);

        return $ok;
    }

    /** Make the row first; null when this kind + ref was already handled. */
    private function claim(string $kind, string $ref, ?int $clientId, string $channel, string $recipient, string $text): ?HotspotNotification
    {
        try {
            return HotspotNotification::create([
                'kind' => $kind, 'ref' => mb_substr($ref, 0, 120), 'hotspot_client_id' => $clientId, 'channel' => $channel,
                'recipient' => mb_substr($recipient, 0, 60), 'message' => $text, 'status' => 'pending',
            ]);
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[1] ?? null, [1062], true) || stripos($e->getMessage(), 'Duplicate') !== false) {
                return null;
            }
            throw $e;
        }
    }

    // ── tests from the settings page ─────────────────────────────────────────

    public function testSms(string $phone, string $kind, ?HotspotClient $sample = null): HotspotNotification
    {
        $sample = $sample ?: new HotspotClient(['name' => 'Rahim', 'expires_at' => Carbon::now()->addDays(2), 'monthly_fee' => 500]);
        $text = $this->render($kind, $sample, ['amount' => '500', 'date' => $kind === 'renewed' ? Carbon::now()->addDays(30)->format('d-m-Y') : null]);
        $row = $this->claim('sms_test', 'test:' . Carbon::now()->format('YmdHisv') . ':' . mt_rand(100, 999), null, 'sms', (string) (SmsGateway::normalize($phone) ?: $phone), $text);
        $this->deliver($row);

        return $row->fresh();
    }

    public function testAlert(): HotspotNotification
    {
        $row = $this->claim('alert_test', 'test:' . Carbon::now()->format('YmdHisv') . ':' . mt_rand(100, 999), null, 'telegram', $this->settings->telegramChat(),
            "✅ Test from " . isp_name() . " panel\nHotspot alerts will come to this chat.\n\n" . $this->summaryText(Carbon::now()));
        $this->deliver($row);

        return $row->fresh();
    }
}

<?php

namespace App\Services;

use App\Models\SMSLOG;
use App\Models\SmsCampaign;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A bulk SMS that can be watched, paused and finished later.
 *
 * Before: one web request resolved the group, called the gateway for every 100 numbers, wrote the logs and
 * redirected. A thousand clients meant a request that could outlive PHP's time limit, nobody saw progress, and a
 * refusal by the gateway (empty balance) marked everything "sent".
 *
 * Now a campaign is created first, with one log row per number in status "pending". The browser then asks for
 * the next small batch again and again (sendBatch), which gives a live progress bar, no timeouts, and a campaign
 * that survives a closed tab. When the gateway says nothing can go through (balance, login ...), the rest stays
 * "pending" instead of failing, so the staff top up and press Resume.
 *
 * sms_logs.status:  pending (waiting) | sending (claimed by a request) | 1 (sent) | 0 (failed)
 */
class BulkSmsService
{
    public const BATCH_SIZE    = 50;
    public const STALE_MINUTES = 3;

    /** Most gateway calls one batch may use while it hunts for a refused number (keeps a request short). */
    public const MAX_CALLS_PER_BATCH = 20;

    public const PENDING = 'pending';
    public const SENDING = 'sending';
    public const SENT    = '1';
    public const FAILED  = '0';

    /** @var SmsGateway */
    private $gateway;

    public function __construct(SmsGateway $gateway)
    {
        $this->gateway = $gateway;
    }

    // ── Create ────────────────────────────────────────────────────────────────

    /**
     * @param Collection $recipients rows with id, username, contact (each number once: see SmsAudience::summarize)
     * @param array      $meta       title, target_group, isp_code, user_id, message_type
     */
    public function create(Collection $recipients, string $message, array $meta): SmsCampaign
    {
        $campaign = SmsCampaign::create([
            'user_id'          => $meta['user_id'] ?? null,
            'title'            => mb_substr((string) ($meta['title'] ?? 'SMS campaign'), 0, 150),
            'target_group'     => mb_substr((string) ($meta['target_group'] ?? 'custom'), 0, 50),
            'isp_code'         => $meta['isp_code'] ?? null,
            'message_template' => $message,
            'total_recipients' => $recipients->count(),
            'status'           => 'processing',
        ]);

        $characters = mb_strlen($message, 'UTF-8');
        $parts      = SmsGateway::parts($message);
        $now        = now();

        foreach ($recipients->chunk(500) as $chunk) {
            $rows = [];
            foreach ($chunk as $recipient) {
                $rows[] = [
                    'client_id'         => $recipient->id ?? null,
                    'client_identifier' => $recipient->username ?? null,
                    'campaign_id'       => $campaign->id,
                    'user_id'           => $meta['user_id'] ?? null,
                    'contact'           => $recipient->contact,
                    'sms'               => $message,
                    'character_count'   => $characters,
                    'sms_count'         => $parts,
                    'message_type'      => $meta['message_type'] ?? 'bulk',
                    'encoding'          => SmsGateway::TYPE_UNICODE,
                    'gateway'           => 'mram',
                    'status'            => self::PENDING,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }
            SMSLOG::insert($rows);
        }

        return $campaign;
    }

    // ── Send ──────────────────────────────────────────────────────────────────

    /**
     * Send the next batch of waiting numbers.
     *
     * @return array{processed: int, sent: int, failed: int, pending: int, halted: bool, kind: ?string, error: ?string, campaign: array}
     */
    public function sendBatch(SmsCampaign $campaign, int $size = self::BATCH_SIZE): array
    {
        $size = max(1, min($size, 100));

        // A request that died half way (tab closed, time limit) leaves its rows "sending": give them back.
        SMSLOG::where('campaign_id', $campaign->id)
            ->where('status', self::SENDING)
            ->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => self::PENDING]);

        // Claim the next rows, so a second tab cannot send the same ones.
        $claimed = DB::transaction(function () use ($campaign, $size) {
            $ids = SMSLOG::where('campaign_id', $campaign->id)
                ->where('status', self::PENDING)
                ->orderBy('id')
                ->limit($size)
                ->lockForUpdate()
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                SMSLOG::whereIn('id', $ids)->update(['status' => self::SENDING, 'updated_at' => now()]);
            }

            return $ids;
        });

        $outcome = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'halted' => false, 'kind' => null, 'error' => null];

        if ($claimed->isNotEmpty()) {
            $outcome = array_merge($outcome, $this->dispatch($campaign, $claimed->all()));
        }

        $summary = $this->settle($campaign);

        return $outcome + ['pending' => $summary['pending'], 'campaign' => $summary];
    }

    /** Send everything that is waiting, in this one request (small audiences only: the clients list dialog). */
    public function sendAll(SmsCampaign $campaign, int $maxBatches = 20): array
    {
        $last  = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'halted' => false, 'kind' => null, 'error' => null, 'campaign' => $this->summary($campaign)];
        $total = ['sent' => 0, 'failed' => 0];

        for ($i = 0; $i < $maxBatches; $i++) {
            $last = $this->sendBatch($campaign);
            $total['sent']   += $last['sent'];
            $total['failed'] += $last['failed'];

            if ($last['halted'] || $last['pending'] === 0) {
                break;
            }
        }

        return array_merge($last, $total);
    }

    /** Put every failed number of a campaign back in the queue. Returns how many. */
    public function retryFailed(SmsCampaign $campaign): int
    {
        $count = SMSLOG::where('campaign_id', $campaign->id)
            ->where('status', self::FAILED)
            ->update(['status' => self::PENDING, 'error_message' => null, 'sent_at' => null]);

        if ($count > 0) {
            $campaign->update(['status' => 'processing']);
        }
        $this->settle($campaign);

        return $count;
    }

    /** Stop for good: whatever is still waiting is marked failed ("cancelled", or with the reason given). Returns how many. */
    public function cancel(SmsCampaign $campaign, ?string $reason = null): int
    {
        $count = SMSLOG::where('campaign_id', $campaign->id)
            ->whereIn('status', [self::PENDING, self::SENDING])
            ->update(['status' => self::FAILED, 'error_message' => $reason ?: 'Cancelled before it was sent.']);

        $this->settle($campaign);

        return $count;
    }

    // ── Report ────────────────────────────────────────────────────────────────

    /** @return array{id: int, title: string, status: string, total: int, sent: int, failed: int, pending: int, done: int, percent: int, message: string, parts: int} */
    public function summary(SmsCampaign $campaign): array
    {
        $counts  = SMSLOG::where('campaign_id', $campaign->id)->selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status');
        $sent    = (int) ($counts[self::SENT] ?? 0);
        $failed  = (int) ($counts[self::FAILED] ?? 0);
        $pending = (int) ($counts[self::PENDING] ?? 0) + (int) ($counts[self::SENDING] ?? 0);
        $total   = $sent + $failed + $pending;

        return [
            'id'      => $campaign->id,
            'title'   => $campaign->title,
            'status'  => $campaign->status,
            'total'   => $total,
            'sent'    => $sent,
            'failed'  => $failed,
            'pending' => $pending,
            'done'    => $sent + $failed,
            'percent' => $total > 0 ? (int) floor(($sent + $failed) / $total * 100) : 100,
            'message' => (string) $campaign->message_template,
            'parts'   => SmsGateway::parts((string) $campaign->message_template),
        ];
    }

    /** The campaign this user left unfinished (closed the tab, ran out of balance), if any. */
    public function unfinished(?int $userId): ?SmsCampaign
    {
        $campaign = SmsCampaign::where('status', 'processing')
            ->where('created_at', '>=', now()->subDays(3))
            ->when($userId, function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->orderByDesc('id')
            ->first();

        if (!$campaign) {
            return null;
        }

        return $this->summary($campaign)['pending'] > 0 ? $campaign : null;
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /** @param int[] $ids */
    private function dispatch(SmsCampaign $campaign, array $ids): array
    {
        $rows    = SMSLOG::whereIn('id', $ids)->get(['id', 'contact']);
        $valid   = [];
        $invalid = [];

        foreach ($rows as $row) {
            if (SmsGateway::normalize($row->contact) === null) {
                $invalid[] = $row->id;
            } else {
                $valid[$row->id] = $row->contact;
            }
        }

        $failed = 0;
        if ($invalid) {
            $this->mark($invalid, self::FAILED, 'Not a valid mobile number.');
            $failed += count($invalid);
        }

        if (!$valid) {
            return ['processed' => count($ids), 'sent' => 0, 'failed' => $failed];
        }

        $calls = self::MAX_CALLS_PER_BATCH;
        $out   = $this->deliver((string) $campaign->message_template, $valid, $calls);

        $sent    = 0;
        $outcome = ['halted' => false, 'kind' => null, 'error' => null];

        foreach ($out['sent'] as $group) {
            $this->mark($group['ids'], self::SENT, null, $group['result']);
            $sent += count($group['ids']);
        }

        foreach ($out['failed'] as $group) {
            $this->mark($group['ids'], self::FAILED, $group['result']['error'], $group['result']);
            $failed += count($group['ids']);
            $outcome['kind']  = $group['result']['kind'];
            $outcome['error'] = $group['result']['error'];
        }

        if ($out['waiting']) {
            // Nothing can go through until this is fixed: keep these numbers waiting instead of failing them.
            SMSLOG::whereIn('id', $out['waiting'])->update(['status' => self::PENDING]);
        }

        if ($out['halted']) {
            $outcome = ['halted' => true, 'kind' => $out['halted']['kind'], 'error' => $out['halted']['error']];
        }

        return ['processed' => $sent + $failed, 'sent' => $sent, 'failed' => $failed] + $outcome;
    }

    /**
     * Hand numbers to the gateway.
     *
     * A refusal that blames "a number" without saying which one would fail the whole batch for one bad number, and
     * a retry would fail the same way. So the batch is split in halves until the bad number stands alone: the good
     * ones still go out. $calls caps the gateway calls this may use; what is left over when it runs out is failed
     * with the gateway's reason, and Retry (which splits again) picks it up.
     *
     * @param  array<int,string> $numbers log id => contact
     * @param  int               $calls   remaining gateway calls (by reference)
     * @return array{sent: array, failed: array, waiting: int[], halted: ?array} sent/failed: list of ['ids' => int[], 'result' => array]
     */
    private function deliver(string $message, array $numbers, int &$calls): array
    {
        $calls--;
        $result = $this->gateway->send(array_values($numbers), $message, SmsGateway::TYPE_UNICODE);
        $ids    = array_keys($numbers);

        if ($result['ok']) {
            return ['sent' => [['ids' => $ids, 'result' => $result]], 'failed' => [], 'waiting' => [], 'halted' => null];
        }

        if ($result['systemic']) {
            return ['sent' => [], 'failed' => [], 'waiting' => $ids, 'halted' => $result];
        }

        if ($result['kind'] === 'number' && count($numbers) > 1 && $calls >= 2) {
            $merged = ['sent' => [], 'failed' => [], 'waiting' => [], 'halted' => null];

            foreach (array_chunk($numbers, (int) ceil(count($numbers) / 2), true) as $half) {
                if ($merged['halted']) {
                    // the gateway stopped everything in the first half: this half has not been tried, it just waits
                    $merged['waiting'] = array_merge($merged['waiting'], array_keys($half));
                    continue;
                }

                $part = $this->deliver($message, $half, $calls);

                $merged['sent']    = array_merge($merged['sent'], $part['sent']);
                $merged['failed']  = array_merge($merged['failed'], $part['failed']);
                $merged['waiting'] = array_merge($merged['waiting'], $part['waiting']);
                $merged['halted']  = $part['halted'];
            }

            return $merged;
        }

        return ['sent' => [], 'failed' => [['ids' => $ids, 'result' => $result]], 'waiting' => [], 'halted' => null];
    }

    /** @param int[] $ids */
    private function mark(array $ids, string $status, ?string $error, ?array $result = null): void
    {
        $values = [
            'status'        => $status,
            'error_message' => $status === self::FAILED ? ($error ?: 'Gateway dispatch failed') : null,
            'sent_at'       => $status === self::SENT ? now() : null,
            'updated_at'    => now(),
        ];

        if ($result !== null) {
            $values['gateway_message_id'] = $result['message_id'] ?? null;
            $values['gateway_response']   = json_encode(['response' => $result['raw'] ?? null, 'code' => $result['code'] ?? null]);
        }

        SMSLOG::whereIn('id', $ids)->update($values);
    }

    /** Bring the campaign's own counters and status in line with its log rows. */
    private function settle(SmsCampaign $campaign): array
    {
        $summary = $this->summary($campaign);

        $values = ['successful_count' => $summary['sent'], 'failed_count' => $summary['failed']];

        if ($summary['pending'] === 0) {
            $values['status']  = $summary['failed'] === 0 ? 'completed' : ($summary['sent'] > 0 ? 'partially_failed' : 'failed');
            $values['sent_at'] = now();
        } else {
            $values['status'] = 'processing';
        }

        $campaign->update($values);
        $summary['status'] = $campaign->status;

        return $summary;
    }
}

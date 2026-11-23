<?php

namespace App\Services;

use App\Models\HotspotClient;
use App\Models\HotspotPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Renewing a hotspot client's package = one HotspotPayment row + a later expiry date.
 *
 * Renewing early adds the days to the current expiry (nothing paid for is lost); renewing an
 * expired client starts from today. Expiry is always the end of that day.
 */
class HotspotRenewalService
{
    /** Amount the dialog proposes: monthly fee x days / 30, rounded; null when the client has no fee. */
    public function suggestedAmount(HotspotClient $client, int $days): ?int
    {
        if ($client->monthly_fee === null || $client->monthly_fee === '') {
            return null;
        }

        return (int) round(((float) $client->monthly_fee) * $days / 30);
    }

    public function newExpiry(HotspotClient $client, int $days, ?Carbon $now = null): Carbon
    {
        $now = $now ?: Carbon::now();
        if ($client->expires_at && $client->expires_at->greaterThan($now)) {
            return $client->expires_at->copy()->addDays($days)->endOfDay();
        }

        // expired: start from today, minus the "pay tomorrow" extension time the client already used
        return $now->copy()->subSeconds($this->usedExtensionSeconds($client, $now))->addDays($days)->endOfDay();
    }

    /** Seconds of "pay tomorrow" extension used since the package ended (counted in the next package). */
    public function usedExtensionSeconds(HotspotClient $client, ?Carbon $now = null): int
    {
        $now = $now ?: Carbon::now();
        if (!$client->grace_from || !$client->grace_until || $client->grace_from->lessThan($now->copy()->subDays(45))) {
            return 0;   // none, or an old one from before a long break
        }

        $end = $client->grace_until->lessThan($now) ? $client->grace_until : $now;

        return max(0, $end->getTimestamp() - $client->grace_from->getTimestamp());
    }

    public function renew(
        HotspotClient $client,
        int $days,
        float $amount,
        string $method = 'cash',
        ?string $transactionId = null,
        ?string $note = null,
        ?int $userId = null,
        ?Carbon $now = null
    ): HotspotPayment {
        if ($days < 1 || $days > 366) {
            throw new RuntimeException('Days must be between 1 and 366.');
        }
        if ($amount < 0) {
            throw new RuntimeException('Amount cannot be negative.');
        }
        if (!array_key_exists($method, HotspotPayment::METHODS)) {
            throw new RuntimeException('Unknown payment method.');
        }

        $now = $now ?: Carbon::now();

        return DB::transaction(function () use ($client, $days, $amount, $method, $transactionId, $note, $userId, $now) {
            /** @var HotspotClient $fresh */
            $fresh = HotspotClient::whereKey($client->id)->lockForUpdate()->firstOrFail();

            $before = $fresh->expires_at ? $fresh->expires_at->copy() : null;
            $wasRunning = $before && $before->greaterThan($now);
            $extensionSeconds = $wasRunning ? 0 : $this->usedExtensionSeconds($fresh, $now);
            $after = $this->newExpiry($fresh, $days, $now);

            $payment = HotspotPayment::create([
                'hotspot_client_id' => $fresh->id,
                'amount'            => round($amount, 2),
                'payment_method'    => $method,
                'transaction_id'    => $transactionId ? trim($transactionId) : null,
                'days'              => $days,
                'expires_before'    => $before,
                'expires_after'     => $after,
                'note'              => $note ? trim($note) : null,
                'received_by'       => $userId,
                'paid_at'           => $now,
            ]);

            $fresh->package_days = $days;
            $fresh->expires_at = $after;
            $fresh->grace_from = null;     // a paid package replaces any "pay tomorrow" extension
            $fresh->grace_until = null;
            $fresh->status = 'active';
            if (!$wasRunning || !$fresh->activated_at) {
                $fresh->activated_at = $now;
            }
            $fresh->save();

            $client->setRawAttributes($fresh->getAttributes(), true);

            // for the confirmation message: extension days counted into this package
            $payment->extension_days_used = $extensionSeconds > 0 ? max(1, (int) round($extensionSeconds / 86400)) : 0;

            return $payment;
        });
    }

    /**
     * Undo a renewal made by mistake: only the client's latest one, and only while the expiry is still
     * what that renewal set. The expiry goes back to what it was before; the payment is kept as deleted.
     */
    public function undo(HotspotPayment $payment, ?int $userId = null): void
    {
        DB::transaction(function () use ($payment, $userId) {
            $client = HotspotClient::withTrashed()->whereKey($payment->hotspot_client_id)->lockForUpdate()->firstOrFail();

            $latestId = HotspotPayment::where('hotspot_client_id', $client->id)->orderByDesc('paid_at')->orderByDesc('id')->value('id');
            if ((int) $latestId !== (int) $payment->id) {
                throw new RuntimeException('Only the latest renewal of a client can be undone.');
            }
            if (!$client->expires_at || !$payment->expires_after || abs($client->expires_at->diffInSeconds($payment->expires_after, false)) > 60) {
                throw new RuntimeException('The expiry date was changed after this renewal, so it cannot be undone automatically. Fix the expiry by hand, then delete.');
            }

            $client->expires_at = $payment->expires_before;
            if (!$payment->expires_before || $payment->expires_before->isPast()) {
                $client->status = $payment->expires_before ? 'active' : 'inactive';
            }
            $client->save();

            $payment->deleted_by = $userId;
            $payment->save();
            $payment->delete();
        });
    }

    /** Collection totals for a period: ['total' => .., 'count' => .., 'by_method' => [method => amount]]. */
    public function totals(Carbon $from, Carbon $to): array
    {
        $rows = HotspotPayment::whereBetween('paid_at', [$from, $to])
            ->groupBy('payment_method')
            ->selectRaw('payment_method, SUM(amount) as total, COUNT(*) as n')
            ->get();

        return [
            'total'     => (float) $rows->sum('total'),
            'count'     => (int) $rows->sum('n'),
            'by_method' => $rows->pluck('total', 'payment_method')->map(fn ($v) => (float) $v)->all(),
        ];
    }
}

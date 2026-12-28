<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientWalletTransaction;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\PaymentClaim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Payments clients report in the portal. The client gives the TrxID; somebody in the office looks it up in the
 * bKash / Nagad app and approves it. Only then is it a payment: oldest unpaid bill first, the rest as advance,
 * through the same DueBillService as the Collect dialog. One TrxID is booked once.
 */
class PaymentClaims
{
    /** Waiting at the same time for one connection. */
    public const MAX_PENDING = 3;

    /** Ready-made answers: key => [for the office, for the client]. */
    public const REASONS = [
        'not_found' => ['No such payment found', 'এই TrxID-তে কোনো টাকা পাওয়া যায়নি। নম্বরটি মিলিয়ে আবার দিন।'],
        'other_number' => ['Sent to another number', 'টাকা আমাদের নম্বরে আসেনি। কোন নম্বরে পাঠিয়েছেন তা দেখে অফিসে কল করুন।'],
        'duplicate' => ['Already used for another payment', 'এই TrxID আগেই একটি পেমেন্টে ব্যবহার হয়েছে।'],
    ];

    /** @var bool */
    private static $ready = false;

    private $bills;
    private $wallet;

    public function __construct(DueBillService $bills, ClientWalletService $wallet)
    {
        $this->bills = $bills;
        $this->wallet = $wallet;
    }

    /** False until the migration has run: the portal then asks for WhatsApp / a call, as before. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasTable('payment_claims');
    }

    public static function waiting(): int
    {
        return self::ready() ? PaymentClaim::where('status', PaymentClaim::PENDING)->count() : 0;
    }

    /** The TrxID out of what was typed; a whole pasted bKash / Nagad SMS works too. Null = not a TrxID. */
    public static function cleanTrx(?string $raw): ?string
    {
        $raw = strtoupper(trim((string) $raw));
        if (preg_match('/T(?:RX|XN)\s*ID\s*[:.\-]?\s*([A-Z0-9]{8,14})\b/', $raw, $m)) {
            return $m[1];
        }
        $raw = preg_replace('/[\s\-]+/', '', $raw);

        // always has a letter: only digits is a phone number or an amount in the wrong box
        return preg_match('/^(?=.*[A-Z])[A-Z0-9]{8,14}$/', $raw) ? $raw : null;
    }

    /** Saves it and tells the office. Returns the message for the client when it cannot be taken. */
    public function submit(Client $client, string $method, string $trx, float $amount, ?string $sender): ?string
    {
        $claim = DB::transaction(function () use ($client, $method, $trx, $amount, $sender) {
            Client::whereKey($client->id)->lockForUpdate()->first();     // double tap
            $mine = PaymentClaim::where('client_id', $client->id)->where('status', PaymentClaim::PENDING)->get();
            if ($mine->contains('trx_id', $trx)) {
                return 'এই TrxID আগেই পেয়েছি। অফিস মিলিয়ে দেখছে।';
            }
            if ($this->isUsed($trx)) {
                return 'এই TrxID আগেই হিসাবে যোগ করা হয়েছে। প্রশ্ন থাকলে অফিসে কল করুন।';
            }
            if ($mine->count() >= self::MAX_PENDING) {
                return 'আপনার আগের পেমেন্টগুলো মেলানো হচ্ছে। একটু পরে আবার দিন অথবা অফিসে কল করুন।';
            }

            return PaymentClaim::create(['client_id' => $client->id, 'method' => $method, 'trx_id' => $trx, 'amount' => $amount, 'sender' => $sender]);
        });
        if (is_string($claim)) {
            return $claim;
        }

        app()->terminating(function () use ($claim, $client) {
            try {
                app(WebPush::class)->toUsers(NoticeSettings::usersWith('billing.collect'), [
                    'title' => 'পেমেন্ট মিলিয়ে দেখুন: ৳' . PaymentGuide::money((float) $claim->amount),
                    'body'  => "{$client->name} ({$client->username}), {$claim->methodLabel()} TrxID {$claim->trx_id}",
                    'url'   => route('payment-claims.index'),
                    'tag'   => 'claim-' . $claim->id,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Payment claim push failed: ' . $e->getMessage(), ['claim_id' => $claim->id]);
            }
        });

        return null;
    }

    private function isUsed(string $trx): bool
    {
        return PaymentClaim::where('trx_id', $trx)->where('status', PaymentClaim::APPROVED)->exists() || $this->booked([$trx])->isNotEmpty();
    }

    /** Payments and advances already in the books with these TrxIDs: TRX => [[client_id, name, date, amount], ...]. */
    public function booked(array $trxIds): Collection
    {
        $rows = collect();
        if (!$trxIds) {
            return $rows;
        }
        foreach (DueBillPayment::whereIn('transaction_id', $trxIds)->get(['client_id', 'transaction_id', 'amount', 'payment_date']) as $p) {
            $rows->push(['client_id' => (int) $p->client_id, 'trx' => $p->transaction_id, 'amount' => (float) $p->amount, 'date' => $p->payment_date]);
        }
        if ($this->wallet->isReady()) {
            $received = ClientWalletTransaction::whereIn('transaction_id', $trxIds)->where('type', ClientWalletTransaction::TYPE_RECEIVED)->whereNull('voided_at');
            foreach ($received->get(['client_id', 'transaction_id', 'amount', 'txn_date']) as $t) {
                $rows->push(['client_id' => (int) $t->client_id, 'trx' => $t->transaction_id, 'amount' => (float) $t->amount, 'date' => $t->txn_date]);
            }
        }
        $names = Client::withTrashed()->whereIn('id', $rows->pluck('client_id')->unique())->pluck('name', 'id');

        return $rows->map(fn ($r) => $r + ['name' => $names[$r['client_id']] ?? '?'])->groupBy(fn ($r) => strtoupper(trim($r['trx'])));
    }

    /**
     * Book the money. When the office had already typed this TrxID in for the same client, nothing is booked
     * again: the claim is only closed as approved.
     *
     * @return array{claim: PaymentClaim, booked: bool, bills: int, advance: float, due: float}
     */
    public function approve(PaymentClaim $claim, float $amount, int $userId): array
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($claim, $amount, $userId) {
            // every claim with this TrxID, so two people (or two clients) cannot both get it
            $same = PaymentClaim::where('trx_id', $claim->trx_id)->orderBy('id')->lockForUpdate()->get();
            $claim = $same->firstWhere('id', $claim->id);
            if (!$claim || $claim->status !== PaymentClaim::PENDING) {
                throw new DueBillException('Somebody has already dealt with this one.');
            }
            if ($same->contains('status', PaymentClaim::APPROVED)) {
                throw new DueBillException("TrxID {$claim->trx_id} was already approved for another client.");
            }
            $client = Client::withTrashed()->whereKey($claim->client_id)->lockForUpdate()->firstOrFail();

            $old = $this->booked([$claim->trx_id])->flatten(1);
            if ($old->contains(fn ($r) => $r['client_id'] !== (int) $client->id)) {
                throw new DueBillException("TrxID {$claim->trx_id} is already booked for " . $old->first(fn ($r) => $r['client_id'] !== (int) $client->id)['name'] . '.');
            }

            $count = 0;
            $left = 0.0;
            if ($old->isEmpty()) {
                [$count, $left] = $this->book($client, $claim, $amount);
            }
            $claim->forceFill([
                'status' => PaymentClaim::APPROVED,
                'received_amount' => $old->isEmpty() ? $amount : $old->sum('amount'),
                'decided_by' => $userId,
                'decided_at' => now(),
            ])->save();

            return ['claim' => $claim, 'booked' => $old->isEmpty(), 'bills' => $count, 'advance' => $left, 'due' => $this->wallet->outstandingDues($client)];
        });
    }

    /** Oldest bill first, the rest into the advance wallet. Returns [bills touched, advance]. */
    private function book(Client $client, PaymentClaim $claim, float $amount): array
    {
        if ($amount <= 0) {
            throw new DueBillException('Enter an amount above zero.');
        }
        $paidOn = $claim->created_at->toDateString();
        $data = ['payment_method' => $claim->method, 'payment_date' => $paidOn, 'transaction_id' => $claim->trx_id, 'notes' => 'Reported in the client portal'];
        $left = $amount;
        $count = 0;
        $open = DueBill::where('client_id', $client->id)->whereIn('status', DueBillService::OPEN_STATUSES)->orderBy('year')->orderBy('month')->orderBy('id')->get();
        foreach ($open as $bill) {
            $part = min($left, round((float) $bill->amount - (float) $bill->paid_amount, 2));
            if ($part <= 0) {
                continue;
            }
            $this->bills->collect($bill, ['amount' => $part] + $data, ['send_sms' => false]);
            $left = round($left - $part, 2);
            $count++;
            if ($left <= 0) {
                break;
            }
        }
        if ($left > 0) {
            if (!$this->wallet->isReady()) {
                throw new DueBillException('This is more than the client owes, and advance is not set up yet.');
            }
            // the wallet has one date: whoever cannot move money to another day books it today
            $this->wallet->receive($client, 'advance', $left, [
                'payment_method' => $claim->method,
                'transaction_id' => $claim->trx_id,
                'txn_date'       => DueBillPayment::countsOnEntryDay() ? null : $paidOn,
                'note'           => 'Reported in the client portal',
            ]);
        }

        return [$count, max(0, $left)];
    }

    public function reject(PaymentClaim $claim, string $reason, int $userId): PaymentClaim
    {
        return DB::transaction(function () use ($claim, $reason, $userId) {
            $claim = PaymentClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if ($claim->status !== PaymentClaim::PENDING) {
                throw new DueBillException('Somebody has already dealt with this one.');
            }
            $claim->forceFill(['status' => PaymentClaim::REJECTED, 'reason' => $reason, 'decided_by' => $userId, 'decided_at' => now()])->save();

            return $claim;
        });
    }

    /** SMS with the answer. null = no phone number. */
    public function tell(PaymentClaim $claim, float $due = 0): ?bool
    {
        $client = $claim->client;
        if (!$client || !$client->contact) {
            return null;
        }
        $isp = isp_name($client->isp_code, ucfirst($client->isp_code ?? 'Carnival'));
        $text = $claim->status === PaymentClaim::APPROVED
            ? "{$claim->methodLabel()} পেমেন্ট ৳" . PaymentGuide::money((float) $claim->received_amount) . " পেয়েছি (TrxID {$claim->trx_id})।\nআইডি: {$client->username}\n"
                . ($due > 0 ? 'এখনো বাকি: ৳' . PaymentGuide::money($due) : 'কোনো বিল বাকি নেই।') . "\nধন্যবাদ। - {$isp}"
            : "আপনার দেওয়া TrxID {$claim->trx_id} মেলেনি। {$claim->reason} - {$isp}";
        try {
            return (bool) logSms($client->contact, $text, 'unicode', $client->id, $client->username, 'bill_payment');
        } catch (\Throwable $e) {
            Log::warning('Payment claim SMS failed: ' . $e->getMessage(), ['claim_id' => $claim->id]);

            return false;
        }
    }
}

<?php

namespace App\Services;

use App\Exceptions\WalletException;
use App\Models\Client;
use App\Models\ClientWalletTransaction as Tx;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single place for every rule about client advance (অগ্রিম) and security deposit (জামানত).
 *
 * Accounting rules this class enforces
 * ------------------------------------
 *  - Advance and deposit are LIABILITIES (money we owe back / owe as service), not income.
 *  - Advance becomes income only when it settles a bill. That creates a normal
 *    DueBillPayment with payment_method "advance", so invoices and reports stay consistent.
 *  - Security deposit is never used for monthly bills automatically. It is settled when the
 *    connection closes: refund it, adjust it against unpaid dues, or keep part of it
 *    (damaged / unreturned equipment) which is then income, with a recorded reason.
 *  - The ledger is append-only. A mistake is undone with void(), never by editing or deleting.
 *  - Every mutation runs in a DB transaction holding a row lock on the client, so two
 *    staff members cannot spend the same balance twice.
 *
 * Methods that mutate data throw WalletException with a staff-friendly message when a rule
 * is broken.
 */
class ClientWalletService
{
    /** @var bool|null remembers a positive answer only, so a later migrate is noticed */
    protected static $ready;

    /**
     * False until the wallet migration has been run. Code in existing screens (bill create,
     * bill delete, client list ...) checks this first, so deploying the code before running
     * `php artisan migrate` does not break them.
     */
    public function isReady(): bool
    {
        if (static::$ready !== true) {
            static::$ready = Schema::hasTable('client_wallet_transactions');
        }

        return static::$ready;
    }

    protected function ensureReady(): void
    {
        if (!$this->isReady()) {
            throw new WalletException('Advance / deposit tables are missing. Run "php artisan migrate" first.');
        }
    }

    // ── Reads ────────────────────────────────────────────────────────────────

    /**
     * @param Client|int $client
     */
    public function balance($client, string $wallet): float
    {
        $this->assertWallet($wallet);

        return Tx::balanceFor($this->clientId($client), $wallet);
    }

    /**
     * @param Client|int $client
     * @return array{advance: float, deposit: float}
     */
    public function balances($client): array
    {
        // One query for both wallets.
        $rows = Tx::query()
            ->where('client_id', $this->clientId($client))
            ->whereNull('voided_at')
            ->selectRaw('wallet, COALESCE(SUM(' . Tx::signedAmountSql() . '), 0) AS balance')
            ->groupBy('wallet')
            ->pluck('balance', 'wallet');

        return [
            Tx::WALLET_ADVANCE => round((float) ($rows[Tx::WALLET_ADVANCE] ?? 0), 2),
            Tx::WALLET_DEPOSIT => round((float) ($rows[Tx::WALLET_DEPOSIT] ?? 0), 2),
        ];
    }

    /**
     * Total still unpaid across all of the client's bills.
     *
     * @param Client|int $client
     */
    public function outstandingDues($client): float
    {
        $sum = DueBill::where('client_id', $this->clientId($client))
            ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) AS due')
            ->value('due');

        return max(0.0, round((float) $sum, 2));
    }

    // ── Receiving money ──────────────────────────────────────────────────────

    /**
     * Take money from a client into their advance or deposit wallet.
     *
     * Advance is applied to the oldest unpaid bills straight away (unless $applyToDues is
     * false), so a client never holds advance while owing a bill. Deposit is never applied.
     *
     * $data keys: payment_method, transaction_id, txn_date, note, user_id
     *
     * @return array{transaction: Tx, applied: array, applied_total: float, balances: array}
     */
    public function receive(Client $client, string $wallet, $amount, array $data = [], bool $applyToDues = true): array
    {
        $this->ensureReady();
        $this->assertWallet($wallet);
        $amount = $this->positiveAmount($amount);
        $method = $this->paymentMethod($data['payment_method'] ?? 'cash');

        return DB::transaction(function () use ($client, $wallet, $amount, $method, $data, $applyToDues) {
            $this->lockClient($client);

            $tx = Tx::create([
                'client_id'      => $client->id,
                'wallet'         => $wallet,
                'type'           => Tx::TYPE_RECEIVED,
                'amount'         => $amount,
                'payment_method' => $method,
                'transaction_id' => $this->clean($data['transaction_id'] ?? null, 191),
                'txn_date'       => $this->date($data['txn_date'] ?? null),
                'note'           => $this->clean($data['note'] ?? null, 500),
                'created_by'     => $this->userId($data),
            ]);

            $applied = [];
            if ($wallet === Tx::WALLET_ADVANCE && $applyToDues) {
                $applied = $this->spendOnDues($client, Tx::WALLET_ADVANCE, null, null, $data);
            }

            return $this->result($client, $tx, $applied);
        });
    }

    // ── Spending on bills ────────────────────────────────────────────────────

    /**
     * Use the client's advance on their unpaid bills, oldest first.
     * Safe to call any time: does nothing when there is no advance or no due.
     *
     * @return array list of ['bill_id', 'period', 'amount', 'status']
     */
    public function applyAdvanceToDues(Client $client, array $data = []): array
    {
        $this->ensureReady();

        return DB::transaction(function () use ($client, $data) {
            $this->lockClient($client);

            return $this->spendOnDues($client, Tx::WALLET_ADVANCE, null, null, $data);
        });
    }

    // ── Giving money back / settling ─────────────────────────────────────────

    /**
     * Give money back to the client in cash (cash out). Works for both wallets.
     */
    public function refund(Client $client, string $wallet, $amount, array $data = []): Tx
    {
        $this->ensureReady();
        $this->assertWallet($wallet);
        $amount = $this->positiveAmount($amount);
        $method = $this->paymentMethod($data['payment_method'] ?? 'cash');

        return DB::transaction(function () use ($client, $wallet, $amount, $method, $data) {
            $this->lockClient($client);

            $balance = Tx::balanceFor($client->id, $wallet);
            if ($this->cents($amount) > $this->cents($balance)) {
                throw new WalletException(
                    'Refund (' . $this->fmt($amount) . ') is more than the available '
                    . strtolower(Tx::WALLETS[$wallet]) . ' balance (' . $this->fmt($balance) . ').'
                );
            }

            return Tx::create([
                'client_id'      => $client->id,
                'wallet'         => $wallet,
                'type'           => Tx::TYPE_REFUNDED,
                'amount'         => $amount,
                'payment_method' => $method,
                'transaction_id' => $this->clean($data['transaction_id'] ?? null, 191),
                'txn_date'       => $this->date($data['txn_date'] ?? null),
                'note'           => $this->clean($data['note'] ?? null, 500),
                'created_by'     => $this->userId($data),
            ]);
        });
    }

    /**
     * Settle the security deposit, normally when the connection is closed.
     *
     *  $refund  cash given back to the client
     *  $adjust  used to pay the client's unpaid bills (no cash moves)
     *  $forfeit kept by the company, e.g. unreturned / damaged ONU (becomes income; note required)
     *
     * The three parts together may not exceed the deposit. Anything left stays in the deposit.
     *
     * @return array{refund: ?Tx, applied: array, applied_total: float, forfeit: ?Tx, balances: array}
     */
    public function settleDeposit(Client $client, $refund, $adjust, $forfeit, array $data = []): array
    {
        $this->ensureReady();

        $refund  = $this->money($refund);
        $adjust  = $this->money($adjust);
        $forfeit = $this->money($forfeit);

        if ($refund < 0 || $adjust < 0 || $forfeit < 0) {
            throw new WalletException('Amounts cannot be negative.');
        }
        if ($this->cents($refund) + $this->cents($adjust) + $this->cents($forfeit) <= 0) {
            throw new WalletException('Enter at least one amount to refund, adjust or deduct.');
        }
        if ($forfeit > 0 && $this->clean($data['note'] ?? null, 500) === null) {
            throw new WalletException('Please write the reason for deducting from the deposit.');
        }
        $method = $this->paymentMethod($data['payment_method'] ?? 'cash');

        return DB::transaction(function () use ($client, $refund, $adjust, $forfeit, $method, $data) {
            $this->lockClient($client);

            $balance = Tx::balanceFor($client->id, Tx::WALLET_DEPOSIT);
            $total = $this->cents($refund) + $this->cents($adjust) + $this->cents($forfeit);
            if ($total > $this->cents($balance)) {
                throw new WalletException(
                    'Refund + adjustment + deduction (' . $this->fmt($total / 100)
                    . ') is more than the deposit balance (' . $this->fmt($balance) . ').'
                );
            }

            $dues = $this->outstandingDues($client);
            if ($this->cents($adjust) > $this->cents($dues)) {
                throw new WalletException(
                    'Adjustment (' . $this->fmt($adjust) . ') is more than the unpaid dues (' . $this->fmt($dues) . ').'
                );
            }

            $base = [
                'client_id'  => $client->id,
                'wallet'     => Tx::WALLET_DEPOSIT,
                'txn_date'   => $this->date($data['txn_date'] ?? null),
                'created_by' => $this->userId($data),
            ];
            $note = $this->clean($data['note'] ?? null, 500);

            $applied = [];
            if ($adjust > 0) {
                $applied = $this->spendOnDues($client, Tx::WALLET_DEPOSIT, $adjust, null, $data);
            }

            $refundTx = null;
            if ($refund > 0) {
                $refundTx = Tx::create($base + [
                    'type'           => Tx::TYPE_REFUNDED,
                    'amount'         => $refund,
                    'payment_method' => $method,
                    'transaction_id' => $this->clean($data['transaction_id'] ?? null, 191),
                    // The written reason belongs to the deduction; do not repeat it on the refund row.
                    'note'           => $forfeit > 0 ? 'Security deposit settlement' : $note,
                ]);
            }

            $forfeitTx = null;
            if ($forfeit > 0) {
                $forfeitTx = Tx::create($base + [
                    'type'   => Tx::TYPE_FORFEITED,
                    'amount' => $forfeit,
                    'note'   => $note,
                ]);
            }

            return [
                'refund'        => $refundTx,
                'applied'       => $applied,
                'applied_total' => $this->sumApplied($applied),
                'forfeit'       => $forfeitTx,
                'balances'      => $this->balances($client),
            ];
        });
    }

    // ── Corrections ──────────────────────────────────────────────────────────

    /**
     * Cancel a wrongly entered row. The row stays in the history, marked void.
     *
     *  received  : only while that money has not been spent / refunded yet
     *  refunded  : always allowed (the refund did not really happen)
     *  forfeited : always allowed
     *  applied   : not allowed here - delete the bill payment instead, it returns the money
     */
    public function void(Tx $tx, ?string $reason = null, ?int $userId = null): Tx
    {
        $this->ensureReady();

        return DB::transaction(function () use ($tx, $reason, $userId) {
            // Re-read under lock: the row may have changed since the page was loaded.
            $client = Client::withTrashed()->whereKey($tx->client_id)->lockForUpdate()->firstOrFail();
            $tx = Tx::whereKey($tx->id)->lockForUpdate()->firstOrFail();

            if ($tx->voided_at !== null) {
                throw new WalletException('This entry is already cancelled.');
            }
            if ($tx->type === Tx::TYPE_APPLIED) {
                throw new WalletException(
                    'This amount was used to pay a bill. Delete that bill payment instead - the money returns to the client automatically.'
                );
            }
            if ($tx->type === Tx::TYPE_RECEIVED) {
                $after = $this->cents(Tx::balanceFor($client->id, $tx->wallet)) - $this->cents($tx->amount);
                if ($after < 0) {
                    throw new WalletException(
                        'Cannot cancel: part of this ' . strtolower(Tx::WALLETS[$tx->wallet])
                        . ' has already been used or refunded. Cancel or delete those entries first.'
                    );
                }
            }

            $tx->forceFill([
                'voided_at'   => now(),
                'voided_by'   => $userId ?? auth()->id(),
                'void_reason' => $this->clean($reason, 255),
            ])->save();

            return $tx;
        });
    }

    /**
     * A wallet-funded bill payment is being deleted: give the money back to the wallet.
     * Called from DueBillPayment's deleting event.
     */
    public function releaseForPayment(DueBillPayment $payment): void
    {
        $this->releaseApplied(
            Tx::where('due_bill_payment_id', $payment->id),
            'Bill payment deleted'
        );
    }

    /**
     * A bill is being deleted: give back everything that had been spent on it.
     * Called from DueBill's deleting event.
     */
    public function releaseForBill(DueBill $bill): void
    {
        $this->releaseApplied(
            Tx::where('due_bill_id', $bill->id),
            'Bill deleted'
        );
    }

    // ── Internals ────────────────────────────────────────────────────────────

    /**
     * Pay the client's unpaid bills (oldest first) from one wallet.
     * Must be called inside a transaction that holds the client lock.
     *
     * @param float|null    $max      stop after spending this much (null = spend everything possible)
     * @param DueBill|null  $onlyBill restrict to one bill
     */
    protected function spendOnDues(Client $client, string $wallet, ?float $max, ?DueBill $onlyBill, array $data): array
    {
        $available = Tx::balanceFor($client->id, $wallet);
        if ($max !== null) {
            $available = min($available, $max);
        }
        if ($available <= 0) {
            return [];
        }

        $bills = DueBill::where('client_id', $client->id)
            ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->when($onlyBill, function ($q) use ($onlyBill) {
                $q->where('id', $onlyBill->id);
            })
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $date = $this->date($data['txn_date'] ?? null);
        $userId = $this->userId($data);
        $label = $wallet === Tx::WALLET_ADVANCE ? 'advance' : 'security deposit';

        $applied = [];
        $availableCents = $this->cents($available);

        foreach ($bills as $bill) {
            if ($availableCents <= 0) {
                break;
            }

            $remainingCents = $this->cents((float) $bill->amount - (float) $bill->paid_amount);
            if ($remainingCents <= 0) {
                continue;
            }

            $takeCents = min($availableCents, $remainingCents);
            $take = round($takeCents / 100, 2);

            $payment = DueBillPayment::create([
                'due_bill_id'    => $bill->id,
                'client_id'      => $client->id,
                'payment_date'   => $date,
                'amount'         => $take,
                'payment_method' => $wallet, // 'advance' | 'deposit'
                'notes'          => 'Adjusted from ' . $label,
            ]);

            Tx::create([
                'client_id'           => $client->id,
                'wallet'              => $wallet,
                'type'                => Tx::TYPE_APPLIED,
                'amount'              => $take,
                'txn_date'            => $date,
                'due_bill_id'         => $bill->id,
                'due_bill_payment_id' => $payment->id,
                'note'                => 'Adjusted to ' . $bill->month_year . ' bill',
                'created_by'          => $userId,
            ]);

            $bill->syncPaymentStatus();

            $applied[] = [
                'bill_id' => $bill->id,
                'period'  => $bill->month_year,
                'amount'  => $take,
                'status'  => $bill->status,
            ];

            $availableCents -= $takeCents;
        }

        return $applied;
    }

    /**
     * Void the not-yet-voided "applied" rows matched by $query.
     */
    protected function releaseApplied($query, string $reason): void
    {
        if (!$this->isReady()) {
            return;
        }

        $rows = $query->where('type', Tx::TYPE_APPLIED)->whereNull('voided_at')->get();

        foreach ($rows as $row) {
            $row->forceFill([
                'voided_at'   => now(),
                'voided_by'   => auth()->id(),
                'void_reason' => $reason,
            ])->save();
        }
    }

    protected function result(Client $client, Tx $tx, array $applied): array
    {
        return [
            'transaction'   => $tx,
            'applied'       => $applied,
            'applied_total' => $this->sumApplied($applied),
            'balances'      => $this->balances($client),
        ];
    }

    protected function sumApplied(array $applied): float
    {
        return round(array_sum(array_column($applied, 'amount')), 2);
    }

    /** Serialise all wallet operations of one client. Must run inside a transaction. */
    protected function lockClient(Client $client): void
    {
        Client::withTrashed()->whereKey($client->id)->lockForUpdate()->firstOrFail();
    }

    /** @param Client|int $client */
    protected function clientId($client): int
    {
        return $client instanceof Client ? (int) $client->id : (int) $client;
    }

    protected function assertWallet(string $wallet): void
    {
        if (!isset(Tx::WALLETS[$wallet])) {
            throw new WalletException('Unknown wallet type.');
        }
    }

    protected function paymentMethod($method): string
    {
        $method = strtolower(trim((string) $method)) ?: 'cash';

        if (!in_array($method, Tx::PAYMENT_METHODS, true)) {
            throw new WalletException('Unknown payment method.');
        }

        return $method;
    }

    protected function positiveAmount($amount): float
    {
        $amount = $this->money($amount);
        if ($amount <= 0) {
            throw new WalletException('Amount must be greater than zero.');
        }

        return $amount;
    }

    protected function money($value): float
    {
        return round((float) $value, 2);
    }

    /** Money as whole paisa, so comparisons are never off by a float error. */
    protected function cents($value): int
    {
        return (int) round(((float) $value) * 100);
    }

    protected function fmt($value): string
    {
        return '৳' . number_format((float) $value, 2);
    }

    protected function date($value): Carbon
    {
        return $value ? Carbon::parse($value)->startOfDay() : Carbon::today();
    }

    protected function userId(array $data): ?int
    {
        $id = $data['user_id'] ?? auth()->id();

        return $id ? (int) $id : null;
    }

    protected function clean($value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

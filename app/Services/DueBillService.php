<?php

namespace App\Services;

use App\Models\Client;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Package;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Creating bills and taking payments for them.
 *
 * One place for the rules every screen has to follow (single "New bill" form, the client
 * list's quick bill, monthly bill generation, the bills list's "Collect" dialog, the full
 * payment form), so they cannot drift apart:
 *  - one bill per client per month;
 *  - a client's advance (অগ্রিম) pays a new bill straight away;
 *  - a payment never silently exceeds what the bill needs: the extra is refused unless
 *    staff ask for it to be kept as advance;
 *  - the client gets an SMS, and a failed SMS never undoes the bill or the payment.
 */
class DueBillService
{
    /** Bill statuses that still have money to collect. */
    public const OPEN_STATUSES = ['unpaid', 'partially_paid', 'overdue'];

    /** @var ClientWalletService */
    protected $wallet;

    public function __construct(ClientWalletService $wallet)
    {
        $this->wallet = $wallet;
    }

    // ── Bills ────────────────────────────────────────────────────────────────

    public function billExists(int $clientId, int $month, int $year): bool
    {
        return DueBill::where('client_id', $clientId)->where('month', $month)->where('year', $year)->exists();
    }

    /**
     * Create one bill. Throws DueBillException when the client already has a bill for that month.
     *
     * $data keys: month, year, bill_date, due_date, amount, notes
     * $options: send_sms (default true)
     *
     * @return array{bill: DueBill, previous_bills: Collection, previous_due: float, total_due: float,
     *               bill_remaining: float, advance_applied: float, advance_balance: float, sms_sent: bool}
     */
    public function createBill(Client $client, array $data, array $options = []): array
    {
        $month = (int) $data['month'];
        $year  = (int) $data['year'];

        $bill = DB::transaction(function () use ($client, $data, $month, $year) {
            // Lock the client row so two clicks (or two staff) cannot both create the same month.
            Client::whereKey($client->id)->lockForUpdate()->first();

            if ($this->billExists($client->id, $month, $year)) {
                throw new DueBillException($client->name . ' already has a bill for '
                    . Carbon::createFromDate($year, $month, 1)->format('F Y') . '.');
            }

            return DueBill::create([
                'client_id' => $client->id,
                'month'     => $month,
                'year'      => $year,
                'bill_date' => $data['bill_date'],
                'due_date'  => $data['due_date'],
                'amount'    => round((float) $data['amount'], 2),
                'notes'     => $data['notes'] ?? null,
            ]);
        });

        // A client who already holds advance (অগ্রিম) pays this bill from it right away
        // (oldest dues first). Security deposit is never touched here.
        $advanceApplied = 0.0;
        $advanceBalance = 0.0;
        if ($this->wallet->isReady()) {
            try {
                $applied = $this->wallet->applyAdvanceToDues($client);
                $advanceApplied = round(array_sum(array_column($applied, 'amount')), 2);
                $advanceBalance = $this->wallet->balance($client->id, 'advance');
                $bill->refresh();
            } catch (\Throwable $e) {
                // The bill is already created; the advance simply stays in the wallet.
                Log::warning('Auto-apply of advance failed', ['bill_id' => $bill->id, 'error' => $e->getMessage()]);
            }
        }

        $previousBills = $this->openBills($client->id, $bill->id);
        $previousDue = round($previousBills->sum('remaining'), 2);
        // What this bill still needs after any advance was used on it.
        $billRemaining = max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2));
        $totalDue = round($previousDue + $billRemaining, 2);

        $smsSent = false;
        if (($options['send_sms'] ?? true) && $client->contact) {
            try {
                $smsSent = logSms(
                    $client->contact,
                    $this->newBillMessage($client, $bill, $advanceApplied, $advanceBalance, $billRemaining, $previousDue, $totalDue),
                    'unicode', $client->id, $client->username, 'bill'
                );
            } catch (\Throwable $e) {
                Log::warning('New bill SMS failed', ['bill_id' => $bill->id, 'error' => $e->getMessage()]);
            }
        }

        return [
            'bill'            => $bill,
            'previous_bills'  => $previousBills,
            'previous_due'    => $previousDue,
            'total_due'       => $totalDue,
            'bill_remaining'  => $billRemaining,
            'advance_applied' => $advanceApplied,
            'advance_balance' => $advanceBalance,
            'sms_sent'        => $smsSent,
        ];
    }

    /**
     * The client's other unpaid bills, newest first, as plain arrays.
     */
    public function openBills(int $clientId, ?int $exceptBillId = null): Collection
    {
        return DueBill::where('client_id', $clientId)
            ->when($exceptBillId, function ($q) use ($exceptBillId) {
                $q->where('id', '!=', $exceptBillId);
            })
            ->whereIn('status', self::OPEN_STATUSES)
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get()
            ->map(function (DueBill $b) {
                return [
                    'id'        => $b->id,
                    'period'    => $b->month_year,
                    'amount'    => round((float) $b->amount, 2),
                    'remaining' => round((float) $b->amount - (float) $b->paid_amount, 2),
                    'due_date'  => $b->due_date ? $b->due_date->format('Y-m-d') : null,
                    'status'    => $b->status,
                ];
            })
            ->values();
    }

    /**
     * Monthly price of each client's package, keyed by client id (null when the package is unknown).
     * Same lookup as Package::findByTitleForIsp(), but one query for any number of clients.
     *
     * @param iterable<Client> $clients
     * @return array<int, float|null>
     */
    public function packagePrices(iterable $clients): array
    {
        $default = strtolower((string) config('app.isp_code', 'carnival'));
        $prices = [];
        foreach (Package::query()->get(['title', 'isp_code', 'price']) as $p) {
            $prices[strtolower((string) $p->isp_code) . '|' . $p->title] = (float) $p->price;
        }

        $out = [];
        foreach ($clients as $client) {
            $isp = strtolower(trim((string) ($client->isp_code ?: $default)));
            $title = (string) $client->package;
            $out[$client->id] = $prices[$isp . '|' . $title] ?? $prices[$default . '|' . $title] ?? null;
        }

        return $out;
    }

    // ── Payments ─────────────────────────────────────────────────────────────

    /**
     * Record money received for a bill.
     *
     * $data keys: amount, payment_method, payment_date, transaction_id, notes
     * $options: keep_excess_as_advance (bool), send_sms (default true)
     *
     * @return array{payment: DueBillPayment, bill: DueBill, excess: float, advance: array|null, sms_sent: bool}
     */
    public function collect(DueBill $bill, array $data, array $options = []): array
    {
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new DueBillException('Enter an amount above zero.');
        }

        $method = (string) ($data['payment_method'] ?? 'cash');
        if (!in_array($method, DueBillPayment::CASH_METHODS, true)) {
            throw new DueBillException('Unknown payment method.');
        }

        $keepAsAdvance = (bool) ($options['keep_excess_as_advance'] ?? false);

        $result = DB::transaction(function () use ($bill, $data, $amount, $method, $keepAsAdvance) {
            // Lock the bill: two people collecting the same bill at once must not both see it unpaid.
            $bill = DueBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();

            $remaining = max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2));
            $excess = round($amount - $remaining, 2);

            if ($remaining <= 0 && !$keepAsAdvance) {
                throw new DueBillException('This bill is already fully paid.');
            }

            // The client handed over more than this bill needs. Staff must say what to do with the
            // rest: by default it is refused, so a typo never silently becomes advance money.
            if ($excess > 0 && !$keepAsAdvance) {
                throw new DueBillException('Payment cannot exceed the remaining balance of ৳' . number_format($remaining, 2)
                    . '. To keep the extra ৳' . number_format($excess, 2) . ' as advance, tick "Keep the extra as advance".', 'amount');
            }

            if ($excess > 0 && !$this->wallet->isReady()) {
                throw new DueBillException('Advance is not set up yet. Run "php artisan migrate" first.', 'amount');
            }

            $payment = null;
            $billPart = $excess > 0 ? $remaining : $amount;
            // Only what the bill needs is a bill payment (income); the rest is held as advance.
            if ($billPart > 0) {
                $payment = DueBillPayment::create([
                    'due_bill_id'    => $bill->id,
                    'client_id'      => $bill->client_id,
                    'payment_date'   => $data['payment_date'] ?? now()->toDateString(),
                    'amount'         => $billPart,
                    'payment_method' => $method,
                    'transaction_id' => $this->clean($data['transaction_id'] ?? null),
                    'notes'          => $this->clean($data['notes'] ?? null),
                ] + (DueBillPayment::tracksReceiver() ? ['received_by' => auth()->id()] : []));
                $bill->syncPaymentStatus();
            }

            $advance = null;
            if ($excess > 0) {
                // the wallet ledger has one date, so there the written date goes into the note
                $paidOn = $data['payment_date'] ?? null;
                $entryDay = DueBillPayment::countsOnEntryDay();
                $written = $entryDay && $paidOn && !now()->isSameDay($paidOn) ? ' (dated ' . \Carbon\Carbon::parse($paidOn)->format('d M Y') . ')' : '';
                $advance = $this->wallet->receive(Client::findOrFail($bill->client_id), 'advance', $excess, [
                    'payment_method' => $method,
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'txn_date'       => $entryDay ? null : $paidOn,
                    'note'           => 'Extra received with payment of ' . $bill->month_year . ' bill' . $written,
                ]);
                $bill->refresh();
            }

            return ['payment' => $payment, 'bill' => $bill, 'excess' => max(0, $excess), 'advance' => $advance];
        });

        // The Payments page caches its summary tiles for a few minutes; a new payment must show up there.
        Cache::forget('due_bill_payments_stats_v2');

        $result['sms_sent'] = false;
        $client = $result['bill']->client;
        if (($options['send_sms'] ?? true) && $client && $client->contact) {
            try {
                $result['sms_sent'] = logSms(
                    $client->contact,
                    $this->paymentMessage($client, $result['bill'], $amount, $result['excess'], $result['advance']),
                    'unicode', $client->id, $client->username, 'bill_payment'
                );
            } catch (\Throwable $e) {
                Log::warning('Payment SMS failed', ['bill_id' => $result['bill']->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /**
     * Money for whatever the client owes: oldest bill first, the rest as advance. No SMS; the caller sends one.
     * $data keys: payment_method, payment_date, transaction_id, notes
     *
     * @return array{payment_ids: int[], advance: float, wallet_id: ?int}
     */
    public function collectForClient(Client $client, float $amount, array $data): array
    {
        $left = round($amount, 2);
        if ($left <= 0) {
            throw new DueBillException('Enter an amount above zero.');
        }

        return DB::transaction(function () use ($client, $left, $data) {
            $ids = [];
            $walletId = null;
            $open = DueBill::where('client_id', $client->id)->whereIn('status', self::OPEN_STATUSES)->orderBy('year')->orderBy('month')->orderBy('id')->get();
            foreach ($open as $bill) {
                $part = min($left, round((float) $bill->amount - (float) $bill->paid_amount, 2));
                if ($part <= 0) {
                    continue;
                }
                $ids[] = (int) $this->collect($bill, ['amount' => $part] + $data, ['send_sms' => false])['payment']->id;
                $left = round($left - $part, 2);
                if ($left <= 0) {
                    break;
                }
            }
            if ($left > 0) {
                if (!$this->wallet->isReady()) {
                    throw new DueBillException('This is more than the client owes, and advance is not set up yet.');
                }
                // the wallet has one date: whoever cannot move money to another day books it today
                $walletId = (int) $this->wallet->receive($client, 'advance', $left, [
                    'payment_method' => $data['payment_method'] ?? 'cash',
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'txn_date'       => DueBillPayment::countsOnEntryDay() ? null : ($data['payment_date'] ?? null),
                    'note'           => $data['notes'] ?? null,
                ])['transaction']->id;
            }

            return ['payment_ids' => $ids, 'advance' => max(0, $left), 'wallet_id' => $walletId];
        });
    }

    // ── SMS texts ────────────────────────────────────────────────────────────

    protected function ispTexts(Client $client): array
    {
        $isp = $client->isp_code ?? null;

        return [
            'currency'    => isp_setting('currency_symbol', '৳', $isp),
            'instruction' => isp_setting('payment_instruction', config('sms.payment_instruction', 'Please pay through bKash/Nagad.'), $isp),
            'methods'     => isp_setting('payment_methods', config('sms.payment_methods', 'bKash/Nagad'), $isp),
            'number'      => isp_setting('payment_number', config('sms.payment_number', ''), $isp),
            'name'        => isp_name($isp, ucfirst($client->isp_code ?? 'Carnival')),
        ];
    }

    public function newBillMessage(Client $client, DueBill $bill, float $advanceApplied, float $advanceBalance, float $billRemaining, float $previousDue, float $totalDue): string
    {
        $t = $this->ispTexts($client);
        $c = $t['currency'];
        $monthName = $bill->month_year;

        $message = "প্রিয় {$client->name},\n"
            . "গ্রাহক আইডি: {$client->username}\n"
            . "{$monthName} মাসের বিল: {$c}" . number_format((float) $bill->amount, 2) . "\n";

        if ($advanceApplied > 0) {
            $message .= "অগ্রিম থেকে সমন্বয়: {$c}" . number_format($advanceApplied, 2) . "\n";
            if ($totalDue > 0) {
                $message .= "{$monthName} মাসের বকেয়া: {$c}" . number_format($billRemaining, 2) . "\n";
            }
        }

        if ($previousDue > 0) {
            $message .= "পূর্বের বকেয়া: {$c}" . number_format($previousDue, 2) . "\n"
                . "সর্বমোট বকেয়া: {$c}" . number_format($totalDue, 2) . "\n";
        }

        if ($totalDue <= 0) {
            // Fully paid from advance: nothing left to ask the client for.
            return $message . "বিলটি আপনার অগ্রিম থেকে পরিশোধ হয়েছে।\n"
                . "অবশিষ্ট অগ্রিম: {$c}" . number_format($advanceBalance, 2) . "\n"
                . "ধন্যবাদ।\n- " . $t['name'];
        }

        return $message . $t['instruction'] . "\n" . $t['methods'] . ': ' . $t['number'] . "\n- " . $t['name'];
    }

    public function paymentMessage(Client $client, DueBill $bill, float $amount, float $excess, ?array $advance): string
    {
        $t = $this->ispTexts($client);
        $c = $t['currency'];
        $monthName = $bill->month_year;
        $remaining = round((float) $bill->amount - (float) $bill->paid_amount, 2);

        if ($remaining <= 0) {
            $message = "প্রিয় {$client->name}, পেমেন্ট নিশ্চিত হয়েছে।\n"
                . "কাস্টমার আইডি: {$client->username}\n"
                . "{$monthName} মাসের বিল: {$c}" . number_format((float) $bill->amount, 2) . "\n"
                . "বিলটি সম্পূর্ণ পরিশোধ হয়েছে। ধন্যবাদ।\n- " . $t['name'];
        } else {
            $previousDue = round($this->openBills($client->id, $bill->id)->sum('remaining'), 2);
            $message = "প্রিয় {$client->name}, আংশিক পেমেন্ট নিশ্চিত হয়েছে।\n"
                . "কাস্টমার আইডি: {$client->username}\n"
                . "{$monthName} মাসে জমা: {$c}" . number_format($amount, 2) . "\n"
                . "{$monthName} মাসের বকেয়া: {$c}" . number_format($remaining, 2) . "\n";

            if ($previousDue > 0) {
                $message .= "পূর্বের বকেয়া: {$c}" . number_format($previousDue, 2) . "\n"
                    . "সর্বমোট বকেয়া: {$c}" . number_format($remaining + $previousDue, 2) . "\n";
            }

            $message .= $t['instruction'] . "\n" . $t['methods'] . ': ' . $t['number'] . "\n- " . $t['name'];
        }

        if ($advance) {
            $applied = round((float) ($advance['applied_total'] ?? 0), 2);
            if ($applied > 0) {
                $message .= "\nঅতিরিক্ত {$c}" . number_format($excess, 2) . " থেকে পূর্বের বকেয়া বিলে {$c}"
                    . number_format($applied, 2) . " সমন্বয় করা হয়েছে।";
            } else {
                $message .= "\nঅতিরিক্ত {$c}" . number_format($excess, 2) . " অগ্রিম হিসেবে জমা হয়েছে।";
            }
            if ($advance['balances']['advance'] > 0) {
                $message .= " বর্তমান অগ্রিম: {$c}" . number_format($advance['balances']['advance'], 2);
            }
        }

        return $message;
    }

    private function clean($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 1000);
    }
}

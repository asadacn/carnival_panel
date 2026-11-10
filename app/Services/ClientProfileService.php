<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientWalletTransaction as Wallet;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\Package;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything the client profile (/clients/{id}) shows about money, in one place:
 * the bills, the payments, the due summary and an activity feed.
 *
 * The page renders it on load, and GET clients/{id}/billing returns the same thing after an action
 * (collect, new bill, reminder) so the page refreshes its panels without a reload.
 */
class ClientProfileService
{
    /** Most payments listed on the profile (older ones are on the payment history page). */
    public const PAYMENT_LIMIT = 300;

    /** Most entries in the activity feed. */
    public const ACTIVITY_LIMIT = 80;

    /** @var ClientWalletService */
    private $wallet;

    public function __construct(ClientWalletService $wallet)
    {
        $this->wallet = $wallet;
    }

    /**
     * @return array{
     *   currency: string, bills: Collection, open_bills: Collection, payments: Collection, payments_total_count: int,
     *   total_due: float, open_count: int, overdue_count: int, oldest_open: ?DueBill, collect_bill_id: ?int,
     *   last_payment: ?DueBillPayment, total_paid: float, paid_this_year: float, package_price: ?float,
     *   current_period: string, current_period_label: string, current_bill: ?DueBill,
     *   wallet_ready: bool, advance: float, deposit: float
     * }
     */
    public function billing(Client $client): array
    {
        $today = now()->startOfDay();

        $bills = DueBill::where('client_id', $client->id)
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')
            ->get();

        foreach ($bills as $bill) {
            $bill->setAttribute('remaining', max(0, round((float) $bill->amount - (float) $bill->paid_amount, 2)));
            $bill->setAttribute('display_status', $this->displayStatus($bill, $today));
        }

        // A bill with money still to collect, whatever its status column says.
        $open = $bills->filter(function (DueBill $bill) {
            return $bill->status !== 'paid' && $bill->remaining > 0;
        });

        // Oldest first: that is the bill a payment should go to.
        $openOldestFirst = $open->sortBy(function (DueBill $bill) {
            return sprintf('%04d-%02d-%010d', $bill->year, $bill->month, $bill->id);
        })->values();

        $paymentsQuery = DueBillPayment::query()->where('client_id', $client->id);

        $paymentsTotalCount = (clone $paymentsQuery)->count();
        $payments = (clone $paymentsQuery)
            ->with('dueBill:id,month,year')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->limit(self::PAYMENT_LIMIT)
            ->get();

        $cashTotals = (clone $paymentsQuery)
            ->whereIn('payment_method', DueBillPayment::CASH_METHODS)
            ->selectRaw('COALESCE(SUM(amount), 0) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN YEAR(payment_date) = ? THEN amount ELSE 0 END), 0) AS this_year', [now()->year])
            ->first();

        $lastPayment = $payments->first(function (DueBillPayment $p) {
            return in_array($p->payment_method, DueBillPayment::CASH_METHODS, true);
        }) ?: $payments->first();

        $isp = $client->isp_code ?: config('app.isp_code', 'carnival');
        $package = $client->package ? Package::findByTitleForIsp($client->package, $isp) : null;

        $walletReady = $this->wallet->isReady();
        $balances = $walletReady ? $this->wallet->balances($client) : ['advance' => 0.0, 'deposit' => 0.0];

        $currentBill = $bills->first(function (DueBill $bill) {
            return $bill->month === (int) now()->month && $bill->year === (int) now()->year;
        });

        return [
            'currency'             => isp_setting('currency_symbol', '৳', $client->isp_code),
            'bills'                => $bills,
            'open_bills'           => $openOldestFirst,
            'payments'             => $payments,
            'payments_total_count' => $paymentsTotalCount,
            'total_due'            => round($open->sum('remaining'), 2),
            'open_count'           => $open->count(),
            'overdue_count'        => $open->where('display_status', 'overdue')->count(),
            'oldest_open'          => $openOldestFirst->first(),
            'collect_bill_id'      => optional($openOldestFirst->first())->id,
            'last_payment'         => $lastPayment,
            'total_paid'           => round((float) ($cashTotals->total ?? 0), 2),
            'paid_this_year'       => round((float) ($cashTotals->this_year ?? 0), 2),
            'package_price'        => $package ? round((float) $package->price, 2) : null,
            'current_period'       => now()->format('Y-m'),
            'current_period_label' => now()->format('F Y'),
            'current_bill'         => $currentBill,
            'wallet_ready'         => $walletReady,
            'advance'              => round((float) $balances['advance'], 2),
            'deposit'              => round((float) $balances['deposit'], 2),
        ];
    }

    /**
     * paid | partial | overdue | unpaid. "Overdue" means still owed after the due date,
     * whatever the stored status column says (it is only updated by the nightly job).
     */
    public function displayStatus(DueBill $bill, ?Carbon $today = null): string
    {
        $today = $today ?: now()->startOfDay();
        $remaining = round((float) $bill->amount - (float) $bill->paid_amount, 2);

        if ($bill->status === 'paid' || $remaining <= 0) {
            return 'paid';
        }
        if ($bill->due_date && $bill->due_date->copy()->startOfDay()->lt($today)) {
            return 'overdue';
        }

        return (float) $bill->paid_amount > 0 ? 'partial' : 'unpaid';
    }

    /**
     * What happened to this client, newest first: bills, payments, advance / deposit, account events.
     *
     * @param array $billing the result of billing() for the same client (so nothing is loaded twice)
     * @return array<int, array{date: Carbon, icon: string, tone: string, title: string, detail: ?string, amount: ?float}>
     */
    public function activity(Client $client, array $billing): array
    {
        $events = [];
        $add = function ($date, string $icon, string $tone, string $title, ?string $detail = null, ?float $amount = null) use (&$events) {
            if (!$date) {
                return;
            }
            $events[] = [
                'date'   => $date instanceof Carbon ? $date : Carbon::parse($date),
                'icon'   => $icon,
                'tone'   => $tone,
                'title'  => $title,
                'detail' => $detail,
                'amount' => $amount,
            ];
        };

        $add($client->created_at, 'fa-user-plus', 'primary', 'Client added');

        foreach ($billing['bills'] as $bill) {
            $add($bill->created_at ?: $bill->bill_date, 'fa-file-invoice', 'info',
                'Bill created: ' . $bill->month_year,
                'Due by ' . ($bill->due_date ? $bill->due_date->format('d M Y') : '—'),
                round((float) $bill->amount, 2));
        }

        foreach ($billing['payments'] as $payment) {
            $period = $payment->dueBill ? $payment->dueBill->month_year : null;
            $fromWallet = in_array($payment->payment_method, DueBillPayment::WALLET_METHODS, true);
            // payment_date has no time of day; created_at puts payments of the same day in order
            $when = $payment->payment_date
                ? $payment->payment_date->copy()->setTimeFrom($payment->created_at ?: $payment->payment_date)
                : $payment->created_at;
            $add($when, $fromWallet ? 'fa-exchange-alt' : 'fa-hand-holding-usd', $fromWallet ? 'secondary' : 'success',
                ($fromWallet ? 'Paid from ' . strtolower($payment->method_label) : 'Payment received') . ($period ? ': ' . $period : ''),
                $fromWallet ? null : $payment->method_label . ($payment->transaction_id ? ' · ' . $payment->transaction_id : ''),
                round((float) $payment->amount, 2));
        }

        if ($billing['wallet_ready']) {
            $txs = Wallet::where('client_id', $client->id)
                ->whereNull('voided_at')
                ->where('type', '!=', Wallet::TYPE_APPLIED)   // shown above as "paid from advance"
                ->orderByDesc('id')->limit(self::ACTIVITY_LIMIT)
                ->get();
            foreach ($txs as $tx) {
                $wallet = Wallet::WALLETS[$tx->wallet] ?? $tx->wallet;
                $type = Wallet::TYPES[$tx->type] ?? $tx->type;
                $add($tx->created_at ?: $tx->txn_date, $tx->type === Wallet::TYPE_RECEIVED ? 'fa-piggy-bank' : 'fa-undo', 'warning',
                    $wallet . ' ' . strtolower($type), $tx->note, round((float) $tx->amount, 2));
            }
        }

        $add($client->closed_at, 'fa-user-slash', 'dark', 'Connection closed');
        if ($client->onu_returned && $client->onu_returned_at) {
            $add($client->onu_returned_at, 'fa-undo', 'success', 'ONU returned', $client->onu_return_reason);
        }
        if ($client->cable_returned && $client->cable_returned_at) {
            $add($client->cable_returned_at, 'fa-plug', 'success', 'Cable returned', $client->cable_return_reason);
        }

        usort($events, function ($a, $b) {
            return $b['date'] <=> $a['date'];
        });

        return array_slice($events, 0, self::ACTIVITY_LIMIT);
    }
}

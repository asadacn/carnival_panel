<?php

namespace Tests\Feature;

use App\Exceptions\WalletException;
use App\Models\Client;
use App\Models\ClientWalletTransaction as Tx;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Services\ClientWalletService;
use Tests\LocalDatabaseTestCase;

/**
 * Accounting rules for client advance (অগ্রিম) and security deposit (জামানত).
 * Runs on the local scratch database only (see LocalDatabaseTestCase).
 */
class ClientWalletServiceTest extends LocalDatabaseTestCase
{
    /** @var ClientWalletService */
    private $wallet;

    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wallet = app(ClientWalletService::class);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function makeClient(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Test Client ' . self::$seq,
            'contact'      => '0171100' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'test' . self::$seq . uniqid(),
            'status'       => 'Active',
            'billing_type' => 'prepaid',
        ]);
    }

    private function makeBill(Client $client, int $month, int $year, float $amount): DueBill
    {
        return DueBill::create([
            'client_id' => $client->id,
            'month'     => $month,
            'year'      => $year,
            'bill_date' => sprintf('%d-%02d-01', $year, $month),
            'due_date'  => sprintf('%d-%02d-15', $year, $month),
            'amount'    => $amount,
        ]);
    }

    private function balances(Client $client): array
    {
        return $this->wallet->balances($client);
    }

    // ── advance ──────────────────────────────────────────────────────────────

    public function test_advance_with_no_dues_is_kept_as_a_liability_not_income(): void
    {
        $client = $this->makeClient();

        $result = $this->wallet->receive($client, 'advance', 1000, [
            'payment_method' => 'bkash',
            'transaction_id' => 'TX123',
        ]);

        $this->assertSame(1000.0, $result['balances']['advance']);
        $this->assertSame(0.0, $result['balances']['deposit']);
        $this->assertSame([], $result['applied']);
        $this->assertSame(0, DueBillPayment::count(), 'advance must not create bill payments (income) by itself');
        $this->assertStringStartsWith('ADV-', $result['transaction']->receipt_number);
        $this->assertSame('bkash', $result['transaction']->payment_method);
        $this->assertTrue($result['transaction']->is_cash_movement);
    }

    public function test_advance_is_applied_to_the_oldest_unpaid_bills_first(): void
    {
        $client = $this->makeClient();
        $sep = $this->makeBill($client, 9, 2026, 500);
        $oct = $this->makeBill($client, 10, 2026, 500);
        $nov = $this->makeBill($client, 11, 2026, 500);

        $result = $this->wallet->receive($client, 'advance', 700);

        $this->assertSame(700.0, $result['applied_total']);
        $this->assertSame(0.0, $result['balances']['advance']);

        $sep->refresh();
        $oct->refresh();
        $nov->refresh();
        $this->assertSame('paid', $sep->status);
        $this->assertSame(500.0, (float) $sep->paid_amount);
        $this->assertSame('partially_paid', $oct->status);
        $this->assertSame(200.0, (float) $oct->paid_amount);
        $this->assertSame('unpaid', $nov->status);

        $payments = DueBillPayment::orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame(['advance', 'advance'], $payments->pluck('payment_method')->all());
        $this->assertSame([500.0, 200.0], $payments->map(function ($p) {
            return (float) $p->amount;
        })->all());
        $this->assertTrue($payments->first()->isWalletFunded());
    }

    public function test_only_the_extra_stays_as_advance_when_it_is_more_than_the_dues(): void
    {
        $client = $this->makeClient();
        $this->makeBill($client, 11, 2026, 500);

        $result = $this->wallet->receive($client, 'advance', 1500);

        $this->assertSame(500.0, $result['applied_total']);
        $this->assertSame(1000.0, $result['balances']['advance']);
    }

    public function test_a_bill_created_after_the_advance_consumes_it(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 1000);

        $bill = $this->makeBill($client, 11, 2026, 500);
        $applied = $this->wallet->applyAdvanceToDues($client);

        $this->assertCount(1, $applied);
        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertSame(500.0, $this->balances($client)['advance']);
    }

    public function test_applying_advance_does_nothing_without_advance_or_dues(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $this->assertSame([], $this->wallet->applyAdvanceToDues($client));
        $this->assertSame('unpaid', $bill->fresh()->status);
        $this->assertSame(0, DueBillPayment::count());
    }

    public function test_money_is_exact_to_the_paisa(): void
    {
        $client = $this->makeClient();
        $a = $this->makeBill($client, 9, 2026, 0.10);
        $b = $this->makeBill($client, 10, 2026, 0.20);

        $result = $this->wallet->receive($client, 'advance', 0.30);

        $this->assertSame('paid', $a->fresh()->status);
        $this->assertSame('paid', $b->fresh()->status, '0.10 + 0.20 must settle exactly 0.30');
        $this->assertSame(0.0, $result['balances']['advance']);
    }

    // ── security deposit ─────────────────────────────────────────────────────

    public function test_security_deposit_is_never_spent_on_bills_automatically(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $result = $this->wallet->receive($client, 'deposit', 2000);

        $this->assertSame(2000.0, $result['balances']['deposit']);
        $this->assertSame(0.0, $result['balances']['advance']);
        $this->assertSame('unpaid', $bill->fresh()->status);
        $this->assertSame(0, DueBillPayment::count());
        $this->assertStringStartsWith('SD-', $result['transaction']->receipt_number);

        // ...and applying advance never touches the deposit
        $this->assertSame([], $this->wallet->applyAdvanceToDues($client));
        $this->assertSame(2000.0, $this->balances($client)['deposit']);
    }

    public function test_deposit_settlement_can_refund_adjust_and_deduct_in_one_step(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'deposit', 2000);

        $result = $this->wallet->settleDeposit($client, 1200, 500, 300, [
            'note'           => 'ONU not returned',
            'payment_method' => 'cash',
        ]);

        $this->assertSame(0.0, $result['balances']['deposit']);
        $this->assertSame(500.0, $result['applied_total']);
        $this->assertSame(1200.0, (float) $result['refund']->amount);
        $this->assertSame(300.0, (float) $result['forfeit']->amount);

        $bill->refresh();
        $this->assertSame('paid', $bill->status);
        $payment = DueBillPayment::firstOrFail();
        $this->assertSame('deposit', $payment->payment_method);
        $this->assertSame('Security Deposit', $payment->method_label);

        $types = Tx::where('wallet', 'deposit')->orderBy('id')->pluck('type')->all();
        $this->assertSame(['received', 'applied', 'refunded', 'forfeited'], $types);
    }

    public function test_deducting_from_the_deposit_needs_a_reason(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'deposit', 1000);

        $this->expectException(WalletException::class);
        $this->expectExceptionMessage('reason');
        $this->wallet->settleDeposit($client, 0, 0, 300);
    }

    public function test_settlement_cannot_exceed_the_deposit_and_changes_nothing_when_refused(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'deposit', 1000);

        try {
            $this->wallet->settleDeposit($client, 800, 0, 300, ['note' => 'x']);
            $this->fail('Expected a WalletException');
        } catch (WalletException $e) {
            $this->assertStringContainsString('more than the deposit balance', $e->getMessage());
        }

        $this->assertSame(1000.0, $this->balances($client)['deposit']);
        $this->assertSame(1, Tx::count(), 'a refused settlement must not leave partial rows');
    }

    public function test_adjusting_the_deposit_cannot_exceed_the_unpaid_dues(): void
    {
        $client = $this->makeClient();
        $this->makeBill($client, 11, 2026, 300);
        $this->wallet->receive($client, 'deposit', 1000);

        $this->expectException(WalletException::class);
        $this->expectExceptionMessage('unpaid dues');
        $this->wallet->settleDeposit($client, 0, 500, 0);
    }

    // ── refunds ──────────────────────────────────────────────────────────────

    public function test_refund_is_limited_to_the_balance(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 400);

        $tx = $this->wallet->refund($client, 'advance', 150, ['payment_method' => 'cash']);
        $this->assertSame(250.0, $this->balances($client)['advance']);
        $this->assertStringStartsWith('ADVR-', $tx->receipt_number);

        $this->expectException(WalletException::class);
        $this->wallet->refund($client, 'advance', 250.01);
    }

    public function test_zero_and_negative_amounts_are_rejected(): void
    {
        $client = $this->makeClient();

        foreach ([0, -5, 0.004] as $bad) {
            try {
                $this->wallet->receive($client, 'advance', $bad);
                $this->fail("Amount {$bad} should have been rejected");
            } catch (WalletException $e) {
                $this->assertStringContainsString('greater than zero', $e->getMessage());
            }
        }
        $this->assertSame(0, Tx::count());
    }

    public function test_unknown_wallet_or_method_is_rejected(): void
    {
        $client = $this->makeClient();

        $this->expectException(WalletException::class);
        $this->wallet->receive($client, 'bitcoin', 100);
    }

    // ── corrections ──────────────────────────────────────────────────────────

    public function test_a_wrong_receipt_can_be_cancelled_while_the_money_is_unspent(): void
    {
        $client = $this->makeClient();
        $result = $this->wallet->receive($client, 'advance', 5000);

        $this->wallet->void($result['transaction'], 'typed 5000 instead of 500');

        $this->assertSame(0.0, $this->balances($client)['advance']);
        $row = $result['transaction']->fresh();
        $this->assertTrue($row->is_voided);
        $this->assertSame('typed 5000 instead of 500', $row->void_reason);
        $this->assertSame(1, Tx::count(), 'history is kept, nothing is deleted');
    }

    public function test_a_receipt_cannot_be_cancelled_after_its_money_was_spent(): void
    {
        $client = $this->makeClient();
        $this->makeBill($client, 11, 2026, 500);
        $result = $this->wallet->receive($client, 'advance', 500); // fully spent on the bill

        try {
            $this->wallet->void($result['transaction'], 'oops');
            $this->fail('Expected a WalletException');
        } catch (WalletException $e) {
            $this->assertStringContainsString('already been used', $e->getMessage());
        }
        $this->assertFalse($result['transaction']->fresh()->is_voided);
    }

    public function test_an_entry_cannot_be_cancelled_twice(): void
    {
        $client = $this->makeClient();
        $received = $this->wallet->receive($client, 'advance', 800);
        $this->wallet->void($received['transaction']);

        $this->expectException(WalletException::class);
        $this->expectExceptionMessage('already cancelled');
        $this->wallet->void($received['transaction']->fresh());
    }

    public function test_a_row_that_paid_a_bill_is_reversed_through_the_bill_payment_not_cancelled(): void
    {
        $client = $this->makeClient();
        $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 800); // 500 applied, 300 left
        $applied = Tx::where('type', 'applied')->firstOrFail();

        $this->expectException(WalletException::class);
        $this->expectExceptionMessage('Delete that bill payment');
        $this->wallet->void($applied);
    }

    public function test_cancelling_a_refund_puts_the_money_back(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'deposit', 1000);
        $refund = $this->wallet->refund($client, 'deposit', 1000);
        $this->assertSame(0.0, $this->balances($client)['deposit']);

        $this->wallet->void($refund, 'client did not take it');

        $this->assertSame(1000.0, $this->balances($client)['deposit']);
    }

    // ── undoing a bill payment that was funded from the wallet ───────────────

    public function test_deleting_an_advance_funded_payment_returns_the_money_to_the_advance(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 500);
        $this->assertSame(0.0, $this->balances($client)['advance']);

        DueBillPayment::firstOrFail()->delete(); // what DueBillPaymentController@destroy does
        $bill->refresh()->syncPaymentStatus();

        $this->assertSame(500.0, $this->balances($client)['advance']);
        $this->assertSame('unpaid', $bill->status);
        $voided = Tx::where('type', 'applied')->firstOrFail();
        $this->assertTrue($voided->is_voided);
        $this->assertNull($voided->due_bill_payment_id, 'link is cleared by the FK once the payment row is gone');
    }

    public function test_deleting_a_normal_cash_payment_does_not_touch_the_wallet(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'deposit', 700);
        $cash = DueBillPayment::create([
            'due_bill_id' => $bill->id, 'client_id' => $client->id,
            'payment_date' => today(), 'amount' => 200, 'payment_method' => 'cash',
        ]);

        $cash->delete();

        $this->assertSame(700.0, $this->balances($client)['deposit']);
    }

    public function test_deleting_a_bill_returns_what_was_spent_on_it(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 500);
        $this->assertSame(0.0, $this->balances($client)['advance']);

        $bill->delete(); // DB cascades the payment row away

        $this->assertSame(500.0, $this->balances($client)['advance']);
        $this->assertSame(0, DueBillPayment::count());
    }

    // ── misc ─────────────────────────────────────────────────────────────────

    public function test_balances_are_per_client_and_per_wallet(): void
    {
        $a = $this->makeClient();
        $b = $this->makeClient();

        $this->wallet->receive($a, 'advance', 100);
        $this->wallet->receive($a, 'deposit', 2000);
        $this->wallet->receive($b, 'advance', 7);

        $this->assertSame(['advance' => 100.0, 'deposit' => 2000.0], $this->balances($a));
        $this->assertSame(['advance' => 7.0, 'deposit' => 0.0], $this->balances($b));
        $this->assertSame(100.0, $a->advance_balance);
        $this->assertSame(2000.0, $a->security_deposit_balance);
    }

    public function test_outstanding_dues_counts_only_unpaid_bills(): void
    {
        $client = $this->makeClient();
        $this->makeBill($client, 9, 2026, 500);
        $paid = $this->makeBill($client, 10, 2026, 500);
        DueBillPayment::create([
            'due_bill_id' => $paid->id, 'client_id' => $client->id,
            'payment_date' => today(), 'amount' => 500, 'payment_method' => 'cash',
        ]);
        $paid->syncPaymentStatus();

        $this->assertSame(500.0, $this->wallet->outstandingDues($client));
    }
}

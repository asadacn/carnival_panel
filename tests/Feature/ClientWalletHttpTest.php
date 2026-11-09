<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientWalletTransaction as Tx;
use App\Models\DueBill;
use App\Models\DueBillPayment;
use App\Models\SMSLOG;
use App\Models\User;
use App\Services\ClientWalletService;
use Tests\LocalDatabaseTestCase;

/**
 * The advance / security-deposit screens and the existing bill / payment screens
 * working together. Runs on the local scratch database only (see LocalDatabaseTestCase).
 */
class ClientWalletHttpTest extends LocalDatabaseTestCase
{
    private static $seq = 0;

    /** @var ClientWalletService */
    private $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = app(ClientWalletService::class);

        $user = User::forceCreate([
            'name'     => 'Test Staff',
            'email'    => 'staff' . uniqid() . '@example.test',
            'password' => bcrypt('secret-pass'),
        ]);
        $this->actingAs($user);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function makeClient(array $overrides = []): Client
    {
        self::$seq++;

        return Client::create($overrides + [
            'name'         => 'Http Client ' . self::$seq,
            'contact'      => '0171200' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'isp_code'     => 'carnival',
            'package'      => 'Home 10',
            'username'     => 'http' . self::$seq . uniqid(),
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

    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
    }

    private function dtParams(array $extra = []): string
    {
        return '?' . http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 50]);
    }

    // ── receive / refund / settle / void ─────────────────────────────────────

    public function test_receiving_advance_adjusts_unpaid_bills_and_returns_a_receipt(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $res = $this->postJson(route('client-wallet.receive', $client->id), [
            'wallet'         => 'advance',
            'amount'         => 800,
            'payment_method' => 'bkash',
            'transaction_id' => 'TX-1',
            'send_sms'       => 0,
        ]);

        $res->assertOk()
            ->assertJson([
                'success'       => true,
                'applied_total' => 500,
                'balances'      => ['advance' => 300, 'deposit' => 0],
            ]);
        $this->assertSame('paid', $bill->fresh()->status);

        $receipt = $this->get($res->json('receipt_url'));
        $receipt->assertOk()
            ->assertSee('ADVANCE RECEIPT')
            ->assertSee('800.00')
            ->assertSee($client->name)
            ->assertSee('TX-1');
    }

    public function test_receipt_for_a_deposit_states_that_it_is_refundable(): void
    {
        $client = $this->makeClient();
        $tx = $this->wallet->receive($client, 'deposit', 1500)['transaction'];

        $this->get(route('client-wallet.receipt', $tx->id))
            ->assertOk()
            ->assertSee('SECURITY DEPOSIT RECEIPT')
            ->assertSee('refundable', false)
            ->assertSee('1,500.00', false) // formatted
            ;
    }

    public function test_invalid_input_is_rejected_with_field_errors(): void
    {
        $client = $this->makeClient();
        $url = route('client-wallet.receive', $client->id);

        $this->postJson($url, ['wallet' => 'advance', 'amount' => 0, 'payment_method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors(['amount']);

        $this->postJson($url, ['wallet' => 'gold', 'amount' => 10, 'payment_method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors(['wallet']);

        $this->postJson($url, ['wallet' => 'advance', 'amount' => 10, 'payment_method' => 'cash', 'txn_date' => now()->addDays(3)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['txn_date']);

        $this->assertSame(0, Tx::count());
    }

    public function test_refund_more_than_the_balance_is_refused_with_a_clear_message(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 100);

        $refused = $this->postJson(route('client-wallet.refund', $client->id), [
            'wallet' => 'advance', 'amount' => 150, 'payment_method' => 'cash',
        ])->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString('more than the available', $refused->json('message'));

        $this->postJson(route('client-wallet.refund', $client->id), [
            'wallet' => 'advance', 'amount' => 40, 'payment_method' => 'cash',
        ])->assertOk()->assertJsonPath('balances.advance', 60);
    }

    public function test_settling_a_deposit_over_http(): void
    {
        $client = $this->makeClient(['closed_at' => now()]);
        $bill = $this->makeBill($client, 11, 2026, 300);
        $this->wallet->receive($client, 'deposit', 2000);

        $this->postJson(route('client-wallet.settle', $client->id), [
            'refund' => 1500, 'adjust' => 300, 'forfeit' => 200, 'note' => 'ONU damaged', 'payment_method' => 'cash',
        ])->assertOk()
            ->assertJsonPath('balances.deposit', 0)
            ->assertJsonPath('success', true);

        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertSame('deposit', DueBillPayment::firstOrFail()->payment_method);
        $this->assertSame(200.0, (float) Tx::where('type', 'forfeited')->firstOrFail()->amount);
    }

    public function test_deducting_without_a_reason_is_refused(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'deposit', 1000);

        $refused = $this->postJson(route('client-wallet.settle', $client->id), ['forfeit' => 100])
            ->assertStatus(422);
        $this->assertStringContainsString('reason', $refused->json('message'));
        $this->assertSame(1000.0, $this->wallet->balance($client, 'deposit'));
    }

    public function test_cancelling_an_entry_over_http(): void
    {
        $client = $this->makeClient();
        $tx = $this->wallet->receive($client, 'advance', 100)['transaction'];

        $this->postJson(route('client-wallet.void', $tx->id), ['reason' => 'wrong client'])
            ->assertOk()->assertJsonPath('balances.advance', 0);

        $this->postJson(route('client-wallet.void', $tx->id))
            ->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_apply_advance_button_pays_dues_when_a_payment_was_deleted_later(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 500); // pays the bill

        // staff deletes that advance-funded payment: money returns to the advance
        $payment = DueBillPayment::firstOrFail();
        $this->deleteJson(route('due-bill-payments.destroy', $payment->id))->assertOk();
        $this->assertSame('unpaid', $bill->fresh()->status);
        $this->assertSame(500.0, $this->wallet->balance($client, 'advance'));

        // ...and the button spends it on the bill again
        $this->postJson(route('client-wallet.apply', $client->id))
            ->assertOk()->assertJsonPath('applied_total', 500);
        $this->assertSame('paid', $bill->fresh()->status);
    }

    // ── bill creation uses the advance ───────────────────────────────────────

    public function test_a_new_bill_is_paid_from_the_advance_and_the_sms_says_so(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 1200);

        $res = $this->postJson(route('due-bills.store'), [
            'client_id' => $client->id, 'month' => 11, 'year' => 2026,
            'bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 500,
        ]);

        $res->assertOk()->assertJson([
            'success'         => true,
            'amount'          => 500,
            'advance_applied' => 500,
            'advance_balance' => 700,
            'bill_remaining'  => 0,
            'bill_status'     => 'paid',
            'total_due'       => 0,
            'previous_due'    => 0,
        ]);

        $sms = SMSLOG::where('client_id', $client->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('700.00', $sms->sms, 'the SMS shows the advance that is left');
        $this->assertStringNotContainsString(config('sms.payment_number', 'zzzz-never'), $sms->sms . ' ');
    }

    public function test_a_new_bill_bigger_than_the_advance_is_partly_paid(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 200);

        $this->postJson(route('due-bills.store'), [
            'client_id' => $client->id, 'month' => 11, 'year' => 2026,
            'bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 500,
        ])->assertOk()->assertJson([
            'advance_applied' => 200,
            'advance_balance' => 0,
            'bill_remaining'  => 300,
            'bill_status'     => 'partially_paid',
            'total_due'       => 300,
        ]);
    }

    public function test_a_new_bill_for_a_client_without_advance_behaves_exactly_as_before(): void
    {
        $client = $this->makeClient();
        $old = $this->makeBill($client, 10, 2026, 400);

        $this->postJson(route('due-bills.store'), [
            'client_id' => $client->id, 'month' => 11, 'year' => 2026,
            'bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 500,
        ])->assertOk()->assertJson([
            'advance_applied' => 0,
            'bill_remaining'  => 500,
            'bill_status'     => 'unpaid',
            'previous_due'    => 400,
            'total_due'       => 900,
        ]);
        $this->assertSame('unpaid', $old->fresh()->status);
    }

    public function test_a_new_bill_never_touches_the_security_deposit(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'deposit', 5000);

        $this->postJson(route('due-bills.store'), [
            'client_id' => $client->id, 'month' => 11, 'year' => 2026,
            'bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'amount' => 500,
        ])->assertOk()->assertJson(['advance_applied' => 0, 'total_due' => 500]);

        $this->assertSame(5000.0, $this->wallet->balance($client, 'deposit'));
    }

    // ── payments: extra money, locked rows ───────────────────────────────────

    private function payUrl(): string
    {
        return route('due-bill-payments.store');
    }

    private function payload(Client $client, DueBill $bill, float $amount, array $extra = []): array
    {
        return $extra + [
            'due_bill_id' => $bill->id, 'client_id' => $client->id, 'payment_date' => today()->toDateString(),
            'amount' => $amount, 'payment_method' => 'cash',
        ];
    }

    public function test_paying_more_than_the_bill_is_refused_unless_staff_chooses_advance(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $this->post($this->payUrl(), $this->payload($client, $bill, 800))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, DueBillPayment::count());
        $this->assertSame('unpaid', $bill->fresh()->status);
        $this->assertSame(0, Tx::count());
    }

    public function test_the_extra_money_can_be_kept_as_advance(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $this->post($this->payUrl(), $this->payload($client, $bill, 800, ['excess_as_advance' => 1, 'transaction_id' => 'BK9']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('paid', $bill->fresh()->status);
        $payment = DueBillPayment::firstOrFail();
        $this->assertSame(500.0, (float) $payment->amount, 'the bill only receives what it needs');
        $this->assertSame('cash', $payment->payment_method);

        $this->assertSame(300.0, $this->wallet->balance($client, 'advance'));
        $received = Tx::where('type', 'received')->firstOrFail();
        $this->assertSame(300.0, (float) $received->amount);
        $this->assertSame('BK9', $received->transaction_id);
    }

    public function test_extra_money_from_paying_a_newer_bill_settles_the_older_one(): void
    {
        $client = $this->makeClient();
        $oct = $this->makeBill($client, 10, 2026, 500);
        $nov = $this->makeBill($client, 11, 2026, 500);

        $this->post($this->payUrl(), $this->payload($client, $nov, 800, ['excess_as_advance' => 1]))
            ->assertSessionHasNoErrors();

        $this->assertSame('paid', $nov->fresh()->status);
        $this->assertSame('partially_paid', $oct->fresh()->status);
        $this->assertSame(300.0, (float) $oct->fresh()->paid_amount);
        $this->assertSame(0.0, $this->wallet->balance($client, 'advance'));
    }

    public function test_a_normal_exact_payment_is_unchanged(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);

        $this->post($this->payUrl(), $this->payload($client, $bill, 200))->assertSessionHasNoErrors();
        $this->assertSame('partially_paid', $bill->fresh()->status);

        $this->post($this->payUrl(), $this->payload($client, $bill, 300))->assertSessionHasNoErrors();
        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertSame(2, DueBillPayment::count());
        $this->assertSame(0, Tx::count());
    }

    public function test_a_wallet_funded_payment_cannot_be_edited_but_can_be_deleted(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 500);
        $payment = DueBillPayment::firstOrFail();

        $this->from(route('due-bill-payments.index'))
            ->get(route('due-bill-payments.edit', $payment->id))
            ->assertRedirect(route('due-bill-payments.index'))
            ->assertSessionHas('error');

        $this->put(route('due-bill-payments.update', $payment->id), [
            'payment_date' => today()->toDateString(), 'amount' => 1, 'payment_method' => 'cash',
        ])->assertSessionHas('error');
        $this->assertSame(500.0, (float) $payment->fresh()->amount);

        $deleted = $this->deleteJson(route('due-bill-payments.destroy', $payment->id))->assertOk();
        $this->assertStringContainsString('went back', $deleted->json('message'));

        $this->assertSame(500.0, $this->wallet->balance($client, 'advance'));
        $this->assertSame('unpaid', $bill->fresh()->status);
    }

    public function test_deleting_a_bill_over_http_returns_the_advance_it_used(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->wallet->receive($client, 'advance', 500);

        $this->deleteJson(route('due-bills.destroy', $bill->id))->assertOk();

        $this->assertSame(500.0, $this->wallet->balance($client, 'advance'));
    }

    public function test_cash_payments_are_not_mixed_up_with_advance_in_the_payments_list(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->post($this->payUrl(), $this->payload($client, $bill, 100))->assertSessionHasNoErrors();
        $this->wallet->receive($client, 'advance', 400); // pays the other 400

        $res = $this->getJson(route('due-bill-payments.index') . $this->dtParams(), $this->ajax())->assertOk();
        $rows = collect($res->json('data'));

        $this->assertCount(2, $rows);
        $this->assertTrue($rows->contains(function ($r) {
            return str_contains($r['method_badge'], 'Advance') && !str_contains($r['action'], 'editPayment');
        }), 'advance row has a label and no edit button');
        $this->assertTrue($rows->contains(function ($r) {
            return str_contains($r['method_badge'], 'Cash') && str_contains($r['action'], 'editPayment');
        }));
    }

    public function test_payments_page_counts_only_real_cash_as_collected(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 500);
        $this->post($this->payUrl(), $this->payload($client, $bill, 100))->assertSessionHasNoErrors(); // 100 cash
        $this->wallet->receive($client, 'advance', 400);                                              // pays the other 400 from advance

        $this->get(route('due-bill-payments.index'))
            ->assertOk()
            ->assertViewHas('totalCollected', fn ($v) => (float) $v === 100.0)
            ->assertViewHas('monthCollections', fn ($v) => (float) $v === 100.0)
            ->assertViewHas('todayCollections', fn ($v) => (float) $v === 100.0)
            ->assertViewHas('totalPayments', 2)
            ->assertViewHas('walletSettledMonth', fn ($v) => (float) $v === 400.0)
            ->assertSee('settled from clients', false);
    }

    public function test_every_page_that_prints_a_payment_method_renders_advance_and_deposit_rows(): void
    {
        $client = $this->makeClient();
        $bill = $this->makeBill($client, 11, 2026, 900);
        $this->post($this->payUrl(), $this->payload($client, $bill, 100))->assertSessionHasNoErrors(); // cash 100
        $this->wallet->receive($client, 'deposit', 300);
        $this->wallet->settleDeposit($client, 0, 300, 0);                                              // deposit-adjusted 300
        $this->wallet->receive($client, 'advance', 500);                                               // advance-adjusted 500

        $advancePayment = DueBillPayment::where('payment_method', 'advance')->firstOrFail();
        $depositPayment = DueBillPayment::where('payment_method', 'deposit')->firstOrFail();

        $this->get(route('due-bills.invoice', $bill->id))->assertOk()
            ->assertSee('Security Deposit')->assertSee('Advance')->assertSee('Cash');
        $this->get(route('due-bills.show', $bill->id))->assertOk()->assertSee('Security Deposit');
        $this->get(route('due-bill-payments.show', $advancePayment->id))->assertOk()->assertSee('Advance');
        $this->get(route('due-bill-payments.show', $depositPayment->id))->assertOk()->assertSee('Security Deposit');
        $this->get(route('clients.payment-history', $client->id))->assertOk()
            ->assertSee('Security Deposit')->assertSee('Advance');
        $this->get(route('clients.payments-statement-pdf', $client->id))->assertOk()
            ->assertSee('Security Deposit')->assertSee('Advance');
        $this->get(route('due-bill-payments.report'))->assertOk()
            ->assertSee('Security Deposit')->assertSee('Advance');
        $this->get(route('due-bill-payments.create', ['client_id' => $client->id]))->assertOk()
            ->assertSee('Keep the extra', false)->assertSee('excess_as_advance', false);

        // the PDF template is rendered by Dompdf in production; compile it here without the PDF step
        $html = view('due_bills.invoice-pdf', [
            'bill' => DueBill::with(['client', 'payments'])->findOrFail($bill->id),
        ])->render();
        $this->assertStringContainsString('Security Deposit', $html);
    }

    // ── report page and tables ───────────────────────────────────────────────

    public function test_report_page_and_its_tables_work(): void
    {
        $a = $this->makeClient(['name' => 'Alpha Holder']);
        $b = $this->makeClient(['name' => 'Beta Closed', 'closed_at' => now()]);
        $this->wallet->receive($a, 'advance', 700, ['payment_method' => 'bkash']);
        $this->wallet->receive($b, 'deposit', 2000);
        $this->wallet->refund($b, 'deposit', 500);
        $this->wallet->settleDeposit($b, 0, 0, 300, ['note' => 'lost ONU']);

        $this->get(route('client-wallet.index'))
            ->assertOk()
            ->assertSee('Cash book')
            ->assertSee('Owed to clients')
            ->assertSee('700.00');

        $tx = $this->getJson(route('client-wallet.index') . $this->dtParams(['state' => 'all']), $this->ajax())->assertOk();
        $this->assertSame(4, $tx->json('recordsFiltered'));
        $summary = $tx->json('summary');
        $this->assertEquals(700, $summary['advance_in']);
        $this->assertEquals(2000, $summary['deposit_in']);
        $this->assertEquals(500, $summary['deposit_out']);
        $this->assertEquals(300, $summary['deposit_deducted']);
        $this->assertEquals(700 + 2000 - 500, $summary['net_cash'], 'forfeit is not cash');

        $bal = $this->getJson(route('client-wallet.index') . $this->dtParams(['table' => 'balances']), $this->ajax())->assertOk();
        $names = collect($bal->json('data'))->pluck('client')->implode(' ');
        $this->assertStringContainsString('Alpha Holder', $names);
        $this->assertStringContainsString('Beta Closed', $names);
        $this->assertStringContainsString('closed', $names);
        $betaRow = collect($bal->json('data'))->first(function ($r) {
            return str_contains($r['client'], 'Beta Closed');
        });
        $this->assertStringContainsString('1,200.00', $betaRow['deposit_formatted'], '2000 - 500 refunded - 300 deducted');
        $this->assertStringContainsString('walletSettleDeposit', $betaRow['action']);

        // filters
        $onlyAdvance = $this->getJson(route('client-wallet.index') . $this->dtParams(['wallet' => 'advance']), $this->ajax());
        $this->assertSame(1, $onlyAdvance->json('recordsFiltered'));
    }

    public function test_cancelled_entries_are_hidden_by_default_and_not_counted_in_the_cash_book(): void
    {
        $client = $this->makeClient();
        $tx = $this->wallet->receive($client, 'advance', 900)['transaction'];
        $this->wallet->void($tx, 'typo');

        $default = $this->getJson(route('client-wallet.index') . $this->dtParams(), $this->ajax());
        $this->assertSame(0, $default->json('recordsFiltered'));
        $this->assertEquals(0, $default->json('summary.advance_in'));

        $voided = $this->getJson(route('client-wallet.index') . $this->dtParams(['state' => 'voided']), $this->ajax());
        $this->assertSame(1, $voided->json('recordsFiltered'));
    }

    // ── client pages ─────────────────────────────────────────────────────────

    public function test_client_page_shows_both_balances_and_the_history_tab(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 250);
        $this->wallet->receive($client, 'deposit', 1750);

        $this->get(route('clients.show', $client->id))
            ->assertOk()
            ->assertSee('Advance (অগ্রিম)', false)
            ->assertSee('Security Deposit (জামানত)', false)
            ->assertSee('250.00')
            ->assertSee('1,750.00')
            ->assertSee('walletReceive', false)
            ->assertSee('Advance &amp; Deposit', false);
    }

    public function test_client_list_shows_an_advance_badge(): void
    {
        $client = $this->makeClient(['name' => 'Prepaid Pete']);
        $this->wallet->receive($client, 'advance', 600);

        $res = $this->getJson(route('clients.index') . $this->dtParams(), $this->ajax())->assertOk();
        $row = collect($res->json('data'))->first(function ($r) use ($client) {
            return $r['id'] === $client->id;
        });

        $this->assertNotNull($row);
        $this->assertStringContainsString('Adv ৳600', $row['total_due']);
    }

    public function test_closed_clients_list_shows_the_deposit_with_a_settle_button(): void
    {
        $client = $this->makeClient(['closed_at' => now()]);
        $this->wallet->receive($client, 'deposit', 1000);

        $res = $this->getJson(route('clients.closed') . $this->dtParams(), $this->ajax())->assertOk();
        $row = collect($res->json('data'))->first(function ($r) use ($client) {
            return $r['id'] === $client->id;
        });

        $this->assertNotNull($row);
        $this->assertStringContainsString('Deposit ৳1,000', $row['wallet']);
        $this->assertStringContainsString('data-closed-action="settle-deposit"', $row['wallet']);
        $this->assertStringContainsString('data-id="' . $client->id . '"', $row['wallet']);
    }

    public function test_closed_clients_page_renders_with_the_new_column(): void
    {
        $this->get(route('clients.closed'))
            ->assertOk()
            ->assertSee('Deposit / Advance')
            ->assertSee('walletOnChange', false);
    }

    public function test_a_client_holding_money_cannot_be_deleted_until_it_is_settled(): void
    {
        $client = $this->makeClient();
        $this->wallet->receive($client, 'advance', 250);
        $this->wallet->receive($client, 'deposit', 1000);

        $blocked = $this->deleteJson(route('clients.destroy', $client->id), ['password' => 'secret-pass'])->assertOk();
        $this->assertSame('error', $blocked->json('status'));
        $this->assertStringContainsString('advance ৳250.00', $blocked->json('message'));
        $this->assertStringContainsString('security deposit ৳1,000.00', $blocked->json('message'));
        $this->assertNotNull(Client::find($client->id), 'client must still exist');

        // settle everything, then the delete goes through
        $this->wallet->refund($client, 'advance', 250);
        $this->wallet->settleDeposit($client, 1000, 0, 0);

        $this->deleteJson(route('clients.destroy', $client->id), ['password' => 'secret-pass'])
            ->assertOk()
            ->assertJson(['status' => 'success']);
        $this->assertNull(Client::find($client->id));
    }

    public function test_guests_cannot_reach_the_wallet(): void
    {
        $client = $this->makeClient();
        auth()->logout();

        $this->postJson(route('client-wallet.receive', $client->id), ['wallet' => 'advance', 'amount' => 5, 'payment_method' => 'cash'])
            ->assertStatus(401);
        $this->get(route('client-wallet.index'))->assertRedirect(route('login'));
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client wallet ledger.
 *
 * Holds money that is NOT yet company income:
 *   - "advance"  : prepaid money (অগ্রিম) that is consumed by future bills
 *   - "deposit"  : refundable security deposit (জামানত) held against equipment
 *
 * The table is an append-only ledger. Balances are always derived with SUM() so
 * they can never drift; mistakes are corrected by voiding a row, never by edit/delete.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('client_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id');

            $table->string('wallet', 16);   // advance | deposit
            $table->string('type', 16);     // received | refunded | applied | forfeited
            $table->decimal('amount', 10, 2); // always positive; direction comes from `type`

            // Cash movement details (received / refunded rows)
            $table->string('payment_method', 20)->nullable();
            $table->string('transaction_id', 191)->nullable();
            $table->date('txn_date');

            // Set on "applied" rows: which bill / payment this money settled
            $table->unsignedBigInteger('due_bill_id')->nullable();
            $table->unsignedBigInteger('due_bill_payment_id')->nullable();

            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();

            // Void instead of delete so the audit trail stays intact
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->string('void_reason', 255)->nullable();

            $table->timestamps();

            $table->index(['client_id', 'wallet', 'voided_at'], 'cwt_client_wallet_idx');
            $table->index('txn_date');
            $table->index('due_bill_payment_id');

            $table->foreign('client_id')->references('id')->on('clients')->onDelete('cascade');
            $table->foreign('due_bill_id')->references('id')->on('due_bills')->onDelete('set null');
            $table->foreign('due_bill_payment_id')->references('id')->on('due_bill_payments')->onDelete('set null');
        });
    }

    public function down()
    {
        Schema::dropIfExists('client_wallet_transactions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "I have paid, this is my TrxID", sent by a client from the portal and checked by the office. Adds only. */
class CreatePaymentClaimsTable extends Migration
{
    public function up(): void
    {
        Schema::create('payment_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->string('method', 20);                               // bkash / nagad
            $table->string('trx_id', 32)->index();
            $table->decimal('amount', 10, 2);                           // what the client says
            $table->string('sender', 20)->nullable();                   // the number it was sent from
            $table->string('status', 12)->default('pending')->index();  // pending / approved / rejected
            $table->decimal('received_amount', 10, 2)->nullable();      // what the office found
            $table->string('reason', 255)->nullable();                  // rejected: shown to the client
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_claims');
    }
}

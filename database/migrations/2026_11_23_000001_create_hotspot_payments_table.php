<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money taken when a hotspot (smart TV / CCTV) client's package is renewed.
 * hotspot_clients.monthly_fee prefills the amount (fee x days / 30).
 */
class CreateHotspotPaymentsTable extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->decimal('monthly_fee', 10, 2)->nullable()->after('package_days');
        });

        Schema::create('hotspot_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hotspot_client_id')->index();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('payment_method', 10)->default('cash');
            $table->string('transaction_id', 60)->nullable();
            $table->unsignedSmallInteger('days');
            $table->timestamp('expires_before')->nullable();   // expiry before this renewal
            $table->timestamp('expires_after')->nullable();    // expiry this renewal set
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamp('paid_at')->index();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_payments');

        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->dropColumn('monthly_fee');
        });
    }
}

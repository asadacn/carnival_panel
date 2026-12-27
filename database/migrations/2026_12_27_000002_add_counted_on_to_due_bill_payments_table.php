<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day a bill payment is counted in the collection figures. payment_date stays the date written on the
 * payment; the two differ when someone other than an admin enters a payment with another date.
 * Payments made before this keep being counted on their payment date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('due_bill_payments', function (Blueprint $table) {
            $table->date('counted_on')->nullable()->index();
        });

        // query builder on purpose: updated_at must not change
        DB::table('due_bill_payments')->whereNull('counted_on')->update(['counted_on' => DB::raw('payment_date')]);
    }

    public function down(): void
    {
        Schema::table('due_bill_payments', function (Blueprint $table) {
            $table->dropIndex(['counted_on']);
            $table->dropColumn('counted_on');
        });
    }
};

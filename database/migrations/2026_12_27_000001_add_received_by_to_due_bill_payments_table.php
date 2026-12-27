<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which panel user took the money for a bill (shown on the billing and payment reports).
 * Payments recorded before this stay NULL: nobody wrote down who received them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('due_bill_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('received_by')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('due_bill_payments', function (Blueprint $table) {
            $table->dropIndex(['received_by']);
            $table->dropColumn('received_by');
        });
    }
};

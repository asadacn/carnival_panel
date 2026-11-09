<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A bill can now be settled from the client's advance or security deposit.
 * Those payments are not new cash, so they get their own payment_method values
 * ("advance" / "deposit") and can be told apart from real cash collections.
 *
 * The column is a MySQL ENUM; appending values to the end of an ENUM is a
 * metadata-only change (no table rebuild).
 */
return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `due_bill_payments` MODIFY `payment_method` ENUM('cash','bkash','nagad','bank','other','advance','deposit') NOT NULL DEFAULT 'cash'");
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            // Rows using the new values would make the ALTER fail, so map them back first.
            DB::table('due_bill_payments')
                ->whereIn('payment_method', ['advance', 'deposit'])
                ->update(['payment_method' => 'other']);

            DB::statement("ALTER TABLE `due_bill_payments` MODIFY `payment_method` ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash'");
        }
    }
};

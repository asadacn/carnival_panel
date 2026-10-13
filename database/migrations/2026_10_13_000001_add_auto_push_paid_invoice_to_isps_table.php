<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAutoPushPaidInvoiceToIspsTable extends Migration
{
    public function up()
    {
        Schema::table('isps', function (Blueprint $table) {
            $table->boolean('auto_push_paid_invoice')->default(false);
        });
    }

    public function down()
    {
        Schema::table('isps', function (Blueprint $table) {
            $table->dropColumn('auto_push_paid_invoice');
        });
    }
}

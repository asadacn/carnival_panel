<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a client said when asked for unpaid bills, and when to ask again. */
class CreateBillFollowupsTable extends Migration
{
    public function up(): void
    {
        Schema::create('bill_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->string('result', 20);                    // see BillFollowup::RESULTS
            $table->date('next_on');                         // promised day, or the day to call again
            $table->decimal('due_then', 12, 2)->default(0);  // how much was open at that moment
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_followups');
    }
}

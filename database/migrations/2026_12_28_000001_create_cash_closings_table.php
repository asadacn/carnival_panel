<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily count of the office cash box. The first row only says how much was in the box when counting
 * started. Every later row: opening + cash_in - cash_out + late_changes + other_in = expected.
 */
class CreateCashClosingsTable extends Migration
{
    public function up(): void
    {
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->date('closed_on')->unique();                    // counts everything up to and including this day
            $table->boolean('is_start')->default(false);
            $table->decimal('opening', 12, 2)->default(0);
            $table->decimal('cash_in', 12, 2)->default(0);
            $table->decimal('cash_out', 12, 2)->default(0);
            $table->decimal('late_changes', 12, 2)->default(0);     // entries added / changed / deleted in days already closed
            $table->decimal('other_in', 12, 2)->default(0);         // cash that has no entry in the panel
            $table->string('other_note', 255)->nullable();
            $table->decimal('expected', 12, 2)->default(0);
            $table->decimal('counted', 12, 2);
            $table->decimal('difference', 12, 2)->default(0);       // counted - expected
            $table->decimal('handed_over', 12, 2)->default(0);      // taken out of the box after counting (owner, bank)
            $table->string('handed_to', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->text('details')->nullable();                    // the lines as they were at that moment (JSON)
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_closings');
    }
}

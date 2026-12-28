<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What clients think of the work after a closed ticket: 1 to 5 stars. Adds only. */
class CreateTicketRatingsTable extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_ratings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id')->unique();
            $table->unsignedBigInteger('client_id')->index();
            $table->unsignedBigInteger('technician_id')->nullable()->index();   // who had the ticket when it was closed
            $table->string('token', 24)->unique();                              // the link in the SMS
            $table->unsignedTinyInteger('stars')->nullable();                   // empty = asked, not answered
            $table->string('comment', 500)->nullable();
            $table->timestamp('rated_at')->nullable()->index();
            $table->timestamps();
        });
        // "/r/Ab..." and "/r/aB..." are two different links
        \Illuminate\Support\Facades\DB::statement('ALTER TABLE ticket_ratings MODIFY token VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_ratings');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who added, changed or deleted what in the panel (App\Services\ActivityRecorder writes it). */
class CreateActivityLogsTable extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name', 120)->nullable();       // kept, the account may be deleted later
            $table->string('action', 20)->index();
            $table->string('subject', 40)->index();             // key of ActivityRecorder::MODELS, or a plain word
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->string('title', 255)->nullable();
            $table->mediumText('changes')->nullable();          // {"field": [old, new]}
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
}

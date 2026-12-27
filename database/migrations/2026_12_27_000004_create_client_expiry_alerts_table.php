<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every automatic expiry SMS to an ISP client. client + rule + expiry date is unique, so one
 * expiry gets each message once; a renewal moves the date and starts over.
 */
class CreateClientExpiryAlertsTable extends Migration
{
    public function up(): void
    {
        Schema::create('client_expiry_alerts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id');
            $table->string('rule', 20);                 // before | last | today | after
            $table->date('expires_on');
            $table->string('recipient', 60)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('sending');   // sending | sent | failed | skipped | waiting
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'rule', 'expires_on']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_expiry_alerts');
    }
}

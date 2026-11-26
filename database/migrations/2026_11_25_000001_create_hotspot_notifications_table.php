<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every automatic hotspot message: SMS to clients (expiring / blocked / renewed) and alerts to the
 * owner (router silent, internet line down, backup failed, new device, nightly summary).
 * kind + ref is unique, so a message is sent once even if two runs overlap.
 */
class CreateHotspotNotificationsTable extends Migration
{
    public function up(): void
    {
        Schema::create('hotspot_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('ref', 120);
            $table->unsignedBigInteger('hotspot_client_id')->nullable()->index();
            $table->string('channel', 20);              // sms | telegram
            $table->string('recipient', 60)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('pending');   // pending | sent | failed | skipped
            $table->string('error', 255)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);   // owner alerts are retried a few times
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'ref']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_notifications');
    }
}

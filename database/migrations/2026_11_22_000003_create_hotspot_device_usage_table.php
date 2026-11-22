<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data used per device per day, from the MikroTik's per-device byte counters (mangle rules
 * "panel-q <MAC> up|down" kept by the panel-sync script). The device row keeps the last counter
 * values so each sync only adds what was used since the previous one.
 */
class CreateHotspotDeviceUsageTable extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_client_devices', function (Blueprint $table) {
            $table->unsignedBigInteger('counter_up')->nullable()->after('label');
            $table->unsignedBigInteger('counter_down')->nullable()->after('counter_up');
            $table->timestamp('counter_at')->nullable()->after('counter_down');
        });

        Schema::create('hotspot_device_usage', function (Blueprint $table) {
            $table->id();
            $table->string('mac', 17);
            $table->unsignedBigInteger('hotspot_client_id')->nullable()->index();
            $table->date('date');
            $table->unsignedBigInteger('bytes_up')->default(0);
            $table->unsignedBigInteger('bytes_down')->default(0);
            $table->timestamps();
            $table->unique(['mac', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_device_usage');

        Schema::table('hotspot_client_devices', function (Blueprint $table) {
            $table->dropColumn(['counter_up', 'counter_down', 'counter_at']);
        });
    }
}

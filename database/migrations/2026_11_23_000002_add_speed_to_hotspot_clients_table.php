<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speed package of a hotspot client: Mbps for all its devices together (MikroTik simple queue
 * "panel-s <client id>"); null = unlimited.
 */
class AddSpeedToHotspotClientsTable extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->unsignedSmallInteger('speed_mbps')->nullable()->after('monthly_fee');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->dropColumn('speed_mbps');
        });
    }
}

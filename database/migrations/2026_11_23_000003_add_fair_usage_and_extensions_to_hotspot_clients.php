<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fair usage: data_cap_gb per calendar month (null = no limit); over it the MikroTik slows the
 * client to the "speed after limit" setting.
 * "Pay tomorrow" extension: grace_from / grace_until keep an expired client online for a few days
 * without payment; every extension is logged in hotspot_extensions. The next renewal counts the
 * extension days that were used.
 */
class AddFairUsageAndExtensionsToHotspotClients extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->unsignedInteger('data_cap_gb')->nullable()->after('speed_mbps');
            $table->timestamp('grace_from')->nullable()->after('expires_at');
            $table->timestamp('grace_until')->nullable()->after('grace_from');
        });

        Schema::create('hotspot_extensions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hotspot_client_id')->index();
            $table->unsignedSmallInteger('days');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('given_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_extensions');

        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->dropColumn(['data_cap_gb', 'grace_from', 'grace_until']);
        });
    }
}

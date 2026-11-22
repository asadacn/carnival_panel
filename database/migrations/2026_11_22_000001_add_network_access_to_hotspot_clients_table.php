<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MikroTik auto block: which device the router sees for a hotspot client, and whether its
 * internet follows the expiry date (auto), is always on (allow) or always off (block).
 *
 * Already run on the live database in this form (batch 29): do not change it.
 * device_mac is replaced by the hotspot_client_devices table in 2026_11_22_000002.
 */
class AddNetworkAccessToHotspotClientsTable extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->string('device_mac', 17)->nullable()->after('onu_mac')->index();
            $table->string('ip_address', 45)->nullable()->after('device_mac')->index();
            $table->string('internet_access', 10)->default('auto')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_clients', function (Blueprint $table) {
            $table->dropIndex(['device_mac']);
            $table->dropIndex(['ip_address']);
            $table->dropColumn(['device_mac', 'ip_address', 'internet_access']);
        });
    }
}

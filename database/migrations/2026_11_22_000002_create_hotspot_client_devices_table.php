<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A hotspot client may have several devices on the MikroTik (ONUs run in bridge mode, so the
 * router sees each TV / NVR / box MAC). Moves hotspot_clients.device_mac into this table.
 */
class CreateHotspotClientDevicesTable extends Migration
{
    public function up(): void
    {
        Schema::create('hotspot_client_devices', function (Blueprint $table) {
            $table->id();
            // no DB foreign key on purpose: clients are soft deleted (their devices stay blocked);
            // the model removes the devices when a client is force deleted
            $table->unsignedBigInteger('hotspot_client_id')->index();
            $table->string('mac', 17)->unique();
            $table->string('label', 60)->nullable();
            $table->timestamps();
        });

        if (Schema::hasColumn('hotspot_clients', 'device_mac')) {
            $now = now();
            $seen = [];
            $rows = DB::table('hotspot_clients')
                ->whereNotNull('device_mac')->where('device_mac', '!=', '')
                ->orderBy('id')->get(['id', 'device_mac']);

            foreach ($rows as $row) {
                $mac = strtoupper(trim($row->device_mac));
                if (isset($seen[$mac])) {
                    continue;   // a MAC belongs to one client: the first one keeps it
                }
                $seen[$mac] = true;
                DB::table('hotspot_client_devices')->insert([
                    'hotspot_client_id' => $row->id, 'mac' => $mac, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            Schema::table('hotspot_clients', function (Blueprint $table) {
                $table->dropIndex(['device_mac']);
                $table->dropColumn('device_mac');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('hotspot_clients', 'device_mac')) {
            Schema::table('hotspot_clients', function (Blueprint $table) {
                $table->string('device_mac', 17)->nullable()->after('onu_mac')->index();
            });
        }

        // keep the first device of every client
        foreach (DB::table('hotspot_client_devices')->orderBy('id')->get() as $device) {
            DB::table('hotspot_clients')->where('id', $device->hotspot_client_id)->whereNull('device_mac')
                ->update(['device_mac' => $device->mac]);
        }

        Schema::dropIfExists('hotspot_client_devices');
    }
}

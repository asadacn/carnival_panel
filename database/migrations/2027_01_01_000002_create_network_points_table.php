<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OLTs, splitter boxes, joints and poles on the client map, and which one a client hangs on. Only adds. */
class CreateNetworkPointsTable extends Migration
{
    public function up(): void
    {
        Schema::create('network_points', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                                       // see NetworkPoint::TYPES
            $table->string('name', 80)->unique();
            $table->decimal('lat', 9, 6);
            $table->decimal('lng', 9, 6);
            $table->unsignedBigInteger('parent_id')->nullable()->index();     // the point its line comes from
            $table->unsignedSmallInteger('ports')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
        // made last: NetworkPoints::ready() looks at this column
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedBigInteger('network_point_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['network_point_id']);
            $table->dropColumn('network_point_id');
        });
        Schema::dropIfExists('network_points');
    }
}

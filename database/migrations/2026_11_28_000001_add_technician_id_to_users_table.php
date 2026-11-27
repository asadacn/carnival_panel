<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A panel user with the "technician" role is linked to one row of `technicians`:
 * on their phone they see and close the tickets assigned to that technician.
 */
class AddTechnicianIdToUsersTable extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('users', 'technician_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('technician_id')->nullable()->after('role');
                $table->index('technician_id');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'technician_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['technician_id']);
                $table->dropColumn('technician_id');
            });
        }
    }
}

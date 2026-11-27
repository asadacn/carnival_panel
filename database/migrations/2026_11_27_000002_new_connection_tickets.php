<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * New connections are opened as tickets:
 *  - tickets.kind: "support" (a complaint, as before) or "new_connection"
 *  - clients.username may be empty while the ISP has not given the customer ID yet
 *    (the client's status is then "Pending"). The (isp_code, username) unique key stays;
 *    MySQL allows many NULLs in a unique key.
 */
class NewConnectionTickets extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('tickets', 'kind')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->string('kind', 20)->default('support')->after('complain_type_id')->index();
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE clients MODIFY username VARCHAR(255) NULL');
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE clients SET username = CONCAT('pending-', id) WHERE username IS NULL");
            DB::statement('ALTER TABLE clients MODIFY username VARCHAR(255) NOT NULL');
        }

        if (Schema::hasColumn('tickets', 'kind')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropColumn('kind');
            });
        }
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an admin changed on the Roles & permissions page, on top of config/roles.php:
 * a row for a built-in role holds only the differences, a row with is_custom is a role made in the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_roles', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20)->unique();      // users.role
            $table->boolean('is_custom')->default(false);
            $table->string('label', 40)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('color', 7)->nullable();
            $table->text('permissions')->nullable();   // JSON: permission => true / false
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_roles');
    }
};

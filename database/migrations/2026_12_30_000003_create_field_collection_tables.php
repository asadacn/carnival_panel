<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collectors on the road: whose clients are whose, each visit that brought money, and the cash handed in at the
 * office. Payments themselves stay where they are; they only get a mark. Adds only, nothing existing changes.
 */
class CreateFieldCollectionTables extends Migration
{
    public function up(): void
    {
        Schema::create('field_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->unique();       // one collector per client
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('field_collections', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();                   // from the form: a double tap is saved once
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('client_id')->index();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::create('field_handovers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();          // the collector
            $table->decimal('amount', 12, 2);
            $table->date('handed_on')->index();
            $table->unsignedBigInteger('received_by');
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('due_bill_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('field_collection_id')->nullable()->index();
        });
        Schema::table('client_wallet_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('field_collection_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        foreach (['due_bill_payments', 'client_wallet_transactions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('field_collection_id');
            });
        }
        Schema::dropIfExists('field_handovers');
        Schema::dropIfExists('field_collections');
        Schema::dropIfExists('field_assignments');
    }
}

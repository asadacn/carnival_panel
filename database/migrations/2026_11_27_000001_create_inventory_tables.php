<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ISP supplies stock: items (cable, ONU, router, connector ...) and every movement
 * (stock in, used on a ticket, returned, count correction). stock is kept on the item and
 * every movement stores the stock after it, so the history explains the number.
 * No database foreign keys on purpose (the live engine / older tables vary); ids are indexed.
 */
class CreateInventoryTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('inventory_items')) {
            Schema::create('inventory_items', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('category', 40)->default('other')->index();
                $table->string('unit', 20)->default('pcs');          // pcs, meter, roll, box
                $table->decimal('stock', 12, 2)->default(0);
                $table->decimal('low_stock_at', 12, 2)->nullable();  // warn at or below this
                $table->decimal('unit_cost', 12, 2)->nullable();     // last purchase price per unit
                $table->string('sku', 60)->nullable();
                $table->text('note')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('inventory_movements')) {
            Schema::create('inventory_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('inventory_item_id')->index();
                $table->string('type', 20)->index();                 // in, used, returned, adjust
                $table->decimal('quantity', 12, 2);                  // + into stock, - out of stock
                $table->decimal('stock_after', 12, 2);
                $table->decimal('unit_cost', 12, 2)->nullable();
                $table->unsignedBigInteger('ticket_id')->nullable()->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->unsignedBigInteger('technician_id')->nullable()->index();
                $table->unsignedBigInteger('reverses_id')->nullable()->index(); // a "returned" row undoing a "used" row
                $table->string('note', 500)->nullable();
                $table->string('performed_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_items');
    }
}

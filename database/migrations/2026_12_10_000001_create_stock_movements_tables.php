<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('movement_no', 50)->unique();
            $table->date('movement_date');
            $table->string('movement_type', 50)->default('fg_to_assorted');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('from_store_type_id')->nullable();
            $table->unsignedBigInteger('to_store_type_id')->nullable();
            $table->string('target_location_mode', 20)->default('same');
            $table->unsignedBigInteger('to_store_location_id')->nullable();
            $table->unsignedBigInteger('out_stock_entry_id')->nullable();
            $table->unsignedBigInteger('in_stock_entry_id')->nullable();
            $table->decimal('total_qty', 12, 2)->default(0);
            $table->unsignedInteger('total_skus')->default(0);
            $table->string('status', 30)->default('Posted');
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['movement_date', 'status']);
            $table->index('out_stock_entry_id');
            $table->index('in_stock_entry_id');
        });

        Schema::create('stock_movement_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_movement_id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('from_store_type_id')->nullable();
            $table->unsignedBigInteger('to_store_type_id')->nullable();
            $table->unsignedBigInteger('from_store_location_id')->nullable();
            $table->unsignedBigInteger('to_store_location_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('style_id')->nullable();
            $table->string('art_no', 100)->nullable();
            $table->string('finished_item_code', 150)->nullable();
            $table->string('sku', 150)->nullable();
            $table->string('barcode', 150)->nullable();
            $table->string('size', 50)->nullable();
            $table->string('sleeve_type', 50)->nullable();
            $table->unsignedBigInteger('color_id')->nullable();
            $table->unsignedBigInteger('uom_id')->nullable();
            $table->unsignedBigInteger('store_category_id')->nullable();
            $table->unsignedBigInteger('fabric_type_id')->nullable();
            $table->unsignedBigInteger('fit_id')->nullable();
            $table->unsignedBigInteger('fabric_width_id')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('available_qty', 12, 2)->default(0);
            $table->decimal('move_qty', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('stock_movement_id')
                ->references('id')
                ->on('stock_movements')
                ->onDelete('cascade');
            $table->index('from_store_location_id');
            $table->index('to_store_location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movement_items');
        Schema::dropIfExists('stock_movements');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('swatches')) {
            Schema::create('swatches', function (Blueprint $table) {
                $table->id();
                $table->string('swatch_no', 50)->unique()->nullable();
                $table->string('season_code', 50)->nullable();
                $table->unsignedBigInteger('brand_id')->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
                $table->unsignedBigInteger('received_by')->nullable();
                $table->date('issue_date')->nullable();
                $table->date('expected_return_date')->nullable();
                $table->text('remarks')->nullable();
                $table->string('signature_file')->nullable();
                $table->string('status', 50)->default('Registered');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('swatch_items')) {
            Schema::create('swatch_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('swatch_id');
                $table->string('art_no', 100);
                $table->unsignedBigInteger('style_id')->nullable();
                $table->decimal('mrp', 12, 2)->default(0);
                $table->unsignedBigInteger('size_ratio_id')->nullable();
                $table->string('sleeve', 50)->nullable();
                $table->string('material_name', 255)->nullable();
                $table->integer('no_of_swatches')->default(1);
                $table->integer('no_of_sample_shirts')->default(0);
                $table->decimal('fabric_stock', 12, 2)->default(0);
                $table->decimal('fabric_consumption', 12, 3)->default(0);
                $table->integer('est_shirts')->default(0);
                $table->json('files')->nullable();
                $table->string('status', 50)->default('Registered');
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('swatch_id')->references('id')->on('swatches')->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('swatch_items');
        Schema::dropIfExists('swatches');
    }
};

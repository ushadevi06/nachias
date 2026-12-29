<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `payments` MODIFY `reference_no` TEXT NULL');

        if (!Schema::hasTable('payment_references')) {
            Schema::create('payment_references', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_id')->index();
                $table->string('reference_type', 50)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable()->index();
                $table->string('reference_no', 100)->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('discount', 15, 2)->default(0);
                $table->decimal('other_deduction', 15, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_references');
        DB::statement('ALTER TABLE `payments` MODIFY `reference_no` VARCHAR(100) NULL');
    }
};

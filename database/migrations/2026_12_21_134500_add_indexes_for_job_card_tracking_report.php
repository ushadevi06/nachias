<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_receipt_items', function (Blueprint $table) {
            $table->index('production_receipt_id', 'pri_production_receipt_id_idx');
            $table->index('store_location_id', 'pri_store_location_id_idx');
        });

        Schema::table('production_receipts', function (Blueprint $table) {
            $table->index('receipt_date', 'pr_receipt_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('production_receipt_items', function (Blueprint $table) {
            $table->dropIndex('pri_production_receipt_id_idx');
            $table->dropIndex('pri_store_location_id_idx');
        });

        Schema::table('production_receipts', function (Blueprint $table) {
            $table->dropIndex('pr_receipt_date_idx');
        });
    }
};

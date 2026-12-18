<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('stock_entry_adjustments', 'store_category_id')) {
            Schema::table('stock_entry_adjustments', function (Blueprint $table) {
                $table->unsignedBigInteger('store_category_id')->nullable()->after('raw_material_id')->index();
            });
        }

        DB::statement('
            UPDATE stock_entry_adjustments sea
            JOIN stock_entry_items sei ON sea.stock_entry_item_id = sei.id
            SET sea.store_category_id = COALESCE(sei.store_category_id, 1)
            WHERE sea.store_category_id IS NULL
        ');
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_entry_adjustments', 'store_category_id')) {
            Schema::table('stock_entry_adjustments', function (Blueprint $table) {
                $table->dropColumn('store_category_id');
            });
        }
    }
};

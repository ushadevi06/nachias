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
        Schema::table('sales_invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_invoice_items', 'picklist_rack')) {
                $table->string('picklist_rack')->nullable()->after('stock_allocations');
            }
            if (!Schema::hasColumn('sales_invoice_items', 'picked_rack')) {
                $table->string('picked_rack')->nullable()->after('picklist_rack');
            }
            if (!Schema::hasColumn('sales_invoice_items', 'rack_mismatch_reason')) {
                $table->text('rack_mismatch_reason')->nullable()->after('picked_rack');
            }
            if (!Schema::hasColumn('sales_invoice_items', 'expected_size')) {
                $table->string('expected_size')->nullable()->after('size');
            }
            if (!Schema::hasColumn('sales_invoice_items', 'size_mismatch_reason')) {
                $table->text('size_mismatch_reason')->nullable()->after('expected_size');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_invoice_items', function (Blueprint $table) {
            foreach (['picklist_rack', 'picked_rack', 'rack_mismatch_reason', 'expected_size', 'size_mismatch_reason'] as $col) {
                if (Schema::hasColumn('sales_invoice_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

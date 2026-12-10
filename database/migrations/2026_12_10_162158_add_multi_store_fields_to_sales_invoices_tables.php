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
        if (!Schema::hasColumn('sales_invoices', 'store_ids')) {
            Schema::table('sales_invoices', function (Blueprint $table) {
                $table->json('store_ids')->nullable()->after('store_id');
            });
        }

        if (!Schema::hasColumn('sales_invoice_items', 'store_id')) {
            Schema::table('sales_invoice_items', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id')->nullable()->after('sales_invoice_id');
                $table->index('store_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('sales_invoices', 'store_ids')) {
            Schema::table('sales_invoices', function (Blueprint $table) {
                $table->dropColumn('store_ids');
            });
        }

        if (Schema::hasColumn('sales_invoice_items', 'store_id')) {
            Schema::table('sales_invoice_items', function (Blueprint $table) {
                $table->dropIndex(['store_id']);
                $table->dropColumn('store_id');
            });
        }
    }
};

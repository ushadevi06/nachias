<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'customer_id')) {
                $table->unsignedBigInteger('customer_id')->nullable()->after('payment_type');
            }
            if (!Schema::hasColumn('payments', 'supplier_id')) {
                $table->unsignedBigInteger('supplier_id')->nullable()->after('customer_id');
            }
            if (!Schema::hasColumn('payments', 'discount')) {
                $table->decimal('discount', 15, 2)->default(0)->after('amount');
            }
            if (!Schema::hasColumn('payments', 'other_deduction')) {
                $table->decimal('other_deduction', 15, 2)->default(0)->after('discount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            foreach (['customer_id', 'supplier_id', 'discount', 'other_deduction'] as $col) {
                if (Schema::hasColumn('payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_fabric_details', function (Blueprint $table) {
            if (!Schema::hasColumn('job_card_fabric_details', 'stock_date')) {
                $table->date('stock_date')->nullable()->after('stock_entry_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_card_fabric_details', function (Blueprint $table) {
            if (Schema::hasColumn('job_card_fabric_details', 'stock_date')) {
                $table->dropColumn('stock_date');
            }
        });
    }
};

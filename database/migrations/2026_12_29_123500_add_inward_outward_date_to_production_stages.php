<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_operations', function (Blueprint $table) {
            if (!Schema::hasColumn('job_card_operations', 'inward_date')) {
                $table->date('inward_date')->nullable()->after('deadline_date');
            }
            if (!Schema::hasColumn('job_card_operations', 'outward_date')) {
                $table->date('outward_date')->nullable()->after('inward_date');
            }
        });

        Schema::table('process_schedules', function (Blueprint $table) {
            if (!Schema::hasColumn('process_schedules', 'inward_date')) {
                $table->date('inward_date')->nullable()->after('due_date');
            }
            if (!Schema::hasColumn('process_schedules', 'outward_date')) {
                $table->date('outward_date')->nullable()->after('inward_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_card_operations', function (Blueprint $table) {
            foreach (['outward_date', 'inward_date'] as $col) {
                if (Schema::hasColumn('job_card_operations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('process_schedules', function (Blueprint $table) {
            foreach (['outward_date', 'inward_date'] as $col) {
                if (Schema::hasColumn('process_schedules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

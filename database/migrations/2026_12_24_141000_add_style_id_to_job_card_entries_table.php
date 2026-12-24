<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('job_card_entries', 'style_id')) {
            Schema::table('job_card_entries', function (Blueprint $table) {
                $table->unsignedBigInteger('style_id')->nullable()->after('process_group_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('job_card_entries', 'style_id')) {
            Schema::table('job_card_entries', function (Blueprint $table) {
                $table->dropColumn('style_id');
            });
        }
    }
};

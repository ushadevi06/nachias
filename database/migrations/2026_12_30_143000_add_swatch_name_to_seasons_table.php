<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('seasons', 'swatch_name')) {
            Schema::table('seasons', function (Blueprint $table) {
                $table->string('swatch_name', 150)->nullable()->after('season_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('seasons', 'swatch_name')) {
            Schema::table('seasons', function (Blueprint $table) {
                $table->dropColumn('swatch_name');
            });
        }
    }
};

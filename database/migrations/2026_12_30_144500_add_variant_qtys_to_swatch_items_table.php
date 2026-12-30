<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('swatch_items', 'variant_qtys')) {
            Schema::table('swatch_items', function (Blueprint $table) {
                $table->json('variant_qtys')->nullable()->after('est_shirts');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('swatch_items', 'variant_qtys')) {
            Schema::table('swatch_items', function (Blueprint $table) {
                $table->dropColumn('variant_qtys');
            });
        }
    }
};

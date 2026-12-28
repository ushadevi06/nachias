<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_services', function (Blueprint $table) {
            if (!Schema::hasColumn('production_services', 'timing')) {
                $table->string('timing', 50)->nullable()->after('cost');
            }
            if (!Schema::hasColumn('production_services', 'pcs')) {
                $table->unsignedInteger('pcs')->nullable()->after('timing');
            }
        });
    }

    public function down(): void
    {
        Schema::table('production_services', function (Blueprint $table) {
            if (Schema::hasColumn('production_services', 'pcs')) {
                $table->dropColumn('pcs');
            }
            if (Schema::hasColumn('production_services', 'timing')) {
                $table->dropColumn('timing');
            }
        });
    }
};

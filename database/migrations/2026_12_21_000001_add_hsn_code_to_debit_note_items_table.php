<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('debit_note_items') && !Schema::hasColumn('debit_note_items', 'hsn_code')) {
            Schema::table('debit_note_items', function (Blueprint $table) {
                $table->string('hsn_code', 20)->nullable()->after('raw_material_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('debit_note_items') && Schema::hasColumn('debit_note_items', 'hsn_code')) {
            Schema::table('debit_note_items', function (Blueprint $table) {
                $table->dropColumn('hsn_code');
            });
        }
    }
};

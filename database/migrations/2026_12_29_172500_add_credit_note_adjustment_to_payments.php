<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'credit_note_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->decimal('credit_note_amount', 15, 2)->default(0)->after('other_deduction');
            });
        }

        if (!Schema::hasColumn('payment_references', 'credit_note_amount')) {
            Schema::table('payment_references', function (Blueprint $table) {
                $table->decimal('credit_note_amount', 15, 2)->default(0)->after('other_deduction');
            });
        }

        if (!Schema::hasTable('payment_credit_notes')) {
            Schema::create('payment_credit_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_id')->index();
                $table->unsignedBigInteger('credit_note_id')->index();
                $table->string('credit_note_no', 50)->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_credit_notes');

        if (Schema::hasColumn('payment_references', 'credit_note_amount')) {
            Schema::table('payment_references', function (Blueprint $table) {
                $table->dropColumn('credit_note_amount');
            });
        }

        if (Schema::hasColumn('payments', 'credit_note_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('credit_note_amount');
            });
        }
    }
};

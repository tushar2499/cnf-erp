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
        if (! Schema::hasColumn('chevron_expense_heads', 'is_less_e_payment')) {
            Schema::table('chevron_expense_heads', function (Blueprint $table) {
                $table->boolean('is_less_e_payment')->default(false)->after('is_customs_duty');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chevron_expense_heads', function (Blueprint $table) {
            $table->dropColumn('is_less_e_payment');
        });
    }
};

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
        if (! Schema::hasColumn('chevron_expense_heads', 'is_customs_duty')) {
            Schema::table('chevron_expense_heads', function (Blueprint $table) {
                $table->boolean('is_customs_duty')->default(false)->after('amount');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chevron_expense_heads', function (Blueprint $table) {
            $table->dropColumn('is_customs_duty');
        });
    }
};

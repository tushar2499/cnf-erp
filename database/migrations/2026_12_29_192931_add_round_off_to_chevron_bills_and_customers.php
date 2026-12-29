<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rounded bill amounts (context/plans/125). The customer setting, and on each bill the signed amount that rounding
     * added or took off: null is a bill that keeps paisa. Saved bills are not changed.
     */
    public function up(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->boolean('round_bill_amount')->default(false)->after('bill_format');
        });

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->decimal('round_off', 15, 2)->nullable()->after('income_tax_cnf_com');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('round_bill_amount');
        });

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn('round_off');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The case the bill user picked for the customer's billing rules (context/plans/025), so the edit page can bring it back.
     */
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->string('billing_case', 100)->nullable()->after('commission_amount');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn('billing_case');
        });
    }
};

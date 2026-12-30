<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The bill types whose amount is rounded, per customer (context/plans/134). A customer that had the yes/no setting
     * on keeps it for Transport bills only. Saved bills are not changed.
     */
    public function up(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->json('round_bill_types')->nullable()->after('bill_format');
        });

        DB::table('chevron_customers')->where('round_bill_amount', true)->update(['round_bill_types' => json_encode(['Transport'])]);

        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('round_bill_amount');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->boolean('round_bill_amount')->default(false)->after('bill_format');
        });

        DB::table('chevron_customers')->whereNotNull('round_bill_types')->update(['round_bill_amount' => true]);

        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('round_bill_types');
        });
    }
};

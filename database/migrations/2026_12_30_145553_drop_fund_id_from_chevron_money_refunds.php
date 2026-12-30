<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts of a refund are on its payment lines now (context/plans/139).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_money_refunds', function (Blueprint $table) {
            $table->dropForeign(['fund_id']);
            $table->dropColumn('fund_id');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_money_refunds', function (Blueprint $table) {
            $table->foreignId('fund_id')->nullable()->after('customer_name')->constrained('acc_funds')->restrictOnDelete();
        });

        DB::table('chevron_money_refunds')->orderBy('id')->each(function (object $refund) {
            DB::table('chevron_money_refunds')->where('id', $refund->id)->update([
                'fund_id' => DB::table('chevron_money_refund_items')->where('refund_id', $refund->id)->orderBy('id')->value('fund_id'),
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each refund saved with a single account gets it as one payment line (context/plans/139). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('chevron_money_refunds')->orderBy('id')->each(function (object $refund) {
            if (DB::table('chevron_money_refund_items')->where('refund_id', $refund->id)->exists()) {
                return;
            }

            $paymentType = match (DB::table('acc_funds')->where('id', $refund->fund_id)->value('fund_type')) {
                'Bank'           => 'Bank Transfer',
                'Mobile Banking' => 'Mobile Banking',
                default          => 'Cash',
            };

            DB::table('chevron_money_refund_items')->insert([
                'refund_id'    => $refund->id,
                'payment_type' => $paymentType,
                'fund_id'      => $refund->fund_id,
                'amount'       => $refund->amount,
                'created_at'   => $refund->created_at,
                'updated_at'   => $refund->updated_at,
            ]);
            DB::table('chevron_money_refunds')->where('id', $refund->id)->update(['pay_type' => $paymentType]);
        });
    }

    public function down(): void
    {
        // The lines are dropped with their table; the account goes back in the next migration's down().
    }
};

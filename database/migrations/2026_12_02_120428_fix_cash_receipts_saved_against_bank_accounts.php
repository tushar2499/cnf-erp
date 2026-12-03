<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A receipt payment saved as Cash against a Bank account cannot be posted, because Cash may only go to a Cash
     * account. The money is in a Bank account, so the payment becomes a Bank Transfer. The receipt's own payment type
     * follows when none of its payments is Cash any more. A receipt with a posted voucher is left as it is. Running
     * this again changes nothing.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $now = now()->toDateTimeString();

            DB::update(<<<'SQL'
                UPDATE chevron_money_receipt_items
                SET payment_type = 'Bank Transfer',
                    updated_at = ?
                WHERE payment_type = 'Cash'
                    AND account_id IN (SELECT id FROM chevron_accounts WHERE account_type = 'Bank')
                    AND NOT EXISTS (
                        SELECT 1 FROM acc_vouchers v
                        WHERE v.source_type = 'chevron.money_receipt' AND v.source_id = chevron_money_receipt_items.receipt_id
                            AND v.status = 'posted'
                    )
                SQL, [$now]);

            DB::update(<<<'SQL'
                UPDATE chevron_money_receipts
                SET pay_type = 'Bank Transfer',
                    updated_at = ?
                WHERE pay_type = 'Cash'
                    AND EXISTS (
                        SELECT 1 FROM chevron_money_receipt_items i
                        WHERE i.receipt_id = chevron_money_receipts.id AND i.payment_type = 'Bank Transfer'
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM chevron_money_receipt_items i
                        WHERE i.receipt_id = chevron_money_receipts.id AND i.payment_type = 'Cash'
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM acc_vouchers v
                        WHERE v.source_type = 'chevron.money_receipt' AND v.source_id = chevron_money_receipts.id
                            AND v.status = 'posted'
                    )
                SQL, [$now]);
        });
    }

    /**
     * Cannot be undone, because the receipts that were changed are not recorded. Set the payment type back to Cash by
     * hand if needed.
     */
    public function down(): void {}
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Export job expenses have no approval step yet, so every row's approved amount is its expense amount. The
     * expense gets the matching approved total, and the status Approved when it spent something. Import job
     * expenses are not touched. Running this again changes nothing.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $now = now()->toDateTimeString();

            DB::update(<<<'SQL'
                UPDATE nas_freights_freight_booking_expense_items
                SET approved_amount = expense_amount,
                    updated_at = ?
                WHERE approved_amount <> expense_amount
                    AND freight_booking_expense_id IN (
                        SELECT id FROM nas_freights_freight_booking_expenses WHERE booking_type = 'export'
                    )
                SQL, [$now]);

            DB::update(<<<'SQL'
                UPDATE nas_freights_freight_booking_expenses
                SET total_approved_amount = total_expense_amount,
                    status = CASE WHEN total_expense_amount > 0 THEN 'Approved' ELSE 'Draft' END,
                    updated_at = ?
                WHERE booking_type = 'export'
                    AND (
                        total_approved_amount <> total_expense_amount
                        OR status <> CASE WHEN total_expense_amount > 0 THEN 'Approved' ELSE 'Draft' END
                    )
                SQL, [$now]);
        });
    }

    /**
     * Cannot be undone, because the earlier approved amounts are not recorded. Restore a backup of the two
     * tables instead.
     */
    public function down(): void {}
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rows that were saved with an expense amount but no approved amount get the expense amount as their approved
     * amount, and their job expense gets new totals and the status Approved. A job expense with a posted accounting
     * voucher is left as it is. Running this again changes nothing.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $now = now()->toDateTimeString();

            // The expenses go first: after the rows are filled, they can no longer be told apart.
            DB::update(<<<'SQL'
                UPDATE chevron_job_expenses
                SET total_expense_amount = (
                        SELECT SUM(i.expense_amount) FROM chevron_job_expense_items i
                        WHERE i.job_expense_id = chevron_job_expenses.id
                    ),
                    total_approved_amount = (
                        SELECT SUM(CASE WHEN i.approved_amount = 0 AND i.expense_amount > 0 THEN i.expense_amount ELSE i.approved_amount END)
                        FROM chevron_job_expense_items i
                        WHERE i.job_expense_id = chevron_job_expenses.id
                    ),
                    status = 'Approved',
                    updated_at = ?
                WHERE EXISTS (
                        SELECT 1 FROM chevron_job_expense_items i
                        WHERE i.job_expense_id = chevron_job_expenses.id AND i.approved_amount = 0 AND i.expense_amount > 0
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM acc_vouchers v
                        WHERE v.source_id = chevron_job_expenses.id AND v.status = 'posted'
                            AND v.source_type IN ('chevron.job_expense_wip', 'chevron.job_expense')
                    )
                SQL, [$now]);

            DB::update(<<<'SQL'
                UPDATE chevron_job_expense_items
                SET approved_amount = expense_amount,
                    updated_at = ?
                WHERE approved_amount = 0 AND expense_amount > 0
                    AND NOT EXISTS (
                        SELECT 1 FROM acc_vouchers v
                        WHERE v.source_id = chevron_job_expense_items.job_expense_id AND v.status = 'posted'
                            AND v.source_type IN ('chevron.job_expense_wip', 'chevron.job_expense')
                    )
                SQL, [$now]);
        });
    }

    /**
     * Cannot be undone, because the filled rows are not recorded. Restore a backup of the two tables instead.
     */
    public function down(): void {}
};

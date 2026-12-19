<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bill can be saved by its sub total, with no item row (context/plans/041). The Job Bill report view started from
 * the item rows, so such a bill was missing from it. It now starts from the bills: a bill without rows gives one
 * line with its sub total and no category or head.
 */
return new class extends Migration
{
    private const BILL_VIEW = 'chevron_job_bill_view';

    public function up(): void
    {
        // A later migration drops this column and makes the view again. Without the column the view already has its
        // newer form, so it is left as it is (context/plans/048).
        if (! Schema::hasColumn('chevron_bills', 'job_no')) {
            return;
        }

        // A line without a row takes the bill's id as a negative number, so it never collides with a row's id.
        $this->createBillView(
            id: 'COALESCE(i.id, -b.id)',
            amount: 'COALESCE(i.amount, b.sub_total)',
            from: 'chevron_bills b
            LEFT JOIN chevron_bill_items i ON i.bill_id = b.id',
        );
    }

    public function down(): void
    {
        $this->createBillView(
            id: 'i.id',
            amount: 'i.amount',
            from: 'chevron_bill_items i
            INNER JOIN chevron_bills b ON b.id = i.bill_id',
        );
    }

    private function createBillView(string $id, string $amount, string $from): void
    {
        $securityClause = DB::getDriverName() === 'mysql' ? 'SQL SECURITY INVOKER ' : '';

        DB::statement('DROP VIEW IF EXISTS '.self::BILL_VIEW);

        DB::statement('
            CREATE '.$securityClause.'VIEW '.self::BILL_VIEW.' AS
            SELECT
                '.$id.'             AS id,
                b.id                AS bill_id,
                b.branch_id         AS branch_id,
                br.name             AS branch_name,
                b.job_id            AS job_id,
                b.job_no            AS job_no,
                b.party_name        AS party_name,
                b.bill_no           AS bill_no,
                b.bill_date         AS bill_date,
                DATE(b.created_at)  AS entry_date,
                b.bill_type         AS bill_type,
                c.name              AS expense_category,
                h.name              AS expense_head,
                '.$amount.'         AS bill_amount
            FROM '.$from.'
            LEFT JOIN chevron_branches br ON br.id = b.branch_id
            LEFT JOIN chevron_expense_heads h ON h.id = i.expense_head_id
            LEFT JOIN chevron_expense_categories c ON c.id = i.expense_category_id
        ');
    }
};

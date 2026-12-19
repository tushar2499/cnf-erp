<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A job expense no longer keeps its own `job_no` (context/plans/044): it is the job's. The Job Expense report view
 * read the column, so it is made again first.
 */
return new class extends Migration
{
    private const EXPENSE_VIEW = 'chevron_job_expense_view';

    public function up(): void
    {
        // The column is gone already, on a database changed before this migration was recorded (context/plans/048).
        if (! Schema::hasColumn('chevron_job_expenses', 'job_no')) {
            return;
        }

        $this->stopWhenAJobNumberWouldBeLost();

        $this->createExpenseView(jobNo: 'j.job_no');

        Schema::table('chevron_job_expenses', function (Blueprint $table) {
            $table->dropColumn('job_no');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_job_expenses', function (Blueprint $table) {
            $table->string('job_no')->nullable()->after('job_id');
        });

        DB::statement('
            UPDATE chevron_job_expenses
            SET job_no = (SELECT j.job_no FROM chevron_jobs j WHERE j.id = chevron_job_expenses.job_id)
        ');

        $this->createExpenseView(jobNo: 'je.job_no');
    }

    /**
     * Stops before anything is dropped when an expense holds a job number its job does not give. A blank number on
     * the expense loses nothing.
     */
    private function stopWhenAJobNumberWouldBeLost(): void
    {
        $expenseNumbers = collect(DB::select("
            SELECT e.expense_no
            FROM chevron_job_expenses e
            LEFT JOIN chevron_jobs j ON j.id = e.job_id
            WHERE TRIM(COALESCE(e.job_no, '')) <> ''
              AND TRIM(e.job_no) <> TRIM(COALESCE(j.job_no, ''))
            ORDER BY e.id
        "))->pluck('expense_no');

        if ($expenseNumbers->isNotEmpty()) {
            throw new RuntimeException($expenseNumbers->count().' job expense(s) hold a job number that their job does not. Link each to the right job, then migrate again: '.$expenseNumbers->take(20)->implode(', '));
        }
    }

    private function createExpenseView(string $jobNo): void
    {
        $securityClause = DB::getDriverName() === 'mysql' ? 'SQL SECURITY INVOKER ' : '';

        DB::statement('DROP VIEW IF EXISTS '.self::EXPENSE_VIEW);

        DB::statement('
            CREATE '.$securityClause.'VIEW '.self::EXPENSE_VIEW.' AS
            SELECT
                i.id                AS id,
                je.id               AS job_expense_id,
                je.branch_id        AS branch_id,
                br.name             AS branch_name,
                je.job_id           AS job_id,
                '.$jobNo.'          AS job_no,
                j.party_name        AS party_name,
                je.expense_no       AS expense_no,
                i.expense_date      AS expense_date,
                DATE(je.created_at) AS entry_date,
                e.name              AS expense_by,
                c.name              AS expense_category,
                h.name              AS expense_head,
                i.receiptable       AS receiptable,
                i.expense_amount    AS expense_amount
            FROM chevron_job_expense_items i
            INNER JOIN chevron_job_expenses je ON je.id = i.job_expense_id
            LEFT JOIN chevron_branches br ON br.id = je.branch_id
            LEFT JOIN chevron_jobs j ON j.id = je.job_id
            LEFT JOIN employees e ON e.id = je.employee_id
            LEFT JOIN chevron_expense_heads h ON h.id = i.expense_head_id
            LEFT JOIN chevron_expense_categories c ON c.id = h.expense_category_id
        ');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const VIEW = 'nas_freights_export_job_expense_view';

    public function up(): void
    {
        $security = DB::getDriverName() === 'mysql' ? 'SQL SECURITY INVOKER ' : '';

        DB::statement('DROP VIEW IF EXISTS '.self::VIEW);

        // Import and export expenses share these tables. A deleted job keeps the number saved on its expense.
        DB::statement('
            CREATE '.$security.'VIEW '.self::VIEW." AS
            SELECT
                i.id                AS id,
                e.id                AS expense_id,
                e.branch_id         AS branch_id,
                br.name             AS branch_name,
                e.booking_id        AS job_id,
                COALESCE(b.export_booking_no, e.booking_no) AS job_no,
                c.name              AS party_name,
                e.expense_no        AS expense_no,
                i.expense_date      AS expense_date,
                emp.name            AS expense_by,
                cat.name            AS expense_category,
                h.name              AS expense_head,
                i.receiptable       AS receiptable,
                i.expense_amount    AS expense_amount
            FROM nas_freights_freight_booking_expense_items i
            INNER JOIN nas_freights_freight_booking_expenses e ON e.id = i.freight_booking_expense_id
            LEFT JOIN nas_freights_branches br ON br.id = e.branch_id
            LEFT JOIN nas_freights_freight_export_bookings b ON b.id = e.booking_id
            LEFT JOIN nas_freights_customers c ON c.id = b.customer_id
            LEFT JOIN nas_freights_employees emp ON emp.id = e.employee_id
            LEFT JOIN nas_freights_expense_heads h ON h.id = i.expense_head_id
            LEFT JOIN nas_freights_expense_categories cat ON cat.id = h.expense_category_id
            WHERE e.booking_type = 'export'
        ");
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS '.self::VIEW);
    }
};

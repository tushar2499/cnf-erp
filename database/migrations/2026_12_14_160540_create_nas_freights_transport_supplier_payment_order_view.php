<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Supplier Payment Order rows (context/plans/045): one row per supplier bill row, with the bill's supplier name and
 * payment order number in front of the job number. The supplier bill View page reads it.
 */
return new class extends Migration
{
    private const VIEW = 'nas_freights_transport_supplier_payment_order_view';

    public function up(): void
    {
        $securityClause = DB::getDriverName() === 'mysql' ? 'SQL SECURITY INVOKER ' : '';

        DB::statement('DROP VIEW IF EXISTS '.self::VIEW);

        DB::statement('
            CREATE '.$securityClause.'VIEW '.self::VIEW.' AS
            SELECT
                i.id                AS id,
                b.id                AS bill_id,
                b.branch_id         AS branch_id,
                b.supplier_id       AS supplier_id,
                b.supplier_name     AS supplier_name,
                b.pay_order_no      AS pay_order_no,
                bk.job_no           AS job_no,
                i.booking_date      AS delivery_date,
                i.item_code         AS cover_van_no,
                i.location          AS location,
                i.b_qty             AS nod,
                i.price             AS rate,
                i.demurrage_day     AS demurrage_days,
                i.demurrage_amount  AS demurrage_amount,
                i.line_amount       AS total_amount
            FROM nas_freights_supplier_bill_items i
            INNER JOIN nas_freights_supplier_bills b ON b.id = i.bill_id
            LEFT JOIN nas_freights_bookings bk ON bk.id = i.booking_id
        ');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS '.self::VIEW);
    }
};

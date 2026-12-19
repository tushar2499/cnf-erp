<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bill's address is read from its customer (context/plans/043), and the next migration drops the bill's own copy.
 * A customer with no address takes it from that customer's newest bill that has one, so it is not lost. A filled
 * customer address is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The next migration drops the column. Without it there is nothing to take over (context/plans/048).
        if (! Schema::hasColumn('chevron_bills', 'party_address')) {
            return;
        }

        DB::statement("
            UPDATE chevron_customers
            SET address = (
                SELECT b.party_address
                FROM chevron_bills b
                WHERE b.customer_id = chevron_customers.id
                    AND TRIM(COALESCE(b.party_address, '')) <> ''
                ORDER BY b.bill_date DESC, b.id DESC
                LIMIT 1
            )
            WHERE TRIM(COALESCE(address, '')) = ''
                AND EXISTS (
                    SELECT 1
                    FROM chevron_bills b
                    WHERE b.customer_id = chevron_customers.id
                        AND TRIM(COALESCE(b.party_address, '')) <> ''
                )
        ");
    }

    /** The filled addresses stay: they cannot be told apart from addresses typed later. */
    public function down(): void {}
};

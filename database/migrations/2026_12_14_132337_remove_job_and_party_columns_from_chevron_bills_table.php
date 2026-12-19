<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bill no longer keeps its own `job_no`, `party_name` and `party_address` (context/plans/043). The job number is
 * the job's, the name and address are the customer's, else the job's. The Job Bill report view read two of the
 * columns, so it is made again first.
 */
return new class extends Migration
{
    private const BILL_VIEW = 'chevron_job_bill_view';

    public function up(): void
    {
        // The columns are gone already, on a database changed before this migration was recorded (context/plans/048).
        if (! Schema::hasColumn('chevron_bills', 'job_no')) {
            return;
        }

        $this->stopWhenABillValueWouldBeLost();

        $this->createBillView(
            jobNo: 'j.job_no',
            partyName: 'COALESCE(cu.name, j.party_name)',
            joins: 'LEFT JOIN chevron_jobs j ON j.id = b.job_id
            LEFT JOIN chevron_customers cu ON cu.id = b.customer_id',
        );

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn(['job_no', 'party_name', 'party_address']);
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->string('job_no')->nullable()->after('job_id');
            $table->string('party_name')->nullable()->after('job_no');
            $table->text('party_address')->nullable()->after('party_name');
        });

        DB::statement('
            UPDATE chevron_bills
            SET job_no = (SELECT j.job_no FROM chevron_jobs j WHERE j.id = chevron_bills.job_id),
                party_name = COALESCE(
                    (SELECT c.name FROM chevron_customers c WHERE c.id = chevron_bills.customer_id),
                    (SELECT j.party_name FROM chevron_jobs j WHERE j.id = chevron_bills.job_id)
                ),
                party_address = COALESCE(
                    (SELECT c.address FROM chevron_customers c WHERE c.id = chevron_bills.customer_id),
                    (SELECT j.party_address FROM chevron_jobs j WHERE j.id = chevron_bills.job_id)
                )
        ');

        $this->createBillView(jobNo: 'b.job_no', partyName: 'b.party_name', joins: '');
    }

    /**
     * Stops before anything is dropped when a bill holds a value that could not be read back: a job number, party
     * name or address that is not the one its job and customer give. A blank value on the bill loses nothing.
     */
    private function stopWhenABillValueWouldBeLost(): void
    {
        $billNumbers = collect(DB::select("
            SELECT b.bill_no
            FROM chevron_bills b
            LEFT JOIN chevron_jobs j ON j.id = b.job_id
            LEFT JOIN chevron_customers c ON c.id = b.customer_id
            WHERE (TRIM(COALESCE(b.job_no, '')) <> ''
                    AND TRIM(b.job_no) <> TRIM(COALESCE(j.job_no, '')))
               OR (TRIM(COALESCE(b.party_name, '')) <> ''
                    AND TRIM(b.party_name) <> TRIM(COALESCE(c.name, j.party_name, '')))
               OR (TRIM(COALESCE(b.party_address, '')) <> ''
                    AND TRIM(b.party_address) <> TRIM(CASE
                        WHEN TRIM(COALESCE(c.address, '')) <> '' THEN c.address
                        WHEN c.id IS NULL OR j.customer_id = c.id OR (j.customer_id IS NULL AND j.party_name = c.name)
                            THEN COALESCE(j.party_address, '')
                        ELSE ''
                    END))
            ORDER BY b.id
        "))->pluck('bill_no');

        if ($billNumbers->isNotEmpty()) {
            throw new RuntimeException($billNumbers->count().' bill(s) hold a job number, party name or address that their job and customer do not. Correct the job, customer or bill, then migrate again: '.$billNumbers->take(20)->implode(', '));
        }
    }

    private function createBillView(string $jobNo, string $partyName, string $joins): void
    {
        $securityClause = DB::getDriverName() === 'mysql' ? 'SQL SECURITY INVOKER ' : '';

        DB::statement('DROP VIEW IF EXISTS '.self::BILL_VIEW);

        DB::statement('
            CREATE '.$securityClause.'VIEW '.self::BILL_VIEW.' AS
            SELECT
                COALESCE(i.id, -b.id)         AS id,
                b.id                          AS bill_id,
                b.branch_id                   AS branch_id,
                br.name                       AS branch_name,
                b.job_id                      AS job_id,
                '.$jobNo.'                    AS job_no,
                '.$partyName.'                AS party_name,
                b.bill_no                     AS bill_no,
                b.bill_date                   AS bill_date,
                DATE(b.created_at)            AS entry_date,
                b.bill_type                   AS bill_type,
                c.name                        AS expense_category,
                h.name                        AS expense_head,
                COALESCE(i.amount, b.sub_total) AS bill_amount
            FROM chevron_bills b
            LEFT JOIN chevron_bill_items i ON i.bill_id = b.id
            '.$joins.'
            LEFT JOIN chevron_branches br ON br.id = b.branch_id
            LEFT JOIN chevron_expense_heads h ON h.id = i.expense_head_id
            LEFT JOIN chevron_expense_categories c ON c.id = i.expense_category_id
        ');
    }
};

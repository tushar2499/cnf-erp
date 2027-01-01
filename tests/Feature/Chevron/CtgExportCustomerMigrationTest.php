<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Feature\Audit\AuditTestCase;

/** The data migration that moves Chittagong's Export jobs to NAS Freights: run, run again, roll back. */
class CtgExportCustomerMigrationTest extends AuditTestCase
{
    private const RENATA = 1;

    private const NAS = 2;

    private const BAT = 3;

    private const ODESSA = 4;

    private const DELTA = 5;

    private const TABLES = ['chevron_jobs', 'chevron_bills', 'chevron_suppliers'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('Chevron');
        $this->migration('create_chevron_fix_export_supplier_table')->up();

        DB::table('chevron_branches')->insert([['id' => 1, 'name' => 'Chittagong', 'code' => 'CTG'], ['id' => 2, 'name' => 'Head Office', 'code' => 'DHK']]);
        DB::table('chevron_job_types')->insert([['id' => 1, 'name' => 'Import', 'code' => 'IM'], ['id' => 2, 'name' => 'Export', 'code' => 'EX']]);

        foreach ([
            self::RENATA => 'RENATA  PLC.',
            self::NAS    => 'NAS Freights & Logistics Ltd.',
            self::BAT    => 'BRITISH AMERICAN TOBACCO BD.  CO. LTD.',
            self::ODESSA => 'ODESSA FASHIONS LTD.',
            self::DELTA  => 'DELTA PHARMA LTD',
        ] as $id => $name) {
            DB::table('chevron_customers')->insert(['id' => $id, 'customer_id' => "CUS-{$id}", 'name' => $name, 'address' => "Road {$id}"]);
        }

        DB::table('chevron_suppliers')->insert(['id' => 1, 'name' => 'Delta Pharma Ltd', 'address' => 'Old road', 'is_active' => 1]);

        // [id, branch, job type, customer]; only the first two are to be moved
        foreach ([[1, 1, 2, self::RENATA], [2, 1, 2, self::DELTA], [3, 1, 2, self::BAT], [4, 1, 2, self::ODESSA], [5, 1, 1, self::RENATA], [6, 2, 2, self::RENATA], [7, 1, 2, self::NAS]] as [$id, $branch, $type, $customer]) {
            DB::table('chevron_jobs')->insert([
                'id'         => $id, 'job_no' => "JOB-{$id}", 'branch_id' => $branch, 'job_type_id' => $type, 'customer_id' => $customer,
                'party_name' => "Party {$id}", 'party_address' => "Address {$id}",
            ]);
        }

        // Bill 2 is already on NAS Freights, as most are
        foreach ([[1, 1, self::RENATA], [2, 2, self::NAS], [3, 3, self::BAT], [4, 5, self::RENATA]] as [$id, $job, $customer]) {
            DB::table('chevron_bills')->insert(['id' => $id, 'bill_no' => "BILL-{$id}", 'job_id' => $job, 'customer_id' => $customer]);
        }
    }

    public function test_it_moves_the_jobs_and_bills_and_makes_the_old_customer_the_supplier(): void
    {
        $untouched = DB::table('chevron_jobs')->whereIn('id', [3, 4, 5, 6, 7])->orderBy('id')->get();

        $this->move()->up();

        $renata = DB::table('chevron_suppliers')->where('name', 'RENATA PLC.')->sole();
        $this->assertSame('Road 1', $renata->address);
        $this->assertSame(2, DB::table('chevron_suppliers')->count());

        foreach ([1 => $renata->id, 2 => 1] as $jobId => $supplierId) {
            $job = DB::table('chevron_jobs')->find($jobId);
            $this->assertEquals(
                [self::NAS, $supplierId, 'NAS Freights & Logistics Ltd.', 'Road 2', "JOB-{$jobId}"],
                [$job->customer_id, $job->supplier_id, $job->party_name, $job->party_address, $job->job_no]
            );
        }

        $this->assertEquals($untouched, DB::table('chevron_jobs')->whereIn('id', [3, 4, 5, 6, 7])->orderBy('id')->get());
        $this->assertEquals(
            [1 => self::NAS, 2 => self::NAS, 3 => self::BAT, 4 => self::RENATA],
            DB::table('chevron_bills')->pluck('customer_id', 'id')->all()
        );
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->move()->up();
        $after = $this->rows();

        $this->move()->up();

        $this->assertEquals($after, $this->rows());
    }

    public function test_rolling_it_back_puts_everything_back(): void
    {
        $before = $this->rows();

        $this->move()->up();
        $this->move()->down();

        $this->assertEquals($before, $this->rows());
        $this->assertSame(0, DB::table('chevron_fix_export_supplier')->count());

        $this->migration('create_chevron_fix_export_supplier_table')->down();
        $this->assertFalse(Schema::hasTable('chevron_fix_export_supplier'));
    }

    #[TestWith([self::NAS])]
    #[TestWith([self::BAT])]
    #[TestWith([self::ODESSA])]
    public function test_it_fails_and_changes_nothing_when_a_customer_is_not_found(int $customerId): void
    {
        DB::table('chevron_customers')->where('id', $customerId)->update(['name' => 'Renamed']);
        $before = $this->rows();

        try {
            $this->move()->up();
            $this->fail('The migration did not fail.');
        } catch (RuntimeException) {
            $this->assertEquals($before, $this->rows());
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function rows(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all(),
        ])->all();
    }

    private function migration(string $name): Migration
    {
        return require glob(database_path("migrations/*_{$name}.php"))[0];
    }

    private function move(): Migration
    {
        return $this->migration('move_chevron_ctg_export_jobs_to_nas_freights_customer');
    }
}

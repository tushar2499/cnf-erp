<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The migrations that move the job values of the bills to the jobs and remove their columns (context/plans/131).
 */
class BillJobValuesMigrationTest extends TestCase
{
    private const COPIED = [
        'delivery_date', 'goods_description', 'mate_code', 'po_no', 'quantity', 'quantity_unit', 'gross_weight', 'gross_weight_unit',
        'lc_no', 'lc_ref', 'be_no', 'be_date', 'invoice_no', 'invoice_ref', 'invoice_date', 'bl_no', 'bl_ref', 'bl_date',
        'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_type', 'currency_rate',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_job_id')->nullable();
            foreach (['goods_name', 'mate_code', 'po_no', 'pack_unit', 'gross_weight_unit', 'lc_no', 'lca_no', 'be_no', 'invoice_no', 'hbi_hawb_no', 'bl_no', 'mbl_mawb_no', 'currency_type'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['pack_quantity', 'gross_weight', 'assessable_value', 'invoice_value_1', 'invoice_value_2', 'currency_rate'] as $column) {
                $table->decimal($column, 15, 4)->nullable();
            }
            foreach (['be_date', 'invoice_date', 'bl_date', 'delivery_date'] as $column) {
                $table->date($column)->nullable();
            }
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no');
            $table->string('bill_type')->default('C&F');
            $table->date('bill_date')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('quantity_remark')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('quantity_unit')->nullable()->default('KG');
            foreach (['quantity', 'gross_weight', 'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_rate'] as $column) {
                $table->decimal($column, 15, 4)->nullable();
            }
            foreach (['delivery_date', 'be_date', 'invoice_date', 'bl_date'] as $column) {
                $table->date($column)->nullable();
            }
            foreach (['goods_description', 'mate_code', 'po_no', 'gross_weight_unit', 'lc_no', 'lc_ref', 'be_no', 'invoice_no', 'invoice_ref', 'bl_no', 'bl_ref', 'currency_type'] as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    protected function tearDown(): void
    {
        foreach (['chevron_bills', 'chevron_jobs', 'chevron_fix_131'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_blank_job_field_takes_the_bills_value_and_a_filled_one_stays(): void
    {
        $job = $this->job(['lc_no' => 'LC-JOB', 'updated_at' => '2026-01-01 10:00:00']);
        $this->bill($job, ['lc_no' => 'LC-BILL', 'be_no' => 'C-1001', 'be_date' => '2026-02-03', 'goods_description' => 'COTTON', 'quantity' => 12, 'quantity_unit' => 'CTNS', 'invoice_value_bdt' => 5000]);

        $this->migrate();

        $row = $this->jobRow($job);
        $this->assertSame(['LC-JOB', 'C-1001', '2026-02-03', 'COTTON', 'CTNS'], [$row->lc_no, $row->be_no, $row->be_date, $row->goods_name, $row->pack_unit]);
        $this->assertEquals([12, 5000], [$row->pack_quantity, $row->invoice_value_2]);
        $this->assertSame('2026-01-01 10:00:00', $row->updated_at);
    }

    public function test_the_cnf_bill_comes_first_then_the_oldest_bill_with_a_value(): void
    {
        $job = $this->job();
        $this->bill($job, ['bill_type' => 'Transport', 'be_no' => '111', 'bl_no' => 'BL-OLD']);
        $this->bill($job, ['bill_type' => 'Transport', 'bl_no' => 'BL-NEW']);
        $this->bill($job, ['be_no' => '222']);

        $this->migrate();

        $this->assertSame(['222', 'BL-OLD'], [$this->jobRow($job)->be_no, $this->jobRow($job)->bl_no]);
    }

    public function test_a_partial_job_takes_only_what_its_main_job_does_not_give(): void
    {
        // The partial job has the lower id, and its main job is itself filled from a bill
        $partial = $this->job(['id' => 1, 'parent_job_id' => 2]);
        $main = $this->job(['id' => 2]);
        $this->bill($partial, ['be_no' => '1001', 'lc_no' => 'LC-PART']);
        $this->bill($main, ['be_no' => '1001', 'lc_no' => 'LC-MAIN']);

        $this->migrate();

        $this->assertSame([null, 'LC-PART'], [$this->jobRow($partial)->be_no, $this->jobRow($partial)->lc_no]);
        $this->assertSame(['1001', 'LC-MAIN'], [$this->jobRow($main)->be_no, $this->jobRow($main)->lc_no]);
    }

    public function test_a_zero_is_no_value_and_a_bare_prefix_is_no_be_number(): void
    {
        $job = $this->job(['be_no' => 'C-']);
        $this->bill($job, ['lc_no' => '0', 'bl_no' => '-', 'be_no' => '751126']);

        $this->migrate();

        $this->assertSame([null, null, '751126'], [$this->jobRow($job)->lc_no, $this->jobRow($job)->bl_no, $this->jobRow($job)->be_no]);
    }

    public function test_the_copied_columns_go_the_bills_own_stay_and_a_second_run_changes_nothing(): void
    {
        $job = $this->job();
        $this->bill($job, ['be_no' => '1001', 'hs_code' => '3004', 'quantity_remark' => 'LCL']);

        $this->migrate();

        $this->assertSame([], array_intersect(self::COPIED, Schema::getColumnListing('chevron_bills')));
        $this->assertEquals(['3004', 'LCL'], [DB::table('chevron_bills')->value('hs_code'), DB::table('chevron_bills')->value('quantity_remark')]);

        $this->fill()->up();
        $this->remove()->up();

        $this->assertSame('1001', $this->jobRow($job)->be_no);
        $this->assertSame(1, DB::table('chevron_fix_131')->where('kind', 'job')->count());
    }

    public function test_nothing_is_removed_while_a_bill_holds_a_value_that_no_job_has(): void
    {
        $this->bill(99, ['bill_no' => 'LOST-1', 'be_no' => '1001']);
        $this->save()->up();
        $this->fill()->up();

        try {
            $this->remove()->up();
            $this->fail('The columns were removed.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('LOST-1', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumns('chevron_bills', self::COPIED));
    }

    public function test_the_rollback_puts_the_columns_the_copies_and_the_jobs_back(): void
    {
        $job = $this->job(['lc_no' => 'LC-JOB']);
        $bill = $this->bill($job, ['lc_no' => 'LC-BILL', 'be_no' => '1001', 'bl_no' => 'BL-1', 'quantity' => 12.5, 'quantity_unit' => 'CTNS']);
        $before = (array) DB::table('chevron_bills')->find($bill);

        $this->migrate();
        $later = DB::table('chevron_bills')->insertGetId(['bill_no' => 'LATER', 'job_id' => $job]);
        DB::table('chevron_jobs')->where('id', $job)->update(['bl_no' => 'BL-CORRECTED']);

        $this->remove()->down();
        $this->fill()->down();
        $this->save()->down();

        $after = (array) DB::table('chevron_bills')->find($bill);
        ksort($before);
        ksort($after);
        $this->assertEquals($before, $after);
        // The later bill reads as a new bill was saved: a copy of its job
        $this->assertSame(['LC-JOB', '1001', 'BL-CORRECTED'], array_values((array) DB::table('chevron_bills')->where('id', $later)->first(['lc_no', 'be_no', 'bl_no'])));
        $row = $this->jobRow($job);
        $this->assertSame(['LC-JOB', null, 'BL-CORRECTED'], [$row->lc_no, $row->be_no, $row->bl_no]);
        $this->assertFalse(Schema::hasTable('chevron_fix_131'));
    }

    private function migrate(): void
    {
        $this->save()->up();
        $this->fill()->up();
        $this->remove()->up();
    }

    private function save(): Migration
    {
        return require database_path('migrations/2026_12_30_120035_save_chevron_bill_job_values_before_removal.php');
    }

    private function fill(): Migration
    {
        return require database_path('migrations/2026_12_30_120037_fill_blank_chevron_job_values_from_bills.php');
    }

    private function remove(): Migration
    {
        return require database_path('migrations/2026_12_30_120039_remove_job_value_columns_from_chevron_bills_table.php');
    }

    /** @param  array<string, mixed>  $values */
    private function job(array $values = []): int
    {
        return DB::table('chevron_jobs')->insertGetId($values + ['updated_at' => null]);
    }

    /** @param  array<string, mixed>  $values */
    private function bill(int $jobId, array $values = []): int
    {
        return DB::table('chevron_bills')->insertGetId($values + ['job_id' => $jobId, 'bill_no' => 'B-'.uniqid()]);
    }

    private function jobRow(int $id): object
    {
        return DB::table('chevron_jobs')->find($id);
    }
}

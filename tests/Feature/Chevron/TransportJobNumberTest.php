<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobTypeSeries;
use App\Services\Chevron\BillNumber;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

class TransportJobNumberTest extends TestCase
{
    use CreatesChevronTransportSchema;

    private const IMPORT_TYPE = 1;

    private const EXPORT_TYPE = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTransportSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function rule(int $jobTypeId, int $branchId, string $jobPrefix): void
    {
        ChevronJobTypeSeries::create(['job_type_id' => $jobTypeId, 'branch_id' => $branchId, 'job_prefix' => $jobPrefix, 'bill_prefix' => '00']);
    }

    private function transportNo(int $jobTypeId = self::IMPORT_TYPE, int $branchId = 6): string
    {
        return ChevronJob::generateJobNo($jobTypeId, $branchId, ChevronJob::CATEGORY_TRANSPORT);
    }

    public function test_first_transport_job_of_a_prefix_starts_at_200001(): void
    {
        $year = now()->year;

        $this->assertSame("TR_IMCTG-{$year}-200001", $this->transportNo());
    }

    public function test_transport_job_and_bill_numbers_start_with_the_prefix_of_the_branch(): void
    {
        $year = now()->year;
        DB::table('chevron_branches')->where('id', 6)->update(['transport_job_prefix' => '30', 'transport_bill_prefix' => '31']);
        $this->rule(self::IMPORT_TYPE, 6, '10');
        $job = $this->makeChevronJob("TR_IMCTG-{$year}-200073", ['job_category' => 'transport']);

        $this->assertSame("TR_IMCTG-{$year}-300001", $this->transportNo());
        $this->assertSame('31', $job->billSeriesPrefix());
        $this->assertSame('310031', BillNumber::written(['serial' => 31, 'suffix' => 'T'], '00', 6)['serial']);
        // A branch without its own prefix keeps 20.
        $this->assertSame("TR_IMDK-{$year}-200001", $this->transportNo(self::IMPORT_TYPE, 5));
        $this->assertSame('200031', BillNumber::written(['serial' => 31, 'suffix' => 'T'], '00', 5)['serial']);
    }

    public function test_next_transport_job_continues_after_the_highest_serial(): void
    {
        $year = now()->year;
        $this->makeChevronJob("TR_IMCTG-{$year}-200001");
        $this->makeChevronJob("TR_IMCTG-{$year}-200073");

        $this->assertSame("TR_IMCTG-{$year}-200074", $this->transportNo());
    }

    public function test_export_job_type_has_its_own_prefix_and_serial(): void
    {
        $year = now()->year;
        $this->makeChevronJob("TR_IMCTG-{$year}-200005");

        $this->assertSame("TR_EXCTG-{$year}-200001", $this->transportNo(self::EXPORT_TYPE));
    }

    public function test_branch_code_is_part_of_the_prefix(): void
    {
        $year = now()->year;
        $this->makeChevronJob("TR_IMCTG-{$year}-200009");

        $this->assertSame("TR_IMDK-{$year}-200001", $this->transportNo(self::IMPORT_TYPE, 5));
    }

    public function test_regular_and_transport_series_never_read_each_other(): void
    {
        $year = now()->year;
        $this->makeChevronJob("CF_IMCTG-{$year}-002633");
        $this->makeChevronJob("CF_EXCTG-{$year}-800213");
        $this->rule(self::EXPORT_TYPE, 6, '80');

        $this->assertSame("TR_IMCTG-{$year}-200001", $this->transportNo());

        $this->makeChevronJob("TR_IMCTG-{$year}-200010");

        $this->assertSame("CF_IMCTG-{$year}-002634", ChevronJob::generateJobNo(self::IMPORT_TYPE, 6));
        $this->assertSame("CF_EXCTG-{$year}-800214", ChevronJob::generateJobNo(self::EXPORT_TYPE, 6, ChevronJob::CATEGORY_REGULAR));
    }

    public function test_regular_job_number_is_unchanged_when_no_category_is_given(): void
    {
        $year = now()->year;

        $this->assertSame("CF_IMCTG-{$year}-000001", ChevronJob::generateJobNo(self::IMPORT_TYPE, 6));
    }

    public function test_regular_series_takes_the_start_of_its_rule_and_gets_no_floor(): void
    {
        $year = now()->year;
        $this->makeChevronJob("CF_IMDK-{$year}-100250");
        $this->rule(self::IMPORT_TYPE, 5, '10');

        $this->assertSame("CF_IMDK-{$year}-100251", ChevronJob::generateJobNo(self::IMPORT_TYPE, 5));
        $this->assertSame("CF_EXDK-{$year}-000001", ChevronJob::generateJobNo(self::EXPORT_TYPE, 5));
    }

    public function test_serial_restarts_at_200001_in_a_new_year(): void
    {
        $this->makeChevronJob('TR_IMCTG-2026-200073');
        Carbon::setTestNow('2027-01-05 10:00:00');

        $this->assertSame('TR_IMCTG-2027-200001', $this->transportNo());
    }

    public function test_a_low_transport_serial_in_the_table_never_pulls_the_series_under_200001(): void
    {
        $year = now()->year;
        $this->makeChevronJob("TR_IMCTG-{$year}-000017");

        $this->assertSame("TR_IMCTG-{$year}-200001", $this->transportNo());
    }

    public function test_an_unknown_category_falls_back_to_the_regular_series(): void
    {
        $year = now()->year;

        $this->assertSame("CF_IMCTG-{$year}-000001", ChevronJob::generateJobNo(self::IMPORT_TYPE, 6, 'something-else'));
    }

    public function test_partial_jobs_do_not_count_toward_the_serial(): void
    {
        $year = now()->year;
        $parent = $this->makeChevronJob("TR_IMCTG-{$year}-200003");
        $this->makeChevronJob("TR_IMCTG-{$year}-200003_PJ9", ['parent_job_id' => $parent->id, 'partial_seq' => 1]);

        $this->assertSame("TR_IMCTG-{$year}-200004", $this->transportNo());
    }

    public function test_category_is_read_from_the_job_number(): void
    {
        $this->assertSame('transport', ChevronJob::categoryForJobNo('TR_IMCTG-2026-200001'));
        $this->assertSame('transport', ChevronJob::categoryForJobNo('  tr_exdk-2026-200002 '));
        $this->assertSame('regular', ChevronJob::categoryForJobNo('CF_IMCTG-2026-000001'));
        $this->assertSame('regular', ChevronJob::categoryForJobNo('TRIP-2026-1'));
        $this->assertSame('regular', ChevronJob::categoryForJobNo(''));
    }

    public function test_a_job_knows_whether_it_is_a_transport_job(): void
    {
        $this->assertTrue($this->makeChevronJob('TR_IMCTG-2026-200001', ['job_category' => 'transport'])->isTransport());
        $this->assertFalse($this->makeChevronJob('CF_IMCTG-2026-000001', ['job_category' => 'regular'])->isTransport());
        $this->assertFalse($this->makeChevronJob('CF_IMCTG-2026-000002')->fresh()->isTransport());
    }

    public function test_migration_adds_the_category_column_and_marks_existing_tr_jobs_as_transport(): void
    {
        $this->makeChevronJob('TR_IMCTG-2026-200001');
        $this->makeChevronJob('CF_IMCTG-2026-000001');
        Schema::table('chevron_jobs', fn (Blueprint $table) => $table->dropColumn('job_category'));

        $this->runCategoryMigration();

        $this->assertTrue(Schema::hasColumn('chevron_jobs', 'job_category'));
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'TR_IMCTG-2026-200001', 'job_category' => 'transport']);
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'CF_IMCTG-2026-000001', 'job_category' => 'regular']);
    }

    public function test_migration_removes_an_unused_transport_job_type_from_the_earlier_draft(): void
    {
        DB::table('chevron_job_types')->insert(['id' => 3, 'name' => 'Transport', 'code' => 'TR', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        Schema::table('chevron_jobs', fn (Blueprint $table) => $table->dropColumn('job_category'));

        $this->runCategoryMigration();

        $this->assertDatabaseMissing('chevron_job_types', ['code' => 'TR']);
        $this->assertDatabaseHas('chevron_job_types', ['code' => 'IM']);
        $this->assertDatabaseHas('chevron_job_types', ['code' => 'EX']);
    }

    public function test_migration_keeps_a_transport_job_type_that_a_job_uses(): void
    {
        DB::table('chevron_job_types')->insert(['id' => 3, 'name' => 'Transport', 'code' => 'TR', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->makeChevronJob('TR_IMCTG-2026-200001', ['job_type_id' => 3]);
        Schema::table('chevron_jobs', fn (Blueprint $table) => $table->dropColumn('job_category'));

        $this->runCategoryMigration();

        $this->assertDatabaseHas('chevron_job_types', ['code' => 'TR']);
    }

    private function runCategoryMigration(): void
    {
        $migration = require database_path('migrations/2026_12_06_150000_add_job_category_to_chevron_jobs_table.php');

        $migration->up();
    }
}

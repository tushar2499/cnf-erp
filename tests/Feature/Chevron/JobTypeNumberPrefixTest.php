<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobTypeSeries;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

/**
 * Job numbers with the 2-digit prefix of a job type and branch, and the migration that reads the prefixes from the
 * numbers already used (context/plans/070).
 */
class JobTypeNumberPrefixTest extends TestCase
{
    use CreatesChevronTransportSchema;

    private const IMPORT_TYPE = 1;

    private const CHITTAGONG = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTransportSchema();
        $this->travelTo('2026-12-08 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_first_job_of_a_rule_starts_with_its_prefix_also_in_a_new_year(): void
    {
        $this->rule('11');

        $this->assertSame('CF_IMCTG-2026-110001', $this->nextNo());

        $this->makeChevronJob('CF_IMCTG-2026-110007');
        $this->assertSame('CF_IMCTG-2026-110008', $this->nextNo());

        $this->travelTo('2027-01-05 10:00:00');
        $this->assertSame('CF_IMCTG-2027-110001', $this->nextNo());
    }

    public function test_without_a_rule_the_series_is_00(): void
    {
        $this->assertSame('CF_IMCTG-2026-000001', $this->nextNo());

        $this->makeChevronJob('CF_IMCTG-2026-000001');
        $this->assertSame('CF_IMCTG-2026-000002', $this->nextNo());
    }

    public function test_a_stray_number_outside_the_prefix_does_not_move_the_series(): void
    {
        $this->rule('10');
        $this->makeChevronJob('CF_IMCTG-2026-100377');
        $this->makeChevronJob('CF_IMCTG-2026-110379');

        $this->assertSame('CF_IMCTG-2026-100378', $this->nextNo());
    }

    public function test_after_9999_the_running_number_grows_and_the_prefix_stays(): void
    {
        $this->rule('10');
        $this->makeChevronJob('CF_IMCTG-2026-109999');

        $this->assertSame('CF_IMCTG-2026-1010000', $this->nextNo());

        $this->makeChevronJob('CF_IMCTG-2026-1010000');
        $this->assertSame('CF_IMCTG-2026-1010001', $this->nextNo());
    }

    public function test_the_00_and_transport_series_grow_the_same_way(): void
    {
        $this->makeChevronJob('CF_IMCTG-2026-009999');
        $this->makeChevronJob('TR_IMCTG-2026-209999');

        $this->assertSame('CF_IMCTG-2026-0010000', $this->nextNo());
        $this->assertSame('TR_IMCTG-2026-2010000', ChevronJob::generateJobNo(self::IMPORT_TYPE, self::CHITTAGONG, ChevronJob::CATEGORY_TRANSPORT));
    }

    public function test_a_transport_job_starts_with_20_whatever_the_rule_says(): void
    {
        $this->rule('11');

        $this->assertSame('TR_IMCTG-2026-200001', ChevronJob::generateJobNo(self::IMPORT_TYPE, self::CHITTAGONG, ChevronJob::CATEGORY_TRANSPORT));
    }

    public function test_the_migration_takes_the_most_common_start_of_the_latest_year(): void
    {
        foreach (['CF_IMCTG-2025-800001', 'CF_IMCTG-2026-100001', 'CF_IMCTG-2026-100002', 'CF_IMCTG-2026-100002_PJ', 'CF_IMCTG-2026-110378'] as $jobNo) {
            $this->makeChevronJob($jobNo);
        }
        $this->makeChevronJob('CF_EXCTG-2026-000001');

        $migration = require database_path('migrations/2026_12_26_111315_backfill_chevron_job_type_series.php');
        $migration->up();
        $migration->up();

        $this->assertSame(
            [['1', '6', '10', '00'], ['2', '6', '00', '00']],
            DB::table('chevron_job_type_series')->orderBy('job_type_id')->get()
                ->map(fn (object $row) => [(string) $row->job_type_id, (string) $row->branch_id, $row->job_prefix, $row->bill_prefix])->all()
        );

        $migration->down();

        $this->assertSame(0, DB::table('chevron_job_type_series')->count());
    }

    private function rule(string $jobPrefix): void
    {
        ChevronJobTypeSeries::create(['job_type_id' => self::IMPORT_TYPE, 'branch_id' => self::CHITTAGONG, 'job_prefix' => $jobPrefix, 'bill_prefix' => '00']);
    }

    private function nextNo(): string
    {
        return ChevronJob::generateJobNo(self::IMPORT_TYPE, self::CHITTAGONG);
    }
}

<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronJobTypeSeries;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The prefix table of the job type form (context/plans/070).
 */
class JobTypePrefixFormTest extends AuditTestCase
{
    private const CHITTAGONG = 6;

    private const DHAKA = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert([
            ['id' => self::CHITTAGONG, 'name' => 'Chittagong', 'code' => 'CTG'],
            ['id' => self::DHAKA, 'name' => 'Head Office', 'code' => 'DHK'],
        ]);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::CHITTAGONG);
    }

    public function test_the_prefixes_are_saved_for_each_branch_and_blank_means_00(): void
    {
        $this->postJson(route('chevron.settings.job-types.store'), $this->payload([
            self::DHAKA      => ['job_prefix' => '10', 'bill_prefix' => '11'],
            self::CHITTAGONG => ['job_prefix' => '', 'bill_prefix' => ''],
        ]))->assertOk();

        $jobType = ChevronJobType::sole();
        $this->assertSame('Chittagong 00 / 00, Head Office 10 / 11', $jobType->prefixSummary());

        $this->putJson(route('chevron.settings.job-types.update', $jobType), $this->payload([
            self::DHAKA => ['job_prefix' => '80', 'bill_prefix' => ''],
        ]))->assertOk();

        $this->assertSame('Chittagong 00 / 00, Head Office 80 / 00', $jobType->fresh()->prefixSummary());
        $this->assertSame(2, ChevronJobTypeSeries::count());
    }

    public function test_a_prefix_is_2_digits(): void
    {
        foreach (['1', 'ab', '123'] as $wrong) {
            $this->postJson(route('chevron.settings.job-types.store'), $this->payload([self::DHAKA => ['job_prefix' => $wrong, 'bill_prefix' => $wrong]]))
                ->assertJsonValidationErrors(['series.5.job_prefix', 'series.5.bill_prefix']);
        }

        // A branch that does not exist is refused too.
        $this->postJson(route('chevron.settings.job-types.store'), $this->payload([99 => ['job_prefix' => '10']]))
            ->assertJsonValidationErrors('series');

        $this->assertSame(0, ChevronJobType::count());
    }

    public function test_the_page_has_the_inputs_and_the_list_shows_the_prefixes(): void
    {
        $this->postJson(route('chevron.settings.job-types.store'), $this->payload([self::DHAKA => ['job_prefix' => '10', 'bill_prefix' => '11']]))->assertOk();

        $this->get(route('chevron.settings.job-types.index'))
            ->assertOk()
            ->assertSee('aria-label="Job prefix for Head Office"', false)
            ->assertSee('aria-label="Bill prefix for Chittagong"', false);

        $row = $this->getJson(route('chevron.settings.job-types.index').'?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data.0');

        $this->assertSame('Head Office 10 / 11', $row['prefixes']);
        $this->assertStringContainsString('data-series="{&quot;5&quot;:{&quot;job_prefix&quot;:&quot;10&quot;,&quot;bill_prefix&quot;:&quot;11&quot;}}"', $row['action']);
    }

    /**
     * @param  array<int, array<string, string>>  $series
     * @return array<string, mixed>
     */
    private function payload(array $series): array
    {
        return ['name' => 'Import', 'code' => 'IM', 'is_active' => 1, 'series' => $series];
    }
}

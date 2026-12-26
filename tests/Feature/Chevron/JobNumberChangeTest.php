<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Services\Chevron\BillDetails\BillDetailJobFinder;
use App\Services\Chevron\RecordNumberChange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesChevronNumberChangeSchema;
use Tests\TestCase;

/**
 * Changing a wrong job number (context/plans/072).
 */
class JobNumberChangeTest extends TestCase
{
    use CreatesChevronNumberChangeSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createNumberChangeSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_number_changes_and_the_old_one_stays_with_the_job(): void
    {
        $job = $this->job('CF_IMCTG-2026-000005');

        $this->change($job, 'CF_IMCTG-2026-000001');

        $this->assertSame('CF_IMCTG-2026-000001', $job->fresh()->job_no);
        $this->assertSame('CF_IMCTG-2026-000001', ChevronJobNumberChange::current(' cf_imctg-2026-000005 '));
        $activity = Activity::latest('id')->first();
        $this->assertSame('CF_IMCTG-2026-000005', $activity->properties['old']['job_no']);

        // Its own old number can be taken back.
        ChevronJob::create(['job_no' => 'CF_IMCTG-2026-000004', 'branch_id' => 6, 'job_type_id' => 1]);
        $this->change($job, 'CF_IMCTG-2026-000005');

        $this->assertSame(['CF_IMCTG-2026-000001'], ChevronJobNumberChange::pluck('old_job_no')->all());
    }

    public function test_a_used_number_is_refused_and_another_jobs_old_number_is_free(): void
    {
        $job = $this->job('CF_IMCTG-2026-000001');
        $other = $this->job('CF_IMCTG-2026-000002');
        $this->job('CF_IMCTG-2026-000003');

        $this->assertRefused($job, 'CF_IMCTG-2026-000003', 'already used');

        $this->change($other, 'CF_IMCTG-2026-000004');
        $this->change($job, 'CF_IMCTG-2026-000002');

        $this->assertSame('CF_IMCTG-2026-000002', $job->fresh()->job_no);
        $this->assertSame(['CF_IMCTG-2026-000001'], ChevronJobNumberChange::pluck('old_job_no')->all());
    }

    public function test_a_number_above_the_series_is_allowed_and_the_next_job_goes_on_after_it(): void
    {
        $job = $this->job('CF_IMCTG-2026-000001');

        $this->change($job, 'CF_IMCTG-2026-000050');

        $this->assertSame('CF_IMCTG-2026-000050', $job->fresh()->job_no);
        $this->assertSame('CF_IMCTG-2026-000051', ChevronJob::generateJobNo(1, 6));
    }

    public function test_the_next_job_passes_over_an_old_number(): void
    {
        $this->job('CF_IMCTG-2026-000001');
        $job = $this->job('CF_IMCTG-2026-000002');
        $this->job('CF_IMCTG-2026-000003');
        $this->change($job, 'CF_IMCTG-2026-000004');
        ChevronJob::where('job_no', 'CF_IMCTG-2026-000004')->delete();
        ChevronJobNumberChange::create(['job_id' => 999, 'old_job_no' => 'CF_IMCTG-2026-000004']);

        $this->assertSame('CF_IMCTG-2026-000005', ChevronJob::generateJobNo(1, 6));
    }

    public function test_partial_jobs_follow_and_voucher_text_stays_apart(): void
    {
        $job = $this->job('CF_IMCTG-2026-000002');
        $partial = $this->job('CF_IMCTG-2026-000002_PJ');
        $partial->forceFill(['parent_job_id' => $job->id, 'partial_seq' => 1])->save();
        $unlinked = $this->job('CF_IMCTG-2026-000002_PJ1');
        $odd = $this->job('CF_IMCTG-2026-000050');
        $odd->forceFill(['parent_job_id' => $job->id, 'partial_seq' => 3])->save();
        $voucher = $this->voucher('chevron.bill', 1, 'x', 'job CF_IMCTG-2026-000002_PJ and CF_IMCTG-2026-000002');

        foreach ([$partial, $unlinked, $odd] as $child) {
            $this->assertRefused($child, 'CF_IMCTG-2026-000001', 'parent');
            $this->patchNumber(route('chevron.cnf.jobs.number.update', $child->id), 'CF_IMCTG-2026-000001')
                ->assertJsonPath('errors.number.0', 'A partial job number cannot be changed. Change the parent job number.');
        }

        $this->change($job, 'CF_IMCTG-2026-000001');

        $this->assertSame('CF_IMCTG-2026-000001_PJ', $partial->fresh()->job_no);
        $this->assertSame('CF_IMCTG-2026-000001_PJ1', $unlinked->fresh()->job_no);
        $this->assertSame('CF_IMCTG-2026-000001_PJ2', $odd->fresh()->job_no);
        // An import may name a partial the ERP does not have yet after the parent's old number.
        Once::flush();
        $this->assertSame('CF_IMCTG-2026-000001_PJ7', ChevronJobNumberChange::current('CF_IMCTG-2026-000002_PJ7'));
        $text = 'job CF_IMCTG-2026-000001_PJ and CF_IMCTG-2026-000001';
        $this->assertSame($text, DB::table('acc_vouchers')->where('id', $voucher)->value('narration'));
        $this->assertSame($text, DB::table('acc_voucher_lines')->value('narration'));
    }

    public function test_a_bill_workbook_with_the_old_number_reaches_the_job(): void
    {
        $job = $this->job('CF_IMCTG-2026-000007', ['party_name' => 'ACME LTD.']);
        $this->change($job, 'CF_IMCTG-2026-000001');
        Once::flush();

        $found = (new BillDetailJobFinder)->find('CF_IMCTG-2026-000007', '2026/000009', 'ACME LTD.', '', '');

        $this->assertSame($job->id, $found['job']['id']);
    }

    public function test_the_request_checks_the_form_the_permission_and_the_branch(): void
    {
        $job = $this->job('CF_IMCTG-2026-000002');
        $url = route('chevron.cnf.jobs.number.update', $job->id);

        foreach (['TR_IMCTG-2026-000001', 'CF_EXCTG-2026-000001', 'CF_IMDK-2026-000001', 'CF_IMCTG-2026-1', 'CF_IMCTG-2026-000001_PJ'] as $wrong) {
            $this->patchNumber($url, $wrong)->assertJsonValidationErrors('number');
        }
        $this->patchNumber($url, 'CF_IMCTG-2026-000001', allowed: false)->assertForbidden();

        session(['active_branch_id' => 5]);
        $this->patchNumber($url, 'CF_IMCTG-2026-000001')->assertNotFound();

        session(['active_branch_id' => 6]);
        $this->patchNumber($url, ' cf_imctg-2026-000001 ')->assertOk()->assertJsonPath('number', 'CF_IMCTG-2026-000001');
    }

    public function test_the_dialog_renders(): void
    {
        $job = $this->job('CF_IMCTG-2026-000002');

        $html = view('chevron.cnf.jobs._change-number', ['job' => $job])->render();

        $this->assertStringContainsString('New Job No', $html);
        $this->assertStringContainsString(route('chevron.cnf.jobs.number.update', $job->id), $html);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(string $jobNo, array $attributes = []): ChevronJob
    {
        return $this->makeChevronJob($jobNo, $attributes + ['job_type_id' => 1]);
    }

    private function change(ChevronJob $job, string $number): void
    {
        app(RecordNumberChange::class)->job($job, $number);
    }

    private function assertRefused(ChevronJob $job, string $number, string $message): void
    {
        try {
            $this->change($job, $number);
            $this->fail($number.' was accepted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($message, $exception->errors()['number'][0]);
        }
    }
}

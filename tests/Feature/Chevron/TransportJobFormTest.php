<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\CnfJobController;
use App\Http\Requests\Chevron\Job\CreateJobRequest;
use App\Http\Requests\Chevron\Job\EditJobRequest;
use App\Http\Requests\Chevron\Job\ShowJobRequest;
use App\Http\Requests\Chevron\Job\StoreJobRequest;
use App\Http\Requests\Chevron\Job\UpdateJobRequest;
use App\Models\Chevron\ChevronJob;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

class TransportJobFormTest extends TestCase
{
    use CreatesChevronTransportSchema;

    private const IMPORT_TYPE = 1;

    private const EXPORT_TYPE = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createTransportSchema();

        session(['active_branch_id' => 6]);
        Auth::setUser((new User)->forceFill(['is_super' => true]));
        view()->share('errors', new ViewErrorBag);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'job_category' => 'regular',
            'job_type_id'  => self::IMPORT_TYPE,
            'port_id'      => 1,
            'party_name'   => 'ACME LTD.',
            'goods_name'   => 'Garments',
            'job_date'     => '2026-12-01',
            'hbi_hawb_no'  => 'HAWB-1',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transportData(array $overrides = []): array
    {
        return $this->formData(array_merge(['job_category' => 'transport', 'goods_name' => null, 'hbi_hawb_no' => null], $overrides));
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function errorsOf(FormRequest $request): array
    {
        return Validator::make($request->all(), $request->rules(), $request->messages())->errors()->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateRequest(ChevronJob $job, array $data): UpdateJobRequest
    {
        $request = UpdateJobRequest::create('/', 'PUT', $data);

        $route = new Route('PUT', 'jobs/{job}', []);
        $route->bind($request);
        $route->setParameter('job', $job);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    private function transportJob(string $jobNo = 'TR_IMCTG-2026-200001'): ChevronJob
    {
        return $this->makeChevronJob($jobNo, [
            'job_category' => 'transport',
            'job_type_id'  => self::IMPORT_TYPE,
            'port_id'      => 1,
            'party_name'   => 'SMC ENTERPRISE LTD.',
        ]);
    }

    private function regularJob(string $jobNo = 'CF_IMCTG-2026-000001'): ChevronJob
    {
        return $this->makeChevronJob($jobNo, ['job_category' => 'regular', 'job_type_id' => self::IMPORT_TYPE]);
    }

    public function test_create_form_asks_for_the_job_category_first_with_regular_chosen(): void
    {
        $html = app(CnfJobController::class)->create(CreateJobRequest::create('/', 'GET'))->render();

        $categoryAt = strpos($html, 'name="job_category"');
        $jobTypeAt = strpos($html, 'name="job_type_id"');

        $this->assertNotFalse($categoryAt);
        $this->assertLessThan($jobTypeAt, $categoryAt, 'Job Category comes before Job Type.');
        $this->assertMatchesRegularExpression('/<label class="form-label" for="jobCategorySelect">\s*Job Category/', $html);
        $this->assertMatchesRegularExpression('/<option value="regular"\s+selected>\s*Regular<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="transport"\s*>\s*Transport<\/option>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<select name="job_category"[^>]*disabled/', $html);
        $this->assertStringNotContainsString('<input type="hidden" name="job_category"', $html);
    }

    public function test_create_form_keeps_job_type_as_import_and_export_only(): void
    {
        $html = app(CnfJobController::class)->create(CreateJobRequest::create('/', 'GET'))->render();

        foreach (['Import', 'Export'] as $option) {
            $this->assertMatchesRegularExpression('/<option value="\d+"\s*>\s*'.$option.'<\/option>/', $html);
        }

        $this->assertDoesNotMatchRegularExpression('/<option value="\d+"\s*>\s*Transport<\/option>\s*<\/select>/', $html);
        $this->assertStringNotContainsString('transportForWrap', $html);
        $this->assertStringNotContainsString('name="service_id"', $html);
    }

    public function test_category_must_be_regular_or_transport_when_it_is_sent(): void
    {
        $unknown = $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->formData(['job_category' => 'cargo'])));
        $empty = $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->formData(['job_category' => ''])));

        $this->assertSame(['Choose whether this is a regular job or a transport job.'], $unknown['job_category']);
        $this->assertSame(['Choose whether this is a regular job or a transport job.'], $empty['job_category']);
    }

    public function test_a_job_sent_without_a_category_is_a_regular_job(): void
    {
        $data = array_diff_key($this->formData(), ['job_category' => 1]);

        $this->assertSame([], $this->errorsOf(StoreJobRequest::create('/', 'POST', $data)));
        $this->assertSame(['goods_name', 'hbi_hawb_no'], array_keys($this->errorsOf(StoreJobRequest::create('/', 'POST', array_merge($data, ['goods_name' => null, 'hbi_hawb_no' => null])))));

        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $data));

        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'CF_IMCTG-'.now()->year.'-000001', 'job_category' => 'regular']);
    }

    public function test_a_transport_job_needs_no_goods_name_and_no_hawb_number(): void
    {
        $this->assertSame([], $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->transportData())));
        $this->assertSame([], $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->transportData(['job_type_id' => self::EXPORT_TYPE]))));
    }

    public function test_a_transport_job_still_needs_customer_port_and_date(): void
    {
        $data = $this->transportData(['party_name' => null, 'port_id' => null, 'job_date' => null]);

        $this->assertEqualsCanonicalizing(['party_name', 'port_id', 'job_date'], array_keys($this->errorsOf(StoreJobRequest::create('/', 'POST', $data))));
    }

    public function test_a_regular_job_still_needs_goods_name_and_hawb_number(): void
    {
        $errors = $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->formData(['goods_name' => null, 'hbi_hawb_no' => null])));

        $this->assertEqualsCanonicalizing(['goods_name', 'hbi_hawb_no'], array_keys($errors));
    }

    public function test_store_creates_a_regular_job_in_the_cf_series(): void
    {
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData()));
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData(['job_type_id' => self::EXPORT_TYPE, 'hbi_hawb_no' => 'HAWB-2'])));

        $year = now()->year;
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => "CF_IMCTG-{$year}-000001", 'job_category' => 'regular', 'job_type_id' => self::IMPORT_TYPE, 'branch_id' => 6]);
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => "CF_EXCTG-{$year}-000001", 'job_category' => 'regular', 'job_type_id' => self::EXPORT_TYPE]);
    }

    public function test_store_creates_a_transport_job_in_the_tr_series_and_keeps_the_job_type(): void
    {
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->transportData()));
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->transportData()));
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->transportData(['job_type_id' => self::EXPORT_TYPE])));

        $year = now()->year;
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => "TR_IMCTG-{$year}-200001", 'job_category' => 'transport', 'job_type_id' => self::IMPORT_TYPE, 'branch_id' => 6]);
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => "TR_IMCTG-{$year}-200002", 'job_category' => 'transport']);
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => "TR_EXCTG-{$year}-200001", 'job_category' => 'transport', 'job_type_id' => self::EXPORT_TYPE]);

        $activity = Activity::query()->where('description', "Created job: TR_IMCTG-{$year}-200001")->first();
        $this->assertNotNull($activity);
        $this->assertSame('chevron_job', $activity->log_name);
    }

    public function test_regular_and_transport_jobs_keep_separate_serials(): void
    {
        $year = now()->year;

        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData()));
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->transportData()));
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData(['hbi_hawb_no' => 'HAWB-3'])));

        $this->assertEqualsCanonicalizing(
            ["CF_IMCTG-{$year}-000001", "CF_IMCTG-{$year}-000002", "TR_IMCTG-{$year}-200001"],
            ChevronJob::pluck('job_no')->all(),
        );
    }

    public function test_the_save_is_retried_once_when_the_job_number_was_taken_at_the_same_moment(): void
    {
        $year = now()->year;
        $attempts = 0;

        ChevronJob::creating(function () use (&$attempts) {
            if (++$attempts === 1) {
                throw $this->duplicateJobNo();
            }
        });

        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->transportData()));

        $this->assertSame(2, $attempts);
        $this->assertSame(["TR_IMCTG-{$year}-200001"], ChevronJob::pluck('job_no')->all());
        $this->assertSame(1, Activity::where('description', "Created job: TR_IMCTG-{$year}-200001")->count());
    }

    public function test_a_second_duplicate_number_is_not_hidden(): void
    {
        ChevronJob::creating(function () {
            throw $this->duplicateJobNo();
        });

        $this->expectException(UniqueConstraintViolationException::class);

        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData()));
    }

    private function duplicateJobNo(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('sqlite', 'insert into "chevron_jobs"', [], new \Exception('UNIQUE constraint failed: chevron_jobs.job_no'));
    }

    public function test_a_job_cannot_change_its_category_on_edit(): void
    {
        $transport = $this->transportJob();
        $regular = $this->regularJob();

        $toRegular = $this->errorsOf($this->updateRequest($transport, $this->formData(['job_category' => 'regular'])));
        $toTransport = $this->errorsOf($this->updateRequest($regular, $this->transportData()));

        $this->assertSame(['The job category cannot be changed after the job is created.'], $toRegular['job_category']);
        $this->assertSame(['The job category cannot be changed after the job is created.'], $toTransport['job_category']);
        $this->assertSame([], $this->errorsOf($this->updateRequest($transport, $this->transportData())));
        $this->assertSame([], $this->errorsOf($this->updateRequest($regular, $this->formData(['job_type_id' => self::EXPORT_TYPE]))));
    }

    public function test_an_edit_without_a_category_is_accepted(): void
    {
        $data = array_diff_key($this->formData(), ['job_category' => 1]);

        $this->assertSame([], $this->errorsOf($this->updateRequest($this->regularJob(), $data)));
    }

    public function test_the_stored_category_decides_what_an_edit_must_fill_in(): void
    {
        $regular = $this->regularJob();
        $transport = $this->transportJob();

        $regularErrors = $this->errorsOf($this->updateRequest($regular, $this->transportData()));
        $transportErrors = $this->errorsOf($this->updateRequest($transport, array_diff_key($this->transportData(), ['job_category' => 1])));

        $this->assertEqualsCanonicalizing(['job_category', 'goods_name', 'hbi_hawb_no'], array_keys($regularErrors));
        $this->assertSame([], $transportErrors);
    }

    public function test_update_keeps_the_number_and_category_of_a_transport_job(): void
    {
        $job = $this->transportJob();

        app(CnfJobController::class)->update($this->updateRequest($job, $this->transportData([
            'party_name' => 'SMC ENTERPRISE LIMITED',
            'job_no'     => 'TR_EXCTG-2026-999999',
        ])), $job);

        $job->refresh();
        $this->assertSame('TR_IMCTG-2026-200001', $job->job_no);
        $this->assertSame('transport', $job->job_category);
        $this->assertSame('SMC ENTERPRISE LIMITED', $job->party_name);
    }

    public function test_update_never_writes_the_category(): void
    {
        $job = $this->regularJob();

        app(CnfJobController::class)->update($this->updateRequest($job, $this->formData(['job_category' => 'transport', 'party_name' => 'ACME LIMITED'])), $job);

        $this->assertSame('regular', $job->fresh()->job_category);
        $this->assertSame('ACME LIMITED', $job->fresh()->party_name);
    }

    public function test_the_bl_no_of_the_form_is_saved_shown_again_on_edit_and_on_the_view_page(): void
    {
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData(['bl_no' => 'MAEU123456789'])));

        $job = ChevronJob::firstOrFail();
        $this->assertSame('MAEU123456789', $job->bl_no);

        $edit = app(CnfJobController::class)->edit(EditJobRequest::create('/', 'GET'), $job)->render();
        $this->assertMatchesRegularExpression('/<input type="text" name="bl_no" id="jobBlNo"[^>]*value="MAEU123456789"/', $edit);

        app(CnfJobController::class)->update($this->updateRequest($job, $this->formData(['bl_no' => 'MAEU999'])), $job);
        $this->assertSame('MAEU999', $job->fresh()->bl_no);

        $view = app(CnfJobController::class)->show(ShowJobRequest::create('/', 'GET'), $job->fresh())->render();
        $this->assertMatchesRegularExpression('/<div class="info-lbl">B\/L No<\/div>\s*<div class="info-val">MAEU999<\/div>/', $view);
    }

    public function test_a_bl_no_over_255_characters_is_rejected(): void
    {
        $data = $this->formData(['bl_no' => str_repeat('A', 256)]);

        $this->assertArrayHasKey('bl_no', $this->errorsOf(StoreJobRequest::create('/', 'POST', $data)));
        $this->assertArrayHasKey('bl_no', $this->errorsOf($this->updateRequest($this->regularJob(), $data)));
    }

    public function test_edit_page_of_a_transport_job_locks_the_category_and_leaves_job_type_open(): void
    {
        $html = app(CnfJobController::class)->edit(EditJobRequest::create('/', 'GET'), $this->transportJob())->render();

        $this->assertMatchesRegularExpression('/<select name="job_category" id="jobCategorySelect"[^>]*disabled/', $html);
        $this->assertStringContainsString('<input type="hidden" name="job_category" value="transport">', $html);
        $this->assertMatchesRegularExpression('/<option value="transport"\s+selected>\s*Transport<\/option>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<select name="job_type_id"[^>]*disabled/', $html);
        $this->assertStringNotContainsString('<input type="hidden" name="job_type_id"', $html);
    }

    public function test_edit_page_of_a_regular_job_locks_the_category_to_regular(): void
    {
        $html = app(CnfJobController::class)->edit(EditJobRequest::create('/', 'GET'), $this->regularJob())->render();

        $this->assertMatchesRegularExpression('/<select name="job_category" id="jobCategorySelect"[^>]*disabled/', $html);
        $this->assertStringContainsString('<input type="hidden" name="job_category" value="regular">', $html);
        $this->assertMatchesRegularExpression('/<option value="regular"\s+selected>\s*Regular<\/option>/', $html);
    }
}

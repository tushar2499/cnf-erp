<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Api\Chevron\JobImportController;
use App\Http\Controllers\Chevron\CnfJobController;
use App\Http\Requests\Chevron\Job\CreateJobRequest;
use App\Http\Requests\Chevron\Job\DestroyJobRequest;
use App\Http\Requests\Chevron\Job\EditJobRequest;
use App\Http\Requests\Chevron\Job\ShowJobRequest;
use App\Http\Requests\Chevron\Job\StoreJobRequest;
use App\Http\Requests\Chevron\Job\UpdateJobRequest;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobAssessableValue;
use App\Models\Chevron\ChevronJobPacking;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

/** Many packing lines and assessable values on the job form; the job keeps the totals (plan 049). */
class JobLinesTest extends TestCase
{
    use CreatesChevronTransportSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createTransportSchema();

        // Delete blockers read the bills
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->nullable();
        });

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
            'job_category'      => 'regular',
            'job_type_id'       => 1,
            'port_id'           => 1,
            'party_name'        => 'ACME LTD.',
            'goods_name'        => 'Garments',
            'job_date'          => '2026-12-01',
            'hbi_hawb_no'       => 'HAWB-1',
            'currency_rate'     => '2',
            'packings'          => [
                ['pack_quantity' => '10.5', 'gross_weight' => '100.125', 'net_weight' => '90'],
                ['pack_quantity' => '4.5', 'gross_weight' => '50.375', 'net_weight' => ''],
                ['pack_quantity' => '', 'gross_weight' => '', 'net_weight' => ''],
            ],
            'assessable_values' => [
                ['assessable_value' => '1000.10'],
                ['assessable_value' => '200.20'],
                ['assessable_value' => ''],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function store(array $overrides = []): ChevronJob
    {
        app(CnfJobController::class)->store(StoreJobRequest::create('/', 'POST', $this->formData($overrides)));

        return ChevronJob::query()->latest('id')->firstOrFail();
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function update(ChevronJob $job, array $data): ChevronJob
    {
        $loaded = $job->fresh(); // the route gives the controller a job read from the database
        app(CnfJobController::class)->update($this->updateRequest($loaded, $data), $loaded);

        return $job->fresh();
    }

    private function editPage(ChevronJob $job): string
    {
        return app(CnfJobController::class)->edit(EditJobRequest::create('/', 'GET'), $job->fresh())->render();
    }

    /**
     * The values of one kind of line box, as the page shows them (the script's row templates left out).
     *
     * @return list<string>
     */
    private function boxes(string $html, string $field): array
    {
        preg_match_all('/name="(?:packings|assessable_values)\[\d+\]\['.$field.'\]"[^>]*?value="([^"]*)"/s', $html, $matches);

        return $matches[1];
    }

    /**
     * @return array<string, mixed>
     */
    private function lastLog(): array
    {
        return Activity::query()->latest('id')->firstOrFail()->properties->toArray();
    }

    public function test_the_job_holds_the_totals_of_the_lines_and_empty_lines_are_dropped(): void
    {
        $job = $this->store();

        $this->assertSame(15.0, (float) $job->pack_quantity);
        $this->assertSame(150.5, (float) $job->gross_weight);
        $this->assertSame(90.0, (float) $job->net_weight);
        $this->assertSame(1200.3, (float) $job->assessable_value);
        $this->assertSame(2400.6, (float) $job->assessable_value_bdt);
        $this->assertSame([10.5, 4.5], $job->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertNull($job->packings()->get()->last()->net_weight);
        $this->assertSame([1000.1, 200.2], $job->assessableValues()->pluck('assessable_value')->map(floatval(...))->all());
        $this->assertStringContainsString('qty 4.5', $this->lastLog()['attributes']['packing_lines']);
    }

    public function test_totals_sent_by_the_browser_are_not_read(): void
    {
        $job = $this->store(['pack_quantity' => '999', 'gross_weight' => '999', 'net_weight' => '999', 'assessable_value' => '999']);

        $this->assertSame(15.0, (float) $job->pack_quantity);
        $this->assertSame(150.5, (float) $job->gross_weight);
        $this->assertSame(90.0, (float) $job->net_weight);
        $this->assertSame(1200.3, (float) $job->assessable_value);
    }

    public function test_each_packing_line_has_a_chargeable_weight_and_the_job_holds_the_total(): void
    {
        $job = $this->store(['packings' => [
            ['pack_quantity' => '10', 'chargeable_weight' => '1000.25'],
            ['pack_quantity' => '5', 'chargeable_weight' => '520.25'],
        ]]);

        $this->assertSame(1520.5, (float) $job->chargeable_weight);
        $this->assertSame([1000.25, 520.25], $job->packings()->pluck('chargeable_weight')->map(floatval(...))->all());
        $this->assertSame([1000.25, 520.25], array_map(floatval(...), $this->boxes($this->editPage($job), 'chargeable_weight')));

        $view = $this->viewPage($job);
        $this->assertMatchesRegularExpression('/Total Chargeable Weight<\/div>\s*<div class="info-val">1,520.5 /', $view);
        $this->assertStringContainsString('<td>1,000.25</td>', $view);
        $this->assertStringContainsString('<td>520.25</td>', $view);

        $job = $this->update($job, $this->formData(['packings' => [['pack_quantity' => '10', 'chargeable_weight' => '']]]));

        $this->assertNull($job->chargeable_weight);
    }

    public function test_the_chargeable_total_is_shown_and_not_posted(): void
    {
        $html = $this->editPage($this->store());

        $this->assertStringContainsString('id="totalChargeableWeight"', $html);
        $this->assertStringNotContainsString('name="chargeable_weight"', $html);
        // The line the page draws and the row "Add Line" copies both have the box
        $this->assertStringContainsString('name="packings[__INDEX__][chargeable_weight]"', str_replace(['__I__', '__i__'], '__INDEX__', $html));

        $job = $this->store(['chargeable_weight' => '999', 'hbi_hawb_no' => 'HAWB-9']);

        $this->assertNull($job->chargeable_weight, 'A total sent by the browser is not read.');
    }

    public function test_a_negative_chargeable_weight_is_refused_on_create_and_edit(): void
    {
        $job = $this->store();
        $data = $this->formData(['packings' => [['chargeable_weight' => '-1']], 'hbi_hawb_no' => 'HAWB-2']);

        $this->assertArrayHasKey('packings.0.chargeable_weight', $this->errorsOf(StoreJobRequest::create('/', 'POST', $data)));
        $this->assertArrayHasKey('packings.0.chargeable_weight', $this->errorsOf($this->updateRequest($job, $data)));
    }

    public function test_empty_lines_give_an_empty_total_and_a_typed_zero_gives_zero(): void
    {
        $job = $this->store([
            'packings'          => [['pack_quantity' => '', 'gross_weight' => '0', 'net_weight' => '']],
            'assessable_values' => [['assessable_value' => '']],
        ]);

        $this->assertNull($job->pack_quantity);
        $this->assertNotNull($job->gross_weight);
        $this->assertSame(0.0, (float) $job->gross_weight);
        $this->assertNull($job->net_weight);
        $this->assertNull($job->assessable_value);
        $this->assertNull($job->assessable_value_bdt);
        $this->assertSame(1, $job->packings()->count());
        $this->assertSame(0, $job->assessableValues()->count());
    }

    public function test_an_edit_replaces_the_lines_and_logs_them_even_when_the_total_stays_the_same(): void
    {
        $job = $this->store();

        $job = $this->update($job, $this->formData(['packings' => [
            ['pack_quantity' => '5', 'gross_weight' => '150.5', 'net_weight' => '90'],
            ['pack_quantity' => '10', 'gross_weight' => '', 'net_weight' => ''],
        ]]));

        $this->assertSame(15.0, (float) $job->pack_quantity);
        $this->assertSame([5.0, 10.0], $job->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame(2, ChevronJobPacking::count());
        $this->assertSame(2, ChevronJobAssessableValue::count());

        $log = $this->lastLog();
        $this->assertStringContainsString('qty 10.5', $log['old']['packing_lines']);
        $this->assertStringContainsString('qty 5', $log['attributes']['packing_lines']);
        $this->assertArrayNotHasKey('pack_quantity', $log['attributes']);
        $this->assertArrayNotHasKey('assessable_value_lines', $log['attributes']);
    }

    public function test_a_form_without_lines_keeps_the_saved_lines(): void
    {
        $job = $this->store();
        $data = array_diff_key($this->formData(), ['packings' => 1, 'assessable_values' => 1]);

        $job = $this->update($job, $data + ['pack_quantity' => '15.000', 'assessable_value' => '1200.30']);

        $this->assertSame(15.0, (float) $job->pack_quantity);
        $this->assertSame(2, $job->packings()->count());
        $this->assertSame(2, $job->assessableValues()->count());
    }

    public function test_a_job_without_lines_shows_its_totals_as_one_line_and_saving_it_logs_no_line_change(): void
    {
        $job = $this->makeChevronJob('CF_IMCTG-2026-000009', [
            'job_type_id'      => 1,
            'port_id'          => 1,
            'party_name'       => 'ACME LTD.',
            'pack_quantity'    => '25.000',
            'gross_weight'     => '300.000',
            'assessable_value' => '5000.00',
        ]);

        $html = $this->editPage($job);

        $this->assertSame([25.0], array_map(floatval(...), $this->boxes($html, 'pack_quantity')));
        $this->assertSame([300.0], array_map(floatval(...), $this->boxes($html, 'gross_weight')));
        $this->assertSame([''], $this->boxes($html, 'net_weight'));
        $this->assertSame([5000.0], array_map(floatval(...), $this->boxes($html, 'assessable_value')));

        $this->update($job, $this->formData([
            'packings'          => [['pack_quantity' => $this->boxes($html, 'pack_quantity')[0], 'gross_weight' => $this->boxes($html, 'gross_weight')[0], 'net_weight' => '']],
            'assessable_values' => [['assessable_value' => $this->boxes($html, 'assessable_value')[0]]],
        ]));

        $log = $this->lastLog();
        $this->assertArrayNotHasKey('packing_lines', $log['attributes']);
        $this->assertArrayNotHasKey('assessable_value_lines', $log['attributes']);
    }

    public function test_a_total_changed_outside_the_form_wins_over_the_saved_lines(): void
    {
        $job = $this->store();
        $this->assertSame([10.5, 4.5], array_map(floatval(...), $this->boxes($this->editPage($job), 'pack_quantity')));

        ChevronJob::whereKey($job->id)->update(['gross_weight' => 777]);
        $html = $this->editPage($job);

        $this->assertSame([15.0], array_map(floatval(...), $this->boxes($html, 'pack_quantity')));
        $this->assertSame([777.0], array_map(floatval(...), $this->boxes($html, 'gross_weight')));
        $this->assertSame([1000.1, 200.2], array_map(floatval(...), $this->boxes($html, 'assessable_value')));
    }

    private function fillLinesFromTotals(): void
    {
        $file = glob(database_path('migrations/*_fill_chevron_job_lines_from_totals.php'))[0];
        (require $file)->up();
    }

    private function viewPage(ChevronJob $job): string
    {
        return app(CnfJobController::class)->show(ShowJobRequest::create('/', 'GET'), $job->fresh())->render();
    }

    public function test_the_migration_gives_older_jobs_their_lines_once_and_leaves_the_jobs_as_they_are(): void
    {
        $full = $this->makeChevronJob('CF_IMCTG-2026-000001', ['pack_quantity' => '25.000', 'net_weight' => '7.500', 'assessable_value' => '5000.00']);
        $valueOnly = $this->makeChevronJob('CF_IMCTG-2026-000002', ['assessable_value' => '0.00']);
        $empty = $this->makeChevronJob('CF_IMCTG-2026-000003');
        $typed = $this->store();
        $before = ChevronJob::query()->orderBy('id')->get()->map->getAttributes()->all();

        $this->fillLinesFromTotals();
        $this->fillLinesFromTotals();

        $this->assertSame($before, ChevronJob::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame([25.0], $full->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame([7.5], $full->packings()->pluck('net_weight')->map(floatval(...))->all());
        $this->assertNull($full->packings()->first()->gross_weight);
        $this->assertSame([5000.0], $full->assessableValues()->pluck('assessable_value')->map(floatval(...))->all());
        $this->assertSame(0, $valueOnly->packings()->count());
        $this->assertSame(1, $valueOnly->assessableValues()->count());
        $this->assertSame(0, $empty->packings()->count() + $empty->assessableValues()->count());
        $this->assertSame(2, $typed->packings()->count());
        $this->assertSame(2, $typed->assessableValues()->count());
    }

    public function test_a_form_without_lines_that_changes_a_total_makes_the_lines_follow_it(): void
    {
        $job = $this->store();
        $data = array_diff_key($this->formData(), ['packings' => 1, 'assessable_values' => 1]);

        $job = $this->update($job, $data + ['pack_quantity' => '40', 'assessable_value' => '']);

        $this->assertSame([40.0], $job->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame([150.5], $job->packings()->pluck('gross_weight')->map(floatval(...))->all());
        $this->assertSame(0, $job->assessableValues()->count());
    }

    public function test_the_row_import_saves_the_lines_of_its_jobs(): void
    {
        // Columns only the row import writes
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->string('po_no')->nullable();
            $table->decimal('vat_amount', 15, 2)->nullable();
            $table->decimal('received_amount', 15, 2)->nullable();
        });
        // The import log is filed under the company
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
        });

        app(JobImportController::class)->import(Request::create('/', 'POST', ['rows' => [
            ['job_no' => 'CF_IMCTG-2026-000050', 'pack_quantity' => 12, 'assessable_value' => 900.5],
        ]]));

        $job = ChevronJob::where('job_no', 'CF_IMCTG-2026-000050')->firstOrFail();
        $this->assertSame([12.0], $job->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame([900.5], $job->assessableValues()->pluck('assessable_value')->map(floatval(...))->all());
    }

    public function test_a_partial_job_of_a_job_without_lines_gets_them_from_its_totals(): void
    {
        $parent = $this->makeChevronJob('CF_IMCTG-2026-000001', ['pack_quantity' => '25.000']);

        $partial = $parent->createPartialJob();

        $this->assertSame([25.0], $partial->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame(0, $partial->assessableValues()->count());
    }

    public function test_the_job_view_lists_the_lines_under_their_totals(): void
    {
        $html = $this->viewPage($this->store());

        $this->assertMatchesRegularExpression('/Total Pack Quantity<\/div>\s*<div class="info-val">15 /', $html);
        $this->assertSame(2, substr_count($html, '<table class="line-tbl">'));
        foreach (['<td>10.5</td>', '<td>4.5</td>', '<td>100.125</td>', '<td>—</td>', '<td>1,000.10</td>', '<td>200.20</td>'] as $cell) {
            $this->assertStringContainsString($cell, $html);
        }
        $this->assertStringContainsString('1,200.30', $html);
    }

    public function test_the_job_view_shows_only_totals_for_a_job_with_one_line_or_none(): void
    {
        foreach ([['pack_quantity' => '25.000', 'assessable_value' => '5000.00'], []] as $i => $values) {
            $html = $this->viewPage($this->makeChevronJob('CF_IMCTG-2026-00000'.$i, $values));

            $this->assertStringContainsString('Total Assessable Value', $html);
            $this->assertStringNotContainsString('<table class="line-tbl">', $html);
        }
    }

    public function test_a_partial_job_gets_a_copy_of_the_lines(): void
    {
        $parent = $this->store(['packings' => [
            ['pack_quantity' => '10.5', 'chargeable_weight' => '110.5'],
            ['pack_quantity' => '4.5', 'chargeable_weight' => '60'],
        ]]);

        $partial = $parent->createPartialJob();

        $this->assertSame([10.5, 4.5], $partial->packings()->pluck('pack_quantity')->map(floatval(...))->all());
        $this->assertSame(
            $parent->packings()->pluck('chargeable_weight')->all(),
            $partial->packings()->pluck('chargeable_weight')->all(),
        );
        $this->assertSame([1000.1, 200.2], $partial->assessableValues()->pluck('assessable_value')->map(floatval(...))->all());
        $this->assertSame(4, ChevronJobPacking::count());
        $this->assertSame(4, ChevronJobAssessableValue::count());
    }

    public function test_deleting_a_job_deletes_its_lines_and_logs_them(): void
    {
        $job = $this->store();

        app(CnfJobController::class)->destroy(DestroyJobRequest::create('/', 'DELETE'), $job);

        $this->assertSame(0, ChevronJobPacking::count());
        $this->assertSame(0, ChevronJobAssessableValue::count());
        $this->assertStringContainsString('1000.1', $this->lastLog()['old']['assessable_value_lines']);
    }

    public function test_bad_lines_are_refused_on_create_and_edit(): void
    {
        $job = $this->store();
        $bad = $this->formData([
            'hbi_hawb_no'       => 'HAWB-2',
            'packings'          => [['pack_quantity' => 'ten', 'gross_weight' => '1e20', 'net_weight' => '1'], 'loose'],
            'assessable_values' => array_fill(0, 101, ['assessable_value' => '-1']),
        ]);

        foreach ([StoreJobRequest::create('/', 'POST', $bad), $this->updateRequest($job, $bad)] as $request) {
            $errors = $this->errorsOf($request);

            foreach (['packings.0.pack_quantity', 'packings.0.gross_weight', 'packings.1', 'assessable_values', 'assessable_values.0.assessable_value'] as $key) {
                $this->assertArrayHasKey($key, $errors);
            }

            $this->assertStringContainsString('pack quantity', $errors['packings.0.pack_quantity'][0]);
        }

        $this->assertSame([], $this->errorsOf(StoreJobRequest::create('/', 'POST', $this->formData(['hbi_hawb_no' => 'HAWB-2']))));
    }

    public function test_the_new_job_form_has_one_empty_line_of_each_and_posts_no_typed_total(): void
    {
        $html = app(CnfJobController::class)->create(CreateJobRequest::create('/', 'GET'))->render();

        $this->assertSame([''], $this->boxes($html, 'pack_quantity'));
        $this->assertSame([''], $this->boxes($html, 'assessable_value'));
        $this->assertStringContainsString('packings[__i__][pack_quantity]', $html);
        $this->assertStringContainsString('assessable_values[__i__][assessable_value]', $html);

        foreach (['pack_quantity', 'gross_weight', 'net_weight', 'assessable_value'] as $total) {
            $this->assertStringNotContainsString('name="'.$total.'"', $html);
        }
    }

    public function test_typed_lines_come_back_after_a_refused_save(): void
    {
        $job = $this->store();
        session()->flashInput(['packings' => [['pack_quantity' => '1'], ['pack_quantity' => '2'], ['pack_quantity' => '3']]]);
        request()->setLaravelSession(session()->driver());

        $this->assertSame(['1', '2', '3'], $this->boxes($this->editPage($job), 'pack_quantity'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function errorsOf(FormRequest $request): array
    {
        return Validator::make($request->all(), $request->rules(), $request->messages(), $request->attributes())->errors()->toArray();
    }
}

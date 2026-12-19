<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

class TransportJobImportTest extends TestCase
{
    use CreatesChevronTransportSchema;

    private const IMPORT_URL = '/api/chevron/jobs/ctg/transport/import';

    private const PREVIEW_URL = '/api/chevron/jobs/ctg/transport/import/preview';

    private const HEADER = [
        'Sl', 'Action', 'Job No', 'Job Date', 'Job Type', 'Type', 'Port', 'Customer', 'Goods Name',
        'B/E', 'B/E Date', 'B/L', 'Lc', 'Invoice', 'M B L/M A W B', 'Gross Weight', 'Qty', 'Unit',
        'Assessable Value', 'Invoice Value', 'Currency Name', 'Currency Rate', 'Invoice Value B D T',
        'Total Payable', 'Remarks', 'Status', 'Bill Status',
    ];

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsImportUser();
        $this->createActivityLogTable();
        $this->createCompaniesTable();
        $this->createTransportSchema();

        ChevronCustomer::create(['customer_id' => 'CUS-000154', 'name' => 'SMC  ENTERPRISE   LTD.']);
    }

    /**
     * One job row keyed by header name; unnamed columns stay empty.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, mixed>
     */
    private function jobRow(string $jobNo, array $values = []): array
    {
        $values = array_merge([
            'Sl'       => ++$this->serial,
            'Job No'   => $jobNo,
            'Job Date' => ExcelDate::PHPToExcel(new \DateTime('2026-01-03')),
            'Type'     => 'Import',
            'Port'     => 'CTG',
            'Customer' => 'SMC ENTERPRISE LTD.',
        ], $values);

        return array_map(fn (string $header) => $values[$header] ?? null, self::HEADER);
    }

    /**
     * A workbook shaped like the real one: an empty first sheet, the job sheet with its header on row 4.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeXlsx(array $rows, string $sheetTitle = 'Transport_Job_D'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Sheet1');

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($sheetTitle);
        $sheet->fromArray([self::HEADER], null, 'A4');
        $sheet->fromArray($rows, null, 'A5');

        $path = tempnam(sys_get_temp_dir(), 'trjob').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'Transport Job.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function upload(string $url, array $rows, string $sheetTitle = 'Transport_Job_D')
    {
        return $this->postJson($url, ['file' => $this->makeXlsx($rows, $sheetTitle)]);
    }

    public function test_preview_counts_the_rows_and_writes_nothing(): void
    {
        $this->makeChevronJob('TR_IMCTG-2026-200002');

        $response = $this->upload(self::PREVIEW_URL, [
            $this->jobRow('TR_IMCTG-2026-200001'),
            $this->jobRow('TR_IMCTG-2026-200002'),
            $this->jobRow('TR_IMCTG-2026-200001'),
            $this->jobRow('CF_IMCTG-2026-000001'),
            $this->jobRow('TR_EXCTG-2026-200003', ['Customer' => 'NOBODY LTD.', 'Port' => 'XYZ']),
        ])->assertOk();

        $response->assertJsonPath('summary', [
            'rows_in_file'        => 5,
            'new_jobs'            => 2,
            'existing_jobs'       => 1,
            'duplicate_in_file'   => 1,
            'invalid_job_no'      => 1,
            'unmatched_customers' => 1,
            'unmatched_ports'     => 1,
        ]);
        $response->assertJsonPath('preview.0.exists', false);
        $response->assertJsonPath('preview.1.exists', true);
        $this->assertSame(1, ChevronJob::count());
        $this->assertSame(0, Activity::count());
    }

    public function test_import_saves_transport_jobs_with_category_type_service_branch_and_matched_names(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->jobRow('TR_IMCTG-2026-200001', ['Remarks' => 'first', 'Status' => 'Confirmed']),
            $this->jobRow('TR_EXCTG-2026-200001', ['Type' => 'Export']),
        ])
            ->assertOk()
            ->assertJsonPath('inserted', 2)
            ->assertJsonPath('skipped_existing', 0)
            ->assertJsonPath('skipped_rows', []);

        $this->assertDatabaseHas('chevron_jobs', [
            'job_no'       => 'TR_IMCTG-2026-200001',
            'job_category' => 'transport',
            'job_type_id'  => 1,
            'service_id'   => 1,
            'branch_id'    => 6,
            'port_id'      => 1,
            'customer_id'  => 1,
            'party_name'   => 'SMC  ENTERPRISE   LTD.',
            'status'       => 'Active',
            'remarks'      => 'first',
            'created_by'   => 1,
            'updated_by'   => 1,
        ]);
        $this->assertSame('2026-01-03', ChevronJob::where('job_no', 'TR_IMCTG-2026-200001')->firstOrFail()->job_date->format('Y-m-d'));
        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'TR_EXCTG-2026-200001', 'job_category' => 'transport', 'job_type_id' => 2, 'service_id' => 2]);
        $job = ChevronJob::where('job_no', 'TR_IMCTG-2026-200001')->firstOrFail();
        $this->assertTrue($job->isTransport());
    }

    public function test_import_is_written_once_to_the_activity_log(): void
    {
        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001'), $this->jobRow('TR_IMCTG-2026-200002')])->assertOk();

        $this->assertSame(1, Activity::count(), 'One entry per run, never one per row.');
        $activity = Activity::firstOrFail();
        $this->assertSame(['chevron_job', 'IMPORT', 'Imported: transport jobs (Chittagong)'], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame(2, $activity->properties['attributes']['inserted']);
        $this->assertSame('Transport Job.xlsx', $activity->properties['attributes']['file']);
    }

    public function test_a_second_upload_of_the_same_file_imports_nothing(): void
    {
        $rows = [$this->jobRow('TR_IMCTG-2026-200001'), $this->jobRow('TR_IMCTG-2026-200002')];

        $this->upload(self::IMPORT_URL, $rows)->assertOk()->assertJsonPath('inserted', 2);
        $this->upload(self::IMPORT_URL, $rows)
            ->assertOk()
            ->assertJsonPath('inserted', 0)
            ->assertJsonPath('skipped_existing', 2)
            ->assertJsonPath('message', 'No new jobs to import. All records already exist.');

        $this->assertSame(2, ChevronJob::count());
    }

    public function test_a_job_number_that_exists_is_never_changed_whatever_its_branch_or_case(): void
    {
        $this->makeChevronJob('TR_IMCTG-2026-200001', ['branch_id' => 5, 'remarks' => 'keep me']);

        $this->upload(self::IMPORT_URL, [
            $this->jobRow('tr_imctg-2026-200001 ', ['Remarks' => 'overwrite']),
            $this->jobRow('TR_IMCTG-2026-200002'),
        ])->assertOk()->assertJsonPath('inserted', 1)->assertJsonPath('skipped_existing', 1);

        $this->assertSame('keep me', ChevronJob::where('job_no', 'TR_IMCTG-2026-200001')->value('remarks'));
        $this->assertSame(2, ChevronJob::count());
    }

    public function test_job_numbers_that_are_not_transport_numbers_of_this_branch_are_skipped(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->jobRow('CF_IMCTG-2026-000001'),
            $this->jobRow('TR_IMDHK-2026-200001'),
            $this->jobRow('TR_IMCTG-2026-200001_PJ'),
            $this->jobRow('TR_XXCTG-2026-200001'),
            $this->jobRow('TR_IMCTG-2026-200002'),
        ])
            ->assertOk()
            ->assertJsonPath('inserted', 1)
            ->assertJsonPath('skipped_rows.invalid_job_no.count', 4)
            ->assertJsonPath('skipped_rows.invalid_job_no.rows', [5, 6, 7, 8]);

        $this->assertSame(['TR_IMCTG-2026-200002'], ChevronJob::pluck('job_no')->all());
    }

    public function test_a_job_number_repeated_in_the_file_is_imported_once(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->jobRow('TR_IMCTG-2026-200001', ['Remarks' => 'first']),
            $this->jobRow('TR_IMCTG-2026-200001', ['Remarks' => 'second']),
        ])
            ->assertOk()
            ->assertJsonPath('inserted', 1)
            ->assertJsonPath('skipped_rows.duplicate_in_file.count', 1);

        $this->assertSame('first', ChevronJob::value('remarks'));
    }

    public function test_blank_rows_are_ignored_and_a_row_without_a_job_number_is_reported(): void
    {
        $blank = array_map(fn (string $header) => $header === 'Sl' ? 74 : null, self::HEADER);

        $this->upload(self::IMPORT_URL, [
            $this->jobRow('TR_IMCTG-2026-200001'),
            $blank,
            $this->jobRow('', ['Customer' => 'SMC ENTERPRISE LTD.']),
        ])
            ->assertOk()
            ->assertJsonPath('inserted', 1)
            ->assertJsonPath('skipped_rows.missing_job_no.count', 1)
            ->assertJsonMissingPath('skipped_rows.invalid_job_no');
    }

    public function test_unknown_customer_and_port_are_never_created(): void
    {
        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001', ['Customer' => 'NOBODY LTD.', 'Port' => 'XYZ'])])
            ->assertOk()
            ->assertJsonPath('inserted', 1);

        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'TR_IMCTG-2026-200001', 'customer_id' => null, 'party_name' => 'NOBODY LTD.', 'port_id' => null]);
        $this->assertSame(1, ChevronCustomer::count());
        $this->assertSame(1, DB::table('chevron_ports')->count());
    }

    public function test_preview_warns_about_names_it_cannot_match_and_a_type_that_disagrees_with_the_number(): void
    {
        $response = $this->upload(self::PREVIEW_URL, [
            $this->jobRow('TR_IMCTG-2026-200001', ['Customer' => 'NOBODY LTD.', 'Port' => 'XYZ', 'Type' => 'Export']),
        ])->assertOk();

        $warnings = implode(' | ', $response->json('preview.0.warnings'));
        $this->assertStringContainsString("Customer 'NOBODY LTD.' not found", $warnings);
        $this->assertStringContainsString("Port 'XYZ' not found", $warnings);
        $this->assertStringContainsString("Type 'Export' differs from the job number (Import)", $warnings);
    }

    public function test_dates_given_as_text_are_read_and_a_bad_date_is_saved_empty(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->jobRow('TR_IMCTG-2026-200001', ['Job Date' => '3/1/2026']),
            $this->jobRow('TR_IMCTG-2026-200002', ['Job Date' => 'sometime']),
        ])->assertOk()->assertJsonPath('inserted', 2);

        $this->assertSame('2026-01-03', ChevronJob::where('job_no', 'TR_IMCTG-2026-200001')->firstOrFail()->job_date->format('Y-m-d'));
        $this->assertNull(ChevronJob::where('job_no', 'TR_IMCTG-2026-200002')->firstOrFail()->job_date);
    }

    public function test_detail_columns_are_read_when_a_file_has_them(): void
    {
        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001', [
            'Goods Name' => 'GARMENTS', 'Unit' => 'PKGS', 'Gross Weight' => 1500.5, 'Qty' => '12', 'Total Payable' => '1,250.50',
        ])])->assertOk();

        $job = ChevronJob::firstOrFail();
        $this->assertSame('GARMENTS', $job->goods_name);
        $this->assertSame('PKGS', $job->pack_unit);
        $this->assertEquals(1500.5, $job->gross_weight);
        $this->assertEquals(1250.5, $job->total_payable_1);
        $this->assertEquals([1500.5], $job->packings()->pluck('gross_weight')->all());
        $this->assertEquals([12], $job->packings()->pluck('pack_quantity')->all());
        $this->assertSame(0, $job->assessableValues()->count());
    }

    public function test_a_workbook_without_the_job_sheet_is_refused(): void
    {
        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001')], 'Other')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Could not read the file: Sheet "Transport_Job_D" was not found in the workbook.');

        $this->assertSame(0, ChevronJob::count());
    }

    public function test_the_import_is_refused_until_the_import_and_export_job_types_exist(): void
    {
        DB::table('chevron_job_types')->where('name', 'Export')->delete();

        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001')])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The Import and Export job types must exist before transport jobs can be imported.');

        $this->assertSame(0, ChevronJob::count());
    }

    public function test_the_import_does_not_need_the_services_table_rows(): void
    {
        DB::table('chevron_services')->delete();

        $this->upload(self::IMPORT_URL, [$this->jobRow('TR_IMCTG-2026-200001')])
            ->assertOk()
            ->assertJsonPath('inserted', 1);

        $this->assertDatabaseHas('chevron_jobs', ['job_no' => 'TR_IMCTG-2026-200001', 'job_category' => 'transport', 'job_type_id' => 1, 'service_id' => null]);
    }

    public function test_a_file_is_required(): void
    {
        $this->postJson(self::PREVIEW_URL, [])->assertStatus(422)->assertJsonValidationErrors('file');
    }
}

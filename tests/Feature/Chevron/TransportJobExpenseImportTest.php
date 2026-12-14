<?php

namespace Tests\Feature\Chevron;

use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesChevronTransportSchema;
use Tests\TestCase;

class TransportJobExpenseImportTest extends TestCase
{
    use CreatesChevronTransportSchema;

    private const IMPORT_URL = '/api/chevron/job-expenses/ctg/transport/import';

    private const PREVIEW_URL = '/api/chevron/job-expenses/ctg/transport/import/preview';

    private const HEADER = [
        'Source_Name', 'SL NO', 'Job NO:', 'EXP DATE', 'IMPORTER NAME', 'EXP. BY', 'EXPENSE HEAD',
        'RECEIPTABLE', 'AMOUNT', 'Complition', 'Complition Date', 'Remarks', 1839680, null, 'CF_IMCTG-',
    ];

    private const JOB_1 = 'TR_IMCTG-2026-200001';

    private const JOB_2 = 'TR_IMCTG-2026-200002';

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsImportUser();
        $this->createActivityLogTable();
        $this->createCompaniesTable();
        $this->createTransportSchema();

        $this->makeChevronJob(self::JOB_1, ['job_category' => 'transport', 'job_type_id' => 1, 'service_id' => 1]);
        $this->makeChevronJob(self::JOB_2, ['job_category' => 'transport', 'job_type_id' => 1, 'service_id' => 1]);

        foreach (['HAQ TRANSPORT', 'SAHARA TRANSPORT'] as $name) {
            Employee::create(['name' => $name]);
        }

        foreach (['COVER VEN', 'DEMURAGE'] as $name) {
            DB::table('chevron_expense_heads')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * @return array<int, mixed>
     */
    private function row(string $jobNo, string $date, string $employee, string $head, float|string $amount, ?string $note = null, string $receiptable = 'YES'): array
    {
        $serial = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? ExcelDate::PHPToExcel(new \DateTime($date)) : $date;

        return [null, ++$this->serial, $jobNo, $serial, 'SMC ENTERPRISE LTD.', $employee, $head, $receiptable, $amount, null, null, $note, 18518495.54, null, 'CF_IMCTG-'.$jobNo];
    }

    /**
     * A workbook shaped like the real one: empty "Sheet1", then the statement sheet with its header on row 3.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeXlsx(array $rows, string $sheetTitle = 'Transport_Statement'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Sheet1');

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($sheetTitle);
        $sheet->setCellValue('I2', 9557360);
        $sheet->fromArray([self::HEADER], null, 'A3');
        $sheet->fromArray($rows, null, 'A4');

        $path = tempnam(sys_get_temp_dir(), 'trexp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'Transport Statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function upload(string $url, array $rows, string $sheetTitle = 'Transport_Statement')
    {
        return $this->postJson($url, ['file' => $this->makeXlsx($rows, $sheetTitle)]);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function sampleRows(): array
    {
        return [
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 66500, '05 COV X 13,300.00'),
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'DEMURAGE', 1000),
            $this->row(self::JOB_1, '2026-01-03', 'SAHARA TRANSPORT', 'COVER VEN', 46500, '03 COV X 15,500.00'),
            $this->row(self::JOB_2, '2026-01-12', 'HAQ TRANSPORT', 'COVER VEN', 62000),
        ];
    }

    public function test_preview_counts_groups_items_and_the_total_and_writes_nothing(): void
    {
        $response = $this->upload(self::PREVIEW_URL, $this->sampleRows())->assertOk();

        $response->assertJsonPath('summary', [
            'rows_in_file'       => 4,
            'total_groups'       => 3,
            'total_items'        => 4,
            'total_amount'       => 176000,
            'job_date_buckets'   => 2,
            'existing_expenses'  => 0,
            'expenses_to_insert' => 3,
            'items_to_insert'    => 4,
            'amount_to_insert'   => 176000,
            'skipped_rows'       => 0,
        ]);
        $response->assertJsonPath('preview.0.job_no', self::JOB_1);
        $response->assertJsonPath('preview.0.employee_name', 'HAQ TRANSPORT');
        $response->assertJsonPath('preview.0.total_amount', 67500);
        $this->assertSame(0, DB::table('chevron_job_expenses')->count());
        $this->assertSame(0, Activity::count());
    }

    public function test_import_saves_one_expense_per_job_date_and_transporter_with_its_items(): void
    {
        $this->upload(self::IMPORT_URL, $this->sampleRows())
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 3)
            ->assertJsonPath('inserted_items', 4)
            ->assertJsonPath('skipped_existing', 0)
            ->assertJsonPath('skipped_rows', []);

        $haq = Employee::where('name', 'HAQ TRANSPORT')->value('id');
        $this->assertDatabaseHas('chevron_job_expenses', [
            'expense_no'            => 'EXP000001',
            'branch_id'             => 6,
            'job_id'                => $this->jobId(self::JOB_1),
            'employee_id'           => $haq,
            'date'                  => '2026-01-03',
            'total_expense_amount'  => 67500,
            'total_approved_amount' => 67500,
            'status'                => 'Approved',
            'created_by'            => 1,
            'updated_by'            => 1,
        ]);
        $this->assertSame(DB::table('chevron_jobs')->where('job_no', self::JOB_1)->value('id'), (int) DB::table('chevron_job_expenses')->where('expense_no', 'EXP000001')->value('job_id'));
        $this->assertSame(['EXP000001', 'EXP000002', 'EXP000003'], DB::table('chevron_job_expenses')->orderBy('id')->pluck('expense_no')->all());

        $items = DB::table('chevron_job_expense_items')->where('job_expense_id', 1)->orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertSame(['Yes', 'Yes'], $items->pluck('receiptable')->all());
        $this->assertEquals([66500, 1000], $items->pluck('expense_amount')->all());
        $this->assertEquals([66500, 1000], $items->pluck('approved_amount')->all());
        $this->assertSame('05 COV X 13,300.00', $items[0]->note);
        $this->assertSame('2026-01-03', $items[0]->expense_date);
        $this->assertNull($items[1]->note);
    }

    public function test_import_links_each_transporter_to_the_heads_it_was_paid_for(): void
    {
        $this->upload(self::IMPORT_URL, $this->sampleRows())->assertOk();

        $haq = Employee::where('name', 'HAQ TRANSPORT')->value('id');
        $sahara = Employee::where('name', 'SAHARA TRANSPORT')->value('id');
        $cover = DB::table('chevron_expense_heads')->where('name', 'COVER VEN')->value('id');
        $demurage = DB::table('chevron_expense_heads')->where('name', 'DEMURAGE')->value('id');

        $pairs = DB::table('chevron_expense_head_employees')->get()->map(fn ($pair) => $pair->expense_head_id.':'.$pair->employee_id)->sort()->values()->all();

        $this->assertSame(collect(["{$cover}:{$haq}", "{$demurage}:{$haq}", "{$cover}:{$sahara}"])->sort()->values()->all(), $pairs);
    }

    public function test_import_is_written_once_to_the_activity_log(): void
    {
        $this->upload(self::IMPORT_URL, $this->sampleRows())->assertOk();

        $this->assertSame(1, Activity::count(), 'One entry per run, never one per row.');
        $activity = Activity::firstOrFail();
        $this->assertSame(['chevron_job_expense', 'IMPORT', 'Imported: transport job expenses (Chittagong)'], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame(3, $activity->properties['attributes']['inserted_expenses']);
        $this->assertSame('Transport Statement.xlsx', $activity->properties['attributes']['file']);
    }

    public function test_a_second_upload_of_the_same_file_imports_nothing(): void
    {
        $this->upload(self::IMPORT_URL, $this->sampleRows())->assertOk();

        $this->upload(self::IMPORT_URL, $this->sampleRows())
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 0)
            ->assertJsonPath('inserted_items', 0)
            ->assertJsonPath('skipped_existing', 3);

        $this->assertSame(3, DB::table('chevron_job_expenses')->count());
        $this->assertSame(4, DB::table('chevron_job_expense_items')->count());
        $this->assertSame(3, DB::table('chevron_expense_head_employees')->count());
    }

    public function test_preview_reports_the_expenses_that_already_exist(): void
    {
        $this->upload(self::IMPORT_URL, [$this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100)])->assertOk();

        $this->upload(self::PREVIEW_URL, $this->sampleRows())
            ->assertOk()
            ->assertJsonPath('summary.existing_expenses', 2)
            ->assertJsonPath('summary.expenses_to_insert', 1)
            ->assertJsonPath('summary.amount_to_insert', 62000);
    }

    public function test_a_job_and_date_that_already_has_an_expense_is_skipped_whoever_the_transporter_is(): void
    {
        DB::table('chevron_job_expenses')->insert([
            'expense_no' => 'EXP000010', 'branch_id' => 6, 'job_id' => 1, 'employee_id' => 999,
            'date'       => '2026-01-03', 'status' => 'Draft', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->upload(self::IMPORT_URL, $this->sampleRows())
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1)
            ->assertJsonPath('skipped_existing', 2);

        $this->assertSame(['EXP000010', 'EXP000011'], DB::table('chevron_job_expenses')->orderBy('id')->pluck('expense_no')->all());
        $this->assertSame($this->jobId(self::JOB_2), (int) DB::table('chevron_job_expenses')->where('expense_no', 'EXP000011')->value('job_id'));
    }

    public function test_names_are_matched_ignoring_case_dots_and_extra_spaces(): void
    {
        $this->upload(self::IMPORT_URL, [$this->row(self::JOB_1, '2026-01-03', ' haq  transport ', ' cover   ven ', '1,250.50')])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1);

        $this->assertDatabaseHas('chevron_job_expenses', ['employee_id' => Employee::where('name', 'HAQ TRANSPORT')->value('id'), 'total_expense_amount' => 1250.5]);
        $this->assertSame(1, DB::table('chevron_expense_heads')->where('name', 'COVER VEN')->count());
    }

    public function test_blank_rows_holding_only_a_serial_number_are_ignored(): void
    {
        $blank = [null, 179, null, null, null, null, null, null, null, null, null, null, null, null, 'CF_IMCTG-'];

        $this->upload(self::PREVIEW_URL, array_merge($this->sampleRows(), [$blank, $blank]))
            ->assertOk()
            ->assertJsonPath('summary.rows_in_file', 4)
            ->assertJsonPath('summary.skipped_rows', 0)
            ->assertJsonPath('skipped_rows', []);
    }

    public function test_a_job_that_does_not_exist_or_is_not_a_transport_job_gets_no_expense(): void
    {
        $this->makeChevronJob('CF_IMCTG-2026-000001', ['job_category' => 'regular', 'job_type_id' => 1]);
        $this->makeChevronJob('TR_IMDHK-2026-200001', ['job_category' => 'transport', 'job_type_id' => 1, 'branch_id' => 5]);

        $this->upload(self::IMPORT_URL, [
            $this->row('TR_IMCTG-2026-200099', '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row('CF_IMCTG-2026-000001', '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row('TR_IMDHK-2026-200001', '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
        ])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1)
            ->assertJsonPath('skipped_rows.job_not_found.count', 2)
            ->assertJsonPath('skipped_rows.not_transport_job.count', 1);

        $this->assertSame([$this->jobId(self::JOB_1)], DB::table('chevron_job_expenses')->pluck('job_id')->all());
        $this->assertSame(4, DB::table('chevron_jobs')->count(), 'No job was created.');
    }

    public function test_nothing_is_imported_before_the_jobs_exist(): void
    {
        DB::table('chevron_jobs')->delete();

        $this->upload(self::IMPORT_URL, $this->sampleRows())
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 0)
            ->assertJsonPath('skipped_rows.job_not_found.count', 4);

        $this->assertSame(0, DB::table('chevron_job_expenses')->count());
    }

    public function test_an_unknown_transporter_or_head_is_reported_and_never_created(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->row(self::JOB_1, '2026-01-03', 'NEW TRANSPORT', 'COVER VEN', 100),
            $this->row(self::JOB_2, '2026-01-12', 'HAQ TRANSPORT', 'NEW HEAD', 100),
            $this->row(self::JOB_2, '2026-01-13', 'HAQ TRANSPORT', 'COVER VEN', 100),
        ])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1)
            ->assertJsonPath('skipped_rows.unknown_employee.rows', [4])
            ->assertJsonPath('skipped_rows.unknown_expense_head.rows', [5]);

        $this->assertSame(2, Employee::count());
        $this->assertSame(2, DB::table('chevron_expense_heads')->count());
    }

    public function test_one_bad_row_skips_every_row_of_its_job_and_date_but_no_other_date(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row(self::JOB_1, '2026-01-03', 'NEW TRANSPORT', 'COVER VEN', 200),
            $this->row(self::JOB_1, '2026-01-03', 'SAHARA TRANSPORT', 'COVER VEN', 300),
            $this->row(self::JOB_1, '2026-01-04', 'HAQ TRANSPORT', 'COVER VEN', 400),
        ])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1)
            ->assertJsonPath('skipped_rows.unknown_employee.count', 1)
            ->assertJsonPath('skipped_rows.rows_in_skipped_bucket.count', 2)
            ->assertJsonPath('skipped_rows.rows_in_skipped_bucket.rows', [4, 6]);

        $this->assertSame(['2026-01-04'], DB::table('chevron_job_expenses')->pluck('date')->all());
    }

    public function test_a_row_with_no_usable_date_skips_the_whole_job(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row(self::JOB_1, 'not a date', 'HAQ TRANSPORT', 'COVER VEN', 200),
            $this->row(self::JOB_2, '2026-01-12', 'HAQ TRANSPORT', 'COVER VEN', 300),
        ])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 1)
            ->assertJsonPath('skipped_rows.invalid_date.count', 1)
            ->assertJsonPath('skipped_rows.rows_in_skipped_bucket.count', 1);

        $this->assertSame([$this->jobId(self::JOB_2)], DB::table('chevron_job_expenses')->pluck('job_id')->all());
    }

    public function test_each_kind_of_bad_row_is_reported_by_its_own_reason(): void
    {
        $this->upload(self::PREVIEW_URL, [
            $this->row('', '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100),
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 'abc'),
            $this->row(self::JOB_1, '2026-01-04', 'HAQ TRANSPORT', '', 100),
            $this->row(self::JOB_1, '2026-01-05', '', 'COVER VEN', 100),
        ])
            ->assertOk()
            ->assertJsonPath('summary.total_groups', 0)
            ->assertJsonPath('skipped_rows.missing_job_no.count', 1)
            ->assertJsonPath('skipped_rows.invalid_amount.count', 1)
            ->assertJsonPath('skipped_rows.missing_expense_head.count', 1)
            ->assertJsonPath('skipped_rows.missing_employee.count', 1);
    }

    public function test_the_expense_number_continues_after_the_highest_one(): void
    {
        DB::table('chevron_job_expenses')->insert([
            'expense_no' => 'EXP000119', 'branch_id' => 5, 'date' => '2026-01-01',
            'status'     => 'Draft', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->upload(self::IMPORT_URL, [$this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100)])->assertOk();

        $this->assertDatabaseHas('chevron_job_expenses', ['expense_no' => 'EXP000120', 'job_id' => $this->jobId(self::JOB_1)]);
    }

    public function test_receiptable_is_yes_only_when_the_sheet_says_yes(): void
    {
        $this->upload(self::IMPORT_URL, [
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'COVER VEN', 100, null, 'yes'),
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'DEMURAGE', 100, null, 'NO'),
            $this->row(self::JOB_1, '2026-01-03', 'HAQ TRANSPORT', 'DEMURAGE', 100, null, ''),
        ])->assertOk();

        $this->assertSame(['Yes', 'No', 'No'], DB::table('chevron_job_expense_items')->orderBy('id')->pluck('receiptable')->all());
    }

    public function test_a_workbook_without_the_statement_sheet_is_refused(): void
    {
        $this->upload(self::IMPORT_URL, $this->sampleRows(), 'Other')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Could not read the file: Sheet "Transport_Statement" was not found in the workbook.');

        $this->assertSame(0, DB::table('chevron_job_expenses')->count());
    }

    public function test_a_file_is_required(): void
    {
        $this->postJson(self::PREVIEW_URL, [])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    private function jobId(string $jobNo): int
    {
        return (int) DB::table('chevron_jobs')->where('job_no', $jobNo)->value('id');
    }
}

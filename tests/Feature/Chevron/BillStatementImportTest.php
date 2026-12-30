<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBillItem;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BillStatementImportTest extends TestCase
{
    private const IMPORT_URL = '/api/chevron/bills/import';

    private const PREVIEW_URL = '/api/chevron/bills/import/preview';

    private const CTG = 6;

    private const DK = 5;

    private const RENATA = '0102040024_RPLC_RENATA PLC._Dhaka';

    /** The 38 columns of the real workbook, A to AL. */
    private const HEADER = [
        'SL', 'Sales Person', 'Job Number', 'Working Station', 'Import/Export', 'Importer Name', 'Bill Number', 'Bill Date',
        'Bill Submission Date', 'LC Number', 'HBL/MAWB No', 'Bill Of Entry No', 'Bill Of Entry Date', 'DESCRIPTION OF GOODS:',
        'Gross Bill Amount', 'Commission ', 'Income TAX on C&F Commission', 'Less TDS', 'Less VDS', 'Advance Receive Amount',
        'Advance Receive Date', 'NET Bill Amount', 'Deduction Amount', 'Payment Amount', 'CHEQUE NO:', 'Cheque Value',
        'Payment Status', 'Payment Date', 'Collection Maturity Date', 'Receiptable Job Expense', 'Non_Receiptable Job Expense',
        'TOTAL Job Expense', 'Profit/Loss', 'Remarks', 'Advance Paid Amount', 'VAT on C&F Com.', 'VAT Return Date',
        'Income Tax on C&F Com.',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsImportUser();
        $this->createActivityLogTable();
        $this->createCompaniesTable();
        $this->createSchema();

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines']);
        DB::table('chevron_branches')->insert([
            ['id' => self::DK, 'code' => 'DK', 'name' => 'Head Office'],
            ['id' => self::CTG, 'code' => 'CTG', 'name' => 'Chittagong'],
        ]);
        $this->customer(7, '0102040024', 'RENATA PLC.');
        $this->job(10, 'CF_IMCTG-2025-000001', [
            'party_name'    => 'Somebody Else', 'customer_id' => 99, 'goods_name' => 'Job goods', 'lc_no' => 'JOB-LC', 'be_no' => 'JOB-BE',
            'pack_quantity' => 12, 'pack_unit' => 'CTN',
        ]);
    }

    public function test_the_import_saves_one_bill_for_each_bill_number_with_the_net_amount_and_no_item(): void
    {
        $file = $this->workbook(ctg: [
            $this->row('2025/0001', 'IMPORT', '2026/001447', 1000.25, [
                'Bill Date'         => '29-11-2026', 'LC Number' => 'XL-LC', 'Bill Of Entry Date' => '07.02.2026',
                'Gross Bill Amount' => 9999, 'Less TDS' => 50, 'Advance Receive Amount' => 700, 'Payment Amount' => 900, 'Remarks' => 'First part',
            ]),
            $this->row('2025/0001', 'IMPORT_C&F_Transport', '2026/001447', '=600-100.25', ['Remarks' => ExcelDate::PHPToExcel(new \DateTime('2026-01-04'))]),
        ]);

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('inserted_bills', 1)
            ->assertJsonPath('net_amount', 1500)
            ->assertJsonPath('skipped_bills', 0);

        // Saved under the ERP number of its Bill Number, with its place in the series of the job's branch.
        $bill = ChevronBill::sole();
        $this->assertSame(['001447/RPLC/CTG/2026', '2026/001447'], [$bill->bill_no, $bill->statement_bill_no]);
        $this->assertSame([1447, self::CTG, 2026, ''], [(int) $bill->bill_serial, (int) $bill->serial_branch_id, (int) $bill->bill_year, $bill->bill_suffix]);
        $this->assertSame('C&F', $bill->bill_type);
        $this->assertSame('2026-11-29', $bill->bill_date->toDateString());
        $this->assertSame([10, 'CF_IMCTG-2025-000001', self::CTG], [(int) $bill->job_id, $bill->job_no, (int) $bill->branch_id]);
        // The billed customer is the statement's, not the job's.
        $this->assertSame([7, 'RENATA PLC.', 'Address of RENATA PLC.'], [(int) $bill->customer_id, $bill->party_name, $bill->party_address]);
        foreach (['sub_total', 'total_payable', 'net_payable', 'due_amount'] as $column) {
            $this->assertEquals(1500, $bill->{$column}, $column);
        }
        foreach (['commission_amount', 'advance_amount', 'income_tax_cnf_com', 'less_customs_duty_tax'] as $column) {
            $this->assertEquals(0, $bill->{$column}, $column);
        }
        $this->assertSame(['FIXED', 'Active'], [$bill->commission_on, $bill->status]);
        // The bill reads its job: a filled field stays, the blank B/E Date took the statement's (context/plans/131).
        $this->assertSame(['JOB-LC', 'JOB-BE', 'Job goods', 'CTN'], [$bill->lc_no, $bill->be_no, $bill->goods_description, $bill->quantity_unit]);
        $this->assertSame('2026-02-07', $bill->be_date->toDateString());
        $this->assertEquals(12, $bill->quantity);
        $this->assertSame('First part; 04-01-2026', $bill->remarks);
        $this->assertSame(1, (int) $bill->created_by);
        $this->assertSame(0, ChevronBillItem::count());
    }

    public function test_the_import_fills_only_the_blank_fields_of_the_job(): void
    {
        $this->job(11, 'CF_IMCTG-2025-000002', ['party_name' => 'RENATA PLC.', 'customer_id' => 7, 'be_no' => 'JOB-BE']);
        $file = $this->workbook(ctg: [$this->row('2025/0002', 'IMPORT', '2026/001448', 500, [
            'LC Number'          => 'XL-LC', 'HBL/MAWB No' => 'XL-BL', 'Bill Of Entry No' => 'XL-BE',
            'Bill Of Entry Date' => '07.02.2026', 'DESCRIPTION OF GOODS:' => 'XL goods',
        ])]);

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('inserted_bills', 1);

        $job = ChevronJob::findOrFail(11);
        $this->assertSame(['XL-LC', 'XL-BL', 'JOB-BE', 'XL goods'], [$job->lc_no, $job->bl_no, $job->be_no, $job->goods_name]);
        $this->assertSame('2026-02-07', $job->be_date->toDateString());
        $this->assertSame('XL-LC', ChevronBill::sole()->lc_no);
    }

    public function test_statement_job_numbers_find_the_erp_jobs_of_every_sheet(): void
    {
        $this->job(11, 'CF_EXCTG-2026-800001');
        $this->job(12, 'CF_IMDHK-2026-100001');
        $this->job(13, 'CF_EXDHK-2026-110001');
        $this->job(14, 'TR_IMCTG-2026-200001');
        $this->job(15, 'CF_IMCTG-2025-000001_PJ1');

        $file = $this->workbook(
            ctg: [
                $this->row('2026/8001', 'EXPORT', 'B-11', 100),
                $this->row('2025/0001-PJ1', 'IMPORT_Partial-B', 'B-15', 100),
            ],
            dk: [
                $this->row('2026/100001', 'IMPORT', 'B-12', 100),
                $this->row('2026/110001', 'EXPORT', 'B-13', 100),
            ],
            transport: [$this->row('2026/200001', 'IMPORT_Other_Transport', 'B-14', 100)],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('inserted_bills', 5);

        $saved = ChevronBill::orderBy('bill_no')->get()
            ->mapWithKeys(fn (ChevronBill $bill) => [$bill->bill_no => [(int) $bill->job_id, (int) $bill->branch_id, $bill->bill_type]])
            ->all();

        $this->assertSame([
            'B-11' => [11, self::CTG, 'C&F'],
            'B-12' => [12, self::DK, 'C&F'],
            'B-13' => [13, self::DK, 'C&F'],
            'B-14' => [14, self::CTG, 'Transport'],
            'B-15' => [15, self::CTG, 'C&F'],
        ], $saved);
    }

    public function test_preview_reports_every_skip_and_writes_nothing(): void
    {
        $this->job(20, 'CF_IMCTG-2025-000002');
        ChevronBill::create(['bill_no' => '0001/RPL/CTG/2026', 'bill_serial' => 1, 'job_id' => 20, 'job_no' => 'CF_IMCTG-2025-000002']);
        ChevronBill::create(['bill_no' => '2026/000009']);

        $file = $this->workbook(ctg: [
            $this->row('2025/0001', 'IMPORT', 'GOOD', 100),
            $this->row('2025/0001', 'IMPORT', '2026/000009', 100),
            $this->row('2025/0001', 'IMPORT', 'ZERO', 0),
            $this->row('2025/0001', 'IMPORT', 'MINUS', 100),
            $this->row('2025/0001', 'IMPORT', 'MINUS', -150),
            $this->row('2025/0001', 'IMPORT', 'BROKEN', '#REF!'),
            $this->row('2025/0001', 'IMPORT', 'NO-DATE', 100, ['Bill Date' => 'N/A']),
            $this->row('2025/9999', 'IMPORT', 'NO-JOB', 100),
            // A partial job that is not in the ERP is never put on its parent job.
            $this->row('2025/0001_PJ', 'IMPORT_Partial-B', 'NO-PARTIAL', 100),
            $this->row('2025/0001', 'IMPORT', 'NO-CUSTOMER', 100, ['Importer Name' => '0102049999_X_RENATA PLC._Dhaka']),
            $this->row('2025/0002', 'IMPORT', 'BILLED', 100),
            // A job not billed yet and the totals under the table have no bill number.
            $this->row('2025/0001', 'IMPORT', '', 500),
            $this->row('', '', '', 123456),
        ]);

        $response = $this->postJson(self::PREVIEW_URL, ['file' => $file])->assertOk();

        $response->assertJsonPath('summary.total_rows', 11)
            ->assertJsonPath('summary.total_bills', 10)
            ->assertJsonPath('summary.bills_to_insert', 2)
            ->assertJsonPath('summary.net_amount', 100)
            ->assertJsonPath('summary.sheets.CTG', ['bills' => 10, 'to_insert' => 2])
            ->assertJsonPath('summary.sheets.DK', ['bills' => 0, 'to_insert' => 0])
            ->assertJsonPath('preview.0.bill_no', 'GOOD')
            ->assertJsonPath('preview.0.job_no', 'CF_IMCTG-2025-000001')
            ->assertJsonPath('preview.0.party_name', 'RENATA PLC.')
            ->assertJsonPath('preview.0.row', 6);

        $this->assertEqualsCanonicalizing(
            ['bill_exists' => 1, 'net_negative' => 1, 'invalid_amount' => 1, 'no_bill_date' => 1, 'job_not_found' => 2, 'customer_not_found' => 1, 'job_billed_in_erp' => 1],
            array_map(fn (array $skip) => $skip['count'], $response->json('skipped_rows'))
        );
        $this->assertSame(['CTG!7'], $response->json('skipped_rows.bill_exists.rows'));
        $this->assertSame(2, ChevronBill::count());
        $this->assertSame(0, Activity::count());
    }

    public function test_a_bill_with_a_net_amount_of_zero_is_saved_at_zero(): void
    {
        $file = $this->workbook(ctg: [$this->row('2025/0001', 'IMPORT', 'ZERO', 0, ['Gross Bill Amount' => 5000, 'Advance Receive Amount' => 5000])]);

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('inserted_bills', 1);

        $bill = ChevronBill::sole();
        foreach (['sub_total', 'total_payable', 'net_payable', 'due_amount', 'advance_amount'] as $column) {
            $this->assertEquals(0, $bill->{$column}, $column);
        }
        $this->assertSame(0, ChevronBillItem::count());
    }

    public function test_uploading_the_same_file_again_adds_and_changes_nothing(): void
    {
        $file = fn () => $this->workbook(ctg: [$this->row('2025/0001', 'IMPORT', '2026/001447', 1000)]);
        $this->postJson(self::IMPORT_URL, ['file' => $file()])->assertOk()->assertJsonPath('inserted_bills', 1);
        ChevronBill::sole()->update(['remarks' => 'edited in the ERP']);

        $this->postJson(self::IMPORT_URL, ['file' => $file()])
            ->assertOk()
            ->assertJsonPath('inserted_bills', 0)
            ->assertJsonPath('skipped_rows.bill_exists.count', 1);

        $this->assertSame('edited in the ERP', ChevronBill::sole()->remarks);
    }

    public function test_the_number_takes_the_branch_of_the_job_and_reads_the_offsets_and_suffixes_of_the_statement(): void
    {
        $this->job(12, 'CF_IMDHK-2026-100001');

        $file = $this->workbook(
            ctg: [$this->row('2025/0001', 'IMPORT', '2026/000501_PB', 100), $this->row('2025/0001', 'IMPORT', '2026/200044', 100)],
            dk: [$this->row('2026/100001', 'IMPORT', '2026/100235', 100)],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('inserted_bills', 3);

        $this->assertSame(
            ['000501_PB/RPLC/CTG/2026', '200044/RPLC/CTG/2026', '100235/RPLC/DK/2026'],
            ChevronBill::orderBy('id')->pluck('bill_no')->all(),
        );
        // A second upload adds nothing, although the bills have other numbers now.
        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('inserted_bills', 0)
            ->assertJsonPath('skipped_rows.bill_exists.count', 3);
    }

    public function test_a_serial_that_another_bill_of_the_series_has_is_skipped(): void
    {
        ChevronBill::create(['bill_no' => '1447/X/CTG/2026', 'bill_serial' => 1447, 'serial_branch_id' => self::CTG, 'bill_year' => 2026, 'bill_suffix' => '']);

        $file = $this->workbook(ctg: [
            $this->row('2025/0001', 'IMPORT', '2026/001447', 100),
            $this->row('2025/0001', 'IMPORT', '2026/001500', 100),
            // The same serial of the same branch as the row above.
            $this->row('2025/0001', 'IMPORT', '2026/101500', 100),
            // A new year does not restart the series, so the serial of 2026 is still taken.
            $this->row('2025/0001', 'IMPORT', '2027/001447', 100),
        ]);

        $this->postJson(self::PREVIEW_URL, ['file' => $file])->assertOk()->assertJsonPath('summary.bills_to_insert', 1);
        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('inserted_bills', 1)
            ->assertJsonPath('skipped_rows.serial_taken.count', 3);
        $this->assertSame(2, ChevronBill::count());
    }

    public function test_an_import_is_written_once_to_the_activity_log(): void
    {
        $file = $this->workbook(ctg: [$this->row('2025/0001', 'IMPORT', 'A', 100), $this->row('2025/0001', 'IMPORT', 'B', 200)]);

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk();

        $activity = Activity::sole();
        $this->assertSame(['chevron_bill', 'IMPORT', 'Imported: bill statement'], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame(2, $activity->properties['attributes']['inserted_bills']);
    }

    public function test_a_workbook_without_one_of_the_sheets_is_refused(): void
    {
        foreach ([self::PREVIEW_URL, self::IMPORT_URL] as $url) {
            $this->postJson($url, ['file' => $this->workbook(without: 'DK')])
                ->assertStatus(422)
                ->assertJsonPath('message', 'Could not read the file: Sheet "DK" was not found in the workbook.');
        }
    }

    /**
     * @param  array<string, mixed>  $cells  other columns by their header
     * @return array<int, mixed>
     */
    private function row(string $jobNo, string $type, string $billNo, float|int|string $net, array $cells = []): array
    {
        $cells += [
            'Job Number'      => $jobNo, 'Import/Export' => $type, 'Importer Name' => $jobNo === '' ? null : self::RENATA,
            'Bill Number'     => $billNo, 'Bill Date' => $jobNo === '' ? null : ExcelDate::PHPToExcel(new \DateTime('2026-11-20')),
            'NET Bill Amount' => $net,
        ];

        return array_map(fn (string $header) => $cells[$header] ?? null, self::HEADER);
    }

    /**
     * Mirrors the real workbook: three sheets to read and one that is not, the header on row 5.
     *
     * @param  array<int, array<int, mixed>>  $ctg
     * @param  array<int, array<int, mixed>>  $dk
     * @param  array<int, array<int, mixed>>  $transport
     */
    private function workbook(array $ctg = [], array $dk = [], array $transport = [], ?string $without = null): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Summary')->setCellValue('A1', 'Not read');

        foreach (['CTG' => $ctg, 'DK' => $dk, 'Other_Transport' => $transport] as $title => $rows) {
            if ($title === $without) {
                continue;
            }

            $sheet = $spreadsheet->createSheet()->setTitle($title);
            $sheet->setCellValue('A1', 'CNF Statement');
            $sheet->fromArray([self::HEADER], null, 'A5');
            $sheet->fromArray($rows, null, 'A6', true);
        }

        $path = tempnam(sys_get_temp_dir(), 'cnf').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'CNF Statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function customer(int $id, string $code, string $name): void
    {
        (new ChevronCustomer)->forceFill(['id' => $id, 'name' => $name, 'address' => 'Address of '.$name, 'prefix' => 'RPLC'])->save();
        DB::table('acc_accounts')->insert(['id' => $id, 'code' => $code]);
        DB::table('acc_party_ledgers')->insert(['company_id' => 1, 'party_type' => 'customer', 'party_id' => $id, 'role' => 'receivable', 'account_id' => $id]);
    }

    public function test_a_statement_row_reaches_a_job_whose_number_was_changed(): void
    {
        DB::table('chevron_jobs')->where('id', 10)->update(['job_no' => 'CF_IMCTG-2025-000009']);
        DB::table('chevron_job_number_changes')->insert(['job_id' => 10, 'old_job_no' => 'CF_IMCTG-2025-000001']);
        $file = $this->workbook(ctg: [$this->row('2025/0001', 'IMPORT', '2026/001447', 100)]);

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('inserted_bills', 1);

        $this->assertSame(10, (int) ChevronBill::sole()->job_id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(int $id, string $jobNo, array $attributes = []): void
    {
        ChevronJob::forceCreate(['id' => $id, 'job_no' => $jobNo, 'branch_id' => str_contains($jobNo, 'DHK') ? self::DK : self::CTG] + $attributes);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_job_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
        });
        DB::table('chevron_job_types')->insert([['id' => 1, 'name' => 'Import', 'code' => 'IM'], ['id' => 2, 'name' => 'Export', 'code' => 'EX']]);
        Schema::create('chevron_job_type_series', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_type_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('job_prefix', 2)->default('00');
            $table->string('bill_prefix', 2)->default('00');
            $table->timestamps();
        });
        DB::table('chevron_job_type_series')->insert(['job_type_id' => 1, 'branch_id' => self::DK, 'bill_prefix' => '10']);

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('name');
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('prefix', 20)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('acc_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
        });

        Schema::create('acc_party_ledgers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('party_type');
            $table->unsignedBigInteger('party_id');
            $table->string('role');
            $table->unsignedBigInteger('account_id');
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->unique();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_type_id')->nullable();

            foreach ([
                'job_category', 'party_name', 'party_address', 'goods_name', 'mate_code', 'po_no', 'pack_quantity', 'pack_unit', 'gross_weight',
                'gross_weight_unit', 'lc_no', 'lca_no', 'be_no', 'be_date', 'invoice_no', 'hbi_hawb_no', 'invoice_date', 'bl_no',
                'mbl_mawb_no', 'bl_date', 'delivery_date', 'assessable_value', 'invoice_value_1', 'invoice_value_2',
                'currency_type', 'currency_rate',
            ] as $column) {
                $table->string($column)->nullable();
            }

            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->unique();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->string('statement_bill_no')->nullable();
            $table->unsignedBigInteger('serial_branch_id')->nullable();
            $table->unsignedSmallInteger('bill_year')->nullable();
            $table->string('bill_suffix', 8)->default('');

            foreach ([
                'bill_type', 'bill_date', 'remarks', 'sub_total', 'commission_on', 'commission_amount', 'total_payable',
                'less_customs_duty_tax', 'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount', 'status',
            ] as $column) {
                $table->text($column)->nullable();
            }

            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
        });
    }
}

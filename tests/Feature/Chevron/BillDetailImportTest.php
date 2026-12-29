<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronMoneyReceipt;
use App\Services\Chevron\BillDetails\BillDetailWorkbookWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class BillDetailImportTest extends TestCase
{
    use CreatesFundsTable;

    private const IMPORT_URL = '/api/chevron/bill-details/import';

    private const PREVIEW_URL = '/api/chevron/bill-details/import/preview';

    /** The bill belongs to job 75 of Odessa, see jobsAndCustomers(). */
    private const OF_ODESSA = ['customer_id' => 1, 'branch_id' => 1, 'job_id' => 5, 'bill_date' => '2026-03-10'];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bill-detail-import-'.uniqid();
        mkdir($this->folder, 0775, true);

        $this->actingAsImportUser();
        $this->createActivityLogTable();
        $this->createCompaniesTable();
        $this->createSchema();

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines']);
        DB::table('chevron_expense_categories')->insert([
            ['id' => 1, 'name' => 'PORT & JETTY', 'is_bill' => 1, 'is_job' => 1, 'is_active' => 1],
            ['id' => 2, 'name' => 'JOB ONLY GROUP', 'is_bill' => 0, 'is_job' => 1, 'is_active' => 1],
        ]);
        DB::table('chevron_expense_heads')->insert([
            ['id' => 1, 'name' => 'WELFARE FUND', 'expense_category_id' => 1, 'is_bill' => 1, 'is_job' => 1, 'type' => 'External', 'is_active' => 1],
            ['id' => 2, 'name' => 'Lift Off Charge', 'expense_category_id' => 2, 'is_bill' => 0, 'is_job' => 1, 'type' => 'External', 'is_active' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_the_preview_says_what_would_happen_and_writes_nothing(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 1100, self::OF_ODESSA);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1500, advance: 200, net: 1100, deduction: 200),
                $this->bill('2026/000702', 'NO_DB_BILL', 5, 0, 5),
            ],
            [
                ['2026/000700', 1, 'Welfare fund', 'welfare', 600],
                ['2026/000700', 2, 'Port charge', 'port', 400],
                ['2026/000701', 1, 'Lift off charge', 'lift', 1000],
                ['2026/000701', 2, 'Port charge', 'port', 500],
            ],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY'], ['port', 'PORT CHARGE', 'PORT & JETTY'], ['lift', 'LIFT OFF CHARGE', 'JOB ONLY GROUP']],
        );

        $response = $this->postJson(self::PREVIEW_URL, ['file' => $file])->assertOk();

        $response
            ->assertJsonPath('summary.bills_in_workbook', 3)
            ->assertJsonPath('summary.ready', 2)
            ->assertJsonPath('summary.to_fill', 2)
            ->assertJsonPath('summary.lines_to_save', 4)
            ->assertJsonPath('summary.lines_total', 2500)
            ->assertJsonPath('summary.deduction_total', 300)
            ->assertJsonPath('summary.receipts_to_create', 1)
            ->assertJsonPath('summary.receipts_total', 200)
            ->assertJsonPath('preview.1.advance_type', 'ADVANCE')
            ->assertJsonPath('summary.not_ready.NO_DB_BILL', 1)
            ->assertJsonPath('heads_to_enable', 1)
            ->assertJsonCount(1, 'heads_to_create')
            ->assertJsonPath('heads_to_create_total', 1)
            ->assertJsonPath('categories_to_create', 0)
            ->assertJsonPath('heads_to_create.0.head', 'PORT CHARGE')
            ->assertJsonPath('failed', []);

        $this->assertSame([0, 0], [DB::table('chevron_bill_items')->count(), DB::table('chevron_money_receipts')->count()]);
        $this->assertSame(2, DB::table('chevron_expense_heads')->count());
        $this->assertEquals(900, DB::table('chevron_bills')->where('id', 1)->value('net_payable'));
        $this->assertSame(0, Activity::query()->count());
    }

    public function test_the_import_creates_the_heads_first_and_fills_the_bills_so_the_saved_amount_does_not_change(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 1100, self::OF_ODESSA);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1500, advance: 200, net: 1100, deduction: 200),
            ],
            [
                ['2026/000700', 1, 'Welfare fund', 'welfare', 600],
                ['2026/000700', 2, 'Port charge', 'port', 400],
                ['2026/000701', 1, 'Lift off charge', 'lift', 1000],
                ['2026/000701', 2, 'Brand new charge', 'new', 500],
            ],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY'], ['port', 'port   charge', 'PORT & JETTY'], ['lift', 'LIFT OFF CHARGE', 'JOB ONLY GROUP'], ['new', 'BRAND NEW CHARGE', 'A NEW CATEGORY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 2)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('heads_created', 2)
            ->assertJsonPath('categories_created', 1)
            ->assertJsonPath('heads_enabled', 1)
            ->assertJsonPath('failed', [])
            ->assertJsonPath('skipped', []);

        $first = DB::table('chevron_bills')->where('id', 1)->first();
        $this->assertEquals(1000, $first->sub_total);
        $this->assertEquals(1000, $first->total_payable);
        $this->assertEquals(0, $first->less_customs_duty_tax);
        $this->assertEquals(100, $first->income_tax_cnf_com);
        $this->assertEquals(900, $first->net_payable);
        $this->assertEquals(900, $first->due_amount);
        $this->assertEquals(0, $first->advance_amount);
        $this->assertSame(1, (int) $first->updated_by);

        $second = DB::table('chevron_bills')->where('id', 2)->first();
        $this->assertEquals(1500, $second->sub_total);
        $this->assertEquals(1500, $second->total_payable);
        $this->assertEquals(0, $second->less_customs_duty_tax);
        $this->assertEquals(200, $second->income_tax_cnf_com);
        $this->assertEquals(1300, $second->net_payable);
        $this->assertEquals(200, $second->advance_amount);
        $this->assertEquals(1100, $second->due_amount, 'The amount due is still the statement amount.');
        $this->assertSame(['Active', 'Submitted'], [$first->status, $second->status]);
        $this->assertEquals($second->net_payable, $second->total_payable - $second->less_customs_duty_tax - $second->income_tax_cnf_com);

        $this->assertSame(4, DB::table('chevron_bill_items')->count());
        $this->assertEquals(1000, DB::table('chevron_bill_items')->where('bill_id', 2)->where('note', 'Lift off charge')->value('amount'));

        $port = DB::table('chevron_expense_heads')->where('name', 'port charge')->first();
        $this->assertNotNull($port);
        $this->assertSame(1, (int) $port->is_bill);
        $this->assertSame(0, (int) $port->is_job);
        $this->assertSame('External', $port->type);
        $this->assertSame(1, (int) $port->expense_category_id);

        $category = DB::table('chevron_expense_categories')->where('name', 'A NEW CATEGORY')->first();
        $this->assertNotNull($category);
        $this->assertSame(1, (int) $category->is_bill);
        $brand = DB::table('chevron_expense_heads')->where('name', 'BRAND NEW CHARGE')->first();
        $this->assertSame((int) $category->id, (int) $brand->expense_category_id);

        $lift = DB::table('chevron_expense_heads')->where('id', 2)->first();
        $this->assertSame(1, (int) $lift->is_bill, 'A job-only head used by a bill becomes a bill head.');
        $this->assertSame(2, (int) $lift->expense_category_id);
        $this->assertSame(2, (int) DB::table('chevron_bill_items')->where('note', 'Lift off charge')->value('expense_category_id'));
        $this->assertSame(2, (int) DB::table('chevron_bill_items')->where('note', 'Lift off charge')->value('expense_head_id'));

        $this->assertSame(1, Activity::query()->count());
    }

    public function test_a_paisa_lost_by_rounding_the_lines_goes_to_the_biggest_line_and_the_saved_amount_stays(): void
    {
        $this->statementBill(1, '2026/000191', 89340.19);
        $this->statementBill(2, '2026/001992', 167463.71);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000191', lines: 89340.18, advance: 0, net: 89340.19, deduction: -0.01),
                $this->readyBill('2026/001992', lines: 167463.70, advance: 0, net: 167463.71, deduction: -0.01),
            ],
            [
                ['2026/000191', 1, 'Welfare fund', 'welfare', 340.18], ['2026/000191', 2, 'Port charge', 'port', 89000],
                ['2026/001992', 1, 'Welfare fund', 'welfare', 167463.70],
            ],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY'], ['port', 'PORT CHARGE', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('bills_filled', 2)->assertJsonPath('failed', []);

        foreach ([1 => 89340.19, 2 => 167463.71] as $id => $amount) {
            $bill = DB::table('chevron_bills')->where('id', $id)->first();
            $this->assertEquals([$amount, $amount, 0, $amount, $amount], [$bill->sub_total, $bill->total_payable, $bill->income_tax_cnf_com, $bill->net_payable, $bill->due_amount]);
            $this->assertEqualsWithDelta($amount, DB::table('chevron_bill_items')->where('bill_id', $id)->sum('amount'), 0.001);
        }
        $this->assertEquals([340.18, 89000.01], DB::table('chevron_bill_items')->where('bill_id', 1)->orderBy('id')->pluck('amount')->all());
    }

    public function test_uploading_the_same_workbook_again_changes_nothing(): void
    {
        $this->statementBill(1, '2026/000700', 900);

        $path = $this->workbookPath(
            [$this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 600], ['2026/000700', 2, 'Brand new charge', 'new', 400]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY'], ['new', 'BRAND NEW CHARGE', 'A NEW CATEGORY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])->assertOk()->assertJsonPath('bills_filled', 1);

        $counts = [DB::table('chevron_bill_items')->count(), DB::table('chevron_expense_heads')->count(), DB::table('chevron_expense_categories')->count()];

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonPath('heads_created', 0)
            ->assertJsonPath('categories_created', 0)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('skipped.0.reason', 'details_exist')
            ->assertJsonPath('skipped.0.count', 1)
            ->assertJsonPath('failed', []);

        $this->assertSame($counts, [DB::table('chevron_bill_items')->count(), DB::table('chevron_expense_heads')->count(), DB::table('chevron_expense_categories')->count()]);
        $this->assertEquals(900, DB::table('chevron_bills')->where('id', 1)->value('net_payable'));
    }

    public function test_a_failed_bill_is_listed_and_the_next_upload_finishes_it(): void
    {
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 1100);

        $heads = [['welfare', 'WELFARE FUND', 'PORT & JETTY']];

        $first = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1499, advance: 0, net: 1100, deduction: 399),
            ],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000701', 1, 'Welfare fund', 'welfare', 1500]],
            $heads,
        );

        $this->postJson(self::IMPORT_URL, ['file' => $first])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonCount(1, 'failed')
            ->assertJsonPath('failed.0.bill_no', '2026/000701')
            ->assertJsonPath('failed.0.reason', 'lines_mismatch')
            ->assertJsonPath('failed.0.row', 3)
            ->assertJsonPath('message', '1 bill(s) filled, 0 new bill(s) created, 0 advance receipt(s) created. Finished: nothing is left to save from this file. 1 bill(s) need a correction first and were left out (1 lines differ from their total): see "failed".');

        $this->assertSame(0, DB::table('chevron_bill_items')->where('bill_id', 2)->count());
        $this->assertEquals(1100, DB::table('chevron_bills')->where('id', 2)->value('net_payable'));
        $this->assertEquals(0, DB::table('chevron_bills')->where('id', 2)->value('income_tax_cnf_com'));

        $fixed = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1500, advance: 0, net: 1100, deduction: 400),
            ],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000701', 1, 'Welfare fund', 'welfare', 1500]],
            $heads,
        );

        $this->postJson(self::IMPORT_URL, ['file' => $fixed])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('skipped.0.reason', 'details_exist')
            ->assertJsonPath('failed', []);

        $this->assertSame(2, DB::table('chevron_bill_items')->count());
        $this->assertEquals(400, DB::table('chevron_bills')->where('id', 2)->value('income_tax_cnf_com'));
        $this->assertEquals(1100, DB::table('chevron_bills')->where('id', 2)->value('net_payable'));
    }

    public function test_a_bill_with_a_posted_voucher_is_skipped_and_a_cancelled_voucher_is_not(): void
    {
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 900);
        DB::table('acc_vouchers')->insert([
            ['source_type' => 'chevron.bill', 'source_id' => 1, 'status' => 'posted'],
            ['source_type' => 'chevron.bill', 'source_id' => 2, 'status' => 'cancelled'],
        ]);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1000, advance: 0, net: 900, deduction: 100),
            ],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000701', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('skipped.0.reason', 'posted')
            ->assertJsonPath('skipped.0.sample.0', '2026/000700')
            ->assertJsonPath('failed', []);

        $this->assertSame(0, DB::table('chevron_bill_items')->where('bill_id', 1)->count());
        $this->assertSame(1, DB::table('chevron_bill_items')->where('bill_id', 2)->count());
    }

    public function test_a_head_with_no_category_that_the_database_lacks_fails_its_bill_and_creates_nothing(): void
    {
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 900);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1000, advance: 0, net: 900, deduction: 100),
            ],
            [['2026/000700', 1, 'Mystery', 'mystery', 1000], ['2026/000701', 1, 'Welfare fund', 'welfare', 1000]],
            [['mystery', 'MYSTERY CHARGE', ''], ['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('heads_created', 0)
            ->assertJsonPath('failed.0.bill_no', '2026/000700')
            ->assertJsonPath('failed.0.reason', 'head_missing');

        $this->assertSame(0, DB::table('chevron_expense_heads')->where('name', 'MYSTERY CHARGE')->count());
        $this->assertSame(0, DB::table('chevron_bill_items')->where('bill_id', 1)->count());
    }

    public function test_each_check_names_the_reason_and_leaves_the_bill_alone(): void
    {
        $this->statementBill(1, '2026/000700', 900);
        $this->statementBill(2, '2026/000701', 900);
        $this->statementBill(3, '2026/000702', 900);
        $this->statementBill(4, '2026/000703', 900, ['advance_amount' => 50]);
        $this->statementBill(5, '2026/000704', 900, ['bill_type' => 'Transport']);
        $this->statementBill(6, '2026/000705', 900);
        $this->statementBill(7, '2026/000706', 0);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000701', lines: 1000, advance: 0, net: 900, deduction: 120),
                $this->readyBill('2026/000702', lines: 800, advance: 0, net: 900, deduction: -100),
                $this->readyBill('2026/000703', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000704', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000705', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000799', lines: 1000, advance: 0, net: 900, deduction: 100),
                array_merge($this->readyBill('2026/000706', lines: 1000, advance: 1000, net: 0, deduction: 0), ['statement_net' => null, 'deduction' => null]),
            ],
            [
                ['2026/000706', 1, 'Welfare fund', 'welfare', 1000],
                ['2026/000700', 1, 'Welfare fund', 'welfare', 950],
                ['2026/000701', 1, 'Welfare fund', 'welfare', 1000],
                ['2026/000702', 1, 'Welfare fund', 'welfare', 800],
                ['2026/000703', 1, 'Welfare fund', 'welfare', 1000],
                ['2026/000704', 1, 'Welfare fund', 'welfare', 1000],
                ['2026/000799', 1, 'Welfare fund', 'welfare', 1000],
            ],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $reasons = collect($this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('bills_filled', 4)->json('failed'))
            ->pluck('reason', 'bill_no')
            ->all();

        $this->assertSame([
            '2026/000700' => 'lines_mismatch',
            '2026/000704' => 'type_mismatch',
            '2026/000705' => 'no_lines',
            '2026/000799' => 'not_found',
        ], $reasons);

        $this->assertSame(4, DB::table('chevron_bill_items')->count());
        // 701 takes the deduction from the database. 702 (lines below the amount) and 703 (an advance entered since)
        // get their lines only: no saved amount moves.
        $this->assertEquals([100, 0, 0, 0], DB::table('chevron_bills')->whereIn('id', [2, 3, 4, 7])->orderBy('id')->pluck('income_tax_cnf_com')->all());
        $this->assertEquals([900, 900, 900, 0], DB::table('chevron_bills')->whereIn('id', [2, 3, 4, 7])->orderBy('id')->pluck('net_payable')->all());
    }

    public function test_a_bill_listed_twice_as_ready_is_left_for_a_person(): void
    {
        $this->statementBill(1, '2026/000700', 900);

        $file = $this->workbook(
            [
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
                $this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100),
            ],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonCount(2, 'failed')
            ->assertJsonPath('failed.0.reason', 'duplicate_in_workbook');

        $this->assertSame(0, DB::table('chevron_bill_items')->count());
    }

    public function test_a_rounded_bill_gets_its_lines_and_keeps_its_amounts(): void
    {
        $this->statementBill(1, '2026/000700', 950);
        DB::table('chevron_bills')->where('id', 1)->update(['round_off' => 0.33]);

        $file = $this->workbook(
            [$this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])->assertOk()->assertJsonPath('failed', []);

        $this->assertSame(1, DB::table('chevron_bill_items')->where('bill_id', 1)->count());
        $this->assertEquals(950, DB::table('chevron_bills')->where('id', 1)->value('net_payable'));
        $this->assertEquals(0, DB::table('chevron_bills')->where('id', 1)->value('income_tax_cnf_com'));
    }

    public function test_a_bill_whose_amount_differs_from_the_workbook_keeps_the_amount_of_the_database(): void
    {
        $this->statementBill(1, '2026/000700', 950);

        $file = $this->workbook(
            [$this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('failed', []);

        $this->assertEquals(950, DB::table('chevron_bills')->where('id', 1)->value('net_payable'));
        $this->assertEquals(50, DB::table('chevron_bills')->where('id', 1)->value('income_tax_cnf_com'));
    }

    public function test_one_call_fills_at_most_500_bills_and_says_how_many_remain(): void
    {
        $bills = [];
        $items = [];
        $rows = [];
        for ($number = 1; $number <= 502; $number++) {
            $billNo = sprintf('2026/%06d', $number);
            $rows[] = ['id' => $number, 'bill_no' => $billNo, 'bill_type' => 'C&F', 'sub_total' => 90, 'total_payable' => 90, 'net_payable' => 90, 'due_amount' => 90];
            $bills[] = $this->readyBill($billNo, lines: 100, advance: 0, net: 90, deduction: 10);
            $items[] = [$billNo, 1, 'Welfare fund', 'welfare', 100];
        }
        DB::table('chevron_bills')->insert($rows);

        $path = $this->workbookPath($bills, $items, [['welfare', 'WELFARE FUND', 'PORT & JETTY']]);

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_filled', 500)
            ->assertJsonPath('remaining', 2)
            ->assertJsonPath('message', '500 bill(s) filled, 0 new bill(s) created, 0 advance receipt(s) created. Not finished yet: 2 more can be saved, upload the same file again.');

        $this->assertSame(500, DB::table('chevron_bill_items')->count());

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_filled', 2)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('skipped.0.count', 500);

        $this->assertSame(502, DB::table('chevron_bill_items')->count());
    }

    public function test_a_new_bill_number_starts_with_the_prefix_of_its_job_type_and_is_not_repeated(): void
    {
        $this->jobsAndCustomers();
        DB::table('chevron_job_type_series')->insert(['job_type_id' => 1, 'branch_id' => 1, 'bill_prefix' => '10']);
        DB::table('chevron_jobs')->where('id', 5)->update(['branch_id' => 1]);
        $path = $this->workbookPath(
            [],
            [['2026/000800', 1, 'Port charge', 'port', 400]],
            [['port', 'PORT CHARGE', 'PORT & JETTY']],
            [$this->newBill('2026/000800', ['lines_total' => 400])],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])->assertOk()->assertJsonPath('bills_created', 1);

        $bill = DB::table('chevron_bills')->first();
        $this->assertSame(['100800/ODF/CTG/2026', 100800, '2026/000800'], [$bill->bill_no, (int) $bill->bill_serial, $bill->statement_bill_no]);

        // Another paper number that would be written the same way is refused.
        $path = $this->workbookPath(
            [],
            [['2026/800', 1, 'Port charge', 'port', 900]],
            [['port', 'PORT CHARGE', 'PORT & JETTY']],
            [$this->newBill('2026/800', ['lines_total' => 900])],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])->assertOk()->assertJsonPath('bills_created', 0);
        $this->assertSame(1, DB::table('chevron_bills')->count());
    }

    public function test_a_new_bill_is_created_with_its_job_customer_lines_and_amounts(): void
    {
        $this->jobsAndCustomers();
        $path = $this->workbookPath(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 600], ['2026/000800', 2, 'Port charge', 'port', 400]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY'], ['port', 'PORT CHARGE', 'PORT & JETTY']],
            [$this->newBill('2026/000800', ['advance' => 300, 'be_no' => 'C-999', 'lc_no' => ''])],
        );

        $this->postJson(self::PREVIEW_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('summary.new_bills', 1)
            ->assertJsonPath('summary.to_create', 1)
            ->assertJsonPath('summary.new_lines_to_save', 2)
            ->assertJsonPath('summary.new_net_total', 700)
            ->assertJsonPath('summary.to_fill', 0)
            ->assertJsonPath('heads_to_create_total', 1)
            ->assertJsonPath('preview_new.0.job_no', 'CF_IMCTG-2026-000075');
        $this->assertSame(0, DB::table('chevron_bills')->count());

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 1)
            ->assertJsonPath('receipts_created', 1)
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonPath('heads_created', 1)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('failed', []);

        $bill = DB::table('chevron_bills')->where('statement_bill_no', '2026/000800')->first();
        $this->assertSame([5, 1, 1, 'C&F', 'Submitted', 1], [(int) $bill->job_id, (int) $bill->customer_id, (int) $bill->branch_id, $bill->bill_type, $bill->status, (int) $bill->created_by]);
        $this->assertStringStartsWith('2026-04-12', $bill->bill_date);
        $this->assertSame(
            ['000800/ODF/CTG/2026', 800, 1, 2026, ''],
            [$bill->bill_no, (int) $bill->bill_serial, (int) $bill->serial_branch_id, (int) $bill->bill_year, $bill->bill_suffix],
            'The serial of the statement number, in the series of the job branch.',
        );
        $this->assertEquals([1000, 1000, 0, 0, 1000, 300, 700], [$bill->sub_total, $bill->total_payable, $bill->less_customs_duty_tax, $bill->income_tax_cnf_com, $bill->net_payable, $bill->advance_amount, $bill->due_amount]);
        $this->assertSame(['C-999', 'LC-OF-JOB', 'YARN OF JOB'], [$bill->be_no, $bill->lc_no, $bill->goods_description], 'The file wins, the job fills what the file leaves out.');
        $this->assertEquals(1000, DB::table('chevron_bill_items')->where('bill_id', $bill->id)->sum('amount'));

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 0)
            ->assertJsonPath('skipped.0.reason', 'details_exist')
            ->assertJsonPath('failed', []);
        $this->assertSame([1, 2, 1], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->count(), DB::table('chevron_money_receipts')->count()]);
        $this->assertEquals(0, ChevronMoneyReceipt::advanceBalance(1, 1));
    }

    public function test_one_upload_fills_a_saved_bill_and_creates_a_new_one(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 900);

        $file = $this->workbook(
            [$this->readyBill('2026/000700', lines: 1000, advance: 0, net: 900, deduction: 100)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800'), $this->newBill('2026/000801', ['status' => 'NUMBER_TAKEN'])],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('bills_created', 1)
            ->assertJsonPath('summary.new_not_ready.NUMBER_TAKEN', 1)
            ->assertJsonPath('failed', []);

        $this->assertSame(['000800/ODF/CTG/2026', '2026/000700'], DB::table('chevron_bills')->orderBy('bill_no')->pluck('bill_no')->all());
    }

    public function test_each_new_bill_check_names_its_reason_and_creates_nothing(): void
    {
        $this->jobsAndCustomers();
        DB::table('chevron_jobs')->insert([
            ['id' => 8, 'job_no' => 'CF_IMCTG-2026-000078', 'customer_id' => 1],
            ['id' => 9, 'job_no' => 'CF_IMCTG-2026-000079', 'customer_id' => 1],
        ]);
        $this->statementBill(1, '2026/000500', 1000, ['job_id' => 8]);
        $this->statementBill(2, '2026/000501', 5, ['job_id' => 9, 'bill_serial' => 501]);

        $changes = [
            '2026/000801' => ['bill_type' => 'Other', 'reason' => 'type_unknown'],
            '2026/000802' => ['reason' => 'no_lines'],
            '2026/000803' => ['lines_total' => 999, 'reason' => 'lines_mismatch'],
            '2026/000804' => ['advance' => 1500, 'advance_type' => 'DUTY', 'reason' => 'net_negative'],
            '2026/000805' => ['bill_date' => '', 'reason' => 'no_bill_date'],
            '2026/000806' => ['bill_date' => '2024-12-30', 'reason' => 'bill_date_odd'],
            '2026/000807' => ['customer' => '', 'reason' => 'customer_not_found'],
            '2026/000808' => ['branch' => 'XX', 'reason' => 'branch_not_found'],
            '2026/000809' => ['job_in_file' => '50/2026', 'reason' => 'job_not_found'],
            '2026/000810' => ['job_in_file' => '76/2026', 'reason' => 'job_other_customer'],
            '2026/000811' => ['job_in_file' => '78/2026', 'lines_total' => 500, 'reason' => 'job_has_same_type'],
            '2026/000812' => ['job_in_file' => '79/2026', 'reason' => 'job_billed_in_erp'],
            '2026/000813' => ['job_in_file' => '95/2026', 'be_no' => 'C-1', 'reason' => 'job_conflict'],
            '2026/000814' => ['job_in_file' => '95/2026', 'be_no' => 'C-2', 'reason' => 'job_conflict'],
        ];

        $bills = [];
        $items = [];
        foreach ($changes as $billNo => $change) {
            $bills[] = $this->newBill($billNo, $change);
            if ($change['reason'] !== 'no_lines') {
                $items[] = [$billNo, 1, 'Welfare fund', 'welfare', $change['reason'] === 'job_has_same_type' ? 500 : 1000];
            }
        }

        $response = $this->postJson(self::IMPORT_URL, ['file' => $this->workbook([], $items, [['welfare', 'WELFARE FUND', 'PORT & JETTY']], $bills)])
            ->assertOk()
            ->assertJsonPath('bills_created', 0);

        $this->assertSame(array_map(fn (array $change) => $change['reason'], $changes), collect($response->json('failed'))->pluck('reason', 'bill_no')->all());
        $this->assertSame([2, 0], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->count()]);
    }

    public function test_the_job_picks_the_customer_when_two_records_have_the_same_name(): void
    {
        $this->jobsAndCustomers();
        DB::table('chevron_customers')->insert(['id' => 3, 'name' => 'Odessa Fashions Ltd', 'prefix' => 'OFL']);
        DB::table('chevron_jobs')->insert(['id' => 30, 'job_no' => 'CF_IMCTG-2026-000030', 'customer_id' => 3]);

        $file = $this->workbook(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 1000], ['2026/000801', 1, 'Welfare fund', 'welfare', 1000], ['2026/000802', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800'), $this->newBill('2026/000801', ['job_in_file' => '30/2026']), $this->newBill('2026/000802', ['job_in_file' => '999/2026'])],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $file])
            ->assertOk()
            ->assertJsonPath('bills_created', 2)
            ->assertJsonPath('failed.0.reason', 'customer_not_found');
        $this->assertEquals(['000800/ODF/CTG/2026' => 1, '000801/OFL/CTG/2026' => 3], DB::table('chevron_bills')->pluck('customer_id', 'bill_no')->all());
    }

    public function test_a_job_added_later_or_typed_by_hand_lets_the_next_upload_create_the_bill(): void
    {
        $this->jobsAndCustomers();
        $items = [['2026/000800', 1, 'Welfare fund', 'welfare', 1000], ['2026/000801', 1, 'Welfare fund', 'welfare', 500]];
        $heads = [['welfare', 'WELFARE FUND', 'PORT & JETTY']];
        $path = $this->workbookPath([], $items, $heads, [
            $this->newBill('2026/000800', ['job_in_file' => '60/2026']),
            // The file names no job that exists; a person typed the right one, and a date as an Excel day.
            $this->newBill('2026/000801', ['job_in_file' => 'ABC', 'job_no' => 'CF_IMCTG-2026-000075', 'lines_total' => 500, 'bill_date' => 46124]),
        ]);

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 1)
            ->assertJsonCount(1, 'failed')
            ->assertJsonPath('failed.0.reason', 'job_not_found');
        $this->assertStringStartsWith('2026-04-12', DB::table('chevron_bills')->where('statement_bill_no', '2026/000801')->value('bill_date'));

        DB::table('chevron_jobs')->insert(['id' => 20, 'job_no' => 'CF_IMCTG-2026-000060', 'customer_id' => 1]);

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 1)
            ->assertJsonPath('skipped.0.reason', 'details_exist')
            ->assertJsonPath('failed', []);
        $this->assertSame(20, (int) DB::table('chevron_bills')->where('statement_bill_no', '2026/000800')->value('job_id'));
    }

    public function test_an_advance_is_received_on_the_bill_date_and_used_the_same_day(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 700, self::OF_ODESSA);
        $this->receipt('MR000007', 1, 5000, '2026-01-05');

        $path = $this->workbookPath(
            [$this->readyBill('2026/000700', lines: 1000, advance: 300, net: 700, deduction: 0)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('failed', [])
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('receipts_created', 1);

        $receipt = DB::table('chevron_money_receipts')->where('id', '>', 1)->sole();
        $this->assertSame(['MR000008', 'Advance', 1, 1, 'ODESSA  FASHIONS LTD.', 'Advance from old bill file, bill 2026/000700', 1], [
            $receipt->receipt_no, $receipt->receipt_type, (int) $receipt->branch_id, (int) $receipt->party_id, $receipt->party_name, $receipt->description, (int) $receipt->created_by,
        ]);
        $this->assertStringStartsWith('2026-03-10', $receipt->receipt_date);
        $this->assertEquals(300, $receipt->total_amount);

        $item = DB::table('chevron_money_receipt_items')->sole();
        $this->assertEquals([$receipt->id, 'Opening Advance', null, 300], [$item->receipt_id, $item->payment_type, $item->fund_id, $item->amount]);
        $allocation = DB::table('chevron_money_receipt_allocations')->sole();
        $this->assertEquals([$receipt->id, null, 5, 300], [$allocation->receipt_id, $allocation->bill_id, $allocation->job_id, $allocation->amount]);

        $this->assertEquals(5000, ChevronMoneyReceipt::advanceBalance(1, 1), 'The other advance of the customer is not used.');
        $this->assertEquals(5000, DB::table('chevron_customers')->where('id', 1)->value('advance_balance'));

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('receipts_created', 0)
            ->assertJsonPath('summary.receipts_to_create', 0)
            ->assertJsonPath('skipped.0.reason', 'details_exist');
        $this->assertSame(2, DB::table('chevron_money_receipts')->count());
    }

    public function test_an_advance_that_covers_the_whole_bill_approves_it(): void
    {
        $this->jobsAndCustomers();

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800', ['advance' => 1000])],
        )])->assertOk()->assertJsonPath('bills_created', 1);

        $bill = DB::table('chevron_bills')->sole();
        $this->assertEquals(['Approved', 1000, 1000, 0], [$bill->status, $bill->net_payable, $bill->advance_amount, $bill->due_amount]);
        $this->assertStringStartsWith('2026-04-12', DB::table('chevron_money_receipts')->sole()->receipt_date);
    }

    public function test_a_job_the_erp_lacks_is_registered_once_and_used_by_its_bills(): void
    {
        $this->jobsAndCustomers();
        DB::table('chevron_branches')->insert(['id' => 5, 'code' => 'DHK']);
        $dhaka = ['branch' => 'DK', 'job_in_file' => '400/2026(EXP)', 'be_no' => 'C-777', 'be_date' => '2026-04-10', 'bl_no' => 'AWB-1', 'goods' => 'GARMENTS', 'invoice_no' => 'INV-9', 'invoice_date' => '2026-04-01'];
        $path = $this->workbookPath(
            [],
            [['2026/100400', 1, 'Welfare fund', 'welfare', 1000], ['2026/100401', 1, 'Welfare fund', 'welfare', 600]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/100400', $dhaka), $this->newBill('2026/100401', $dhaka + ['lines_total' => 600])],
        );

        $this->postJson(self::PREVIEW_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('summary.to_create', 2)
            ->assertJsonPath('summary.jobs_to_create', 1)
            ->assertJsonPath('jobs_to_create.0', ['job_no' => 'CF_EXDHK-2026-110400', 'customer' => 'ODESSA FASHIONS LTD.', 'be_no' => 'C-777'])
            ->assertJsonPath('preview_new.0.new_job', true);
        $this->assertSame(2, DB::table('chevron_jobs')->count());

        $response = $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 2)
            ->assertJsonPath('jobs_created', 1)
            ->assertJsonPath('failed', []);
        $this->assertStringContainsString('1 missing job(s) registered.', $response->json('message'));

        $job = DB::table('chevron_jobs')->where('id', '>', 6)->sole();
        $this->assertSame(
            ['CF_EXDHK-2026-110400', 'regular', 5, 1, 2, 1, 'ODESSA  FASHIONS LTD.', 'C-777', 'AWB-1', 'GARMENTS', 'INV-9', 'Registered from old bill file', 'Active'],
            [$job->job_no, $job->job_category, (int) $job->branch_id, (int) $job->service_id, (int) $job->job_type_id, (int) $job->customer_id, $job->party_name, $job->be_no, $job->bl_no, $job->goods_name, $job->invoice_no, $job->remarks, $job->status],
        );
        $this->assertStringStartsWith('2026-04-10', $job->job_date);
        $this->assertEquals([$job->id, $job->id], DB::table('chevron_bills')->pluck('job_id')->all());

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 0)
            ->assertJsonPath('jobs_created', 0)
            ->assertJsonPath('failed', []);
        $this->assertSame(3, DB::table('chevron_jobs')->count());
    }

    public function test_an_advance_above_the_bill_is_received_in_full_and_the_rest_stays_with_the_customer(): void
    {
        $this->jobsAndCustomers();
        // Its own job: a second C&F bill of one job would be taken for a double.
        $this->statementBill(1, '2026/000700', 0, ['job_id' => 6] + self::OF_ODESSA);
        $path = $this->workbookPath(
            [$this->readyBill('2026/000700', lines: 1000, advance: 1400, net: 0, deduction: 0)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800', ['advance' => 1500])],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('failed', [])
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('bills_created', 1)
            ->assertJsonPath('receipts_created', 2);

        foreach (DB::table('chevron_bills')->get() as $bill) {
            $this->assertEquals(['Approved', 1000, 1000, 1000, 0], [$bill->status, $bill->sub_total, $bill->net_payable, $bill->advance_amount, $bill->due_amount], $bill->bill_no);
        }
        $this->assertEquals([1400, 1500], DB::table('chevron_money_receipts')->orderBy('total_amount')->pluck('total_amount')->all());
        $this->assertEquals(900, ChevronMoneyReceipt::advanceBalance(1, 1));
        $this->assertEquals(900, DB::table('chevron_customers')->where('id', 1)->value('advance_balance'));

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])->assertOk()->assertJsonPath('receipts_created', 0);
        $this->assertEquals(900, ChevronMoneyReceipt::advanceBalance(1, 1));
    }

    public function test_duty_the_customer_paid_itself_gets_no_receipt(): void
    {
        $this->jobsAndCustomers();
        // Its own job: a second C&F bill of one job would be taken for a double.
        $this->statementBill(1, '2026/000700', 700, ['job_id' => 6] + self::OF_ODESSA);

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [['advance_type' => 'DUTY'] + $this->readyBill('2026/000700', lines: 1000, advance: 300, net: 700, deduction: 0)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800', ['advance' => 400, 'advance_type' => 'DUTY'])],
        )])->assertOk()->assertJsonPath('bills_filled', 1)->assertJsonPath('bills_created', 1)->assertJsonPath('receipts_created', 0);

        $this->assertSame(0, DB::table('chevron_money_receipts')->count());
        foreach (['2026/000700' => [300, 700, 0, 700, 'Active'], '2026/000800' => [400, 600, 0, 600, 'Active']] as $billNo => $expected) {
            $bill = DB::table('chevron_bills')->where('bill_no', $billNo)->orWhere('statement_bill_no', $billNo)->first();
            $this->assertEquals($expected, [$bill->less_customs_duty_tax, $bill->net_payable, $bill->advance_amount, $bill->due_amount, $bill->status]);
        }
    }

    public function test_an_advance_that_cannot_be_received_leaves_its_bill_alone(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 700, self::OF_ODESSA);
        $this->statementBill(2, '2026/000701', 700, ['job_id' => null] + self::OF_ODESSA);
        $this->statementBill(3, '2026/000702', 700, self::OF_ODESSA);
        $this->receipt('MR000001', 1, 300, '2026-03-10', 'Advance from old bill file, bill 2026/000702');

        $ready = fn (string $billNo): array => $this->readyBill($billNo, lines: 1000, advance: 300, net: 700, deduction: 0);
        $response = $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [['advance_type' => ''] + $ready('2026/000700'), $ready('2026/000701'), $ready('2026/000702')],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000], ['2026/000701', 1, 'Welfare fund', 'welfare', 1000], ['2026/000702', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        )])->assertOk()->assertJsonPath('bills_filled', 1)->assertJsonPath('receipts_created', 0);

        $this->assertSame(
            ['2026/000700' => 'advance_type_unknown', '2026/000702' => 'receipt_exists'],
            collect($response->json('failed'))->pluck('reason', 'bill_no')->all(),
        );
        $this->assertStringContainsString('MR000001', $response->json('failed.1.message'));
        $this->assertSame([1, 1], [DB::table('chevron_money_receipts')->count(), DB::table('chevron_bill_items')->count()]);
        $this->assertEquals([700, 0], [DB::table('chevron_bills')->where('id', 2)->value('net_payable'), DB::table('chevron_bills')->where('id', 2)->value('advance_amount')]);
    }

    public function test_a_chunk_that_fails_leaves_no_receipt(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000700', 700, self::OF_ODESSA);
        DB::statement("create trigger no_lines before insert on chevron_bill_items begin select raise(abort, 'disk full'); end");

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [$this->readyBill('2026/000700', lines: 1000, advance: 300, net: 700, deduction: 0)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        )])->assertOk()
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonPath('receipts_created', 0)
            ->assertJsonPath('failed.0.reason', 'write_error')
            ->assertJsonPath('failed.0.message', fn (string $message) => str_contains($message, 'disk full'))
            ->assertJsonPath('message', fn (string $message) => str_contains($message, '1 bill(s) could not be saved because of an error') && ! str_contains($message, 'Finished'));

        $this->assertSame([0, 0, 0], [DB::table('chevron_money_receipts')->count(), DB::table('chevron_money_receipt_items')->count(), DB::table('chevron_money_receipt_allocations')->count()]);
        $this->assertEquals([700, 0], [DB::table('chevron_bills')->value('net_payable'), DB::table('chevron_bills')->value('advance_amount')]);
    }

    public function test_a_renumbered_bill_is_found_by_its_statement_number_and_a_second_upload_adds_nothing(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '0700/ODF/CTG/2026', 700, ['statement_bill_no' => '2026/000700', 'bill_serial' => 700, 'serial_branch_id' => 1, 'bill_year' => 2026] + self::OF_ODESSA);

        $path = $this->workbookPath(
            [$this->readyBill('2026/000700', lines: 1000, advance: 300, net: 700, deduction: 0)],
            [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('failed', [])
            ->assertJsonPath('bills_filled', 1)
            ->assertJsonPath('receipts_created', 1);
        $this->assertSame('0700/ODF/CTG/2026', DB::table('chevron_bills')->value('bill_no'));
        $this->assertSame('Advance from old bill file, bill 2026/000700', DB::table('chevron_money_receipts')->value('description'));

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonPath('receipts_created', 0)
            ->assertJsonPath('skipped.0.reason', 'details_exist');
        $this->assertSame([1, 1, 1], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->count(), DB::table('chevron_money_receipts')->count()]);
    }

    public function test_a_new_bill_whose_serial_the_series_already_has_is_not_created(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '0800/RPLC/CTG/2026', 5, ['bill_serial' => 800, 'serial_branch_id' => 1, 'bill_year' => 2026]);

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 1000], ['2026/000801', 1, 'Welfare fund', 'welfare', 1000], ['2026/100801', 1, 'Welfare fund', 'welfare', 600]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800'), $this->newBill('2026/000801'), $this->newBill('2026/100801', ['lines_total' => 600])],
        )])
            ->assertOk()
            ->assertJsonPath('bills_created', 1)
            ->assertJsonPath('failed.0.reason', 'serial_taken')
            ->assertJsonPath('failed.1.reason', 'serial_taken');

        $this->assertSame(['0800/RPLC/CTG/2026', '000801/ODF/CTG/2026'], DB::table('chevron_bills')->orderBy('id')->pluck('bill_no')->all());
    }

    public function test_a_workbook_made_before_the_advance_type_column_is_refused(): void
    {
        $path = $this->workbookPath([$this->readyBill('2026/000700', lines: 1000, advance: 300, net: 700, deduction: 0)], [['2026/000700', 1, 'Welfare fund', 'welfare', 1000]], [['welfare', 'WELFARE FUND', 'PORT & JETTY']], without: ['advance_type']);

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'advance_type'));
    }

    public function test_a_workbook_that_is_not_the_export_is_refused(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Other')->setCellValue('A1', 'bill_no');
        $path = $this->folder.DIRECTORY_SEPARATOR.'other.xlsx';
        (new Xlsx($book))->save($path);

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'Sheet "Bills" was not found'));

        $this->postJson(self::PREVIEW_URL, [])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function test_a_bill_of_the_bills_sheet_that_this_database_lacks_is_created_with_its_customer_and_saved_amount(): void
    {
        $this->jobsAndCustomers();

        $path = $this->workbookPath(
            [$this->creationBill('2026/000900', lines: 1000, net: 900, change: ['customer' => 'NEW TEXTILE LTD.', 'job_in_file' => '90/2026'])],
            [['2026/000900', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            customers: [['NEW TEXTILE LTD.', 'NTL']],
        );

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('failed', [])
            ->assertJsonPath('customers_created', 1)
            ->assertJsonPath('jobs_created', 1)
            ->assertJsonPath('bills_created', 1);

        $customer = DB::table('chevron_customers')->where('name', 'NEW TEXTILE LTD.')->sole();
        $this->assertSame('NTL', $customer->prefix);

        $bill = DB::table('chevron_bills')->sole();
        $this->assertSame(['000900/NTL/CTG/2026', '2026/000900', (int) $customer->id], [$bill->bill_no, $bill->statement_bill_no, (int) $bill->customer_id]);
        $this->assertEquals([1000, 100, 900, 900], [$bill->sub_total, $bill->income_tax_cnf_com, $bill->net_payable, $bill->due_amount]);
        $this->assertSame(1, DB::table('chevron_bill_items')->count());

        $this->postJson(self::IMPORT_URL, ['file' => $this->upload($path)])
            ->assertOk()
            ->assertJsonPath('bills_created', 0)
            ->assertJsonPath('bills_filled', 0)
            ->assertJsonPath('customers_created', 0)
            ->assertJsonPath('failed', []);
        $this->assertSame([1, 1, 3], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->count(), DB::table('chevron_customers')->count()]);
    }

    public function test_lines_go_into_the_bill_the_job_has_under_another_number(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000500', 1000, ['job_id' => 5] + self::OF_ODESSA);

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800')],
        )])->assertOk()
            ->assertJsonPath('failed', [])
            ->assertJsonPath('bills_created', 0)
            ->assertJsonPath('bills_filled', 1);

        $this->assertSame([1, 1], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->where('bill_id', 1)->count()]);
    }

    public function test_a_new_bill_row_whose_number_is_another_customers_bill_is_left_alone(): void
    {
        $this->jobsAndCustomers();
        $this->statementBill(1, '2026/000800', 1000, ['customer_id' => 2]);

        $this->postJson(self::IMPORT_URL, ['file' => $this->workbook(
            [],
            [['2026/000800', 1, 'Welfare fund', 'welfare', 1000]],
            [['welfare', 'WELFARE FUND', 'PORT & JETTY']],
            [$this->newBill('2026/000800')],
        )])->assertOk()->assertJsonPath('failed.0.reason', 'customer_mismatch');

        $this->assertSame(0, DB::table('chevron_bill_items')->count());
    }

    /**
     * A READY row with the columns that let the upload create the bill.
     *
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function creationBill(string $billNo, float $lines, float $net, array $change = []): array
    {
        return $change + $this->readyBill($billNo, lines: $lines, advance: 0, net: $net, deduction: round($lines - $net, 2)) + [
            'branch' => 'CTG', 'bill_date' => '2026-04-12', 'job_in_file' => '75/2026', 'job_no' => '', 'goods' => '', 'lc_no' => '',
            'be_no'  => '', 'be_date' => '', 'bl_no' => '', 'invoice_no' => '', 'invoice_date' => '',
        ];
    }

    private function statementBill(int $id, string $billNo, float $net, array $extra = []): void
    {
        DB::table('chevron_bills')->insert($extra + [
            'id'            => $id,
            'bill_no'       => $billNo,
            'bill_type'     => 'C&F',
            'sub_total'     => $net,
            'total_payable' => $net,
            'net_payable'   => $net,
            'due_amount'    => $net,
        ]);
    }

    private function receipt(string $receiptNo, int $customerId, float $amount, string $date, ?string $description = null): void
    {
        DB::table('chevron_money_receipts')->insert([
            'receipt_no' => $receiptNo, 'branch_id' => 1, 'receipt_date' => $date, 'receipt_type' => 'Advance', 'party_id' => $customerId,
            'party_name' => 'ODESSA', 'pay_type' => 'Cash', 'total_amount' => $amount, 'description' => $description,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function readyBill(string $billNo, float $lines, float $advance, float $net, float $deduction): array
    {
        return $this->bill($billNo, 'READY', $lines, $advance, $net, $deduction);
    }

    /**
     * @return array<string, mixed>
     */
    private function bill(string $billNo, string $status, float $lines, float $advance, float $net, ?float $deduction = null): array
    {
        return [
            'bill_no'      => $billNo, 'customer' => 'A CUSTOMER', 'bill_type' => 'C&F', 'source_file' => 'x.xls', 'source_block' => 1,
            'lines_total'  => $lines, 'file_total' => $lines, 'advance' => $advance, 'statement_net' => $net,
            'deduction'    => $deduction ?? round($lines - $advance - $net, 2), 'status' => $status, 'note' => '',
            'advance_type' => $advance > 0 ? 'ADVANCE' : '',
        ];
    }

    private function jobsAndCustomers(): void
    {
        DB::table('chevron_branches')->insert(['id' => 1, 'code' => 'CTG']);
        DB::table('chevron_customers')->insert([['id' => 1, 'name' => 'ODESSA  FASHIONS LTD.', 'prefix' => 'ODF'], ['id' => 2, 'name' => 'RENATA PLC.', 'prefix' => 'RPLC']]);
        DB::table('chevron_jobs')->insert([
            ['id' => 5, 'job_no' => 'CF_IMCTG-2026-000075', 'customer_id' => 1, 'lc_no' => 'LC-OF-JOB', 'goods_name' => 'YARN OF JOB'],
            ['id' => 6, 'job_no' => 'CF_IMCTG-2026-000076', 'customer_id' => 2, 'lc_no' => null, 'goods_name' => null],
        ]);
    }

    /**
     * A row of the NewBills sheet that can be created: one line of 1,000.00 for job 75 of Odessa.
     *
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function newBill(string $billNo, array $change = []): array
    {
        return $change + [
            'advance_type' => ($change['advance'] ?? 0) > 0 ? 'ADVANCE' : '',
            'bill_no'      => $billNo, 'customer' => 'ODESSA FASHIONS LTD.', 'bill_type' => 'C&F', 'branch' => 'CTG', 'bill_date' => '2026-04-12',
            'job_in_file'  => '75/2026', 'job_no' => '', 'lines_total' => 1000, 'advance' => null, 'net_amount' => null, 'status' => 'NEW_BILL', 'note' => '',
            'goods'        => '', 'lc_no' => '', 'be_no' => '', 'be_date' => '', 'bl_no' => '', 'invoice_no' => '', 'invoice_date' => '', 'source_file' => 'x.xls', 'source_block' => 'BILL!A8',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $bills
     * @param  list<array{0: string, 1: int, 2: string, 3: string, 4: float}>  $items
     * @param  list<array{0: string, 1: string, 2: string}>  $heads
     * @param  list<array<string, mixed>>  $newBills
     */
    private function workbook(array $bills, array $items, array $heads, array $newBills = []): UploadedFile
    {
        return $this->upload($this->workbookPath($bills, $items, $heads, $newBills));
    }

    /**
     * @param  list<array<string, mixed>>  $bills
     * @param  list<array{0: string, 1: int, 2: string, 3: string, 4: float}>  $items
     * @param  list<array{0: string, 1: string, 2: string}>  $heads
     * @param  list<array<string, mixed>>  $newBills  Without any, the workbook has no NewBills sheet, as one made before phase 5.
     * @param  list<string>  $without  Columns the Bills sheet does not have.
     */
    private function workbookPath(array $bills, array $items, array $heads, array $newBills = [], array $without = [], array $customers = []): string
    {
        $book = new Spreadsheet;

        $sheet = $book->getActiveSheet()->setTitle('Bills');
        $columns = ['bill_no', 'customer', 'bill_type', 'source_file', 'source_block', 'lines_total', 'file_total', 'advance', 'statement_net', 'deduction', 'status', 'note', 'advance_type'];
        // A workbook of plan 078 has what is needed to create a bill.
        if (isset($bills[0]['branch'])) {
            $columns = [...$columns, 'branch', 'bill_date', 'job_in_file', 'job_no', 'goods', 'lc_no', 'be_no', 'be_date', 'bl_no', 'invoice_no', 'invoice_date'];
        }
        $columns = array_values(array_diff($columns, $without));
        $sheet->fromArray($columns, null, 'A1');
        foreach ($bills as $index => $bill) {
            $sheet->fromArray(array_map(fn (string $column) => $bill[$column] === '' ? null : $bill[$column], $columns), null, 'A'.($index + 2), true);
        }

        $sheet = $book->createSheet()->setTitle('Items');
        $sheet->fromArray(['bill_no', 'line', 'particular', 'head_key', 'amount'], null, 'A1');
        $sheet->fromArray($items, null, 'A2');

        $sheet = $book->createSheet()->setTitle('Heads');
        $sheet->fromArray(['head_key', 'example_particular', 'head', 'category'], null, 'A1');
        foreach ($heads as $index => [$key, $head, $category]) {
            $sheet->fromArray([$key, $head, $head, $category], null, 'A'.($index + 2));
        }

        if ($newBills !== []) {
            $sheet = $book->createSheet()->setTitle('NewBills');
            $sheet->fromArray(BillDetailWorkbookWriter::NEW_BILLS_HEADER, null, 'A1');
            foreach ($newBills as $index => $bill) {
                $sheet->fromArray(array_map(fn (string $column) => $bill[$column], BillDetailWorkbookWriter::NEW_BILLS_HEADER), null, 'A'.($index + 2));
            }
        }

        if ($customers !== []) {
            $sheet = $book->createSheet()->setTitle('Customers');
            $sheet->fromArray(['customer', 'file_prefix'], null, 'A1');
            $sheet->fromArray($customers, null, 'A2');
        }

        $path = $this->folder.DIRECTORY_SEPARATOR.uniqid('details-').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function upload(string $path): UploadedFile
    {
        return new UploadedFile($path, 'bill-details.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->unique();
            $table->string('statement_bill_no')->nullable();
            $table->string('bill_type')->nullable();
            $table->decimal('round_off', 15, 2)->nullable();
            foreach (['sub_total', 'commission_amount', 'total_payable', 'less_customs_duty_tax', 'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            foreach (['bill_serial', 'serial_branch_id', 'bill_year', 'branch_id', 'job_id', 'customer_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            $table->string('bill_suffix', 8)->default('');
            foreach (['bill_date', 'delivery_date', 'be_date', 'bl_date', 'invoice_date'] as $column) {
                $table->date($column)->nullable();
            }
            foreach (['goods_description', 'mate_code', 'po_no', 'quantity_unit', 'gross_weight_unit', 'lc_no', 'lc_ref', 'be_no', 'invoice_no', 'invoice_ref', 'bl_no', 'bl_ref', 'currency_type', 'commission_on'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('status')->default('Active');
            foreach (['quantity', 'gross_weight', 'assessable_value', 'invoice_value', 'invoice_value_bdt', 'currency_rate'] as $column) {
                $table->decimal($column, 18, 4)->nullable();
            }
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('prefix', 20)->nullable();
            $table->string('customer_id')->nullable();
            $table->string('id_prefix')->nullable();
            $table->string('status')->nullable();
            $table->decimal('advance_balance', 15, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no')->unique();
            $table->unsignedBigInteger('branch_id');
            $table->date('receipt_date');
            $table->string('receipt_type');
            $table->unsignedBigInteger('party_id');
            $table->string('party_name');
            $table->string('pay_type');
            $table->decimal('payable_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('status')->default('Active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type');
            $table->unsignedBigInteger('account_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('chevron_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_24_000001_add_collection_columns_to_chevron_money_receipts_and_bills.php'))->up();

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            foreach (['customer_id', 'branch_id', 'service_id', 'job_type_id', 'created_by', 'updated_by'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            foreach (['party_name', 'goods_name', 'lc_no', 'be_no', 'bl_no', 'hbi_hawb_no', 'mbl_mawb_no', 'invoice_no', 'job_category', 'remarks', 'status'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['job_date', 'be_date', 'invoice_date'] as $column) {
                $table->date($column)->nullable();
            }
            $table->timestamps();
        });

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

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('qty', 15, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_bill')->default(false);
            $table->boolean('is_job')->default(false);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id');
            $table->boolean('is_bill')->default(false);
            $table->boolean('is_job')->default(false);
            $table->string('type')->default('External');
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status')->default('posted');
        });

        $this->createFundsTable(null);
    }
}

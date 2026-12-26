<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\BillDetailJobSheets;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BillDetailJobSheetsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = str_replace('\\', '/', sys_get_temp_dir()).'/job-sheets-'.uniqid();

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('party_name')->nullable();
            $table->string('be_no')->nullable();
            $table->string('bl_no')->nullable();
            $table->string('hbi_hawb_no')->nullable();
            $table->string('mbl_mawb_no')->nullable();
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no');
            $table->string('statement_bill_no')->nullable();
            $table->string('bill_type')->nullable();
            $table->decimal('net_payable', 14, 2);
            $table->decimal('advance_amount', 14, 2)->default(0);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('job_id')->nullable();
        });

        DB::table('chevron_customers')->insert([
            ['id' => 1, 'name' => 'BEXIMCO PHARMACEUTICALS LIMITED'],
            ['id' => 2, 'name' => 'BRITISH AMERICAN TOBACCO BD. CO. LTD.'],
        ]);
        DB::table('chevron_jobs')->insert([
            ['id' => 1, 'job_no' => 'CF_IMCTG-2026-000010', 'customer_id' => 1],
            ['id' => 2, 'job_no' => 'CF_IMDHK-2026-100065', 'customer_id' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_an_additional_bill_row_is_the_suffixed_bill_of_its_job_with_its_amount(): void
    {
        $this->bill(1, '2026/000010', 1, 1, 9000);
        $this->bill(2, '2026/000010_PB', 1, 1, 700);
        $this->additionalSheet([
            [1, '10/2026', 'OPC', 'Goods', 'LC', 'BL', 500],
            [null, null, null, null, null, null, 200],
            [2, '99/2026', 'OPC', 'Goods', 'LC', 'BL', 300],
        ]);

        $matches = app(BillDetailJobSheets::class)->matches($this->root, []);

        $this->assertCount(1, $matches);
        $this->assertSame(2, $matches[0]->bill->id);
        $this->assertSame(700.0, $matches[0]->block->linesTotal());
        $this->assertCount(2, $matches[0]->block->lines);
    }

    public function test_a_row_without_a_bill_of_that_amount_is_left_out(): void
    {
        $this->bill(1, '2026/000010_PB', 1, 1, 699);
        $this->additionalSheet([[1, '10/2026', 'OPC', 'Goods', 'LC', 'BL', 700]]);

        $this->assertSame([], app(BillDetailJobSheets::class)->matches($this->root, []));
    }

    public function test_a_survey_bill_is_read_without_vat_and_may_be_short_by_the_tax(): void
    {
        $this->bill(1, '2026/100073', 2, 2, 51884);
        $this->sheet('British American Tobacco/2026/Survey Bill/73.xlsx', [
            'B1' => 'SURVEY BILL', 'F2' => 'Job No:65/26 Dk',
            'B3' => 'SL', 'F3' => 'Survey Bill NO', 'G3' => 'Bill Number',
            'B4' => 1, 'F4' => 'AIC/005', 'G4' => 47600,
            'F5' => 'Sub Total TK', 'G5' => 47600,
            'D6' => 'Our Service Charge For Survey Bill @10', 'G6' => 4760,
            'F7' => 'Total TK', 'G7' => 52360,
            'D8' => 'VAT 15% ON Total Charge', 'G8' => 7854,
        ]);

        $matches = app(BillDetailJobSheets::class)->matches($this->root, [], 'british');

        $this->assertCount(1, $matches);
        $this->assertSame(52360.0, $matches[0]->block->linesTotal());
        $this->assertSame(['Survey Bill (AIC/005)', 'Service Charge For Survey Bill'], array_column($matches[0]->block->lines, 'particular'));
        $this->assertSame(476.0, $matches[0]->deduction);
    }

    private function bill(int $id, string $number, int $customer, int $job, float $net): void
    {
        DB::table('chevron_bills')->insert(['id' => $id, 'bill_no' => $number, 'customer_id' => $customer, 'job_id' => $job, 'net_payable' => $net]);
    }

    /** @param list<list<mixed>> $rows */
    private function additionalSheet(array $rows): void
    {
        $cells = ['A1' => 'SL', 'B1' => 'JOB Number', 'G1' => 'Amount'];
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $cells[chr(ord('A') + $column).($index + 2)] = $value;
            }
        }

        $this->sheet('Beximco/2026/ADDITIONAL BILL/01.xlsx', $cells);
    }

    /** @param array<string, mixed> $cells */
    private function sheet(string $file, array $cells): void
    {
        $book = new Spreadsheet;
        foreach ($cells as $cell => $value) {
            $book->getActiveSheet()->setCellValue($cell, $value);
        }

        $path = $this->root.'/'.$file;
        File::ensureDirectoryExists(dirname($path));
        (new Xlsx($book))->save($path);
    }
}

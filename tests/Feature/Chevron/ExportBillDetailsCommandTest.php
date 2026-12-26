<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\CreatesBillDetailWorkbooks;
use Tests\TestCase;

class ExportBillDetailsCommandTest extends TestCase
{
    use CreatesBillDetailWorkbooks;

    private string $root;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();

        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'export-bill-details-'.uniqid();
        $this->root = $base.DIRECTORY_SEPARATOR.'bills';
        $this->out = $base.DIRECTORY_SEPARATOR.'out'.DIRECTORY_SEPARATOR.'bill-details.xlsx';
        mkdir($this->root, 0775, true);

        $this->createSchema();
        DB::table('chevron_customers')->insert([
            ['id' => 1, 'name' => 'BRITISH AMERICAN TOBACCO BD. CO. LTD.'],
            ['id' => 2, 'name' => 'ARISTOPHARMA LIMITED'],
            ['id' => 3, 'name' => 'BEXIMCO PHARMACEUTICALS LIMITED'],
            ['id' => 4, 'name' => 'DHAKA ICE CREAM (IND) LTD.'],
            ['id' => 5, 'name' => 'NUVISTA PHRAMA PLC'],
            ['id' => 6, 'name' => 'EVEREST  PHARMACEUTICALS  LTD.'],
            ['id' => 7, 'name' => 'EVEREST AGROGENICS LTD.'],
            ['id' => 8, 'name' => 'DBL PHARMACEUTICALS LIMITED.'],
            ['id' => 9, 'name' => 'HEALTH CARE PHARMACEUTICALS LTD.'],
            ['id' => 10, 'name' => 'HEALTH CARE CHEMICALS LTD.'],
            ['id' => 11, 'name' => 'NEVIAN LIFESCIENCE PLC'],
            ['id' => 12, 'name' => 'RADIANT NUTRACEUTICALS LTD.'],
            ['id' => 13, 'name' => 'RADIANT PHARMACEUTICALS LTD.'],
            ['id' => 14, 'name' => 'PHARMACIL  LTD.'],
            ['id' => 15, 'name' => 'RECKITT BENCKISER (BD) PLC.'],
            ['id' => 16, 'name' => 'SMC  ENTERPRISE   LTD.'],
            ['id' => 17, 'name' => 'SYNGENTA (BD) LTD.'],
            ['id' => 18, 'name' => 'RENATA PLC.'],
            ['id' => 19, 'name' => 'PADMA LAMI TUBE LTD.'],
            ['id' => 20, 'name' => 'PADMA BLOWING LTD.'],
            ['id' => 21, 'name' => 'PADMA CANS & CLOSURES LTD.'],
            ['id' => 22, 'name' => 'ODESSA FASHIONS LTD.'],
            ['id' => 23, 'name' => 'NAS Freights & Logistics Ltd.'],
            ['id' => 24, 'name' => 'NAS TRADING'],
            ['id' => 25, 'name' => 'COATS BANGLADESH  LTD.'],
            ['id' => 26, 'name' => 'DANIM AGRO CHEMICALS.'],
            ['id' => 27, 'name' => 'DSM NUTRITIONAL PRODUCTS (THAILAND) LTD.'],
        ]);
        DB::table('chevron_expense_categories')->insert([['id' => 1, 'name' => 'PORT & JETTY'], ['id' => 2, 'name' => 'CUSTOMS EXPENSE']]);
        DB::table('chevron_expense_heads')->insert(['id' => 1, 'name' => 'WELFARE FUND', 'expense_category_id' => 1, 'is_bill' => 1]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->root));

        parent::tearDown();
    }

    public function test_it_writes_the_workbook_for_bat_and_changes_nothing_in_the_database(): void
    {
        $month = $this->root.'/British American Tobacco/2026/CTG/05 MAY';
        $this->batWorkbook($month.'/700.xlsx', 700);
        $this->batWorkbook($month.'/701.xlsx', 701);
        $this->batWorkbook($this->root.'/British American Tobacco/2026/CTG/WORK BIN/700.xlsx', 700, 999);
        file_put_contents($month.'/~$700.xlsx', 'Excel lock file');

        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000700', 'bill_type' => 'C&F', 'net_payable' => 16850.87, 'customer_id' => 1],
            ['id' => 2, 'bill_no' => '2026/000701', 'bill_type' => 'C&F', 'net_payable' => 16850.87, 'customer_id' => 1],
        ]);
        DB::table('chevron_bill_items')->insert(['bill_id' => 2]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'bat'])
            ->expectsOutputToContain('Workbook written')
            ->expectsOutputToContain('Skipped folder: British American Tobacco/2026/CTG/WORK BIN')
            ->assertSuccessful();

        $book = IOFactory::load($this->out);
        $this->assertSame(['Bills', 'Problems', 'NewBills', 'Items', 'Heads', 'Lists', 'Customers'], $book->getSheetNames());
        $this->assertSame(Worksheet::SHEETSTATE_HIDDEN, $book->getSheetByName('Lists')->getSheetState());

        $bills = $this->rows($book, 'Bills');
        $this->assertSame(
            [
                ['2026/000700', 'C&F', 'READY', 'BILL!A13'],
                ['2026/000700_PB', 'Transport', 'NEW_BILL', 'BILL!A72'],
                ['2026/000701', 'C&F', 'READY', 'BILL!A13'],
                ['2026/000701_PB', 'Transport', 'NEW_BILL', 'BILL!A72'],
            ],
            array_map(fn (array $row) => [$row[0], $row[2], $row[10], $row[4]], $bills),
        );
        $this->assertSame('British American Tobacco/2026/CTG/05 MAY/700.xlsx', $bills[0][3]);
        $this->assertSame('BRITISH AMERICAN TOBACCO BD. CO. LTD.', $bills[0][1]);
        // A bill the database does not have still shows whose bill it is: the customer of the folder.
        $this->assertSame(['BRITISH AMERICAN TOBACCO BD. CO. LTD.', 'BRITISH AMERICAN TOBACCO BD. CO. LTD.'], [$bills[1][1], $bills[3][1]]);

        // lines total, file total, advance, saved amount, deduction
        $this->assertEquals([20840, 20840, null, 16850.87, 3989.13], array_slice($bills[0], 5, 5));

        $this->assertSame([], array_filter(array_column($this->rows($book, 'Problems'), 0)), 'A bill that has lines already is no problem.');

        // What the upload needs to create the bill where it is missing: branch in the 15th column.
        $this->assertSame(['CTG', 'CTG'], [$bills[0][14], $bills[2][14]]);

        // The Transport bills are not in the database: they are new bills, beside the C&F bill of the same number.
        $this->assertSame(
            [['2026/000700_PB', 'Transport', 'CTG', 'NEW_BILL'], ['2026/000701_PB', 'Transport', 'CTG', 'NEW_BILL']],
            array_map(fn (array $row) => [$row[0], $row[2], $row[3], $row[10]], $this->rows($book, 'NewBills')),
        );

        // Every bill has its lines, the one that is filled already too: another database may lack them.
        $items = $this->rows($book, 'Items');
        $this->assertSame(['2026/000700', '2026/000701', '2026/000700_PB', '2026/000701_PB'], array_values(array_unique(array_column($items, 0))));
        $this->assertSame([1, 2, 3, 4, 1, 2, 3, 4, 1, 1], array_column($items, 1));
        $this->assertSame(['SEA AGENCY COMMISSION FOR ST CONTAINER CTG PART FCL', 'EXAMINATION AT PORT UP TO CONTAINERS PART FCL', 'WELFARE FUND', 'SHIPPING AGENT CHARGE'], array_column(array_slice($items, 0, 4), 3));
        $this->assertEquals([11500, 6850, 100, 2390, 11500, 6850, 100, 2390, 49500, 49500], array_column($items, 4));

        $heads = array_column($this->rows($book, 'Heads'), null, 0);
        $this->assertSame(['WELFARE FUND', 'PORT & JETTY', 'Yes'], [$heads['WELFARE FUND'][2], $heads['WELFARE FUND'][3], $heads['WELFARE FUND'][4]]);
        $this->assertSame(['SHIPPING AGENT CHARGE', 'General', 'No'], [$heads['SHIPPING AGENT CHARGE'][2], $heads['SHIPPING AGENT CHARGE'][3], $heads['SHIPPING AGENT CHARGE'][4]]);

        // The category list behind the Heads dropdown.
        $this->assertSame(['CUSTOMS EXPENSE', 'PORT & JETTY'], array_column($this->rows($book, 'Lists'), 0));

        // Reading only: nothing was added to the database.
        $this->assertSame([2, 1, 1], [DB::table('chevron_bills')->count(), DB::table('chevron_bill_items')->count(), DB::table('chevron_expense_heads')->count()]);
    }

    public function test_it_reads_the_aristopharma_layout_and_the_deduction_of_a_transport_bill(): void
    {
        $this->aristoWorkbook($this->root.'/Aristo Pharmaceuticals Ltd/2026/CTG/08 AUGUST/1765-1766.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001765', 'bill_type' => 'C&F', 'net_payable' => 28561.39, 'customer_id' => 2],
            ['id' => 2, 'bill_no' => '2026/001766', 'bill_type' => 'Transport', 'net_payable' => 19600, 'customer_id' => 2],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out])->assertSuccessful();

        $bills = $this->rows(IOFactory::load($this->out), 'Bills');
        $this->assertSame([['2026/001765', 'READY'], ['2026/001766', 'READY']], array_map(fn (array $row) => [$row[0], $row[10]], $bills));
        $this->assertEquals([0, 400], array_column($bills, 9));
        $this->assertEquals([920873.45, null], array_column($bills, 7));
    }

    public function test_a_renumbered_bill_is_matched_by_its_statement_number(): void
    {
        $this->aristoWorkbook($this->root.'/Aristo Pharmaceuticals Ltd/2026/CTG/08 AUGUST/1765-1766.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '1765/APL/CTG/2026', 'statement_bill_no' => '2026/001765', 'bill_type' => 'C&F', 'net_payable' => 28561.39, 'customer_id' => 2],
            ['id' => 2, 'bill_no' => '1766/APL/CTG/2026', 'statement_bill_no' => '2026/001766', 'bill_type' => 'Transport', 'net_payable' => 19600, 'customer_id' => 2],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $this->assertSame([['2026/001765', 'READY'], ['2026/001766', 'READY']], array_map(fn (array $row) => [$row[0], $row[10]], $this->rows($book, 'Bills')));
        $this->assertSame([], array_filter(array_column($this->rows($book, 'NewBills'), 0)), 'A saved bill is not listed again as a new one.');
    }

    public function test_it_reads_the_beximco_layout_and_picks_the_bill_the_file_explains_over_its_partial_bill(): void
    {
        $this->beximcoWorkbook($this->root.'/Beximco/2026/CTG/02 Feb/111.xlsx');
        // The Additional Bill files are another layout (sheet Sheet1): they are not read.
        $this->rawSheet($this->root.'/Beximco/2026/ADDITIONAL BILL/01_26.02.2026.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000111', 'bill_type' => 'C&F', 'net_payable' => 122046.49, 'customer_id' => 3],
            ['id' => 2, 'bill_no' => '2026/000111_PB', 'bill_type' => 'C&F', 'net_payable' => 58870, 'customer_id' => 3],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'beximco'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([['2026/000111', 'READY', 'Beximco/2026/CTG/02 Feb/111.xlsx']], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([253703.49, 253703.49, 131657, 122046.49, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(6, $this->rows($book, 'Items'));
        $this->assertSame('LESS E PAYMENT', $this->rows($book, 'Items')[1][3]);
    }

    public function test_it_reads_the_dhaka_layout_matches_the_d_file_to_its_pb_bill_and_explains_an_advance_the_statement_ignored(): void
    {
        $this->dhakaWorkbook($this->root.'/Dhaka Ice Cream/2026/CTG/04 Apr/375.xlsx');
        $this->dhakaWorkbook($this->root.'/Dhaka Ice Cream/2026/CTG/04 Apr/444_D.xlsx', 444, false, 'D');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/375', 'bill_type' => 'C&F', 'net_payable' => 56940.78, 'customer_id' => 4],
            ['id' => 2, 'bill_no' => '2026/444_PB', 'bill_type' => 'C&F', 'net_payable' => 11545393.95, 'customer_id' => 4],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'dhaka-ice-cream'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/375', 'READY', 'Dhaka Ice Cream/2026/CTG/04 Apr/375.xlsx'],
            ['2026/444_PB', 'NET_ABOVE_FILE', 'Dhaka Ice Cream/2026/CTG/04 Apr/444_D.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([8826940.78, 8826940.78, 8770000, 56940.78, 0], array_slice($bills[0], 5, 5));
        // Both bills give lines: the upload keeps the saved amount of the second one.
        $this->assertCount(4, $this->rows($book, 'Items'));

        // The demurrage-only file has the number 444 and the suffix D: it finds the bill 2026/444_PB. The statement amount
        // equals the lines, so the advance was not taken off; the note says so.
        $problems = $this->rows($book, 'Problems');
        $this->assertSame([['NET_ABOVE_FILE', '2026/444_PB']], array_map(fn (array $row) => [$row[0], $row[1]], $problems));
    }

    public function test_it_reads_the_nuvista_layout_and_does_not_count_the_copy_in_work_bin(): void
    {
        $this->nuvistaWorkbook($this->root.'/Nuvista Pharma/2026/CTG/1141.xls');
        $this->nuvistaWorkbook($this->root.'/Nuvista Pharma/2026/CTG/WORK BIN/1141.xls');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001141', 'bill_type' => 'C&F', 'net_payable' => 48205.33, 'customer_id' => 5],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'nuvista'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([['2026/001141', 'READY', 'Nuvista Pharma/2026/CTG/1141.xls']], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([127428.04, 127428.04, 79222.71, 48205.33, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(11, $this->rows($book, 'Items'));
    }

    public function test_it_reads_both_everest_folders_as_one_layout_and_counts_a_bill_found_in_both_once(): void
    {
        $this->everestWorkbook($this->root.'/Everest Pharmaceruticals Ltd/2026/CTG/10 Oct/1263.xls', 1263, 'EPL', 26209.9);
        // The same Pharmaceuticals bill saved again in the Agrogenics folder, and an Agrogenics bill of its own.
        $this->everestWorkbook($this->root.'/EVERST AGROGENICS LTD/2026/07 JULY/1263.xls', 1263, 'EPL', 26209.9);
        $this->everestWorkbook($this->root.'/EVERST AGROGENICS LTD/2026/07 JULY/1217.xls', 1217);
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001263', 'bill_type' => 'C&F', 'net_payable' => 20000, 'customer_id' => 6],
            ['id' => 2, 'bill_no' => '2026/001217', 'bill_type' => 'C&F', 'net_payable' => 46209.9, 'customer_id' => 7],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'everest'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertEqualsCanonicalizing([
            ['2026/001263', 'READY', 'Everest Pharmaceruticals Ltd/2026/CTG/10 Oct/1263.xls'],
            ['2026/001263', 'SAME_AS_OTHER_FILE', 'EVERST AGROGENICS LTD/2026/07 JULY/1263.xls'],
            ['2026/001217', 'READY', 'EVERST AGROGENICS LTD/2026/07 JULY/1217.xls'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertCount(12, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_nevian_layout_for_a_chattogram_bill_and_a_dhaka_air_bill(): void
    {
        $this->nevianWorkbook($this->root.'/Nevian Life_Novertis/2026/CTG/11 November/1167.xlsm', '1167/NLP/IMP/CTG/2026');
        $this->nevianWorkbook($this->root.'/Nevian Life_Novertis/2026/DK/09 september/39.xlsm', '39/NLP/IMP/DAC/2026', 2);
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001167', 'bill_type' => 'C&F', 'net_payable' => 38911.1, 'customer_id' => 11],
            ['id' => 2, 'bill_no' => '2026/100039', 'bill_type' => 'C&F', 'net_payable' => 33503.86, 'customer_id' => 11],
            ['id' => 3, 'bill_no' => '2026/000039', 'bill_type' => 'C&F', 'net_payable' => 99999.0, 'customer_id' => 11],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'nevian'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        // The air bill is the Dhaka bill 100039, never the Chattogram bill 000039 of the same number.
        $this->assertSame([
            ['2026/001167', 'READY', 'Nevian Life_Novertis/2026/CTG/11 November/1167.xlsm'],
            ['2026/100039', 'READY', 'Nevian Life_Novertis/2026/DK/09 september/39.xlsm'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([45997.77, 45997.77, null, 38911.1, 7086.67], array_slice($bills[0], 5, 5));
        $this->assertCount(10, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_healthcare_layout_across_company_sheets_and_skips_its_blank_copies(): void
    {
        $this->healthcareWorkbook($this->root.'/Health Care/2026/CTG/06 June/1041.xlsx', '1041/HPL/CTG /2026');
        $this->healthcareWorkbook($this->root.'/Health Care/2026/CTG/06 June/355.xlsx', '355/ SD/CTG /2026', 'SHELAIDAH DAIRY', 10000.0);
        $this->healthcareWorkbook($this->root.'/Health Care/2026/CTG/06 June/Health Care Pharma.xlsx', '/ HPL/CTG /2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001041', 'bill_type' => 'C&F', 'net_payable' => 30274.37, 'customer_id' => 9],
            ['id' => 2, 'bill_no' => '2026/000355', 'bill_type' => 'C&F', 'net_payable' => 20274.37, 'customer_id' => 10],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'healthcare'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/001041', 'READY', 'Health Care/2026/CTG/06 June/1041.xlsx'],
            ['2026/000355', 'READY', 'Health Care/2026/CTG/06 June/355.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([30274.37, 30274.37, null, 30274.37, 0], array_slice($bills[0], 5, 5));
        $this->assertEquals([30274.37, 30274.37, 10000, 20274.37, 0], array_slice($bills[1], 5, 5));
        $this->assertCount(18, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_dbl_layout_and_does_not_read_its_blank_template(): void
    {
        $this->dblWorkbook($this->root.'/DBL Pharma/CTG/1539.xlsx');
        $this->dblWorkbook($this->root.'/DBL Pharma/CTG/DBL PHARMA CTG.xlsx', '/HPL/CTG /2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001539', 'bill_type' => 'C&F', 'net_payable' => 30274.37, 'customer_id' => 8],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'dbl'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([['2026/001539', 'READY', 'DBL Pharma/CTG/1539.xlsx']], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([30274.37, 30274.37, null, 30274.37, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(9, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_radiant_group_on_both_sheet_names_and_skips_a_blank_form(): void
    {
        $this->radiantWorkbook($this->root.'/Radiant/2026/CTG/01 JANU TO 06 JUNE/690.xlsx', '690/RNCL/CTG/2026');
        $this->radiantWorkbook($this->root.'/Radiant/2026/CTG/01 JANU TO 06 JUNE/85.xlsx', 'BILL NO: 85/RPL/CTG/2026', 'Sheet1');
        $this->radiantWorkbook($this->root.'/Radiant/2025/DK/Radiant Pharmaceuticals DK.xlsx', 'BILL NO:00/RPL/DK/2020', 'PHARMACEUTICAL');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000690', 'bill_type' => 'C&F', 'net_payable' => 101322.86, 'customer_id' => 12],
            ['id' => 2, 'bill_no' => '2026/000085', 'bill_type' => 'C&F', 'net_payable' => 101322.86, 'customer_id' => 13],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'radiant'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/000690', 'RADIANT NUTRACEUTICALS LTD.', 'READY', 'Radiant/2026/CTG/01 JANU TO 06 JUNE/690.xlsx'],
            ['2026/000085', 'RADIANT PHARMACEUTICALS LTD.', 'READY', 'Radiant/2026/CTG/01 JANU TO 06 JUNE/85.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[1], $row[10], $row[3]], $bills));
        $this->assertEquals([101322.86, 101322.86, null, 101322.86, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(16, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_reckitt_layout_and_a_dhaka_bill_never_meets_the_chattogram_bill_of_the_same_number(): void
    {
        $this->reckittWorkbook($this->root.'/Reckitt Benckiser/2026/CTG/05 May/686.xlsx', '686/RBBL/CTG/2026');
        $this->reckittWorkbook($this->root.'/Reckitt Benckiser/2026/CTG/05 May/Reckitt Benckiser (BD) Ltd _CTG.xlsx', '/RBBL/CTG/2026');
        $this->reckittWorkbook($this->root.'/Reckitt Benckiser/2026/DK/03 Mar/11.xlsx', '11/RBBL/DK/2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000686', 'bill_type' => 'C&F', 'net_payable' => 64485.7, 'customer_id' => 15],
            ['id' => 2, 'bill_no' => '2026/100011', 'bill_type' => 'C&F', 'net_payable' => 64485.7, 'customer_id' => 15],
            ['id' => 3, 'bill_no' => '2026/000011', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 15],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'reckitt'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/000686', 'READY', 'Reckitt Benckiser/2026/CTG/05 May/686.xlsx'],
            ['2026/100011', 'READY', 'Reckitt Benckiser/2026/DK/03 Mar/11.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([64485.7, 64485.7, null, 64485.7, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(20, $this->rows($book, 'Items'));
    }

    public function test_it_reads_smc_cnf_and_transport_bills_and_keeps_the_dhaka_and_transport_numbers_apart(): void
    {
        $this->smcWorkbook($this->root.'/SMC/C&F BILL/2026/CTG/03 Mar/324.xlsx');
        $this->smcWorkbook($this->root.'/SMC/C&F BILL/2026/DK/08 AUG/95.xlsx', '95/DK/SMC/2026');
        $this->smcWorkbook($this->root.'/SMC/C&F BILL/2026/CTG/03 Mar/SMC CTG.xlsx', '/CTG/SMC/2026');
        $this->smcTransportWorkbook($this->root.'/SMC/SMC Transprot Bill/BILL_02 JOB_02.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000324', 'bill_type' => 'C&F', 'net_payable' => 35788.32, 'customer_id' => 16],
            ['id' => 2, 'bill_no' => '2026/100095', 'bill_type' => 'C&F', 'net_payable' => 35788.32, 'customer_id' => 16],
            ['id' => 3, 'bill_no' => '2026/000095', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 16],
            ['id' => 4, 'bill_no' => '2026/200002', 'bill_type' => 'Transport', 'net_payable' => 66000.0, 'customer_id' => 16],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'smc'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/000324', 'C&F', 'READY', 'SMC/C&F BILL/2026/CTG/03 Mar/324.xlsx'],
            ['2026/100095', 'C&F', 'READY', 'SMC/C&F BILL/2026/DK/08 AUG/95.xlsx'],
            ['2026/200002', 'Transport', 'READY', 'SMC/SMC Transprot Bill/BILL_02 JOB_02.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[2], $row[10], $row[3]], $bills));
        // The income tax on the commission is the deduction; the customs duty is the advance.
        $this->assertEquals([1489980.8, 1489980.8, 1452244.41, 35788.32, 1948.07], array_slice($bills[0], 5, 5));
        $this->assertEquals([66000, 66000, null, 66000, 0], array_slice($bills[2], 5, 5));
        $this->assertCount(17, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_syngenta_layout_with_cg_and_dk_numbers_and_leaves_the_work_bin_and_blank_form_out(): void
    {
        $this->syngentaWorkbook($this->root.'/Syngenta/2026/CTG/09 September/1884.xlsx');
        $this->syngentaWorkbook($this->root.'/Syngenta/2026/DK/09 NOV/280.xlsx', '280/SBL/DK/2026');
        $this->syngentaWorkbook($this->root.'/Syngenta/2026/CTG/09 September/New Syngenta CTG.xlsx', '/SBL/CG/2026');
        $this->syngentaWorkbook($this->root.'/Syngenta/2026/CTG/07 July/WORK BIN/1884.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001884', 'bill_type' => 'C&F', 'net_payable' => 245593.13, 'customer_id' => 17],
            ['id' => 2, 'bill_no' => '2026/100280', 'bill_type' => 'C&F', 'net_payable' => 245593.13, 'customer_id' => 17],
            ['id' => 3, 'bill_no' => '2026/000280', 'bill_type' => 'C&F', 'net_payable' => 5.0, 'customer_id' => 17],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'syngenta'])
            ->expectsOutputToContain('Skipped folder: Syngenta/2026/CTG/07 July/WORK BIN')
            ->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/001884', 'READY', 'Syngenta/2026/CTG/09 September/1884.xlsx'],
            ['2026/100280', 'READY', 'Syngenta/2026/DK/09 NOV/280.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[10], $row[3]], $bills));
        $this->assertEquals([1936383.59, 1936383.59, 1690790.46, 245593.13, 0], array_slice($bills[0], 5, 5));
        $this->assertSame(['DUTY', 'DUTY'], array_column($bills, 12), 'The form says Syngenta paid the duty itself.');
        $this->assertCount(18, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_renata_standard_sheet_with_its_transport_block_and_the_printed_bill_and_skips_the_warehouse_file(): void
    {
        $this->renataWorkbook($this->root.'/Renata PLC/Renata C&F Bill/2026/CTG/02 Feb/164.xlsx');
        $this->billReportWorkbook($this->root.'/Renata PLC/Renata C&F Bill/2026/CTG/05 May/553.xlsx', 'CNF_IMCTG-RL-2026-000553');
        $this->rawSheet($this->root.'/Renata PLC/WareHouse/RENATA WAREHOUE BILL 08 Aug 3080.xlsx');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/164', 'bill_type' => 'C&F', 'net_payable' => 15131.0, 'customer_id' => 18],
            ['id' => 2, 'bill_no' => '2026/165', 'bill_type' => 'Transport', 'net_payable' => 11500.0, 'customer_id' => 18],
            ['id' => 3, 'bill_no' => '2026/553', 'bill_type' => 'C&F', 'net_payable' => 134195.56, 'customer_id' => 18],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'renata'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/164', 'C&F', 'READY', 'Renata PLC/Renata C&F Bill/2026/CTG/02 Feb/164.xlsx'],
            ['2026/165', 'Transport', 'READY', 'Renata PLC/Renata C&F Bill/2026/CTG/02 Feb/164.xlsx'],
            ['2026/553', 'C&F', 'READY', 'Renata PLC/Renata C&F Bill/2026/CTG/05 May/553.xlsx'],
        ], array_map(fn (array $row) => [$row[0], $row[2], $row[10], $row[3]], $bills));
        $this->assertEquals([15131, 15131, null, 15131, 0], array_slice($bills[0], 5, 5));
        $this->assertEquals([634195.56, 634195.56, 500000, 134195.56, 0], array_slice($bills[2], 5, 5));
        $this->assertCount(14, $this->rows($book, 'Items'));
    }

    public function test_a_bill_the_database_lacks_gets_the_customer_of_its_company_letters_in_a_folder_of_several_customers(): void
    {
        $month = $this->root.'/PADMA/2026/CTG/02 Feb';
        $this->padmaWorkbook($month.'/175.xlsx', '175/PBL/CTG/2026');
        $this->padmaWorkbook($month.'/176.xlsx', '176/PLTL/CTG/2026');
        $this->padmaWorkbook($month.'/177.xlsx', '177/PBL/CTG/2026');
        $this->padmaWorkbook($month.'/178.xlsx', '178/PLTL/CTG/2026');
        $this->padmaWorkbook($month.'/179.xlsx', '179/PXY/CTG/2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000175', 'bill_type' => 'C&F', 'net_payable' => 1000, 'customer_id' => 20],
            ['id' => 2, 'bill_no' => '2026/000176', 'bill_type' => 'C&F', 'net_payable' => 1000, 'customer_id' => 19],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'padma'])->assertSuccessful();

        $byBill = [];
        foreach ($this->rows(IOFactory::load($this->out), 'Bills') as $row) {
            $byBill[$row[0]] = $row[1];
        }

        $this->assertSame('PADMA BLOWING LTD.', $byBill['2026/000175']);
        $this->assertSame('PADMA LAMI TUBE LTD.', $byBill['2026/000176']);
        $this->assertSame('PADMA BLOWING LTD.', $byBill['2026/000177']);
        $this->assertSame('PADMA LAMI TUBE LTD.', $byBill['2026/000178']);
        // Letters no bill of the folder has: the folder holds several customers, so no name is guessed.
        $this->assertEmpty($byBill['2026/000179']);
    }

    public function test_a_bill_the_database_lacks_gets_the_customer_the_file_names_under_address(): void
    {
        $month = $this->root.'/PADMA/2026/CTG/02 Feb';
        $this->padmaWorkbook($month.'/175.xlsx', '175/PBL/CTG/2026');
        $this->padmaWorkbook($month.'/176.xlsx', '176/PLTL/CTG/2026');
        $this->padmaWorkbook($month.'/179.xlsx', '179/PXY/CTG/2026');
        $this->padmaWorkbook($month.'/180.xlsx', '180/PXY/CTG/2026');
        $this->padmaWorkbook($month.'/181.xlsx', '181/PXY/CTG/2026');
        foreach (['179' => 'PADMA CANS & CLOSURES LTD.', '180' => 'PADMA LAMI', '181' => 'PADMA PAPER MILLS LTD.'] as $serial => $name) {
            $book = IOFactory::load($month.'/'.$serial.'.xlsx');
            $book->getSheetByName('BILL')->setCellValue('A9', 'ADDRESS:')->setCellValue('A10', $name);
            IOFactory::createWriter($book, 'Xlsx')->save($month.'/'.$serial.'.xlsx');
        }
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000175', 'bill_type' => 'C&F', 'net_payable' => 1000, 'customer_id' => 20],
            ['id' => 2, 'bill_no' => '2026/000176', 'bill_type' => 'C&F', 'net_payable' => 1000, 'customer_id' => 19],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'padma'])->assertSuccessful();

        $byBill = [];
        $notes = [];
        foreach ($this->rows(IOFactory::load($this->out), 'Bills') as $row) {
            $byBill[$row[0]] = $row[1];
            $notes[$row[0]] = $row[11];
        }

        $this->assertSame('PADMA CANS & CLOSURES LTD.', $byBill['2026/000179']);
        // A customer the database does not have: the name in the file is shown and the note says where it is from.
        $this->assertSame('PADMA PAPER MILLS LTD.', $byBill['2026/000181']);
        $this->assertStringContainsString('The customer name is from the file', $notes['2026/000181']);
        // A name cut short in the file is taken when only one customer name starts with it.
        $this->assertSame('PADMA LAMI TUBE LTD.', $byBill['2026/000180']);
    }

    public function test_it_reads_all_three_padma_forms_and_a_dhaka_bill_never_meets_the_chattogram_bill_of_the_same_number(): void
    {
        $this->padmaWorkbook($this->root.'/PADMA/2026/CTG/02 Feb/175.xlsx', '175/PBL/CTG/2026');
        $this->billReportWorkbook($this->root.'/PADMA/2026/CTG/04 Apr/459.xlsx', 'CNF_IMCTG-PLTL-2026-000459');
        $this->padmaBill2Workbook($this->root.'/PADMA/2026/CTG/08 August/1630.xlsx');
        $this->padmaWorkbook($this->root.'/PADMA/2026/DK/02 Feb/02 Importer.xlsx', '02/PLTL/DK/2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/175', 'bill_type' => 'C&F', 'net_payable' => 42666.26, 'customer_id' => 20],
            ['id' => 2, 'bill_no' => '2026/459', 'bill_type' => 'C&F', 'net_payable' => 134195.56, 'customer_id' => 19],
            ['id' => 3, 'bill_no' => '2026/1630', 'bill_type' => 'C&F', 'net_payable' => 47964.38, 'customer_id' => 21],
            ['id' => 4, 'bill_no' => '2026/100002', 'bill_type' => 'C&F', 'net_payable' => 42666.26, 'customer_id' => 19],
            ['id' => 5, 'bill_no' => '2026/002', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 19],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'padma'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/175', 'PADMA BLOWING LTD.', 'READY'],
            ['2026/459', 'PADMA LAMI TUBE LTD.', 'READY'],
            ['2026/1630', 'PADMA CANS & CLOSURES LTD.', 'READY'],
            ['2026/100002', 'PADMA LAMI TUBE LTD.', 'READY'],
        ], array_map(fn (array $row) => [$row[0], $row[1], $row[10]], $bills));
        $this->assertEquals([2075597.72, 2075597.72, 2032931.46, 42666.26, 0], array_slice($bills[0], 5, 5));
        $this->assertCount(26, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_printed_bill_of_aristo_and_of_a_renata_transport_bill(): void
    {
        $this->billReportWorkbook($this->root.'/Aristo Pharmaceuticals Ltd/2026/CTG/05 May/893.xlsx', 'CNF_IMCTG-APL-2026-000893');
        $this->billReportWorkbook($this->root.'/Aristo Pharmaceuticals Ltd/2026/CTG/05 May/894.xlsx', 'TRN_IMCTG-APL-2026-000894');
        $this->billReportWorkbook($this->root.'/Renata PLC/Renata C&F Bill/2026/CTG/05 May/761.xlsx', 'TRN_IMCTG-RL-2026-000761');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/000893', 'bill_type' => 'C&F', 'net_payable' => 134195.56, 'customer_id' => 2],
            ['id' => 2, 'bill_no' => '2026/000894', 'bill_type' => 'Transport', 'net_payable' => 134195.56, 'customer_id' => 2],
            ['id' => 3, 'bill_no' => '2026/000761_PB', 'bill_type' => 'Transport', 'net_payable' => 134195.56, 'customer_id' => 18],
            ['id' => 4, 'bill_no' => '2026/000761', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 18],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out])->assertSuccessful();

        $bills = $this->rows(IOFactory::load($this->out), 'Bills');
        $this->assertSame([
            ['2026/000893', 'C&F', 'ARISTOPHARMA LIMITED', 'READY'],
            ['2026/000894', 'Transport', 'ARISTOPHARMA LIMITED', 'READY'],
            ['2026/000761_PB', 'Transport', 'RENATA PLC.', 'READY'],
        ], array_map(fn (array $row) => [$row[0], $row[2], $row[1], $row[10]], $bills));
    }

    public function test_it_reads_the_odessa_layout_and_lists_a_transport_block_the_database_does_not_have(): void
    {
        $this->odessaWorkbook($this->root.'/Odessa Fashion Ltd/2026/CTG/07 APRIL/108.xlsx', '108/OFL/CTG/2026', '109/T/OFL/CTG/2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/108', 'bill_type' => 'C&F', 'net_payable' => 4122.94, 'customer_id' => 22],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'odessa'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([
            ['2026/108', 'C&F', 'READY'],
            ['2026/000109', 'Transport', 'NEW_BILL'],
        ], array_map(fn (array $row) => [$row[0], $row[2], $row[10]], $bills));
        // Five lines of the saved bill and the one line of the new Transport bill.
        $this->assertCount(6, $this->rows($book, 'Items'));
    }

    public function test_a_new_bill_shows_its_job_date_papers_and_amounts(): void
    {
        $path = $this->odessaWorkbook($this->root.'/Odessa Fashion Ltd/2026/CTG/07 APRIL/108.xlsx', '108/OFL/CTG/2026');
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('BILL');
        $sheet->setCellValue('F8', 'DATE:')->setCellValue('G8', '12-04-2026');
        $sheet->setCellValue('A9', 'JOB NO:')->setCellValue('B9', '75/2026');
        $sheet->setCellValue('A10', 'DESCRIPTION OF GOODS:')->setCellValue('C10', 'COTTON YARN');
        $sheet->setCellValue('A11', 'L.C NO:')->setCellValueExplicit('B11', '0000134626010012', DataType::TYPE_STRING);
        $sheet->setCellValue('A12', 'B/E NO:')->setCellValue('B12', 'C-123456')->setCellValue('F12', 'DT:')->setCellValue('G12', '10-04-2026');
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        DB::table('chevron_bills')->insert(['id' => 1, 'bill_no' => '2026/000999', 'bill_type' => 'C&F', 'net_payable' => 1, 'customer_id' => 22]);
        DB::table('chevron_jobs')->insert(['id' => 5, 'job_no' => 'CF_IMCTG-2026-000075', 'customer_id' => 22]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'odessa'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $rows = $book->getSheetByName('NewBills')->toArray(null, false, false, false);
        $this->assertCount(2, $rows);
        $bill = array_combine($rows[0], $rows[1]);

        $this->assertSame(
            ['2026/000108', 'ODESSA FASHIONS LTD.', 'C&F', 'CTG', '2026-04-12', '75/2026', 'CF_IMCTG-2026-000075', 'NEW_BILL', 'COTTON YARN', '0000134626010012', 'C-123456', '2026-04-10'],
            array_map(fn (string $column) => $bill[$column], ['bill_no', 'customer', 'bill_type', 'branch', 'bill_date', 'job_in_file', 'job_no', 'status', 'goods', 'lc_no', 'be_no', 'be_date']),
        );
        $this->assertEquals([4122.94, 4122.94], [$bill['lines_total'], $bill['net_amount']]);
        $this->assertCount(5, $this->rows($book, 'Items'));
        $this->assertSame(1, DB::table('chevron_bills')->count());
    }

    public function test_it_reads_nas_freights_bills_and_a_dhaka_bill_never_meets_the_chattogram_bill_of_the_same_number(): void
    {
        $this->nasFreightsWorkbook($this->root.'/NAS F&L/CTG/10 October/2687.xlsm', '2687/NFL/CTG/2026');
        $this->nasFreightsWorkbook($this->root.'/NAS F&L/DK/12 DECEMBER/399.xlsm', '399/NFL/DK/2026');
        $this->billReportWorkbook($this->root.'/NAS F&L/CTG/09 SEP/970.xlsx', 'CNF_EXCTG-RL-2026-000970');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/2687', 'bill_type' => 'C&F', 'net_payable' => 6020.36, 'customer_id' => 23],
            ['id' => 2, 'bill_no' => '2026/100399', 'bill_type' => 'C&F', 'net_payable' => 6020.36, 'customer_id' => 23],
            ['id' => 3, 'bill_no' => '2026/399', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 23],
            ['id' => 4, 'bill_no' => '2026/000970', 'bill_type' => 'C&F', 'net_payable' => 134195.56, 'customer_id' => 23],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'nas-freights'])->assertSuccessful();

        $bills = $this->rows(IOFactory::load($this->out), 'Bills');
        $this->assertSame([
            ['2026/000970', 'NAS Freights & Logistics Ltd.', 'READY'],
            ['2026/2687', 'NAS Freights & Logistics Ltd.', 'READY'],
            ['2026/100399', 'NAS Freights & Logistics Ltd.', 'READY'],
        ], array_map(fn (array $row) => [$row[0], $row[1], $row[10]], $bills));
        $this->assertEquals([634195.56, 634195.56, 500000, 134195.56, 0], array_slice($bills[0], 5, 5));
        $this->assertEquals([6020.36, 6020.36, null, 6020.36, 0], array_slice($bills[1], 5, 5));
    }

    public function test_it_reads_nas_trading_cnf_bill_with_its_advance_and_leaves_the_detail_form_out(): void
    {
        $this->nasTradingWorkbook($this->root.'/NAS Trading/CTG/07 July/1211.xls', '1211/NAS/CTG/2026');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/1211', 'bill_type' => 'C&F', 'net_payable' => 21551.8, 'customer_id' => 24],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'nas-trading'])->assertSuccessful();

        $book = IOFactory::load($this->out);
        $bills = $this->rows($book, 'Bills');
        $this->assertSame([['2026/1211', 'NAS TRADING', 'READY']], array_map(fn (array $row) => [$row[0], $row[1], $row[10]], $bills));
        $this->assertEquals([1131551.8, 1131551.8, 1110000, 21551.8, 0], array_slice($bills[0], 5, 5));
        $this->assertSame('ADVANCE', $bills[0][12]);
        $this->assertCount(3, $this->rows($book, 'Items'));
    }

    public function test_it_reads_the_small_customers_with_their_transport_bill_and_the_branch_of_each_number(): void
    {
        $this->smallCustomerWorkbook($this->root.'/COATS BD LTD/2026/CTG/10 October/1940.xlsm', '1940/CBL/CTG/2026', 'BILL', 10000);
        $this->smallCustomerWorkbook($this->root.'/Denim Agro Chemicals/2025/CTG/118.xls', 'BILL NO: 118/DAC/CTG/2026', 'RF');
        $this->smallCustomerWorkbook($this->root.'/DSM/DK/255.xlsm', '255/DSM/CTG/2026');
        $this->smallCustomerWorkbook($this->root.'/Coca Cola/Coca-Cola.xlsx', '/CCBBL/IMP/CTG/2025');
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'bill_no' => '2026/001940', 'bill_type' => 'C&F', 'net_payable' => 13593.3, 'customer_id' => 25],
            ['id' => 2, 'bill_no' => '2026/001940_PB', 'bill_type' => 'Transport', 'net_payable' => 11500.0, 'customer_id' => 25],
            ['id' => 3, 'bill_no' => '2026/118', 'bill_type' => 'C&F', 'net_payable' => 13593.3, 'customer_id' => 26],
            ['id' => 4, 'bill_no' => '2026/100255', 'bill_type' => 'C&F', 'net_payable' => 13593.3, 'customer_id' => 27],
            ['id' => 5, 'bill_no' => '2026/000255', 'bill_type' => 'C&F', 'net_payable' => 1.0, 'customer_id' => 27],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'small-customers'])->assertSuccessful();

        $bills = $this->rows(IOFactory::load($this->out), 'Bills');
        $this->assertSame([
            ['2026/001940', 'C&F', 'COATS BANGLADESH  LTD.', 'READY'],
            ['2026/001940_PB', 'Transport', 'COATS BANGLADESH  LTD.', 'READY'],
            ['2026/100255', 'C&F', 'DSM NUTRITIONAL PRODUCTS (THAILAND) LTD.', 'READY'],
            ['2026/118', 'C&F', 'DANIM AGRO CHEMICALS.', 'READY'],
        ], array_map(fn (array $row) => [$row[0], $row[2], $row[1], $row[10]], $bills));
        $this->assertEquals([13593.3, 13593.3, null, 13593.3, 0], array_slice($bills[0], 5, 5));
        $this->assertEquals([11500, 11500, null, 11500, 0], array_slice($bills[1], 5, 5));
    }

    public function test_it_reads_one_everest_folder_when_the_other_is_missing(): void
    {
        $this->everestWorkbook($this->root.'/EVERST AGROGENICS LTD/2026/07 JULY/1217.xls', 1217);
        DB::table('chevron_bills')->insert([
            ['id' => 2, 'bill_no' => '2026/001217', 'bill_type' => 'C&F', 'net_payable' => 46209.9, 'customer_id' => 7],
        ]);

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'everest'])
            ->expectsOutputToContain('Folder not found: Everest Pharmaceruticals Ltd')
            ->assertSuccessful();

        $this->assertSame([['2026/001217', 'READY']], array_map(fn (array $row) => [$row[0], $row[10]], $this->rows(IOFactory::load($this->out), 'Bills')));
    }

    private function rawSheet(string $path): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Sheet1')->setCellValue('F6', 'Additional Bill-01');
        mkdir(dirname($path), 0775, true);
        (new Xlsx($book))->save($path);
    }

    public function test_it_lists_a_file_that_cannot_be_opened(): void
    {
        $path = $this->root.'/British American Tobacco/2026/CTG/broken.xlsx';
        mkdir(dirname($path), 0775, true);
        file_put_contents($path, "PK\x03\x04garbage-garbage-garbage");

        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--out' => $this->out, '--customer' => 'bat'])->assertSuccessful();

        $problems = $this->rows(IOFactory::load($this->out), 'Problems');
        $this->assertSame([['FILE_UNREADABLE', 'British American Tobacco/2026/CTG/broken.xlsx']], array_map(fn (array $row) => [$row[0], $row[3]], $problems));
    }

    public function test_it_stops_when_the_folder_or_the_customer_is_unknown(): void
    {
        $this->artisan('chevron:export-bill-details', ['folder' => $this->root.'/missing'])->expectsOutputToContain('Folder not found')->assertFailed();
        $this->artisan('chevron:export-bill-details', ['folder' => $this->root, '--customer' => 'nobody'])->expectsOutputToContain('No layout matches')->assertFailed();
        $this->assertFileDoesNotExist($this->out);
    }

    /**
     * The rows of a sheet without its header row.
     *
     * @return list<list<mixed>>
     */
    private function rows(Spreadsheet $book, string $sheet): array
    {
        return array_slice($book->getSheetByName($sheet)->toArray(null, false, false, false), 1);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('customer_id')->nullable();
            $table->string('prefix', 20)->nullable();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->unique();
            $table->string('statement_bill_no')->nullable();
            $table->string('bill_type')->nullable();
            $table->decimal('net_payable', 15, 2)->default(0);
            $table->decimal('advance_amount', 15, 2)->default(0);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->date('bill_date')->nullable();
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->unsignedBigInteger('customer_id')->nullable();
            foreach (['party_name', 'goods_name', 'lc_no', 'be_no', 'bl_no', 'hbi_hawb_no', 'mbl_mawb_no', 'invoice_no'] as $column) {
                $table->string($column)->nullable();
            }
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(false);
        });
    }
}

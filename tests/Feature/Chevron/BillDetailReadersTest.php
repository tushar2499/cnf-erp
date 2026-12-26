<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\AristoBillDetailReader;
use App\Services\Chevron\BillDetails\BatBillDetailReader;
use App\Services\Chevron\BillDetails\BeximcoBillDetailReader;
use App\Services\Chevron\BillDetails\BillDetailBlock;
use App\Services\Chevron\BillDetails\DblPharmaBillDetailReader;
use App\Services\Chevron\BillDetails\DhakaIceCreamBillDetailReader;
use App\Services\Chevron\BillDetails\EverestBillDetailReader;
use App\Services\Chevron\BillDetails\HealthcareBillDetailReader;
use App\Services\Chevron\BillDetails\NasFreightsBillDetailReader;
use App\Services\Chevron\BillDetails\NasTradingBillDetailReader;
use App\Services\Chevron\BillDetails\NevianBillDetailReader;
use App\Services\Chevron\BillDetails\NuvistaBillDetailReader;
use App\Services\Chevron\BillDetails\OdessaBillDetailReader;
use App\Services\Chevron\BillDetails\PadmaBillDetailReader;
use App\Services\Chevron\BillDetails\RadiantBillDetailReader;
use App\Services\Chevron\BillDetails\ReckittBillDetailReader;
use App\Services\Chevron\BillDetails\RenataBillDetailReader;
use App\Services\Chevron\BillDetails\SmallCustomerBillDetailReader;
use App\Services\Chevron\BillDetails\SmcBillDetailReader;
use App\Services\Chevron\BillDetails\SyngentaBillDetailReader;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesBillDetailWorkbooks;
use Tests\TestCase;

class BillDetailReadersTest extends TestCase
{
    use CreatesBillDetailWorkbooks;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bill-details-'.uniqid();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_the_bat_reader_finds_the_cnf_and_transport_bill_of_a_sheet(): void
    {
        $path = $this->batWorkbook($this->directory.'/700.xlsx');

        $blocks = (new BatBillDetailReader)->read(IOFactory::load($path)->getSheetByName('BILL'), '700.xlsx');

        $this->assertCount(2, $blocks);

        [$cnf, $transport] = $blocks;
        $this->assertSame(['2026', 700, BillDetailBlock::TYPE_CNF, true], [$cnf->year, $cnf->serial, $cnf->type, $cnf->hasTable]);
        $this->assertSame(13, $cnf->row);
        // The Non Receiptable and Receiptable parts are both read; section titles and the TOTAL TK= rows are not lines.
        $this->assertSame([
            'Sea -Agency Commission for 1st container-CTG Part FCL'     => 11500.0,
            '100% examination at port - up to 3 containers Part FCL'    => 6850.0,
            'Welfare Fund (Import) (as per receipt attached with bill)' => 100.0,
            'Shipping Agent Charge (as per receipt attached with bill)' => 2390.0,
        ], array_column(array_map(fn ($line) => [$line->particular, $line->amount], $cnf->lines), 1, 0));
        $this->assertSame(20840.0, $cnf->linesTotal());
        $this->assertSame(20840.0, $cnf->fileTotal);
        $this->assertNull($cnf->advance);

        $this->assertSame(['2026', 700, BillDetailBlock::TYPE_TRANSPORT], [$transport->year, $transport->serial, $transport->type]);
        $this->assertSame(72, $transport->row);
        $this->assertSame(49500.0, $transport->linesTotal());
        $this->assertSame(49500.0, $transport->fileTotal);
    }

    public function test_the_bat_reader_reads_the_saved_value_of_a_formula_not_a_recalculation(): void
    {
        $path = $this->batWorkbook($this->directory.'/700.xlsx');

        $blocks = (new BatBillDetailReader)->read(IOFactory::load($path)->getSheetByName('BILL'), '700.xlsx');

        // J27 is =H27+(H27*I27); its saved value is 11500.
        $this->assertSame(11500.0, $blocks[0]->lines[0]->amount);
    }

    public function test_the_bat_reader_only_takes_the_sheet_named_bill(): void
    {
        $reader = new BatBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'BILL'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Report'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Statement Info'));
    }

    public function test_a_number_without_the_prefix_or_with_the_old_smc_prefix_is_read(): void
    {
        $apl = IOFactory::load($this->aristoWorkbook($this->directory.'/1623.xlsx'))->getSheetByName('APL');
        $apl->setCellValue('A8', 'BILL NO: 1623/2026');
        $this->assertSame(1623, (new AristoBillDetailReader)->read($apl, '1623.xlsx')[0]->serial);

        $smc = IOFactory::load($this->smcWorkbook($this->directory.'/2579.xlsx', '2579/CTG/SMTC/2026'))->getSheetByName('SMC');
        $this->assertSame(2579, (new SmcBillDetailReader)->read($smc, '2579.xlsx')[0]->serial);
    }

    public function test_the_aristo_reader_finds_both_bills_and_the_advance(): void
    {
        $path = $this->aristoWorkbook($this->directory.'/1765-1766.xlsx');

        $blocks = (new AristoBillDetailReader)->read(IOFactory::load($path)->getSheetByName('APL'), '1765-1766.xlsx');

        $this->assertCount(2, $blocks);

        [$cnf, $transport] = $blocks;
        $this->assertSame(['2026', 1765, BillDetailBlock::TYPE_CNF], [$cnf->year, $cnf->serial, $cnf->type]);
        // CUSTOMS has no amount, so it is not a line. The NOC line is a formula.
        $this->assertSame(
            ['DUTY A/C & CASH', 'WELFARE FUND (IMPORT)', 'NOC CHARGE (3160+3720)', 'AGENCY COMMISSION @ 0.20% ON ASSESSABLE VALUE'],
            array_map(fn ($line) => $line->particular, $cnf->lines),
        );
        $this->assertSame(6880.0, $cnf->lines[2]->amount);
        $this->assertSame(949434.84, $cnf->linesTotal());
        $this->assertSame(949434.84, $cnf->fileTotal);
        $this->assertSame(920873.45, $cnf->advance);

        $this->assertSame(['2026', 1766, BillDetailBlock::TYPE_TRANSPORT], [$transport->year, $transport->serial, $transport->type]);
        $this->assertSame(20000.0, $transport->linesTotal());
        $this->assertNull($transport->advance);
    }

    public function test_the_beximco_reader_reads_the_lines_including_a_negative_one_and_the_cash_indent(): void
    {
        $path = $this->beximcoWorkbook($this->directory.'/111.xlsx');

        $blocks = (new BeximcoBillDetailReader)->read(IOFactory::load($path)->getSheetByName('Bill'), '111.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 111, null, true, 6], [$block->year, $block->serial, $block->type, $block->hasTable, $block->row]);
        // The two part titles and the line without an amount (B/L Charge) are not lines.
        $this->assertSame([
            'Customs Duty'                                        => 3605080.62,
            'Less E-Payment'                                      => -3605080.62,
            'CC & FAA FEE NO:0076 DT. 09-08-2026'                 => 150.0,
            'Stamp Charge (130 X 08)'                             => 1040.0,
            'Agency Commission'                                   => 246513.49,
            'Documentation Charge (PER CONTAINER CHARGE 1000X06)' => 6000.0,
        ], array_column(array_map(fn ($line) => [$line->particular, $line->amount], $block->lines), 1, 0));
        $this->assertSame(253703.49, $block->linesTotal());
        $this->assertSame(253703.49, $block->fileTotal);
        $this->assertSame(131657.0, $block->advance);
    }

    public function test_the_beximco_reader_only_takes_the_sheet_named_bill_and_skips_a_blank_template(): void
    {
        $reader = new BeximcoBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'Bill'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Remarks'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sheet1'));

        $sheet = IOFactory::load($this->beximcoWorkbook($this->directory.'/template.xlsx'))->getSheetByName('Bill');
        $sheet->setCellValue('A6', 'BILL NO: BPL/CTG/2026/');

        $this->assertSame([], $reader->read($sheet, 'template.xlsx'));
    }

    public function test_the_dhaka_reader_keeps_the_cnf_bill_and_leaves_out_the_detail_form_above_it(): void
    {
        $path = $this->dhakaWorkbook($this->directory.'/375.xlsx');

        $blocks = (new DhakaIceCreamBillDetailReader)->read(IOFactory::load($path)->getSheetByName('DICIL'), '375.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 375, '', BillDetailBlock::TYPE_CNF, true, 56], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        $this->assertSame([
            "OTHER'S COST"            => 8721749.63,
            'CNF COMMISSION'          => 54191.15,
            'WELFARE FUND AND OTHERS' => 51000.0,
        ], array_column(array_map(fn ($line) => [$line->particular, $line->amount], $block->lines), 1, 0));
        $this->assertSame(8826940.78, $block->linesTotal());
        $this->assertSame(8826940.78, $block->fileTotal);
        // The advance has no label in these files: it is the number between TOTAL TK. and BALANCE TK.
        $this->assertSame(8770000.0, $block->advance);
    }

    public function test_the_dhaka_reader_keeps_a_detail_form_when_it_is_the_only_bill_and_turns_the_d_suffix_into_pb(): void
    {
        $path = $this->dhakaWorkbook($this->directory.'/444_D.xlsx', 444, false, 'D');

        $blocks = (new DhakaIceCreamBillDetailReader)->read(IOFactory::load($path)->getSheetByName('DICIL'), '444_D.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame([444, 'PB', null], [$block->serial, $block->suffix, $block->type]);
        $this->assertSame('2026|444', $block->key());
        $this->assertSame(11545393.95, $block->linesTotal());
        $this->assertSame(11545393.95, $block->fileTotal);
        $this->assertSame(8182000.0, $block->advance);
    }

    public function test_the_dhaka_reader_never_reads_the_transport_form_on_the_right_or_the_ace_t_sheet(): void
    {
        $reader = new DhakaIceCreamBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'DICIL'));
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'DHAKA ICE'));
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'ICEcream'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'ACE T'));

        $book = IOFactory::load($this->dhakaWorkbook($this->directory.'/375.xlsx'));
        $particulars = array_map(fn ($line) => $line->particular, $reader->read($book->getSheetByName('DICIL'), '375.xlsx')[0]->lines);

        $this->assertNotContains('Transport form line that must not be read', $particulars);
    }

    public function test_the_nuvista_reader_reads_the_lines_the_total_and_the_customs_duty_advance(): void
    {
        $path = $this->nuvistaWorkbook($this->directory.'/1141.xlsx');

        $blocks = (new NuvistaBillDetailReader)->read(IOFactory::load($path)->getSheetByName('Bill'), '1141.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 1141, '', null, true, 6], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        $this->assertCount(11, $block->lines);
        $this->assertSame(['Customs Duty', 79222.71], [$block->lines[0]->particular, $block->lines[0]->amount]);
        // The sheet keeps 10,731.3042; the line is the 2 decimals the bill shows.
        $this->assertContains(10731.3, array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(127428.04, $block->linesTotal());
        $this->assertSame(127428.04, $block->fileTotal);
        $this->assertSame(79222.71, $block->advance);
    }

    public function test_the_nuvista_reader_never_reads_the_right_block_or_other_sheets_or_a_blank_template(): void
    {
        $reader = new NuvistaBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'Bill'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Remarks'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Report'));

        $sheet = IOFactory::load($this->nuvistaWorkbook($this->directory.'/1141.xlsx'))->getSheetByName('Bill');
        $particulars = array_map(fn ($line) => $line->particular, $reader->read($sheet, '1141.xlsx')[0]->lines);
        $this->assertNotContains('Right block text that must not be read', $particulars);

        $sheet->setCellValue('A6', 'BILL NO: NP/CTG/2026/');
        $this->assertSame([], $reader->read($sheet, 'Nuvista CTG new.xlsx'));
    }

    public function test_the_nuvista_reader_leaves_the_advance_empty_when_the_file_has_no_less_line(): void
    {
        $sheet = IOFactory::load($this->nuvistaWorkbook($this->directory.'/441.xlsx', 441))->getSheetByName('Bill');
        $sheet->setCellValue('E39', null);
        $sheet->setCellValue('G39', null);

        $block = (new NuvistaBillDetailReader)->read($sheet, '441 Part_B CANCLE.xlsx')[0];

        $this->assertNull($block->advance);
        $this->assertSame(441, $block->serial);
    }

    public function test_the_everest_reader_reads_both_customers_with_or_without_the_bill_no_label_and_an_empty_advance(): void
    {
        $reader = new EverestBillDetailReader;

        $agro = IOFactory::load($this->everestWorkbook($this->directory.'/1217.xlsx'))->getSheetByName('Bill');
        $blocks = $reader->read($agro, '1217.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 1217, '', BillDetailBlock::TYPE_CNF, true, 6], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        // The customs duty line has no amount, so it is not a line. The sheet keeps 5,657.11911; the line is 5,657.12.
        $this->assertSame(
            [11467.78, 10525.0, 3360.0, 5657.12, 200.0, 15000.0],
            array_map(fn ($line) => $line->amount, $block->lines),
        );
        $this->assertSame(46209.9, $block->linesTotal());
        $this->assertSame(46209.9, $block->fileTotal);
        $this->assertNull($block->advance);

        $pharma = IOFactory::load($this->everestWorkbook($this->directory.'/479.xlsx', 479, 'EPL', 26209.9, true))->getSheetByName('Bill');
        $block = $reader->read($pharma, '479.xlsx')[0];

        $this->assertSame([479, 26209.9], [$block->serial, $block->advance]);
    }

    public function test_the_everest_reader_takes_cash_indent_as_the_advance_and_never_reads_other_sheets_or_the_right_block(): void
    {
        $reader = new EverestBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'Bill'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sta_Inf'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Remarks'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'RF'));

        $sheet = IOFactory::load($this->everestWorkbook($this->directory.'/95.xlsx', 95, 'EAL', 1000.0))->getSheetByName('Bill');
        $sheet->setCellValue('E39', 'LESS CASH INDENT TK.');

        $block = $reader->read($sheet, '95.xlsx')[0];
        $this->assertSame(1000.0, $block->advance);
        $this->assertNotContains('Right block text that must not be read', array_map(fn ($line) => $line->particular, $block->lines));

        $sheet->setCellValue('A6', 'EPL/CTG/2026/');
        $this->assertSame([], $reader->read($sheet, 'Everest Pharmaceuticals CTG.xlsx'));
    }

    public function test_the_dbl_reader_finds_the_bill_number_in_column_h_and_reads_the_lines_and_the_total(): void
    {
        $path = $this->dblWorkbook($this->directory.'/1539.xlsx');

        $blocks = (new DblPharmaBillDetailReader)->read(IOFactory::load($path)->getSheetByName('PHARMA'), '1539.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 1539, '', BillDetailBlock::TYPE_CNF, true, 9], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        // Lines with a note but no amount, and the customs duty line, are not lines; the commission keeps 2 decimals.
        $this->assertSame(
            [100.0, 2900.0, 2224.87, 400.0, 7500.0, 575.0, 6000.0, 2000.0, 8574.5],
            array_map(fn ($line) => $line->amount, $block->lines),
        );
        $this->assertSame(30274.37, $block->linesTotal());
        $this->assertSame(30274.37, $block->fileTotal);
        $this->assertNull($block->advance);
    }

    public function test_the_healthcare_reader_reads_any_company_prefix_and_a_number_on_row_7(): void
    {
        $reader = new HealthcareBillDetailReader;

        foreach ([['1041/HPL/CTG /2026', 'H9', 1041], ['1067/HCL/CTG /2026', 'H9', 1067], ['1189/HfL/CTG /2026', 'H9', 1189], ['355/ SD/CTG /2026', 'H9', 355], ['105/HPL/CTG /2026', 'H7', 105], ['2007//HPL/CTG /2026', 'H9', 2007]] as [$billNo, $cell, $serial]) {
            $sheet = IOFactory::load($this->healthcareWorkbook($this->directory.'/bill.xlsx', $billNo))->getSheetByName('PHARMA');
            if ($cell !== 'H9') {
                $sheet->setCellValue('H9', null);
                $sheet->setCellValue($cell, $billNo);
            }

            $blocks = $reader->read($sheet, 'bill.xlsx');

            $this->assertCount(1, $blocks, $billNo);
            $this->assertSame([$serial, 30274.37, 30274.37, null], [$blocks[0]->serial, $blocks[0]->linesTotal(), $blocks[0]->fileTotal, $blocks[0]->advance], $billNo);
            $this->assertSame(BillDetailBlock::TYPE_CNF, $blocks[0]->type);
        }
    }

    public function test_the_healthcare_reader_finds_the_bill_on_another_company_sheet_and_the_blank_copies_give_no_block(): void
    {
        $reader = new HealthcareBillDetailReader;
        $book = IOFactory::load($this->healthcareWorkbook($this->directory.'/176.xlsx', '176/HCDSL/CTG /2026', 'DIAGONOSTIC', 10000.0));

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'SHELAIDAH DAIRY'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Statment Info'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'DATA'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sheet1'));

        $found = [];
        foreach (['PHARMA', 'CHEMICAL', 'DIAGONOSTIC', 'SHELAIDAH DAIRY'] as $name) {
            foreach ($reader->read($book->getSheetByName($name), '176.xlsx') as $block) {
                $found[] = [$name, $block->serial, $block->advance];
            }
        }

        $this->assertSame([['DIAGONOSTIC', 176, 10000.0]], $found);
    }

    public function test_the_nevian_reader_finds_every_part_by_its_label_wherever_the_rows_are(): void
    {
        $reader = new NevianBillDetailReader;

        foreach ([0, 2] as $shift) {
            $sheet = IOFactory::load($this->nevianWorkbook($this->directory.'/1167.xlsx', shift: $shift))->getSheetByName('Dependend Vendor Bill');

            $blocks = $reader->read($sheet, '1167.xlsx');

            $this->assertCount(1, $blocks, "shift $shift");
            $block = $blocks[0];
            $this->assertSame(['2026', 1167, null, true, 11 + $shift], [$block->year, $block->serial, $block->type, $block->hasTable, $block->row], "shift $shift");
            // The sub total rows, the courier line without an amount and the total are not lines.
            $this->assertSame(
                ['Agency Commission' => 4500.0, 'Non Chargeable C&F Commission & VAT' => 6650.68, 'Port Charge: (For Chattogram Port)' => 5464.59, 'NOC Charge' => 7532.5, 'Transport Charge' => 21850.0],
                array_column(array_map(fn ($line) => [$line->particular, $line->amount], $block->lines), 1, 0),
            );
            $this->assertSame(45997.77, $block->linesTotal());
            $this->assertSame(45997.77, $block->fileTotal);
            $this->assertNull($block->advance);
            $this->assertSame(0.7, $block->deductionLimit);
        }
    }

    public function test_the_nevian_reader_takes_the_dac_air_branch_as_dhaka_and_ignores_a_blank_template(): void
    {
        $reader = new NevianBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'Dependend Vendor Bill'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sheet1'));

        $sheet = IOFactory::load($this->nevianWorkbook($this->directory.'/39.xlsx', '39/NLP/IMP/DAC/2026'))->getSheetByName('Dependend Vendor Bill');
        $this->assertSame([100039], array_map(fn (BillDetailBlock $block) => $block->serial, $reader->read($sheet, '39.xlsx')));

        $sheet->setCellValue('AV11', '/NLP/IMP/CTG/2026');
        $this->assertSame([], $reader->read($sheet, 'Nevian Life CTG.xlsx'));
    }

    public function test_the_radiant_reader_reads_the_group_form_and_skips_lines_without_an_amount_and_the_j_text(): void
    {
        $sheet = IOFactory::load($this->radiantWorkbook($this->directory.'/690.xlsx'))->getSheetByName('Radiant_Group');

        $blocks = (new RadiantBillDetailReader)->read($sheet, '690.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 690, '', BillDetailBlock::TYPE_CNF, true, 9], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        // "CUSTOMS DUTY PAID BY RADIANT" has no amount; the commission keeps 2 decimals; the J text is never read.
        $this->assertSame([10000.0, 51962.33, 100.0, 230.0, 6355.53, 6800.0, 375.0, 25500.0], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame('WELFARE FUND (IMPORT) : 45437 DT.', $block->lines[2]->particular);
        $this->assertSame(101322.86, $block->linesTotal());
        $this->assertSame(101322.86, $block->fileTotal);
        $this->assertNull($block->advance);
    }

    public function test_the_radiant_reader_reads_an_old_sheet1_bill_with_the_bill_no_label_and_ignores_blank_forms(): void
    {
        $sheet = IOFactory::load($this->radiantWorkbook($this->directory.'/85.xlsx', 'BILL NO: 85/RPL/CTG/2026', 'Sheet1'))->getSheetByName('Sheet1');
        $this->assertSame([85], array_map(fn (BillDetailBlock $block) => $block->serial, (new RadiantBillDetailReader)->read($sheet, '85.xlsx')));

        $sheet->setCellValue('A9', 'BILL NO:00/RPL/DK/2020');
        $this->assertSame([], (new RadiantBillDetailReader)->read($sheet, 'template.xlsx'));

        $address = IOFactory::load($this->radiantWorkbook($this->directory.'/address.xlsx'))->getSheetByName('NUTRACEUTICALS');
        $this->assertSame([], (new RadiantBillDetailReader)->read($address, 'address.xlsx'));
        $this->assertSame(1, preg_match((new RadiantBillDetailReader)->sheetPattern(), 'Radiant_Group'));
        $this->assertSame(0, preg_match((new RadiantBillDetailReader)->sheetPattern(), 'STATEMENT INFO'));
    }

    public function test_the_reckitt_reader_counts_the_vat_lines_but_not_the_total_rows_or_part_titles(): void
    {
        $sheet = IOFactory::load($this->reckittWorkbook($this->directory.'/686.xlsx', '686/RBBL/CTG/2026', 5000.0))->getSheetByName('RECKITT');

        $blocks = (new ReckittBillDetailReader)->read($sheet, '686.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 686, BillDetailBlock::TYPE_CNF, 7], [$block->year, $block->serial, $block->type, $block->row]);
        $this->assertSame(
            [100.0, 2000.0, 3000.0, 4033.0, 1000.0, 1519.95, 21000.0, 3150.0, 15279.18, 13403.57],
            array_map(fn ($line) => $line->amount, $block->lines),
        );
        $this->assertContains('ADD VAT 15%', array_map(fn ($line) => $line->particular, $block->lines));
        $this->assertSame(64485.7, $block->linesTotal());
        $this->assertSame(64485.7, $block->fileTotal);
        $this->assertSame(5000.0, $block->advance);
    }

    public function test_the_reckitt_reader_ignores_the_blank_form_and_the_other_sheet(): void
    {
        $book = IOFactory::load($this->reckittWorkbook($this->directory.'/blank.xlsx'));
        $sheet = $book->getSheetByName('RECKITT');
        $sheet->setCellValue('A7', '/RBBL/CTG/2026');
        $this->assertSame([], (new ReckittBillDetailReader)->read($sheet, 'blank.xlsx'));

        $this->assertSame(0, preg_match((new ReckittBillDetailReader)->sheetPattern(), 'ACE T'));
    }

    public function test_the_smc_reader_reads_the_cnf_form_and_keeps_the_income_tax_row_out_of_the_advance(): void
    {
        $sheet = IOFactory::load($this->smcWorkbook($this->directory.'/324.xlsx'))->getSheetByName('SMC');

        $blocks = (new SmcBillDetailReader)->read($sheet, '324.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 324, '', BillDetailBlock::TYPE_CNF, true, 8], [$block->year, $block->serial, $block->suffix, $block->type, $block->hasTable, $block->row]);
        $this->assertSame([1452244.41, 100.0, 115.0, 3500.0, 3163.58, 24000.0, 6857.81], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(1489980.8, $block->linesTotal());
        $this->assertSame(1489980.8, $block->fileTotal);
        $this->assertSame(1452244.41, $block->advance);
    }

    public function test_the_smc_reader_reads_the_three_number_forms_and_a_port_vat_row_only_when_it_has_an_amount(): void
    {
        $old = IOFactory::load($this->smcWorkbook($this->directory.'/10.xlsx', 'BILL NO:   10/SMC/CTG/2025', 'RF'))->getSheetByName('RF');
        $this->assertSame(['2025', 10], array_map(fn (BillDetailBlock $block) => [$block->year, $block->serial], (new SmcBillDetailReader)->read($old, '10.xlsx'))[0]);

        $dhaka = IOFactory::load($this->smcWorkbook($this->directory.'/95.xlsx', '95/DK/SMC/2026'))->getSheetByName('SMC');
        $this->assertSame(100095, (new SmcBillDetailReader)->read($dhaka, '95.xlsx')[0]->serial);

        $without = (new SmcBillDetailReader)->read(IOFactory::load($this->smcWorkbook($this->directory.'/a.xlsx'))->getSheetByName('SMC'), 'a.xlsx')[0];
        $with = (new SmcBillDetailReader)->read(IOFactory::load($this->smcWorkbook($this->directory.'/b.xlsx', portVatAmount: true))->getSheetByName('SMC'), 'b.xlsx')[0];
        $this->assertCount(7, $without->lines);
        $this->assertCount(8, $with->lines);
        $this->assertSame(398.77, $with->lines[6]->amount);
        $this->assertSame('TOTAL PORT VAT TAKA= 398.77', $with->lines[6]->particular);
    }

    public function test_the_smc_reader_does_not_count_a_sub_total_row_as_a_line(): void
    {
        $sheet = IOFactory::load($this->smcWorkbook($this->directory.'/1890.xlsx'))->getSheetByName('SMC');
        $sheet->setCellValue('A24', 'SUB TOTAL');
        $sheet->setCellValue('H24', 264500);

        $block = (new SmcBillDetailReader)->read($sheet, '1890.xlsx')[0];

        $this->assertNotContains('SUB TOTAL', array_map(fn ($line) => $line->particular, $block->lines));
        $this->assertSame(1489980.8, $block->linesTotal());
    }

    public function test_the_smc_reader_reads_a_transport_bill_as_one_line_per_truck_with_the_200000_serial(): void
    {
        $sheet = IOFactory::load($this->smcTransportWorkbook($this->directory.'/BILL_02.xlsx'))->getSheetByName('Sheet1');

        $blocks = (new SmcBillDetailReader)->read($sheet, 'BILL_02.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 200002, BillDetailBlock::TYPE_TRANSPORT, true, 5], [$block->year, $block->serial, $block->type, $block->hasTable, $block->row]);
        $this->assertSame([22000.0, 22000.0, 22000.0], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame('CTG Warehouse to Bhaluka. (DM-U/11-1439)', $block->lines[0]->particular);
        $this->assertSame(66000.0, $block->linesTotal());
        $this->assertSame(66000.0, $block->fileTotal);
        $this->assertNull($block->advance);

        $other = IOFactory::load($this->smcTransportWorkbook($this->directory.'/BILL_30.xlsx', '29/CTG/T/SMC/2026'))->getSheetByName('Sheet1');
        $this->assertSame(200029, (new SmcBillDetailReader)->read($other, 'BILL_30.xlsx')[0]->serial);

        $other->setCellValue('F5', '/T/SMC/2026');
        $this->assertSame([], (new SmcBillDetailReader)->read($other, 'template.xlsx'));
    }

    public function test_the_smc_reader_reads_every_shape_of_the_transport_bill_number(): void
    {
        $sheet = IOFactory::load($this->smcTransportWorkbook($this->directory.'/BILL.xlsx'))->getSheetByName('Sheet1');

        foreach (['02/T/SMC/2026' => 200002, '29/CTG/T/SMC/2026' => 200029, '28/SMC/CTG/T/2026' => 200028, '14/2026' => 200014, '2026/17' => 200017] as $text => $serial) {
            $sheet->setCellValue('F5', $text);

            $this->assertSame($serial, (new SmcBillDetailReader)->read($sheet, 'BILL.xlsx')[0]->serial, $text);
        }
    }

    public function test_the_odessa_reader_reads_the_cnf_bill_and_the_transport_block_by_the_letter_in_the_number(): void
    {
        $sheet = IOFactory::load($this->odessaWorkbook($this->directory.'/108.xlsx', '108/OFL/CTG/2026', '109/T/OFL/CTG/2026'))->getSheetByName('BILL');

        $blocks = (new OdessaBillDetailReader)->read($sheet, '108.xlsx');

        $this->assertCount(2, $blocks);
        [$cnf, $transport] = $blocks;
        $this->assertSame(['2026', 108, BillDetailBlock::TYPE_CNF, true, 8], [$cnf->year, $cnf->serial, $cnf->type, $cnf->hasTable, $cnf->row]);
        $this->assertSame([184.88, 125.0, 1500.0, 275.0, 2038.06], array_map(fn ($line) => $line->amount, $cnf->lines));
        $this->assertSame(4122.94, $cnf->linesTotal());
        $this->assertSame(4122.94, $cnf->fileTotal);
        $this->assertNull($cnf->advance);
        $this->assertSame([109, BillDetailBlock::TYPE_TRANSPORT, 10000.0], [$transport->serial, $transport->type, $transport->linesTotal()]);

        $sheet->setCellValue('A58', '110/C/OFL/CTG/2026');
        $this->assertSame(BillDetailBlock::TYPE_CNF, (new OdessaBillDetailReader)->read($sheet, '108.xlsx')[1]->type);
    }

    public function test_the_printed_bill_of_a_transport_bill_has_the_prefix_trn_and_is_a_transport_block(): void
    {
        $sheet = IOFactory::load($this->billReportWorkbook($this->directory.'/761.xlsx', 'TRN_IMCTG-RL-2026-000761'))->getSheetByName('C & F Bill Report');
        $sheet->setCellValue('D2', 'Transport Bill');

        $blocks = (new RenataBillDetailReader)->read($sheet, '761.xlsx');

        $this->assertCount(1, $blocks);
        $this->assertSame(['2026', 761, BillDetailBlock::TYPE_TRANSPORT], [$blocks[0]->year, $blocks[0]->serial, $blocks[0]->type]);
        $this->assertSame(634195.56, $blocks[0]->linesTotal());
    }

    public function test_the_aristo_reader_reads_the_printed_bill_of_a_cnf_and_of_a_transport_bill(): void
    {
        $reader = new AristoBillDetailReader;
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'APL'));
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'C & F Bill Report'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sheet1'));

        $cnf = IOFactory::load($this->billReportWorkbook($this->directory.'/893.xlsx', 'CNF_IMCTG-APL-2026-000893', 'F'))->getSheetByName('C & F Bill Report');
        $blocks = $reader->read($cnf, '893.xlsx');
        $this->assertSame(['2026', 893, BillDetailBlock::TYPE_CNF], [$blocks[0]->year, $blocks[0]->serial, $blocks[0]->type]);
        $this->assertSame(634195.56, $blocks[0]->linesTotal());

        $transport = IOFactory::load($this->billReportWorkbook($this->directory.'/894.xlsx', 'TRN_IMCTG-APL-2026-000894'))->getSheetByName('C & F Bill Report');
        $transport->setCellValue('D2', 'Transport Bill');
        $this->assertSame([894, BillDetailBlock::TYPE_TRANSPORT], [$reader->read($transport, '894.xlsx')[0]->serial, $reader->read($transport, '894.xlsx')[0]->type]);

        $dhaka = IOFactory::load($this->billReportWorkbook($this->directory.'/dk.xlsx', 'CNF_IMDK-APL-2026-000012'))->getSheetByName('C & F Bill Report');
        $this->assertSame(100012, $reader->read($dhaka, 'dk.xlsx')[0]->serial);

        $charges = IOFactory::load($this->billReportWorkbook($this->directory.'/731.xlsx', 'DAM_IMCTG-APL-2026-000731', 'F'))->getSheetByName('C & F Bill Report');
        $block = $reader->read($charges, '731.xlsx')[0];
        $this->assertSame(['2026', 731, BillDetailBlock::TYPE_CNF, 634195.56], [$block->year, $block->serial, $block->type, $block->linesTotal()]);
    }

    public function test_the_bat_reader_reads_the_number_written_with_the_serial_first_and_the_export_form_on_sheet1(): void
    {
        $reader = new BatBillDetailReader;

        $sheet = IOFactory::load($this->batWorkbook($this->directory.'/2171.xlsx'))->getSheetByName('BILL');
        $sheet->setCellValue('A13', 'BILL NO:2171 BAT-CTG-2026-');
        $sheet->setCellValue('A72', 'BILL NO:2171 BAT-CTG-2026-');
        $blocks = $reader->read($sheet, '2171.xlsx');
        $this->assertSame([['2026', 2171, BillDetailBlock::TYPE_CNF], ['2026', 2171, BillDetailBlock::TYPE_TRANSPORT]], array_map(fn (BillDetailBlock $block) => [$block->year, $block->serial, $block->type], $blocks));
        $this->assertSame(20840.0, $blocks[0]->linesTotal());

        $sheet->setCellValue('A13', 'BILL NO:12 BAT-DK-2026-');
        $this->assertSame(100012, $reader->read($sheet, '12.xlsx')[0]->serial);

        $sheet->setCellValue('A13', 'BILL NO: BAT-CTG-2026-');
        $sheet->setCellValue('A72', 'BILL NO: BAT-CTG-2026-');
        $this->assertSame([], $reader->read($sheet, 'blank.xlsx'));

        $export = IOFactory::load($this->batWorkbook($this->directory.'/951.xlsx', 951))->getSheetByName('BILL');
        $export->setTitle('Sheet1');
        $this->assertSame([951, 951], array_map(fn (BillDetailBlock $block) => $block->serial, $reader->read($export, '951 EX.xlsx')));
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'Sheet1'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Report'));
    }

    public function test_the_nas_freights_reader_reads_the_bill_sheet_and_the_printed_bill_and_leaves_the_other_sheets_out(): void
    {
        $sheet = IOFactory::load($this->nasFreightsWorkbook($this->directory.'/2687.xlsx'))->getSheetByName('BILL');

        $blocks = (new NasFreightsBillDetailReader)->read($sheet, '2687.xlsx');

        $this->assertCount(1, $blocks);
        $this->assertSame(['2026', 2687, BillDetailBlock::TYPE_CNF, 8], [$blocks[0]->year, $blocks[0]->serial, $blocks[0]->type, $blocks[0]->row]);
        $this->assertSame([2053.36, 125.0, 3200.0, 642.0], array_map(fn ($line) => $line->amount, $blocks[0]->lines));
        $this->assertSame(6020.36, $blocks[0]->fileTotal);
        $this->assertNull($blocks[0]->advance);

        $report = IOFactory::load($this->billReportWorkbook($this->directory.'/970.xlsx', 'CNF_EXCTG-RL-2026-000970'))->getSheetByName('C & F Bill Report');
        $printed = (new NasFreightsBillDetailReader)->read($report, '970.xlsx');
        $this->assertSame(['2026', 970, 634195.56], [$printed[0]->year, $printed[0]->serial, $printed[0]->linesTotal()]);

        $reader = new NasFreightsBillDetailReader;
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'BILL'));
        $this->assertSame(1, preg_match($reader->sheetPattern(), 'C & F Bill Report'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Sheet1'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'CUSTOMER NAME'));
    }

    public function test_the_small_customer_reader_takes_any_company_letters_and_leaves_an_unused_transport_copy_out(): void
    {
        $sheet = IOFactory::load($this->smallCustomerWorkbook($this->directory.'/1940.xlsx', '1940/CBL/CTG/2026'))->getSheetByName('BILL');

        $blocks = (new SmallCustomerBillDetailReader)->read($sheet, 'COATS BD LTD/2026/CTG/1940.xlsx');

        $this->assertCount(1, $blocks);
        $this->assertSame(['2026', 1940, BillDetailBlock::TYPE_CNF, 8], [$blocks[0]->year, $blocks[0]->serial, $blocks[0]->type, $blocks[0]->row]);
        $this->assertSame([12000.0, 100.0, 1493.3], array_map(fn ($line) => $line->amount, $blocks[0]->lines));
        $this->assertSame(13593.3, $blocks[0]->fileTotal);
        $this->assertNull($blocks[0]->advance);
    }

    public function test_the_small_customer_reader_reads_a_transport_bill_with_the_same_number_and_the_advance(): void
    {
        $sheet = IOFactory::load($this->smallCustomerWorkbook($this->directory.'/12.xlsx', 'BILL NO: 12 /UAL/CTG/2026', 'RF', 10000, true))->getSheetByName('RF');

        $blocks = (new SmallCustomerBillDetailReader)->read($sheet, 'United Aygaz LPG Ltd/12.xlsx');

        $this->assertCount(2, $blocks);
        [$cnf, $transport] = $blocks;
        $this->assertSame([BillDetailBlock::TYPE_CNF, 12, 12000.0], [$cnf->type, $cnf->serial, $cnf->advance]);
        $this->assertSame([BillDetailBlock::TYPE_TRANSPORT, 12], [$transport->type, $transport->serial]);
        $this->assertSame([10000.0, 1500.0], array_map(fn ($line) => $line->amount, $transport->lines));
        $this->assertSame(11500.0, $transport->fileTotal);
    }

    public function test_the_small_customer_reader_takes_the_branch_from_the_branch_word_or_the_dk_folder_and_never_from_the_company_letters(): void
    {
        $reader = new SmallCustomerBillDetailReader;
        $serialOf = function (string $number, string $file) use ($reader): int {
            $sheet = IOFactory::load($this->smallCustomerWorkbook($this->directory.'/n.xlsx', $number))->getSheetByName('BILL');

            return $reader->read($sheet, $file)[0]->serial;
        };

        $this->assertSame(100012, $serialOf('12/XCL/DK/2026', 'Xclusive Can ltd/2026/DK/12.xlsm'));
        $this->assertSame(100255, $serialOf('255/DSM/CTG/2026', 'DSM/DK/255.xlsm'));
        $this->assertSame(118, $serialOf('BILL NO: 118/DAC/CTG/2026', 'Denim Agro Chemicals/2025/CTG/118.xls'));
        $this->assertSame(100012, $serialOf('12/DK/SSC/2026', 'SASHA CORPORATION/12.xlsx'));
        $this->assertSame(7, $serialOf('7/GE/CTG/2026', 'General Electronics/CTG/7.xlsm'));
    }

    public function test_the_small_customer_reader_reads_every_sheet_but_the_side_sheets_and_gives_no_block_for_a_blank_form(): void
    {
        $reader = new SmallCustomerBillDetailReader;
        foreach (['BILL', 'RF', 'CDE', 'PPL', 'DHAKA ICE', 'ICEcream', 'New', 'Sheet1', 'C & F Bill Report'] as $name) {
            $this->assertSame(1, preg_match($reader->sheetPattern(), $name), $name);
        }
        foreach (['CUSTOMER NAME', 'Statement Info', 'REPORT', 'ACE T', 'Sheet3'] as $name) {
            $this->assertSame(0, preg_match($reader->sheetPattern(), $name), $name);
        }

        $blank = IOFactory::load($this->smallCustomerWorkbook($this->directory.'/blank.xlsx', '/CBL/CTG/2026'))->getSheetByName('BILL');
        $this->assertSame([], $reader->read($blank, 'blank.xlsx'));

        $report = IOFactory::load($this->billReportWorkbook($this->directory.'/r.xlsx', 'CNF_IMCTG-BDP-2026-000956'))->getSheetByName('C & F Bill Report');
        $this->assertSame(956, $reader->read($report, 'r.xlsx')[0]->serial);
    }

    public function test_the_nuvista_reader_reads_the_same_form_with_other_company_letters(): void
    {
        $sheet = IOFactory::load($this->nuvistaWorkbook($this->directory.'/2077.xlsx', 2077))->getSheetByName('Bill');
        $sheet->setCellValue('A6', 'BILL NO: VBL/CTG/2026/2077');

        $blocks = (new NuvistaBillDetailReader)->read($sheet, 'VISTUBA -BANGLADESH/2077.xlsx');

        $this->assertSame(['2026', 2077], [$blocks[0]->year, $blocks[0]->serial]);
    }

    public function test_the_nas_freights_reader_gives_no_block_for_a_blank_form(): void
    {
        $sheet = IOFactory::load($this->nasFreightsWorkbook($this->directory.'/blank.xlsx'))->getSheetByName('BILL');
        $sheet->setCellValue('A8', '/NFL/CTG/2026');

        $this->assertSame([], (new NasFreightsBillDetailReader)->read($sheet, 'blank.xlsx'));
    }

    public function test_the_nas_trading_reader_keeps_the_cnf_bill_and_leaves_the_detail_form_and_the_transport_form_out(): void
    {
        $sheet = IOFactory::load($this->nasTradingWorkbook($this->directory.'/1211.xlsx'))->getSheetByName('BILL');

        $blocks = (new NasTradingBillDetailReader)->read($sheet, '1211.xlsx');

        $this->assertCount(1, $blocks);
        $this->assertSame(['2026', 1211, BillDetailBlock::TYPE_CNF, 56], [$blocks[0]->year, $blocks[0]->serial, $blocks[0]->type, $blocks[0]->row]);
        $this->assertSame([1108106.8, 8445.0, 15000.0], array_map(fn ($line) => $line->amount, $blocks[0]->lines));
        $this->assertSame(1131551.8, $blocks[0]->fileTotal);
        $this->assertSame(1110000.0, $blocks[0]->advance);
        $this->assertSame(0, preg_match((new NasTradingBillDetailReader)->sheetPattern(), 'ACE T'));
    }

    public function test_the_nas_trading_reader_gives_no_block_for_a_blank_form(): void
    {
        $sheet = IOFactory::load($this->nasTradingWorkbook($this->directory.'/blank.xlsx', '/NAS/CTG/2026'))->getSheetByName('BILL');

        $this->assertSame([], (new NasTradingBillDetailReader)->read($sheet, 'blank.xlsx'));
    }

    public function test_the_odessa_reader_gives_no_block_for_a_blank_form_and_leaves_the_other_sheets_out(): void
    {
        $sheet = IOFactory::load($this->odessaWorkbook($this->directory.'/blank.xlsx'))->getSheetByName('BILL');
        $sheet->setCellValue('A8', '/OFL/CTG/2026');

        $this->assertSame([], (new OdessaBillDetailReader)->read($sheet, 'blank.xlsx'));
        $this->assertSame(0, preg_match((new OdessaBillDetailReader)->sheetPattern(), 'CUSTOMER NAME'));
        $this->assertSame(0, preg_match((new OdessaBillDetailReader)->sheetPattern(), 'REPORT'));
    }

    public function test_the_renata_reader_reads_the_cnf_block_and_the_transport_block_of_one_sheet(): void
    {
        $sheet = IOFactory::load($this->renataWorkbook($this->directory.'/164.xlsx'))->getSheetByName('BIL');

        $blocks = (new RenataBillDetailReader)->read($sheet, '164.xlsx');

        $this->assertCount(2, $blocks);
        [$cnf, $transport] = $blocks;
        $this->assertSame(['2026', 164, BillDetailBlock::TYPE_CNF], [$cnf->year, $cnf->serial, $cnf->type]);
        $this->assertSame([575.0, 3000.0, 1970.24, 500.0, 6625.0, 2460.76], array_map(fn ($line) => $line->amount, $cnf->lines));
        $this->assertSame(15131.0, $cnf->linesTotal());
        $this->assertSame(15131.0, $cnf->fileTotal);
        $this->assertNull($cnf->advance);
        $this->assertSame(['2026', 165, BillDetailBlock::TYPE_TRANSPORT, 58], [$transport->year, $transport->serial, $transport->type, $transport->row]);
        // The "TOTAL=" row is not a line; the VAT row is.
        $this->assertSame([10000.0, 1500.0], array_map(fn ($line) => $line->amount, $transport->lines));
        $this->assertSame(11500.0, $transport->fileTotal);
    }

    public function test_the_renata_reader_gives_an_amount_without_a_label_the_heading_above_it(): void
    {
        $sheet = IOFactory::load($this->renataWorkbook($this->directory.'/33.xlsx', 'BILL NO: 33/C/RP/CTG/2026', null))->getSheetByName('BIL');
        $sheet->setCellValue('A23', 'CUSTOMS EXPENSES');
        $sheet->setCellValue('A24', null);

        [$cnf] = (new RenataBillDetailReader)->read($sheet, '33.xlsx');

        $this->assertSame(['B/L CHARGE DT: 26.01.2026', 'CUSTOMS EXPENSES', 'WHARFRENT CHARGE NO: 26/41135 DT:'], array_slice(array_map(fn ($line) => $line->particular, $cnf->lines), 0, 3));
        $this->assertSame(15131.0, $cnf->linesTotal());
        $this->assertSame(15131.0, $cnf->fileTotal);
    }

    public function test_the_renata_reader_reads_the_number_with_spaces_the_2025_form_and_ignores_a_blank_form(): void
    {
        $spaced = IOFactory::load($this->renataWorkbook($this->directory.'/1646.xlsx', 'BILL NO:1646 /C/RP/CTG/2026', 'BILL NO:1681 /T/RP/CTG/2026'))->getSheetByName('BIL');
        $this->assertSame([1646, 1681], array_map(fn (BillDetailBlock $block) => $block->serial, (new RenataBillDetailReader)->read($spaced, '1646.xlsx')));

        $old = IOFactory::load($this->renataWorkbook($this->directory.'/01.xlsx', 'BILL NO: 01/RP/CTG/2025', null, 'DHAKA ICE'))->getSheetByName('DHAKA ICE');
        $blocks = (new RenataBillDetailReader)->read($old, '01.xlsx');
        $this->assertSame([['2025', 1, BillDetailBlock::TYPE_CNF]], array_map(fn (BillDetailBlock $block) => [$block->year, $block->serial, $block->type], $blocks));

        $blank = IOFactory::load($this->renataWorkbook($this->directory.'/blank.xlsx', 'BILL NO: /C/RP/CTG/2026', 'BILL NO: /T/RP/CTG/2026'))->getSheetByName('BIL');
        $this->assertSame([], (new RenataBillDetailReader)->read($blank, 'blank.xlsx'));
        $this->assertSame(0, preg_match((new RenataBillDetailReader)->sheetPattern(), 'REPORT'));
        $this->assertSame(1, preg_match((new RenataBillDetailReader)->sheetPattern(), 'C & F Bill Report'));
    }

    public function test_the_bill_report_sheet_is_read_by_its_labels_in_either_width_and_with_the_number_in_e_or_f(): void
    {
        $narrow = IOFactory::load($this->billReportWorkbook($this->directory.'/553.xlsx'))->getSheetByName('C & F Bill Report');

        $blocks = (new RenataBillDetailReader)->read($narrow, '553.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 553, BillDetailBlock::TYPE_CNF, 4], [$block->year, $block->serial, $block->type, $block->row]);
        $this->assertSame([1164.0, 10000.0, 150000.0, 40491.0, 382609.61, 49930.95], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(634195.56, $block->linesTotal());
        $this->assertSame(634195.56, $block->fileTotal);
        $this->assertSame(500000.0, $block->advance);

        $inColumnF = IOFactory::load($this->billReportWorkbook($this->directory.'/554.xlsx', 'CNF_IMCTG-PLTL-2026-000554', 'F'))->getSheetByName('C & F Bill Report');
        $this->assertSame(554, (new PadmaBillDetailReader)->read($inColumnF, '554.xlsx')[0]->serial);

        $wide = IOFactory::load($this->wideBillReportWorkbook($this->directory.'/733.xlsx'))->getSheetByName('C & F Bill Report');
        $block = (new RenataBillDetailReader)->read($wide, '733.xlsx')[0];
        $this->assertSame(733, $block->serial);
        $this->assertSame([20000.0, 2000.0, 2875.0, 11938.0, 18860.74], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(55673.74, $block->fileTotal);
        $this->assertNull($block->advance);
    }

    public function test_the_bill_report_sheet_gives_no_block_for_a_zero_serial(): void
    {
        $sheet = IOFactory::load($this->billReportWorkbook($this->directory.'/blank.xlsx', 'CNF_IMCTG-RL-2026-000000'))->getSheetByName('C & F Bill Report');

        $this->assertSame([], (new RenataBillDetailReader)->read($sheet, 'blank.xlsx'));
    }

    public function test_the_padma_reader_reads_the_standard_sheet_whatever_the_company_letters_and_spaces(): void
    {
        $sheet = IOFactory::load($this->padmaWorkbook($this->directory.'/175.xlsx'))->getSheetByName('BILL');

        $block = (new PadmaBillDetailReader)->read($sheet, '175.xlsx')[0];

        $this->assertSame(['2026', 175, BillDetailBlock::TYPE_CNF], [$block->year, $block->serial, $block->type]);
        $this->assertSame([2032931.46, 100.0, 345.0, 3000.0, 27221.26, 12000.0], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(2075597.72, $block->linesTotal());
        $this->assertSame(2075597.72, $block->fileTotal);
        $this->assertSame(2032931.46, $block->advance);

        $sheet->setCellValue('A8', 'BILL NO: 41 /PLTL/CTG/2026');
        $this->assertSame(41, (new PadmaBillDetailReader)->read($sheet, '41.xlsx')[0]->serial);
        $sheet->setCellValue('A8', 'BILL NO: 52/PPL/CTG/2025');
        $this->assertSame(['2025', 52], [(new PadmaBillDetailReader)->read($sheet, '52.xlsx')[0]->year, (new PadmaBillDetailReader)->read($sheet, '52.xlsx')[0]->serial]);
        $sheet->setCellValue('A8', 'BILL NO: /PLTL/CTG/2026');
        $this->assertSame([], (new PadmaBillDetailReader)->read($sheet, 'blank.xlsx'));
    }

    public function test_the_padma_reader_reads_the_bill_2_sheet_with_the_number_in_column_b_and_its_blank_bill_sheet_gives_nothing(): void
    {
        $book = IOFactory::load($this->padmaBill2Workbook($this->directory.'/1630.xlsx'));

        $block = (new PadmaBillDetailReader)->read($book->getSheetByName('BILL (2)'), '1630.xlsx')[0];

        $this->assertSame(['2026', 1630, BillDetailBlock::TYPE_CNF, 8], [$block->year, $block->serial, $block->type, $block->row]);
        $this->assertSame([2252674.02, 150.0, 345.0, 2000.0, 24569.38, 6500.0, 2400.0, 12000.0], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame(2300638.4, $block->linesTotal());
        $this->assertSame(2300638.4, $block->fileTotal);
        $this->assertSame(2252674.02, $block->advance);
        $this->assertSame([], (new PadmaBillDetailReader)->read($book->getSheetByName('BILL'), '1630.xlsx'));
        $this->assertSame(1, preg_match((new PadmaBillDetailReader)->sheetPattern(), 'BILL (2)'));
        $this->assertSame(0, preg_match((new PadmaBillDetailReader)->sheetPattern(), 'CUSTOMER NAME'));
    }

    public function test_the_syngenta_reader_reads_column_j_only_and_takes_the_total_cost_and_the_advance(): void
    {
        $sheet = IOFactory::load($this->syngentaWorkbook($this->directory.'/1884.xlsx'))->getSheetByName('Bill Template_Chevron Lines');

        $blocks = (new SyngentaBillDetailReader)->read($sheet, '1884.xlsx');

        $this->assertCount(1, $blocks);
        $block = $blocks[0];
        $this->assertSame(['2026', 1884, '', true, 12], [$block->year, $block->serial, $block->suffix, $block->hasTable, $block->row]);
        // The AIT and VAT rows have an amount only in column I; the transport rate (G) and quantity (H) are not read.
        $this->assertSame([1690790.46, 5650.0, 35000.0, 3185.47, 64758.0, 30000.0, 44400.0, 36000.0, 26599.66], array_map(fn ($line) => $line->amount, $block->lines));
        $this->assertSame('Total Duty', $block->lines[0]->particular);
        $this->assertSame(1936383.59, $block->linesTotal());
        $this->assertSame(1936383.59, $block->fileTotal);
        $this->assertSame(1690790.46, $block->advance);
        $this->assertSame('DUTY', $block->advanceType());
        $this->assertSame('DUTY', $block->withParty('SYNGENTA')->advanceType());
    }

    public function test_the_syngenta_reader_gives_no_block_for_a_blank_form_or_the_other_sheets(): void
    {
        $sheet = IOFactory::load($this->syngentaWorkbook($this->directory.'/blank.xlsx'))->getSheetByName('Bill Template_Chevron Lines');
        $sheet->setCellValue('C12', '/SBL/CG/2026');
        $this->assertSame([], (new SyngentaBillDetailReader)->read($sheet, 'blank.xlsx'));

        $this->assertSame(0, preg_match((new SyngentaBillDetailReader)->sheetPattern(), 'Vendor list'));
        $this->assertSame(0, preg_match((new SyngentaBillDetailReader)->sheetPattern(), 'Bill Template_B&C'));
    }

    public function test_the_dbl_reader_reads_an_advance_the_old_hpl_number_and_ignores_other_sheets_and_the_template(): void
    {
        $reader = new DblPharmaBillDetailReader;

        $this->assertSame(1, preg_match($reader->sheetPattern(), 'PHARMA'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'Statment Info'));
        $this->assertSame(0, preg_match($reader->sheetPattern(), 'DATA'));

        $sheet = IOFactory::load($this->dblWorkbook($this->directory.'/3099.xlsx', '3099/HPL/CTG /2026', 20000.0))->getSheetByName('PHARMA');
        $block = $reader->read($sheet, '3099.xlsx')[0];
        $this->assertSame([3099, 20000.0], [$block->serial, $block->advance]);

        $sheet->setCellValue('H9', '/HPL/CTG /2026');
        $this->assertSame([], $reader->read($sheet, 'DBL PHARMA CTG.xlsx'));
    }

    /**
     * A Dhaka branch (DK) bill is saved as the number on the bill plus 100,000; a Chattogram bill keeps its number.
     *
     * @return array<string, array{0: string, 1: class-string, 2: string, 3: string, 4: string, 5: int}>
     */
    public static function branchBillNumbers(): array
    {
        return [
            'BAT'                 => ['batWorkbook', BatBillDetailReader::class, 'BILL', 'A13', 'BILL NO: BAT-DK-2026-41', 100041],
            'Aristo'              => ['aristoWorkbook', AristoBillDetailReader::class, 'APL', 'A8', '1765/APL/DK/2026', 101765],
            'Beximco'             => ['beximcoWorkbook', BeximcoBillDetailReader::class, 'Bill', 'A6', 'BILL NO: BPL/DK/2026/111', 100111],
            'Dhaka'               => ['dhakaWorkbook', DhakaIceCreamBillDetailReader::class, 'DICIL', 'A56', '375/DICIL/DK/2026', 100375],
            'Nuvista'             => ['nuvistaWorkbook', NuvistaBillDetailReader::class, 'Bill', 'A6', 'BILL NO: NP/DK/2026/1141', 101141],
            'Everest'             => ['everestWorkbook', EverestBillDetailReader::class, 'Bill', 'A6', 'EPL/DK/2026/126', 100126],
            'DBL'                 => ['dblWorkbook', DblPharmaBillDetailReader::class, 'PHARMA', 'H9', '12/DBL/DK /2026', 100012],
            'Healthcare'          => ['healthcareWorkbook', HealthcareBillDetailReader::class, 'PHARMA', 'H9', '41/HPL/DK /2026', 100041],
            'Nevian'              => ['nevianWorkbook', NevianBillDetailReader::class, 'Dependend Vendor Bill', 'AV11', '12/NLP/IMP/DK/2026', 100012],
            'Radiant'             => ['radiantWorkbook', RadiantBillDetailReader::class, 'Radiant_Group', 'A9', '690/RNCL/DK/2026', 100690],
            'Reckitt'             => ['reckittWorkbook', ReckittBillDetailReader::class, 'RECKITT', 'A7', '11/RBBL/DK/2026', 100011],
            'SMC'                 => ['smcWorkbook', SmcBillDetailReader::class, 'SMC', 'A8', '95/DK/SMC/2026', 100095],
            'Syngenta'            => ['syngentaWorkbook', SyngentaBillDetailReader::class, 'Bill Template_Chevron Lines', 'C12', '280/SBL/DK/2026', 100280],
            'Odessa'              => ['odessaWorkbook', OdessaBillDetailReader::class, 'BILL', 'A8', '12/OFL/DK/2026', 100012],
            'NAS Freights'        => ['nasFreightsWorkbook', NasFreightsBillDetailReader::class, 'BILL', 'A8', '399/NFL/DK/2026', 100399],
            'NAS Freights report' => ['billReportWorkbook', NasFreightsBillDetailReader::class, 'C & F Bill Report', 'E4', 'CNF_EXDK-RL-2026-000018', 100018],
            'NAS Trading'         => ['nasTradingWorkbook', NasTradingBillDetailReader::class, 'BILL', 'A8', '12/NAS/DK/2026', 100012],
            'Renata'              => ['renataWorkbook', RenataBillDetailReader::class, 'BIL', 'A8', 'BILL NO: 372/C/RP/DK/2026', 100372],
            'Renata bill report'  => ['billReportWorkbook', RenataBillDetailReader::class, 'C & F Bill Report', 'E4', 'CNF_IMDK-RL-2026-000018', 100018],
            'Padma'               => ['padmaWorkbook', PadmaBillDetailReader::class, 'BILL', 'A8', '02/PLTL/DK/2026', 100002],
            'Padma BILL (2)'      => ['padmaBill2Workbook', PadmaBillDetailReader::class, 'BILL (2)', 'B8', 'CNF_IMDK_PLTL_2026_000018', 100018],
        ];
    }

    #[DataProvider('branchBillNumbers')]
    public function test_a_dhaka_branch_bill_number_gets_the_100000_offset_the_database_uses(string $workbook, string $readerClass, string $sheetName, string $cell, string $text, int $expected): void
    {
        $sheet = IOFactory::load($this->$workbook($this->directory.'/bill.xlsx'))->getSheetByName($sheetName);
        $sheet->setCellValue($cell, $text);

        $blocks = array_values(array_filter((new $readerClass)->read($sheet, 'bill.xlsx'), fn (BillDetailBlock $block) => $block->serial === $expected));

        $this->assertCount(1, $blocks);
        $this->assertSame('2026/'.$expected, $blocks[0]->billNo());
    }

    public function test_a_chattogram_bill_number_keeps_its_serial(): void
    {
        $sheet = IOFactory::load($this->everestWorkbook($this->directory.'/126.xlsx', 126, 'EPL'))->getSheetByName('Bill');

        $this->assertSame([126], array_map(fn (BillDetailBlock $block) => $block->serial, (new EverestBillDetailReader)->read($sheet, '126.xlsx')));
    }

    public function test_a_dhaka_template_with_no_bill_number_gives_no_block(): void
    {
        $sheet = IOFactory::load($this->dhakaWorkbook($this->directory.'/template.xlsx'))->getSheetByName('DICIL');
        $sheet->setCellValue('A8', 'BILL NO: /DICIL/CTG/2026');
        $sheet->setCellValue('A56', '/DICIL/CTG/2026');

        $this->assertSame([], (new DhakaIceCreamBillDetailReader)->read($sheet, 'template.xlsx'));
    }

    public function test_a_template_with_no_bill_number_gives_no_block(): void
    {
        $path = $this->batWorkbook($this->directory.'/template.xlsx');
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('BILL');
        $sheet->setCellValue('A13', 'BILL NO: BAT-CTG-2026-');
        $sheet->setCellValue('A72', 'BILL NO:');

        $this->assertSame([], (new BatBillDetailReader)->read($sheet, 'template.xlsx'));

        $aristo = IOFactory::load($this->aristoWorkbook($this->directory.'/template-apl.xlsx'));
        $apl = $aristo->getSheetByName('APL');
        $apl->setCellValue('A8', 'BILL NO: /APL/CTG/2026');
        $apl->setCellValue('A59', '/APL/CTG/2026');

        $this->assertSame([], (new AristoBillDetailReader)->read($apl, 'template-apl.xlsx'));
    }

    public function test_a_bill_number_without_a_line_table_is_still_reported(): void
    {
        $book = IOFactory::load($this->batWorkbook($this->directory.'/700.xlsx'));
        $sheet = $book->getSheetByName('BILL');
        $sheet->setCellValue('A25', 'DESCRIPTION');

        $blocks = (new BatBillDetailReader)->read($sheet, '700.xlsx');

        $this->assertFalse($blocks[0]->hasTable);
        $this->assertSame([], $blocks[0]->lines);
        $this->assertTrue($blocks[1]->hasTable);
    }
}

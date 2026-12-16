<?php

namespace Tests;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Small bill workbooks laid out like the real British American Tobacco and Aristopharma files (plan 046).
 */
trait CreatesBillDetailWorkbooks
{
    /**
     * A BAT workbook: a "Report" sheet that must be ignored, and a BILL sheet with a C&F bill (lines 20,840.00 in
     * four lines, one of them a formula) and a Transport bill (49,500.00), both under the same bill number.
     */
    protected function batWorkbook(string $path, int $serial = 700, float $welfare = 100.0): string
    {
        $book = new Spreadsheet;
        $report = $book->getActiveSheet()->setTitle('Report');
        $report->setCellValue('D6', 'BILL NO:');
        $sheet = $book->createSheet()->setTitle('BILL');

        $sheet->setCellValue('E7', 'C & F BILL');
        $sheet->setCellValue('A13', 'BILL NO: BAT-CTG-2026-'.$serial);
        $sheet->setCellValue('A25', 'PARTICULAR');
        $sheet->setCellValue('H25', 'RATE');
        $sheet->setCellValue('I25', 'Quan/Vat');
        $sheet->setCellValue('J25', 'TAKA');
        $sheet->setCellValue('A26', 'Non Receiptable Charge (AS per Agreement/Approved quotation) A.');
        $sheet->setCellValue('A27', 'Sea -Agency Commission for 1st container-CTG Part FCL');
        $sheet->setCellValue('H27', 10000);
        $sheet->setCellValue('I27', 0.15);
        $sheet->setCellValue('J27', '=H27+(H27*I27)');
        $sheet->setCellValue('A29', '100% examination at port - up to 3 containers Part FCL');
        $sheet->setCellValue('J29', 6850);
        $sheet->setCellValue('A34', 'TOTAL TK=');
        $sheet->setCellValue('J34', '=SUM(J27:J33)');
        $sheet->setCellValue('A36', 'Receiptable Charge B.');
        $sheet->setCellValue('A37', 'Welfare Fund (Import) (as per receipt attached with bill)');
        $sheet->setCellValue('J37', $welfare);
        $sheet->setCellValue('A41', 'Shipping Agent Charge (as per receipt attached with bill)');
        $sheet->setCellValue('J41', 2390);
        $sheet->setCellValue('A46', 'TOTAL TK=');
        $sheet->setCellValue('J46', '=SUM(J37:J45)');
        $sheet->setCellValue('A48', 'TAKA IN WORD:');
        $sheet->setCellValue('H48', 'GRAND TOTAL TK.');
        $sheet->setCellValue('J48', '=J34+J46');
        $sheet->setCellValue('H49', 'LESS ADVANCE TK.');

        $sheet->setCellValue('E66', 'TRANSPORT BILL');
        $sheet->setCellValue('A72', 'BILL NO: BAT-CTG-2026-'.$serial);
        $sheet->setCellValue('A76', 'PARTICULAR');
        $sheet->setCellValue('J76', 'TAKA');
        $sheet->setCellValue('A77', 'Transport charge Port to Dhaka (as per agreement)');
        $sheet->setCellValue('J77', 49500);
        $sheet->setCellValue('A80', 'TAKA IN WORD:');
        $sheet->setCellValue('H80', 'GRAND TOTAL TK.');
        $sheet->setCellValue('J80', '=J77');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * An Aristopharma workbook: sheet APL with a C&F bill (lines 949,434.84, advance 920,873.45) and a Transport
     * bill (20,000.00, no advance), numbers 1765 and 1766.
     */
    protected function aristoWorkbook(string $path, int $serial = 1765): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('APL');

        $sheet->setCellValue('C6', 'C & F BILL');
        $sheet->setCellValue('A8', $serial.'/APL/CTG/2026');
        $sheet->setCellValue('A19', 'PARTICULAR');
        $sheet->setCellValue('H19', 'TAKA');
        $sheet->setCellValue('A20', 'CUSTOMS');
        $sheet->setCellValue('A21', 'DUTY A/C & CASH');
        $sheet->setCellValue('H21', 920873.45);
        $sheet->setCellValue('A22', 'WELFARE FUND (IMPORT)');
        $sheet->setCellValue('H22', 150);
        $sheet->setCellValue('A38', 'NOC CHARGE (3160+3720)');
        $sheet->setCellValue('H38', '=3160+3720');
        $sheet->setCellValue('A43', 'AGENCY COMMISSION @ 0.20% ON ASSESSABLE VALUE');
        $sheet->setCellValue('H43', 21531.39);
        $sheet->setCellValue('A44', 'TAKA IN WORD:');
        $sheet->setCellValue('F44', 'TOTAL TK.');
        $sheet->setCellValue('H44', '=SUM(H21:H43)');
        $sheet->setCellValue('F45', 'LESS ADVANCE TK.');
        $sheet->setCellValue('H45', '=H21');

        $sheet->setCellValue('E57', 'TRANSPORT BILL');
        $sheet->setCellValue('A59', ($serial + 1).'/APL/CTG/2026');
        $sheet->setCellValue('A70', 'PARTICULAR');
        $sheet->setCellValue('H70', 'TAKA');
        $sheet->setCellValue('A71', 'TRANSPORT');
        $sheet->setCellValue('H71', 20000);
        $sheet->setCellValue('A80', 'TAKA IN WORD:');
        $sheet->setCellValue('F80', 'TOTAL TK.');
        $sheet->setCellValue('H80', '=SUM(H71:H79)');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Beximco workbook: sheet Bill with one C&F bill. Lines add up to 253,703.49: a customs duty that is cancelled
     * by a negative "Less E-Payment" line, two receiptable lines (one a formula) and two non receiptable lines. The
     * cash indent (advance) is 131,657.00. A "Remarks" sheet must be ignored.
     */
    protected function beximcoWorkbook(string $path, int $serial = 111): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Bill');
        $book->createSheet()->setTitle('Remarks')->setCellValue('A1', 'BILL NO: BPL/CTG/2026/'.$serial);

        $sheet->setCellValue('A6', 'BILL NO: BPL/CTG/2026/'.$serial);
        $sheet->setCellValue('E17', 3605080.62);
        $sheet->setCellValue('A19', 'PARTICULAR');
        $sheet->setCellValue('G19', 'TAKA');
        $sheet->setCellValue('A20', 'Receiptable Charge.');
        $sheet->setCellValue('A21', 'Customs Duty');
        $sheet->setCellValue('G21', '=E17');
        $sheet->setCellValue('A22', 'Less E-Payment');
        $sheet->setCellValue('G22', -3605080.62);
        $sheet->setCellValue('A23', 'CC & FAA FEE NO:0076 DT. 09-08-2026');
        $sheet->setCellValue('G23', 150);
        $sheet->setCellValue('A24', 'B/L Charge DT:');
        $sheet->setCellValue('A32', 'Stamp Charge (130 X 08)');
        $sheet->setCellValue('G32', '=130*8');
        $sheet->setCellValue('A36', 'Non Receiptable Charge.');
        $sheet->setCellValue('A37', 'Agency Commission');
        $sheet->setCellValue('G37', 246513.49);
        $sheet->setCellValue('A38', 'Documentation Charge (PER CONTAINER CHARGE 1000X06)');
        $sheet->setCellValue('G38', '=6*1000');
        $sheet->setCellValue('A41', 'TAKA IN WORD:');
        $sheet->setCellValue('E41', 'GRAND TOTAL TK.');
        $sheet->setCellValue('G41', '=SUM(G21:G40)');
        $sheet->setCellValue('E42', 'LESS CASH INDENT TK.');
        $sheet->setCellValue('G42', 131657);
        $sheet->setCellValue('E43', 'BALANCE TK.');
        $sheet->setCellValue('G43', '=G41-G42');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Dhaka Ice Cream workbook. Sheet "ACE T" must be ignored and the unused transport form in columns I to O must
     * not be read. With $withCnfBlock the sheet holds two bills with one number, as the real files do: a detail form
     * "OTHER'S COST" on top (8,721,749.63) and the C&F bill below it, whose lines are 8,721,749.63 + 54,191.15 +
     * 51,000.00 = 8,826,940.78 with an unlabeled advance of 8,770,000.00 and a balance of 56,940.78.
     *
     * Without it the sheet holds only a detail form (a demurrage bill), whose number ends in $suffix: one line
     * 11,545,393.95 and an unlabeled advance of 8,182,000.00.
     */
    protected function dhakaWorkbook(string $path, int $serial = 375, bool $withCnfBlock = true, string $suffix = ''): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('ACE T')->setCellValue('A8', $serial.'/DICIL/CTG/2026');
        $sheet = $book->createSheet()->setTitle('DICIL');

        $sheet->setCellValue('I8', 'BILL NO:');
        $sheet->setCellValue('L6', 'TRANSPORT');
        $sheet->setCellValue('O18', 'TAKA');
        $sheet->setCellValue('I19', 'Transport form line that must not be read');
        $sheet->setCellValue('O19', 777);
        $sheet->setCellValue('M41', 'TOTAL TK.');
        $sheet->setCellValue('O41', 777);

        if ($withCnfBlock) {
            $sheet->setCellValue('C6', "OTHER'S COST");
            $sheet->setCellValue('A8', 'BILL NO: '.$serial.'/DICIL/CTG/2026');
            $sheet->setCellValue('A18', 'PARTICULAR');
            $sheet->setCellValue('H18', 'TAKA');
            $sheet->setCellValue('A19', 'DEMURRAGE CHARGE');
            $sheet->setCellValue('H19', 8000000);
            $sheet->setCellValue('A20', 'UNLOADING CHARGE');
            $sheet->setCellValue('H20', '=H19/8000000*721749.63');
            $sheet->setCellValue('A40', 'TAKA IN WORD:');
            $sheet->setCellValue('F40', 'TOTAL TK.');
            $sheet->setCellValue('H40', '=SUM(H19:H39)');
            $sheet->setCellValue('F41', 'LESS ADVANCE TK.');
            $sheet->setCellValue('H41', 1000);

            $sheet->setCellValue('C54', 'C&F BILL');
            $sheet->setCellValue('A56', $serial.'/DICIL/CTG/2026');
            $sheet->setCellValue('A66', 'PARTICULAR');
            $sheet->setCellValue('H66', 'TAKA');
            $sheet->setCellValue('A67', "OTHER'S COST");
            $sheet->setCellValue('H67', '=H40');
            $sheet->setCellValue('A68', 'CNF COMMISSION');
            $sheet->setCellValue('H68', 54191.15);
            $sheet->setCellValue('A69', 'WELFARE FUND AND OTHERS');
            $sheet->setCellValue('H69', 51000);
            $sheet->setCellValue('A75', 'TAKA IN WORD:');
            $sheet->setCellValue('F75', 'TOTAL TK.');
            $sheet->setCellValue('H75', '=SUM(H67:H74)');
            $sheet->setCellValue('H78', 8770000);
            $sheet->setCellValue('F79', 'BALANCE TK.');
            $sheet->setCellValue('H79', '=H75-H78');
        } else {
            $sheet->setCellValue('C6', 'DEMURRAGE BILL');
            $sheet->setCellValue('A8', 'BILL NO: '.$serial.'/DICIL/CTG/2026'.($suffix === '' ? '' : '/'.$suffix));
            $sheet->setCellValue('A18', 'PARTICULAR');
            $sheet->setCellValue('H18', 'TAKA');
            $sheet->setCellValue('A19', 'DEMURRAGE CHARGE');
            $sheet->setCellValue('H19', 11545393.95);
            $sheet->setCellValue('A30', 'TAKA IN WORD:');
            $sheet->setCellValue('F30', 'TOTAL TK.');
            $sheet->setCellValue('H30', '=SUM(H19:H29)');
            $sheet->setCellValue('H33', 8182000);
            $sheet->setCellValue('F34', 'BALANCE TK.');
            $sheet->setCellValue('H34', '=H30-H33');
        }

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Nuvista workbook: sheet Bill with one C&F bill. Lines add up to 127,428.04: the customs duty (a formula on a
     * cell of the goods block), receiptable lines and non receiptable lines, one of them 10,731.3042 (the sheet keeps
     * more decimals than it shows) and one without an amount. The advance is "LESS Customs Duty TK." (79,222.71). The
     * commission block in column I and the sheets "Remarks" and "Report" must be ignored.
     */
    protected function nuvistaWorkbook(string $path, int $serial = 1141): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Bill');
        $book->createSheet()->setTitle('Remarks')->setCellValue('A6', 'BILL NO: NP/CTG/2026/'.$serial);
        $book->createSheet()->setTitle('Report')->setCellValue('A6', 'BILL NO: NP/CTG/2026/'.$serial);

        $sheet->setCellValue('A6', 'BILL NO: NP/CTG/2026/'.$serial);
        $sheet->setCellValue('I8', 'Agency Commission On Invoice Value');
        $sheet->setCellValue('I16', 'Total=');
        $sheet->setCellValue('E17', 79222.71);
        $sheet->setCellValue('A19', 'PARTICULAR');
        $sheet->setCellValue('G19', 'TAKA');
        $sheet->setCellValue('I22', 'Right block text that must not be read');
        $sheet->setCellValue('J22', 555);
        $sheet->setCellValue('A20', 'Receiptable Charge.');
        $sheet->setCellValue('A21', 'Customs Duty');
        $sheet->setCellValue('G21', '=E17');
        $sheet->setCellValue('A22', 'CC & FAA FEE NO:1123 DT. 16-06-2026');
        $sheet->setCellValue('G22', 100);
        $sheet->setCellValue('A23', 'B/L Charge DT: 14-06-2026');
        $sheet->setCellValue('G23', 345);
        $sheet->setCellValue('A24', 'ON Chassis Container Delivery NO:');
        $sheet->setCellValue('A25', 'HYSTER LOADING CHARGE:');
        $sheet->setCellValue('G25', 1000);
        $sheet->setCellValue('A27', 'Port Charge NO: 26/271357 DT. 22-06-2026');
        $sheet->setCellValue('G27', 1646.03);
        $sheet->setCellValue('A28', 'Shipping Charge NO: 1421 DT. 22-06-2026');
        $sheet->setCellValue('G28', 4220);
        $sheet->setCellValue('A29', 'Shipping Agent NOC NO: 2445 DT. 22-06-2026');
        $sheet->setCellValue('G29', 3163);
        $sheet->setCellValue('A30', 'CTG PORT TO TONGI BY OPEN TRUCK (5 TON)');
        $sheet->setCellValue('G30', 16000);
        $sheet->setCellValue('A33', 'Non Receiptable Charge.');
        $sheet->setCellValue('A34', 'Agency Commission (As per Agreement)');
        $sheet->setCellValue('G34', 10731.3042);
        $sheet->setCellValue('A35', 'Documentation Charge (As per Agreement)');
        $sheet->setCellValue('G35', 1000);
        $sheet->setCellValue('A36', 'On Chassis Delivery Permission (As per Agreement)');
        $sheet->setCellValue('A37', 'Customs Service Charge( LCL Cargo)');
        $sheet->setCellValue('G37', 10000);
        $sheet->setCellValue('A38', 'TAKA IN WORD:');
        $sheet->setCellValue('E38', 'GRAND TOTAL TK.');
        $sheet->setCellValue('G38', '=SUM(G21:G37)');
        $sheet->setCellValue('E39', 'LESS Customs Duty TK.');
        $sheet->setCellValue('G39', '=G21');
        $sheet->setCellValue('E40', 'BALANCE TK.');
        $sheet->setCellValue('G40', '=G38-G39');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * An Everest workbook (Pharmaceuticals "EPL" or Agrogenics "EAL"): sheet Bill with a "C&F BILL" title and one bill.
     * The customs duty line has no amount because the customer pays it. Lines add up to 46,209.90; one of them is
     * 5,657.11911 (the sheet keeps more decimals than it shows). The advance cell is empty unless $advance is given.
     * The sheets "Sta_Inf" and "Remarks" must be ignored.
     */
    protected function everestWorkbook(string $path, int $serial = 1217, string $prefix = 'EAL', ?float $advance = null, bool $billNoLabel = false): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Bill');
        $book->createSheet()->setTitle('Sta_Inf')->setCellValue('A6', $prefix.'/CTG/2026/'.$serial);
        $book->createSheet()->setTitle('Remarks')->setCellValue('A6', $prefix.'/CTG/2026/'.$serial);

        $sheet->setCellValue('B4', 'C&F BILL');
        $sheet->setCellValue('A6', ($billNoLabel ? 'BILL NO: ' : '').$prefix.'/CTG/2026/'.$serial);
        $sheet->setCellValue('I8', 'Agency Commission On ASSESSABLE Value');
        $sheet->setCellValue('I15', 'Total=');
        $sheet->setCellValue('I20', 'Right block text that must not be read');
        $sheet->setCellValue('J20', 555);
        $sheet->setCellValue('A17', 'PARTICULAR');
        $sheet->setCellValue('G17', 'TAKA');
        $sheet->setCellValue('A18', 'Receiptable Charge.');
        $sheet->setCellValue('A19', 'CUSTOMS DUTY & TAX (PAID BY EVEREST)');
        $sheet->setCellValue('A21', 'DEPO Charge NO:');
        $sheet->setCellValue('A23', 'Port Charge NO:  26/285076 DT. 29-06-2026');
        $sheet->setCellValue('G23', 11467.78);
        $sheet->setCellValue('A24', 'Shipping Charge NO: 186,089 DT. 29-06-2026');
        $sheet->setCellValue('G24', 10525);
        $sheet->setCellValue('A26', 'Labour Charge : 863 DT. 30-06-2026');
        $sheet->setCellValue('G26', 3360);
        $sheet->setCellValue('A31', 'Non Receiptable Charge.');
        $sheet->setCellValue('A32', 'Agency Commission (As Per Agreement)');
        $sheet->setCellValue('G32', 5657.11911);
        $sheet->setCellValue('A33', 'Documentation, B/E Noting, Photocopy');
        $sheet->setCellValue('G33', 200);
        $sheet->setCellValue('A34', 'Consignment Assessment Handling Misc.');
        $sheet->setCellValue('G34', 15000);
        $sheet->setCellValue('A38', 'TAKA IN WORD:');
        $sheet->setCellValue('E38', 'GRAND TOTAL TK.');
        $sheet->setCellValue('G38', '=SUM(G19:G37)');
        $sheet->setCellValue('E39', 'LESS ADVANCE TK.');
        $sheet->setCellValue('G39', $advance);
        $sheet->setCellValue('E40', 'BALANCE TK.');
        $sheet->setCellValue('G40', '=G38-G39');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Nevian Life workbook: sheet "Dependend Vendor Bill", a wide form. Labels are in column B, the bill number is in
     * column AV, the amounts in column BF ("Total Amount"). $shift moves the whole table down, as the real files do.
     * Lines (Total Amount): 4,500.00 + 6,650.68 (non chargeable commission) + 5,464.593 (port charge with its VAT, a
     * formula) + 0 (courier, no amount) + 7,532.50 + 21,850.00 = 45,997.77 (sub total rows hold their own sums and are not
     * lines). The sheet has no advance row.
     */
    protected function nevianWorkbook(string $path, string $billNo = '1167/NLP/IMP/CTG/2026', int $shift = 0): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Dependend Vendor Bill');
        $sheet->setCellValue('AA9', 'C&F BILL');
        $sheet->setCellValue('AN'.(11 + $shift), 'Bill No');
        $sheet->setCellValue('AV'.(11 + $shift), $billNo);
        $sheet->setCellValue('AN'.(12 + $shift), 'Job No');
        $sheet->setCellValue('AV'.(12 + $shift), '674/CTG/2026');
        $sheet->setCellValue('B'.(32 + $shift), 'Particulars');
        $sheet->setCellValue('AR'.(32 + $shift), 'Chargeable Bill');
        $sheet->setCellValue('AZ'.(32 + $shift), 'VAT');
        $sheet->setCellValue('BF'.(32 + $shift), 'Total Amount');

        $rows = [
            37 => ['Agency Commission:', 4500],
            38 => ['Non Chargeable C&F Commission & VAT:', 6650.68],
            39 => ['Port Charge: (For Chattogram Port)', '=4751.82+712.773'],
            41 => ['Courier Charge (if any):', null],
            43 => ['Sub Total (A)', 16615.273],
            45 => ['NOC Charge', 7532.5],
            47 => ['Sub Total (B)  Others Charges', 7532.5],
            49 => ['Transport Charge:', 21850],
            51 => ['Sub Total (C)', 21850],
        ];
        foreach ($rows as $row => [$label, $amount]) {
            $sheet->setCellValue('B'.($row + $shift), $label);
            $sheet->setCellValue('BF'.($row + $shift), $amount);
        }
        $sheet->setCellValue('AR'.(39 + $shift), 4751.82);
        $sheet->setCellValue('AZ'.(39 + $shift), 712.773);

        $sheet->setCellValue('B'.(52 + $shift), 'Total (A+B+C)');
        $sheet->setCellValue('BF'.(52 + $shift), '=BF'.(43 + $shift).'+BF'.(47 + $shift).'+BF'.(51 + $shift));
        $sheet->setCellValue('C'.(55 + $shift), 'Bill Information (After Deductable)');
        $sheet->setCellValue('C'.(58 + $shift), 'Less: Non Chargeable Bill & VAT');
        $sheet->setCellValue('V'.(58 + $shift), 6650.68);

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A DBL Pharma workbook: sheet PHARMA with one C&F bill. The bill number is in column H, right of "Bill No:". The
     * line table has its header in column B and its amount in column H; lines add up to 30,274.37 (one of them is
     * 8,574.495681, the sheet keeps more decimals than it shows). Lines with a note in column G but no amount, and the
     * customs duty line, are not lines. The row "Less -Advance" is empty unless $advance is given. The sheets
     * "Statment Info" and "DATA" must be ignored.
     */
    protected function dblWorkbook(string $path, string $billNo = '1539/DBL/CTG /2026', ?float $advance = null): string
    {
        return $this->pharmaFormWorkbook($path, $billNo, $advance, 'PHARMA');
    }

    /**
     * A Healthcare Group workbook: the same form as DBL Pharma. The bill is on $sheetName (PHARMA, or in a few files
     * CHEMICAL, DIAGONOSTIC or SHELAIDAH DAIRY); the form is also on the other three sheets as a blank copy that has
     * no bill number, and the sheets "Statment Info" and "DATA" must be ignored.
     */
    protected function healthcareWorkbook(string $path, string $billNo = '1041/HPL/CTG /2026', string $sheetName = 'PHARMA', ?float $advance = null): string
    {
        return $this->pharmaFormWorkbook($path, $billNo, $advance, $sheetName, ['PHARMA', 'CHEMICAL', 'DIAGONOSTIC', 'SHELAIDAH DAIRY']);
    }

    /**
     * @param  list<string>  $blankCopies  Sheets that hold the form with no bill number.
     */
    private function pharmaFormWorkbook(string $path, string $billNo, ?float $advance, string $sheetName, array $blankCopies = []): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        foreach (array_diff($blankCopies, [$sheetName]) as $name) {
            $copy = $book->createSheet()->setTitle($name);
            $copy->setCellValue('G9', 'Bill No:');
            $copy->setCellValue('H9', '/ HPL/CTG /2021');
            $copy->setCellValue('B23', 'Particulars');
            $copy->setCellValue('H23', 'Billed amount in BDT');
            $copy->setCellValue('A39', 'Total :');
            $copy->setCellValue('H39', 777);
        }
        $book->createSheet()->setTitle('Statment Info')->setCellValue('H9', $billNo);
        $book->createSheet()->setTitle('DATA')->setCellValue('H9', $billNo);

        $sheet->setCellValue('D7', 'C & F BILL');
        $sheet->setCellValue('G9', 'Bill No:');
        $sheet->setCellValue('H9', $billNo);
        $sheet->setCellValue('B23', 'Particulars');
        $sheet->setCellValue('H23', 'Billed amount in BDT');
        $sheet->setCellValue('A24', 'Customs Data Entry Fee: 9701 DT. 29-06-2026');
        $sheet->setCellValue('G24', '(As per receipt)');
        $sheet->setCellValue('H24', 100);
        $sheet->setCellValue('A25', 'Shipping  charge : 302025MSC');
        $sheet->setCellValue('H25', 2900);
        $sheet->setCellValue('A26', 'NOC Charge:');
        $sheet->setCellValue('G26', '(As per receipt)');
        $sheet->setCellValue('A27', 'Port Charge: 5270 DT. 29-06-2026');
        $sheet->setCellValue('H27', 2224.87);
        $sheet->setCellValue('A28', 'On Chassis Welfare:6989 DT. 29-06-2026');
        $sheet->setCellValue('H28', 400);
        $sheet->setCellValue('A29', 'Empty Container Charge:  8241');
        $sheet->setCellValue('H29', 7500);
        $sheet->setCellValue('A31', 'BL Verify Charge:08-06-2026');
        $sheet->setCellValue('H31', 575);
        $sheet->setCellValue('A32', 'Consignment Examine Assessment& Delivery');
        $sheet->setCellValue('H32', 6000);
        $sheet->setCellValue('A35', 'On chassis Permission Exp.');
        $sheet->setCellValue('H35', 2000);
        $sheet->setCellValue('A36', 'Agency commission:  0.20%   On Inv');
        $sheet->setCellValue('E36', 4287247.840512);
        $sheet->setCellValue('H36', '=E36*0.002');
        $sheet->setCellValue('A37', 'Customs Duty ,Tax & Transport :');
        $sheet->setCellValue('G37', '( Paid by HPL)');
        $sheet->setCellValue('A39', 'Total :');
        $sheet->setCellValue('H39', '=SUM(H24:H38)');
        $sheet->setCellValue('A40', 'Less -Advance');
        $sheet->setCellValue('H40', $advance);
        $sheet->setCellValue('A41', 'Total Payble:');
        $sheet->setCellValue('H41', '=H39-H40');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Radiant group workbook. The bill is on $sheetName (Radiant_Group in new files, Sheet1 in old ones); the sheets
     * NUTRACEUTICALS (an address only) and DATA must be ignored. Lines add up to 101,322.86: the "customs duty paid by
     * Radiant" line has no amount, so it is not a line, and "J" text beside the lines is never read.
     */
    protected function radiantWorkbook(string $path, string $billNo = '690/RNCL/CTG/2026', string $sheetName = 'Radiant_Group'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        $address = $book->createSheet()->setTitle('NUTRACEUTICALS');
        $address->setCellValue('B2', 'M/S: RADIANT NUTRACEUTICALS LTD.');
        $book->createSheet()->setTitle('DATA')->setCellValue('C3', 'RADIANT NUTRACEUTICALS LTD');

        $sheet->setCellValue('D7', 'C & F BILL');
        $sheet->setCellValue('A9', $billNo);
        $sheet->setCellValue('A19', 'PARTICULAR');
        $sheet->setCellValue('G19', 'TAKA');
        $sheet->setCellValue('A20', 'COMMISION & CUSTOMS EXPENSES (As per agreement)');
        $sheet->setCellValue('A21', 'CUSTOMS DUTY PAID BY RADIANT');
        $sheet->setCellValue('A22', 'CUSTOMS EXAMINE, ASSESSMENT& DELIVERY');
        $sheet->setCellValue('E22', '(As per agreement)');
        $sheet->setCellValue('G22', 10000);
        $sheet->setCellValue('J22', 'CUSTOMS EXAMINE, ASSESSMENT& DELIVERY');
        $sheet->setCellValue('A23', '@0.25% AGENCY COMMISSION ON ASSESSABLE VALUE');
        $sheet->setCellValue('E23', 20784933.1);
        $sheet->setCellValue('G23', '=E23*0.0025');
        $sheet->setCellValue('A25', "OTHER'S EXPENSES");
        $sheet->setCellValue('A26', 'WELFARE FUND (IMPORT) : 45437  DT.');
        $sheet->setCellValue('G26', 100);
        $sheet->setCellValue('A27', 'B/L VERIFY CHARGE : 29.04.2026');
        $sheet->setCellValue('G27', 230);
        $sheet->setCellValue('A28', 'WHARFRENT CHARGE : 26/182671  DT.2');
        $sheet->setCellValue('G28', 6355.53);
        $sheet->setCellValue('A29', 'NOC CHARGE : 4895  DT.29.04.2026');
        $sheet->setCellValue('G29', 6800);
        $sheet->setCellValue('A30', 'HYSTER LOADING CHARGE  (125 X 03)');
        $sheet->setCellValue('G30', 375);
        $sheet->setCellValue('A31', 'CTG PORT TO TONGI BY 01 COVERVAN');
        $sheet->setCellValue('G31', 25500);
        $sheet->setCellValue('A40', 'TAKA IN WORD:');
        $sheet->setCellValue('E40', 'TOTAL TK.');
        $sheet->setCellValue('G40', '=SUM(G22:G39)');
        $sheet->setCellValue('E41', 'LESS ADVANCE TK.');
        $sheet->setCellValue('E42', 'BALANCE TK.');
        $sheet->setCellValue('G42', '=G40');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Reckitt Benckiser workbook: sheet RECKITT with the three parts of one bill. Lines add up to 64,485.70: part A
     * (10,133.00) and its 15% VAT line (1,519.95), part B (21,000.00) and its VAT line (3,150.00), the wharf rent and
     * the commission. The "TOTAL=" rows and the part titles are not lines. A "SUB TOTAL" row is also not a line. The
     * sheet "ACE T" must be ignored.
     */
    protected function reckittWorkbook(string $path, string $billNo = '686/RBBL/CTG/2026', ?float $advance = null): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('RECKITT');
        $book->createSheet()->setTitle('ACE T')->setCellValue('A7', '999/RBBL/CTG/2026');

        $sheet->setCellValue('C5', 'C & F BILL');
        $sheet->setCellValue('A7', $billNo);
        $sheet->setCellValue('A17', 'PARTICULAR');
        $sheet->setCellValue('G17', 'TAKA');
        $sheet->setCellValue('A18', 'A. C & F SERVICES');
        $sheet->setCellValue('A19', 'WELFARE FUND (IMPORT) CHARGE NO: 4511');
        $sheet->setCellValue('G19', 100);
        $sheet->setCellValue('A20', 'SERVICE CHARGE');
        $sheet->setCellValue('G20', 2000);
        $sheet->setCellValue('A21', 'HYSTER LOADING CHARGE   (150 X 20)');
        $sheet->setCellValue('G21', '=150*20');
        $sheet->setCellValue('A22', 'SHIPPING CHARGE No: 41552  DT.29.04.2026');
        $sheet->setCellValue('G22', 4033);
        $sheet->setCellValue('A23', 'HOLIDAY DELIVERY EXPENSE 01 CONTAINER');
        $sheet->setCellValue('G23', 1000);
        $sheet->setCellValue('A26', 'SUB TOTAL');
        $sheet->setCellValue('G26', '=SUM(G19:G25)');
        $sheet->setCellValue('A27', 'ADD VAT 15%');
        $sheet->setCellValue('G27', '=G26*0.15');
        $sheet->setCellValue('A28', 'TOTAL=');
        $sheet->setCellValue('G28', '=G26+G27');
        $sheet->setCellValue('A30', 'B. TRANSPORT');
        $sheet->setCellValue('A31', 'TRANSPORT: CTG PORT TO FACTORY BY 01 TRUCK');
        $sheet->setCellValue('G31', 21000);
        $sheet->setCellValue('A33', 'TOTAL=');
        $sheet->setCellValue('G33', '=G31');
        $sheet->setCellValue('A34', 'ADD VAT-15%');
        $sheet->setCellValue('G34', '=G33*0.15');
        $sheet->setCellValue('A35', 'TOTAL=');
        $sheet->setCellValue('G35', '=G33+G34');
        $sheet->setCellValue('A37', 'C. REIMBURSEMENT');
        $sheet->setCellValue('A38', 'WHARFRENT CHARGE NO: 26/185185  DT.');
        $sheet->setCellValue('G38', 15279.18);
        $sheet->setCellValue('A41', 'AGENCY COMMISSION @ 0.35% ON INVOICE VALUE');
        $sheet->setCellValue('E41', 3829590.96);
        $sheet->setCellValue('G41', '=E41*0.0035');
        $sheet->setCellValue('A42', 'TAKA IN WORD:');
        $sheet->setCellValue('E42', 'TOTAL TK.');
        $sheet->setCellValue('G42', '=G28+G35+G38+G41');
        $sheet->setCellValue('E43', 'LESS ADVANCE TK.');
        $sheet->setCellValue('G43', $advance);
        $sheet->setCellValue('E44', 'BALANCE TK.');
        $sheet->setCellValue('G44', '=G42-G43');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * An SMC C&F workbook. The bill number text is in A8 ("324/CTG/SMC/2026"; "95/DK/SMC/2026"; in 2025 "BILL NO:
     * 10/SMC/CTG/2025") and the sheet is SMC (RF in older files). Lines add up to 1,489,980.80 with the customs duty
     * (1,452,244.41) as the advance; the income tax on the commission is a deduction row and not the advance. The
     * "TOTAL PORT VAT" row has its amount in column H: the file total includes it.
     */
    protected function smcWorkbook(string $path, string $billNo = '324/CTG/SMC/2026', string $sheetName = 'SMC', bool $portVatAmount = false): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        $book->createSheet()->setTitle('Statement Info')->setCellValue('A8', '555/CTG/SMC/2026');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A19', 'CUSTOMS');
        $sheet->setCellValue('A20', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('H20', 1452244.41);
        $sheet->setCellValue('A21', 'WELFARE FUND (IMPORT) NO: 23560  DT. 24.03.2026');
        $sheet->setCellValue('H21', 100);
        $sheet->setCellValue('A22', 'B/L CHARGE DT: 24.03.2026');
        $sheet->setCellValue('H22', 115);
        $sheet->setCellValue('A25', 'DOCUMETN HANDLING CHARGE');
        $sheet->setCellValue('H25', 3500);
        $sheet->setCellValue('A31', 'WHARFRENT CHARGE NO: 26/124521  DT. 25.03.2026');
        $sheet->setCellValue('H31', 3163.58);
        $sheet->setCellValue('A41', 'TRANSPORTATION');
        $sheet->setCellValue('A42', 'CTG PORT TO B&C WAREHOUSE BY 02 TRUCK');
        $sheet->setCellValue('H42', 24000);
        $sheet->setCellValue('A43', 'TOTAL PORT VAT TAKA= 398.77');
        if ($portVatAmount) {
            $sheet->setCellValue('H43', 398.77);
        }
        $sheet->setCellValue('A47', 'AGENCY COMMISSION @ 0.18% ON INVOICE VALUE');
        $sheet->setCellValue('E47', 3809896.35);
        $sheet->setCellValue('H47', '=E47*0.0018');
        $sheet->setCellValue('A48', 'TAKA IN WORD:');
        $sheet->setCellValue('E48', 'TOTAL TK.');
        $sheet->setCellValue('H48', '=SUM(H20:H47)');
        $sheet->setCellValue('E49', 'LESS ADVANCE TK.');
        $sheet->setCellValue('H49', '=H20');
        $sheet->setCellValue('E50', 'Less Income Tax On C&F Com.');
        $sheet->setCellValue('H50', 1948.07);
        $sheet->setCellValue('E51', 'BALANCE TK.');
        $sheet->setCellValue('H51', '=H48-H49-H50');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * An SMC Transport workbook: sheet Sheet1, a list of three trucks of 22,000.00 each (total 66,000.00) and an
     * empty numbered row. The number is in F5 ("02/T/SMC/2026").
     */
    protected function smcTransportWorkbook(string $path, string $billNo = '02/T/SMC/2026'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Sheet1');

        $sheet->setCellValue('D2', 'TRANSPORT BILL');
        $sheet->setCellValue('E5', 'BILL NO:');
        $sheet->setCellValue('F5', $billNo);
        $sheet->setCellValue('A13', 'S/L');
        $sheet->setCellValue('B13', 'COVER VAN NO');
        $sheet->setCellValue('F13', 'DISTANCE');
        $sheet->setCellValue('G13', 'TAKA');
        foreach (['DM-U/11-1439', 'DM-TA/18-9858', 'CM-TA/11-5919'] as $index => $truck) {
            $row = 14 + $index;
            $sheet->setCellValue('A'.$row, $index + 1);
            $sheet->setCellValue('B'.$row, $truck);
            $sheet->setCellValue('F'.$row, 'CTG Warehouse  to Bhaluka.');
            $sheet->setCellValue('G'.$row, 22000);
        }
        $sheet->setCellValue('A17', 4);
        $sheet->setCellValue('A19', 'TOTAL TAKA =');
        $sheet->setCellValue('G19', '=SUM(G14:G18)');
        $sheet->setCellValue('A20', 'NOTE: EXCLUDING VAT & AIT');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Syngenta workbook: sheet "Bill Template_Chevron Lines". Lines add up to 1,936,383.59: the total duty
     * (1,690,790.46, also the advance) and seven J amounts. The advance income tax and VAT rows have an amount only in
     * column I; they are not lines. The rate and quantity of a transport row are in columns G and H and are not read.
     */
    protected function syngentaWorkbook(string $path, string $billNo = '1884/SBL/CG/2026'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Bill Template_Chevron Lines');
        $book->createSheet()->setTitle('Vendor list')->setCellValue('C12', '777/SBL/CG/2026');

        $sheet->setCellValue('B3', 'C & F Bill');
        $sheet->setCellValue('B12', 'Bill No:');
        $sheet->setCellValue('C12', $billNo);
        $sheet->setCellValue('B25', 'PARTICULAR');
        $sheet->setCellValue('G25', 'RATE');
        $sheet->setCellValue('H25', 'Quantity');
        $sheet->setCellValue('I25', 'Amount in BDT');
        $sheet->setCellValue('J25', 'Amount in BDT');
        $sheet->setCellValue('B26', 'CUSTOMS');
        $sheet->setCellValue('B27', 'Total Duty*');
        $sheet->setCellValue('J27', 1690790.46);
        $sheet->setCellValue('B28', 'Advance Income Tax (AIT)*');
        $sheet->setCellValue('I28', 627987.29);
        $sheet->setCellValue('B30', 'DF/VAT');
        $sheet->setCellValue('I30', 16157.68);
        $sheet->setCellValue('B33', '1. Clearing Charge Total (Regular)');
        $sheet->setCellValue('J33', 5650);
        $sheet->setCellValue('B40', '6. Shipping Charge (Regular)*');
        $sheet->setCellValue('J40', 35000);
        $sheet->setCellValue('B45', '9.   Wharf rent Charges (Regular)*');
        $sheet->setCellValue('J45', 3185.47);
        $sheet->setCellValue('B51', '13. Regular Charges*');
        $sheet->setCellValue('J51', 64758);
        $sheet->setCellValue('B55', '15. OUTSIDE PORT TO SALIMPUR');
        $sheet->setCellValue('G55', 6000);
        $sheet->setCellValue('H55', '05');
        $sheet->setCellValue('J55', '=G55*5');
        $sheet->setCellValue('B56', '16. OUTSIDE PORT TO DHAKA VIA BAGURA');
        $sheet->setCellValue('J56', 44400);
        $sheet->setCellValue('B57', '17. OUTSIDE PORT TO BAGURA');
        $sheet->setCellValue('J57', 36000);
        $sheet->setCellValue('B60', 'C&F Commission on Invoice Value');
        $sheet->setCellValue('J60', 26599.65981552);
        $sheet->setCellValue('I62', 'TOTAL COST');
        $sheet->setCellValue('J62', '=J27+SUM(J33:J60)');
        $sheet->setCellValue('I63', 'Less: Advance Duty Paid by SYNGENTA');
        $sheet->setCellValue('J63', '=J27');
        $sheet->setCellValue('I64', 'Balance Amount - C&F Payment');
        $sheet->setCellValue('J64', '=J62-J63');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * An Odessa workbook: sheet BILL with a C&F bill (lines 4,122.94) and, with $transportNo, a transport bill (10,000.00)
     * below it. The sheet CUSTOMER NAME must be ignored.
     */
    protected function odessaWorkbook(string $path, string $billNo = '1775/OFL/CTG/2026', ?string $transportNo = null): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('BILL');
        $book->createSheet()->setTitle('CUSTOMER NAME')->setCellValue('A8', '999/OFL/CTG/2026');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A20', 'EXPORT CONTAINER SCANNING FEE');
        $sheet->setCellValue('H20', 184.88);
        $sheet->setCellValue('A21', 'WELFARE FUND (IMPORT) NO:5101 DT.');
        $sheet->setCellValue('H21', 125);
        $sheet->setCellValue('A25', 'MISCELLANEOUS EXPENSE');
        $sheet->setCellValue('H25', 1500);
        $sheet->setCellValue('A30', 'DEPOT CHARGE:4858 DT. 28-07-2026');
        $sheet->setCellValue('H30', 275);
        $sheet->setCellValue('A43', 'AGENCY COMMISSION @ 0.12% ON ASSESSABLE VALUE');
        $sheet->setCellValue('E43', 1698385);
        $sheet->setCellValue('H43', '=E43*0.0012');
        $sheet->setCellValue('A44', 'TAKA IN WORD:');
        $sheet->setCellValue('F44', 'TOTAL TK.');
        $sheet->setCellValue('H44', '=SUM(H20:H43)');
        $sheet->setCellValue('F45', 'LESS ADVANCE TK.');
        $sheet->setCellValue('F46', 'BALANCE TK.');
        $sheet->setCellValue('H46', '=H44');

        if ($transportNo !== null) {
            $sheet->setCellValue('C56', 'TRANSPORT BILL');
            $sheet->setCellValue('A58', $transportNo);
            $sheet->setCellValue('A68', 'PARTICULAR');
            $sheet->setCellValue('H68', 'TAKA');
            $sheet->setCellValue('A70', 'CTG PORT TO DHAKA BY 01 TRUCK');
            $sheet->setCellValue('H70', 10000);
            $sheet->setCellValue('A75', 'TAKA IN WORD:');
            $sheet->setCellValue('F75', 'TOTAL TK.');
            $sheet->setCellValue('H75', '=H70');
        }

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A small customer's workbook: sheet $sheetName with a C&F bill whose lines add up to 13,593.30 (an advance of
     * 12,000.00 is written when $advance is true) and, below it, a transport bill with the same number: an unused copy
     * of the form when $transportAmount is null, otherwise a line of that amount plus 15 percent VAT. The sheets
     * CUSTOMER NAME and REPORT must be ignored.
     */
    protected function smallCustomerWorkbook(string $path, string $billNo = '1940/CBL/CTG/2026', string $sheetName = 'BILL', ?float $transportAmount = null, bool $advance = false): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        $book->createSheet()->setTitle('CUSTOMER NAME')->setCellValue('A8', '999/XYZ/CTG/2026');
        $book->createSheet()->setTitle('REPORT')->setCellValue('A8', '999/XYZ/CTG/2026');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A19', 'CUSTOMS');
        $sheet->setCellValue('A20', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('H20', 12000);
        $sheet->setCellValue('A21', 'WELFARE FUND (IMPORT) NO: 4312 DT:');
        $sheet->setCellValue('H21', 100);
        $sheet->setCellValue('A40', 'AGENCY COMMISSION @ 0.40% ON INVOICE VALUE');
        $sheet->setCellValue('E40', 373325);
        $sheet->setCellValue('H40', '=E40*0.004');
        $sheet->setCellValue('A42', 'TAKA IN WORD:');
        $sheet->setCellValue('F42', 'TOTAL TK.');
        $sheet->setCellValue('H42', '=SUM(H20:H41)');
        $sheet->setCellValue('F43', 'LESS ADVANCE TK.');
        $sheet->setCellValue('F44', 'BALANCE TK.');
        $sheet->setCellValue('H44', '=H42');
        if ($advance) {
            $sheet->setCellValue('H43', 12000);
            $sheet->setCellValue('H44', '=H42-H43');
        }

        $sheet->setCellValue('C55', 'TRANSPORT BILL');
        $sheet->setCellValue('A57', $billNo);
        $sheet->setCellValue('A67', 'PARTICULAR');
        $sheet->setCellValue('H67', 'TAKA');
        $sheet->setCellValue('A68', 'TRANSPORTATION');
        if ($transportAmount !== null) {
            $sheet->setCellValue('A70', 'CTG PORT TO DHAKA BY 01 TRUCK');
            $sheet->setCellValue('H70', $transportAmount);
            $sheet->setCellValue('A73', 'SUBTOTAL=');
            $sheet->setCellValue('H73', '=H70');
            $sheet->setCellValue('A74', 'VAT ON TRANSPORT-15%');
            $sheet->setCellValue('H74', '=H73*0.15');
        } else {
            $sheet->setCellValue('A73', 'SUBTOTAL=');
            $sheet->setCellValue('H73', 0);
            $sheet->setCellValue('A74', 'VAT ON TRANSPORT-15%');
            $sheet->setCellValue('H74', 0);
        }
        $sheet->setCellValue('A75', 'TAKA IN WORD:');
        $sheet->setCellValue('F75', 'TOTAL TK.');
        $sheet->setCellValue('H75', '=H73+H74');
        $sheet->setCellValue('F77', 'BALANCE TK.');
        $sheet->setCellValue('H77', '=H75');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A NAS Freights & Logistics workbook: sheet BILL with a C&F bill whose lines add up to 6,020.36 (the file's own
     * total). The sheets CUSTOMER NAME and Sheet1 (a list of bill numbers) must be ignored.
     */
    protected function nasFreightsWorkbook(string $path, string $billNo = '2687/NFL/CTG/2026'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('BILL');
        $book->createSheet()->setTitle('CUSTOMER NAME')->setCellValue('A8', '999/NFL/CTG/2026');
        $book->createSheet()->setTitle('Sheet1')->setCellValue('B4', '2026/1893');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A19', 'CUSTOMS');
        $sheet->setCellValue('A20', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('H20', 2053.36);
        $sheet->setCellValue('A21', 'WELFARE FUND (EXPORT) NO:4312 DT:1');
        $sheet->setCellValue('H21', 125);
        $sheet->setCellValue('A25', 'CUSTOMS HANDLING MISCELLANEOUS');
        $sheet->setCellValue('H25', 3200);
        $sheet->setCellValue('A29', 'DEPO CHARGE NO:7326 DT:19-10-2026');
        $sheet->setCellValue('H29', 642);
        $sheet->setCellValue('A41', 'TAKA IN WORD:');
        $sheet->setCellValue('F41', 'TOTAL TK.');
        $sheet->setCellValue('H41', '=SUM(H20:H40)');
        $sheet->setCellValue('F42', 'LESS ADVANCE TK.');
        $sheet->setCellValue('F43', 'BALANCE TK.');
        $sheet->setCellValue('H43', '=H41');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A NAS Trading workbook: sheet BILL with two bills of one number, as the real files have. On top a detail form
     * titled OTHER'S COST (lines 8,445.00), below it the C&F bill whose OTHER'S COST line is that total, plus the customs
     * duty 1,108,106.80 and 15,000.00 of transport: 1,131,551.80 with an unlabeled advance of 1,110,000.00. The sheet
     * ACE T and the transport form in columns I to O must be ignored.
     */
    protected function nasTradingWorkbook(string $path, string $billNo = '1211/NAS/CTG/2026'): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('ACE T')->setCellValue('A8', '999/NAS/CTG/2026');
        $sheet = $book->createSheet()->setTitle('BILL');

        $sheet->setCellValue('L6', 'TRANSPORT');
        $sheet->setCellValue('I18', 'PARTICULAR');
        $sheet->setCellValue('O18', 'TAKA');
        $sheet->setCellValue('I19', 'Transport form line that must not be read');
        $sheet->setCellValue('O19', 777);

        $sheet->setCellValue('C6', "OTHER'S COST");
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A20', 'WELFARE FUND (IMPORT) NO: 48201 DT');
        $sheet->setCellValue('H20', 100);
        $sheet->setCellValue('A21', 'B/L CHARGE DT: 28-06-2026');
        $sheet->setCellValue('H21', 345);
        $sheet->setCellValue('A24', 'CUSTOMS HANDLING SERVICE CHARGE');
        $sheet->setCellValue('H24', 3000);
        $sheet->setCellValue('A25', 'EXTRA HANDLING CHARGE FOR ASSESSMENT');
        $sheet->setCellValue('H25', 5000);
        $sheet->setCellValue('A41', 'TAKA IN WORD:');
        $sheet->setCellValue('F41', 'TOTAL TK.');
        $sheet->setCellValue('H41', '=SUM(H20:H40)');
        $sheet->setCellValue('M41', 'TOTAL TK.');
        $sheet->setCellValue('O41', 0);
        $sheet->setCellValue('F43', 'BALANCE TK.');
        $sheet->setCellValue('H43', '=H41');

        $sheet->setCellValue('C54', 'C&F BILL');
        $sheet->setCellValue('A56', $billNo);
        $sheet->setCellValue('A66', 'PARTICULAR');
        $sheet->setCellValue('H66', 'TAKA');
        $sheet->setCellValue('A68', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('H68', 1108106.8);
        $sheet->setCellValue('A71', "OTHER'S COST");
        $sheet->setCellValue('H71', '=H41');
        $sheet->setCellValue('A74', 'CTG PORT TO ASHULIA BY 01 COVER VAN');
        $sheet->setCellValue('H74', 15000);
        $sheet->setCellValue('A77', 'TAKA IN WORD:');
        $sheet->setCellValue('F77', 'TOTAL TK.');
        $sheet->setCellValue('H77', '=SUM(H68:H76)');
        $sheet->setCellValue('F78', 'LESS ADVANCE TK.');
        $sheet->setCellValue('H78', 1110000);
        $sheet->setCellValue('F79', 'BALANCE TK.');
        $sheet->setCellValue('H79', '=H77-H78');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A Renata workbook: a standard sheet (BIL, or DHAKA ICE in the 2025 files) with a C&F bill whose lines add up to
     * 15,131.00 and, with $transportNo, a Transport bill of 10,000.00 + 1,500.00 VAT below it. The sheet REPORT must be
     * ignored.
     */
    protected function renataWorkbook(string $path, string $cnfNo = 'BILL NO: 164/C/RP/CTG/2026', ?string $transportNo = 'BILL NO: 165/T/RP/CTG/2026', string $sheetName = 'BIL'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        $book->createSheet()->setTitle('REPORT')->setCellValue('A8', '999/C/RP/CTG/2026');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $cnfNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A20', 'B/L CHARGE DT: 26.01.2026');
        $sheet->setCellValue('H20', 575);
        $sheet->setCellValue('A24', 'ASSESSMENT EXPENSES');
        $sheet->setCellValue('H24', 3000);
        $sheet->setCellValue('A28', 'WHARFRENT CHARGE NO: 26/41135  DT:');
        $sheet->setCellValue('H28', 1970.24);
        $sheet->setCellValue('A32', 'HYSTER LOADING CHARGE');
        $sheet->setCellValue('H32', 500);
        $sheet->setCellValue('A33', 'NOC NO: 20808   DT:26.01.2026');
        $sheet->setCellValue('H33', 6625);
        $sheet->setCellValue('A42', 'AGENCY COMMISSION @ 0.30% ON INVOICE VALUE');
        $sheet->setCellValue('E42', 820254.275568);
        $sheet->setCellValue('H42', '=E42*0.003');
        $sheet->setCellValue('A43', 'TAKA IN WORD:');
        $sheet->setCellValue('F43', 'TOTAL TK.');
        $sheet->setCellValue('H43', '=SUM(H20:H42)');
        $sheet->setCellValue('F44', 'LESS ADVANCE TK.');
        $sheet->setCellValue('F45', 'BALANCE TK.');
        $sheet->setCellValue('H45', '=H43');

        if ($transportNo !== null) {
            $sheet->setCellValue('C56', 'TRANSPORT BILL');
            $sheet->setCellValue('A58', $transportNo);
            $sheet->setCellValue('A68', 'PARTICULAR');
            $sheet->setCellValue('H68', 'TAKA');
            $sheet->setCellValue('A69', 'TRANSPORTATION');
            $sheet->setCellValue('A70', 'CTG PORT TO RAJENDRAPUR BY 01 COVERVAN');
            $sheet->setCellValue('H70', 10000);
            $sheet->setCellValue('A72', 'TOTAL=');
            $sheet->setCellValue('H72', '=H70');
            $sheet->setCellValue('A73', 'VAT ON -15%');
            $sheet->setCellValue('H73', '=H72*0.15');
            $sheet->setCellValue('A75', 'TAKA IN WORD:');
            $sheet->setCellValue('F75', 'TOTAL TK.');
            $sheet->setCellValue('H75', '=H72+H73');
            $sheet->setCellValue('F76', 'LESS ADVANCE TK.');
        }

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * The bill this system prints (sheet "C & F Bill Report"), used by Renata and PADMA from April 2026. Lines add up to
     * 634,195.56; the row "Less Customs Duty & Tax" (the advance) is 500,000.00. The number goes in column
     * $numberColumn of row 4 (E in some files, F in others).
     */
    protected function billReportWorkbook(string $path, string $number = 'CNF_IMCTG-RL-2026-000553', string $numberColumn = 'E'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('C & F Bill Report');

        $sheet->setCellValue('D2', 'C & F BILL');
        $sheet->setCellValue('A4', 'Bill No :');
        $sheet->setCellValue($numberColumn.'4', $number);
        $sheet->setCellValue('B19', 'Particulars');
        $sheet->setCellValue('H19', 'Amount (TK)');
        $sheet->setCellValue('B20', 'CUSTOMS EXPENSE');
        $sheet->setCellValue('B21', 'EXPLOSIVE TR CHALLAN');
        $sheet->setCellValue('H21', 1164);
        $sheet->setCellValue('B22', 'EXPLOSIVE NOC EXP (02 SET NOC)');
        $sheet->setCellValue('H22', 10000);
        $sheet->setCellValue('B23', 'EXTRA ASSESSMENT EXP TO TAKE SRO BENEFIT');
        $sheet->setCellValue('H23', 150000);
        $sheet->setCellValue('B25', 'JETTY EXPENSES');
        $sheet->setCellValue('B26', 'SHIPPING CHARGE NO: 9151  DT.16.03.2026');
        $sheet->setCellValue('H26', 40491);
        $sheet->setCellValue('B29', 'WHARFRENT CHARGE NO: 26/120075   DT');
        $sheet->setCellValue('H29', 382609.61);
        $sheet->setCellValue('B30', '@0.30% Commision on Invoice value');
        $sheet->setCellValue('H30', 49930.95);
        $sheet->setCellValue('B31', 'Total');
        $sheet->setCellValue('H31', '=SUM(H21:H30)');
        $sheet->setCellValue('B32', 'Less Customs Duty & Tax');
        $sheet->setCellValue('H32', 500000);
        $sheet->setCellValue('B33', 'Balance');
        $sheet->setCellValue('H33', '=H31-H32');
        $sheet->setCellValue('B34', 'TK IN WORD: BDT One Lac Thirty Four Thousand');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * The wider kind of the printed bill (from May 2026): the number is in column F, the header "Particulars" in C and
     * "Amount (TK)" in O, and the commission and the total sit one column left of the header, in N. Lines add up to
     * 55,673.74.
     */
    protected function wideBillReportWorkbook(string $path, string $number = 'CNF_IMCTG-RL-2026-000733'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('C & F Bill Report');

        $sheet->setCellValue('E2', 'C & F BILL');
        $sheet->setCellValue('A4', 'Bill No :');
        $sheet->setCellValue('F4', $number);
        $sheet->setCellValue('C20', 'Particulars');
        $sheet->setCellValue('O20', 'Amount (TK)');
        $sheet->setCellValue('C21', 'CUSTOMS EXPENSE');
        $sheet->setCellValue('C22', '. ASSESSMENT EXP TO TAKE SRO BENEFIT');
        $sheet->setCellValue('O22', 20000);
        $sheet->setCellValue('C23', 'SPECIAL DELIVERY');
        $sheet->setCellValue('O23', 2000);
        $sheet->setCellValue('C24', 'JETTY EXPENSES');
        $sheet->setCellValue('C25', 'SHIPPING CHARGE NO: SITGTXBG588852');
        $sheet->setCellValue('O25', 2875);
        $sheet->setCellValue('C26', 'COOLIE CHARGES FOR LOADING/UNLOADING');
        $sheet->setCellValue('O26', 11938);
        $sheet->setCellValue('C27', '@0.30% Commision on Invoice value');
        $sheet->setCellValue('N27', 18860.74);
        $sheet->setCellValue('C28', 'TOTAL');
        $sheet->setCellValue('N28', '=SUM(O22:O26)+N27');
        $sheet->setCellValue('C29', 'BALANCE');
        $sheet->setCellValue('N29', '=N28');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A PADMA standard workbook: sheet BILL (PADMA or PLTL in some 2025 files) with one bill whose lines add up to
     * 2,075,597.72 and an advance (the customs duty) of 2,032,931.46. The sheet CUSTOMER NAME must be ignored.
     */
    protected function padmaWorkbook(string $path, string $billNo = '175/PBL/CTG/2026', string $sheetName = 'BILL'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle($sheetName);
        $book->createSheet()->setTitle('CUSTOMER NAME')->setCellValue('A8', '777/PBL/CTG/2026');

        $sheet->setCellValue('C6', 'C&F BILL');
        $sheet->setCellValue('A8', $billNo);
        $sheet->setCellValue('A18', 'PARTICULAR');
        $sheet->setCellValue('H18', 'TAKA');
        $sheet->setCellValue('A19', 'CUSTOMS');
        $sheet->setCellValue('A20', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('H20', 2032931.46);
        $sheet->setCellValue('A21', 'WELFARE FUND (IMPORT) NO: 31743  DT.');
        $sheet->setCellValue('H21', 100);
        $sheet->setCellValue('A22', 'B/L CHARGE DT: 21.01.2026');
        $sheet->setCellValue('H22', 345);
        $sheet->setCellValue('A25', 'CUSTOMS HANDLING MISCELLANEOUS FCL');
        $sheet->setCellValue('H25', 3000);
        $sheet->setCellValue('A29', 'WHARFRENT CHARGE NO: 26/34320  DT:');
        $sheet->setCellValue('H29', 27221.26);
        $sheet->setCellValue('A43', 'AGENCY COMMISSION');
        $sheet->setCellValue('F43', 'MAXIMUM');
        $sheet->setCellValue('H43', 12000);
        $sheet->setCellValue('A44', 'TAKA IN WORD:');
        $sheet->setCellValue('F44', 'TOTAL TK.');
        $sheet->setCellValue('H44', '=SUM(H20:H43)');
        $sheet->setCellValue('F45', 'LESS ADVANCE TK.');
        $sheet->setCellValue('H45', '=H20');
        $sheet->setCellValue('F46', 'BALANCE TK.');
        $sheet->setCellValue('H46', '=H44-H45');

        return $this->saveBillWorkbook($book, $path);
    }

    /**
     * A PADMA workbook of the newer kind: the bill is on "BILL (2)", one column wider, with its number in column B
     * ("CNF_IMCTG_PCCL_2026_001630"); the sheet BILL is a blank form. Lines add up to 2,300,638.40 with an advance (the
     * customs duty) of 2,252,674.02.
     */
    protected function padmaBill2Workbook(string $path, string $number = 'CNF_IMCTG_PCCL_2026_001630'): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('BILL (2)');
        $blank = $book->createSheet()->setTitle('BILL');
        $blank->setCellValue('A8', 'BILL NO:   /PLTL/CTG/2026');

        $sheet->setCellValue('D6', 'C&F BILL');
        $sheet->setCellValue('A8', 'BILL NO:');
        $sheet->setCellValue('B8', $number);
        $sheet->setCellValue('A22', 'PARTICULAR');
        $sheet->setCellValue('I22', 'TAKA');
        $sheet->setCellValue('A24', 'CUSTOMS DUTY & TAX');
        $sheet->setCellValue('I24', 2252674.02);
        $sheet->setCellValue('A25', 'WELFARE FUND (IMPORT) NO:4278 DT.');
        $sheet->setCellValue('I25', 150);
        $sheet->setCellValue('A26', 'B/L CHARGE DT: 03-08-2026');
        $sheet->setCellValue('I26', 345);
        $sheet->setCellValue('A29', 'CUSTOMS HANDLING MISCELLANEOUS LCL');
        $sheet->setCellValue('I29', 2000);
        $sheet->setCellValue('A33', 'WHARFRENT CHARGE NO: 7426,6139 (11');
        $sheet->setCellValue('I33', 24569.38);
        $sheet->setCellValue('A39', 'NOC NO:  9444 DT. 06-08-2026');
        $sheet->setCellValue('I39', 6500);
        $sheet->setCellValue('A40', 'HYSTER LOADING CHARGE : (200X12)');
        $sheet->setCellValue('I40', 2400);
        $sheet->setCellValue('A47', 'AGENCY COMMISSION');
        $sheet->setCellValue('F47', 6650096.6);
        $sheet->setCellValue('G47', 'MAXIMUM');
        $sheet->setCellValue('I47', 12000);
        $sheet->setCellValue('A48', 'TAKA IN WORD:');
        $sheet->setCellValue('G48', 'TOTAL TK.');
        $sheet->setCellValue('I48', '=SUM(I24:I47)');
        $sheet->setCellValue('G49', 'LESS ADVANCE TK.');
        $sheet->setCellValue('I49', '=I24');
        $sheet->setCellValue('G50', 'BALANCE TK.');
        $sheet->setCellValue('I50', '=I48-I49');

        return $this->saveBillWorkbook($book, $path);
    }

    private function saveBillWorkbook(Spreadsheet $book, string $path): string
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}

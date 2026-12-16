<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Nevian Life bills (sheet "Dependend Vendor Bill"). One C&F bill on the sheet. The form is wide: labels are in
 * column B, the amounts are far to the right (columns AL to BF), and the rows move by a few lines from file to file
 * (the bill number is on row 9 or 11, the total on row 59 to 61), so every part is found by its label.
 *
 * The bill number is the cell right of the label "Bill No" (column AV), written "1167/NLP/IMP/CTG/2026". The
 * letters before the year are the branch: CTG, DK, or DAC (an air shipment that Dhaka handles).
 *
 * Each line of the table has a "Chargeable Bill", a "VAT" and a "Total Amount" column. The reader takes the Total
 * Amount of each line, as the sheet prints it, so the lines add up to "Total (A+B+C)", the file total. The line "Non
 * Chargeable C&F Commission & VAT" is one of them; the sheet takes it off again below ("Less: Non Chargeable Bill &
 * VAT"). The form has no advance row. How the VAT and the deductions are saved on the bill is open (plan 046, D9).
 */
final class NevianBillDetailReader extends BillDetailReader
{
    private const LAST_COLUMN = 60;

    /**
     * The gap between the lines and the saved amount holds the non chargeable commission and its VAT, the income tax and
     * the VDS, all in the file. Across the 72 real bills it runs from 0 to 66 percent of the lines with no cluster, so
     * the 35 percent of other layouts would reject half of them.
     */
    private const DEDUCTION_LIMIT = 0.70;

    private const DEFAULT_AMOUNT_COLUMN = 58;

    /** The bill number is in the top part of the form. */
    private const NUMBER_LAST_ROW = 30;

    public function sheetPattern(): string
    {
        return '/^Dependend Vendor Bill$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= min($lastRow, self::NUMBER_LAST_ROW); $row++) {
            for ($column = 1; $column <= self::LAST_COLUMN; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text !== null && preg_match('#^(\d{1,6})\s*/\s*NLP\s*/\s*IMP\s*/\s*(?:CTG|DK|DHK|DAC)\s*/\s*(20\d\d)#i', $text, $found)) {
                    $starts[] = [$row, $found[2], $this->branchSerial($text, (int) $found[1])];

                    break;
                }
            }
        }

        $blocks = [];
        foreach ($starts as $position => [$first, $year, $serial]) {
            $last = isset($starts[$position + 1]) ? $starts[$position + 1][0] - 1 : $lastRow;
            $blocks[] = $this->block($sheet, $file, $first, $last, $year, $serial);
        }

        return $blocks;
    }

    private function block(Worksheet $sheet, string $file, int $first, int $last, string $year, int $serial): BillDetailBlock
    {
        $header = null;
        for ($row = $first; $row <= $last; $row++) {
            if (preg_match('/^PARTICULARS?$/i', (string) $this->text($sheet, 2, $row)) === 1) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, false, [], null, null);
        }

        $amountColumn = self::DEFAULT_AMOUNT_COLUMN;
        for ($column = 3; $column <= self::LAST_COLUMN + 10; $column++) {
            if (preg_match('/^TOTAL AMOUNT$/i', (string) $this->text($sheet, $column, $header)) === 1) {
                $amountColumn = $column;
                break;
            }
        }

        $totalRow = null;
        for ($row = $header + 1; $row <= $last; $row++) {
            if (preg_match('/^TOTAL \(A\s*\+\s*B\s*\+\s*C\)/i', (string) $this->text($sheet, 2, $row)) === 1) {
                $totalRow = $row;
                break;
            }
        }
        $end = $totalRow ?? $last + 1;

        $lines = [];
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 2, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label === null || $amount === null || abs($amount) < 0.005) {
                continue;
            }
            if (preg_match('/^(SUB TOTAL|TOTAL)\b/i', $label)) {
                continue;
            }
            $lines[] = new BillDetailLine(rtrim($label, ': '), round($amount, 2));
        }

        $fileTotal = $totalRow === null ? null : $this->amount($sheet, $amountColumn, $totalRow);

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, true, $lines, $fileTotal === null ? null : round($fileTotal, 2), null, self::DEDUCTION_LIMIT);
    }
}

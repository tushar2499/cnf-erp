<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Syngenta bills (sheet "Bill Template_Chevron Lines"). Syngenta's own bill template: the bill number sits in the
 * first 20 rows, right of the label "Bill No:", and reads "1884/SBL/CG/2026" (CG for Chattogram, DK for Dhaka). One
 * bill per sheet. The "Bill Template_B&C" sheet of a blank form is not read, and a form with no serial gives no block.
 *
 * The "PARTICULAR" header is in column B, and the amount is in the last column headed "Amount in BDT" (J). Rows that
 * carry an amount only in column I (advance income tax, VAT) repeat part of "Total Duty*" and are not lines. The file
 * total is "TOTAL COST" (the label is in column I, the number in J), and the advance is "Less: Advance Duty Paid by
 * SYNGENTA". Customer-side columns G and H (rate and quantity of a transport row) are never read.
 */
final class SyngentaBillDetailReader extends BillDetailReader
{
    public function sheetPattern(): string
    {
        return '/^Bill Template_Chevron Lines$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $found = null;
        for ($row = 1; $row <= min(20, $lastRow) && $found === null; $row++) {
            for ($column = 1; $column <= 12; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text !== null && preg_match('#(\d{1,6})\s*/\s*SBL\s*/\s*(?:CG|CTG|DK|DHK|DAC)\s*/\s*(20\d\d)#i', $text, $match) && (int) $match[1] > 0) {
                    $found = [$row, $match[2], $this->branchSerial($text, (int) $match[1])];
                    break;
                }
            }
        }

        if ($found === null) {
            return [];
        }

        [$first, $year, $serial] = $found;

        $header = null;
        for ($row = $first; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 2, $row);
            if ($text !== null && preg_match('/^PARTICULARS?$/i', $text)) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return [new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, false, [], null, null)];
        }

        $amountColumn = 10;
        for ($column = 3; $column <= 14; $column++) {
            if (preg_match('/^AMOUNT IN BDT$/i', (string) $this->text($sheet, $column, $header))) {
                $amountColumn = $column;
            }
        }

        $end = $lastRow + 1;
        for ($row = $header + 1; $row <= $lastRow; $row++) {
            if ($this->rowHas($sheet, $row, '/^TOTAL COST/i') !== null) {
                $end = $row;
                break;
            }
        }

        $lines = [];
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 2, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label === null || $amount === null || abs($amount) < 0.005) {
                continue;
            }
            if (preg_match('/^(SUB ?TOTAL|GRAND TOTAL)/i', $label)) {
                continue;
            }
            $lines[] = new BillDetailLine(rtrim($label, ' *'), round($amount, 2));
        }

        $fileTotal = null;
        $advance = null;
        if ($end <= $lastRow) {
            $column = $this->rowHas($sheet, $end, '/^TOTAL COST/i');
            $fileTotal = $this->numberRight($sheet, $end, $column + 1, $amountColumn);

            for ($row = $end + 1; $row <= min($lastRow, $end + 4); $row++) {
                $column = $this->rowHas($sheet, $row, '/^LESS\s*:?\s*ADVANCE/i');
                if ($column !== null) {
                    $advance = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                    break;
                }
            }
        }

        return [new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, true, $lines, $fileTotal, $advance, dutyPaidByCustomer: true)];
    }

    /**
     * The column of the first cell on a row (columns 1 to 12) whose text matches, or null.
     */
    private function rowHas(Worksheet $sheet, int $row, string $pattern): ?int
    {
        for ($column = 1; $column <= 12; $column++) {
            $text = $this->text($sheet, $column, $row);
            if ($text !== null && preg_match($pattern, $text) === 1) {
                return $column;
            }
        }

        return null;
    }
}

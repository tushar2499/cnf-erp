<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * DBL Pharma bills (sheet PHARMA; the sheets "Statment Info" and "DATA" are never read). One C&F bill on the sheet.
 * The bill number is not in column A: it is the cell right of the label "Bill No:", written "1539/DBL/CTG /2026"
 * (older files "3099/HPL/CTG /2026", the company's old short name).
 *
 * The line table starts at the row whose column B says "Particulars"; its amount column is the one headed "Billed
 * amount in BDT" (H). Lines are in column A and end at the row "Total :", which also holds the file total. The row
 * "Less -Advance" holds the advance when there is one (it is an empty cell in most bills, because the customer pays
 * the customs duty). The block with no number ("/HPL/CTG /2026") is the blank template and is not a bill.
 */
final class DblPharmaBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 8;

    private const LAST_COLUMN = 10;

    public function sheetPattern(): string
    {
        return '/^PHARMA$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            for ($column = 1; $column <= self::LAST_COLUMN; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text !== null && preg_match('#^(\d{1,6})\s*/\s*(?:DBL|HPL)\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found)) {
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
        $type = $this->typeAbove($sheet, $first);

        $header = null;
        for ($row = $first; $row <= $last; $row++) {
            if (preg_match('/^PARTICULARS?$/i', (string) $this->text($sheet, 2, $row)) === 1) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, false, [], null, null);
        }

        $amountColumn = self::DEFAULT_AMOUNT_COLUMN;
        for ($column = 3; $column <= self::LAST_COLUMN + 2; $column++) {
            if (preg_match('/^BILLED AMOUNT/i', (string) $this->text($sheet, $column, $header)) === 1) {
                $amountColumn = $column;
                break;
            }
        }

        $totalRow = null;
        for ($row = $header + 1; $row <= $last; $row++) {
            if (preg_match('/^TOTAL\s*:/i', (string) $this->text($sheet, 1, $row)) === 1) {
                $totalRow = $row;
                break;
            }
        }
        $end = $totalRow ?? $last + 1;

        $lines = [];
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 1, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label === null || $amount === null || abs($amount) < 0.005) {
                continue;
            }
            $lines[] = new BillDetailLine($label, round($amount, 2));
        }

        $fileTotal = $totalRow === null ? null : $this->amount($sheet, $amountColumn, $totalRow);
        $advance = null;
        for ($row = $end; $row <= min($last, $end + 3); $row++) {
            if (preg_match('/^LESS\b/i', (string) $this->text($sheet, 1, $row)) === 1) {
                $advance = $this->amount($sheet, $amountColumn, $row);

                break;
            }
        }

        return new BillDetailBlock(
            $file, $sheet->getTitle(), $first, $year, $serial, '', $type, true, $lines,
            $fileTotal === null ? null : round($fileTotal, 2),
            $advance === null ? null : round($advance, 2),
        );
    }
}

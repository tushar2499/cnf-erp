<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reckitt Benckiser bills (sheet RECKITT; the 2025 Dhaka blank form uses RBBL). A bill starts at the cell
 * "686/RBBL/CTG/2026" in column A. The blank forms ("/RBBL/CTG/2026" with no serial) give no block.
 *
 * One bill holds three parts: "A. C & F SERVICES", "B. TRANSPORT" and "C. REIMBURSEMENT", each with its own
 * "TOTAL=" row and, for the first two, an "ADD VAT 15%" row. The VAT rows are lines (the bill total includes them);
 * the "TOTAL=" rows and the part titles are not. Lines are in column A with the amount in the column headed TAKA (G),
 * up to "TAKA IN WORD". The file total is "TOTAL TK.", the advance is "LESS ADVANCE TK." when the row exists.
 */
final class ReckittBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 7;

    public function sheetPattern(): string
    {
        return '/^(RECKITT|RBBL)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*RBBL\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found)) {
                $starts[] = [$row, $found[2], $this->branchSerial($text, (int) $found[1])];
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
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/^PARTICULARS?$/i', $text)) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, false, [], null, null);
        }

        $amountColumn = self::DEFAULT_AMOUNT_COLUMN;
        for ($column = 2; $column <= 14; $column++) {
            if (strcasecmp((string) $this->text($sheet, $column, $header), 'TAKA') === 0) {
                $amountColumn = $column;
                break;
            }
        }

        $end = $last + 1;
        for ($row = $header + 1; $row <= $last; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/TAKA IN WORD/i', $text)) {
                $end = $row;
                break;
            }
        }

        $lines = [];
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 1, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label === null || $amount === null || abs($amount) < 0.005) {
                continue;
            }
            if (preg_match('/^(SUB ?TOTAL|GRAND TOTAL|TOTAL)/i', $label)) {
                continue;
            }
            $lines[] = new BillDetailLine($label, round($amount, 2));
        }

        $fileTotal = null;
        $advance = null;
        for ($row = $end; $row <= $last; $row++) {
            for ($column = 1; $column < $amountColumn; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text === null) {
                    continue;
                }
                if (preg_match('/^TOTAL TK\.?$/i', $text)) {
                    $fileTotal = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                } elseif (preg_match('/^LESS ADVANCE/i', $text)) {
                    $advance = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                }
            }
        }

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, true, $lines, $fileTotal, $advance);
    }
}

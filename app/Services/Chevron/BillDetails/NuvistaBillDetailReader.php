<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Nuvista Pharma bills (sheet Bill). One C&F bill on the sheet, starting at the cell "BILL NO: NP/CTG/2026/1141" in
 * column A. Lines are in column A with the amount in the column headed TAKA (G), in two parts (Receiptable Charge,
 * Non Receiptable Charge) that end at "TAKA IN WORD". The file total is "GRAND TOTAL TK."; the advance is the line
 * "LESS Customs Duty TK." under it (the duty is also the first line, so the bill pays the rest).
 *
 * The block on the right (columns I and up: the commission rates and "Total=") is never read. The sheet has no C&F or
 * Transport title, so the block has no type.
 */
final class NuvistaBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 7;

    public function sheetPattern(): string
    {
        return '/^Bill$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('#^BILL NO\s*:?\s*[A-Z]{2,4}\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)\s*/\s*0*(\d+)#i', $text, $found)) {
                $starts[] = [$row, $found[1], $this->branchSerial($text, (int) $found[2])];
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
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/^PARTICULARS?$/i', $text)) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, false, [], null, null);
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
            if (preg_match('/^(TOTAL|GRAND TOTAL|RECEIPTABLE CHARGE|NON RECEIPTABLE CHARGE)/i', $label)) {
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
                if (preg_match('/GRAND TOTAL/i', $text)) {
                    $fileTotal = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                } elseif (preg_match('/^LESS (CUSTOMS DUTY|ADVANCE|CASH INDENT)/i', $text)) {
                    $advance = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                }
            }
        }

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', null, true, $lines, $fileTotal, $advance);
    }
}

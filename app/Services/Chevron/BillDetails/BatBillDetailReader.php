<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * British American Tobacco bills (sheet BILL). A bill starts at the cell "BILL NO: BAT-CTG-2026-700" in column A;
 * a sheet holds a C&F bill and a Transport bill one under the other. Lines are in column A with the amount in the
 * column headed TAKA (J), in two parts (Non Receiptable, Receiptable) that end at "TAKA IN WORD". The file total is
 * "GRAND TOTAL TK.", the advance is "LESS ADVANCE TK.".
 *
 * Two other shapes meet in the folder. Some files write the number with the serial first and nothing after the last
 * hyphen ("BILL NO:2171 BAT-CTG-2026-"). The export form ("947 EX.xls", number "BAT-CTG-2026-951") has the same body
 * but sits on the sheet Sheet1; a sheet without such a number gives no block.
 */
final class BatBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 10;

    public function sheetPattern(): string
    {
        return '/^(BILL|Sheet1)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/^BILL NO\s*:?.*-(20\d\d)-0*(\d+)/i', $text, $found)) {
                $starts[] = [$row, $found[1], $this->branchSerial($text, (int) $found[2])];
            } elseif ($text !== null && preg_match('/^BILL NO\s*:?\s*0*(\d+)\s+BAT-(?:CTG|DK|DHK)-(20\d\d)/i', $text, $found) && (int) $found[1] > 0) {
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
        $header = null;
        for ($row = $first; $row <= $last; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/^PARTICULARS?$/i', $text)) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $this->typeAbove($sheet, $first), false, [], null, null);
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
            if (preg_match('/^(TOTAL|GRAND TOTAL|RECEIPTABLE|NON RECEIPTABLE)/i', $label)) {
                continue;
            }
            $lines[] = new BillDetailLine($label, round($amount, 2));
        }

        $fileTotal = null;
        $advance = null;
        for ($row = $header; $row <= $last; $row++) {
            for ($column = 1; $column <= 12; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text === null) {
                    continue;
                }
                if (preg_match('/GRAND TOTAL/i', $text)) {
                    $fileTotal = $this->numberRight($sheet, $row, $column + 1);
                } elseif (preg_match('/LESS ADVANCE/i', $text)) {
                    $advance = $this->numberRight($sheet, $row, $column + 1);
                }
            }
        }

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $this->typeAbove($sheet, $first), true, $lines, $fileTotal, $advance);
    }
}

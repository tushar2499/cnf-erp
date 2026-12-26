<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Aristopharma bills (sheet APL). A bill starts at the cell "1765/APL/CTG/2026" in column A (sometimes after
 * "BILL NO:"); a sheet holds a C&F bill and a Transport bill one under the other. Lines are in column A with the
 * amount in the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL TK.", the advance is
 * "LESS ADVANCE TK.", both with the number to their right. From May 2026 some files hold only the printed sheet
 * "C & F Bill Report" (see {@see ReadsBillReportSheet}): one bill per sheet, C&F or Transport.
 */
final class AristoBillDetailReader extends BillDetailReader
{
    use ReadsBillReportSheet;

    private const DEFAULT_AMOUNT_COLUMN = 8;

    public function sheetPattern(): string
    {
        return '/^(APL|C & F Bill Report)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        if (strcasecmp($sheet->getTitle(), 'C & F Bill Report') === 0) {
            return $this->reportBills($sheet, $file);
        }

        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*(?=\d+\s*/\s*20)|(?:BILL NO\s*:?\s*)?(?=\d+\s*/\s*APL))(\d{1,6})(?:\s*/\s*APL\s*/\s*(?:CTG|DK|DHK))?\s*/\s*(20\d\d)#i', $text, $found)) {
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
            if (preg_match('/^(TOTAL|GRAND TOTAL)/i', $label)) {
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
                if (preg_match('/^TOTAL TK\.?$/i', $text)) {
                    $fileTotal = $this->numberRight($sheet, $row, $column + 1);
                } elseif (preg_match('/LESS ADVANCE/i', $text)) {
                    $advance = $this->numberRight($sheet, $row, $column + 1);
                }
            }
        }

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $this->typeAbove($sheet, $first), true, $lines, $fileTotal, $advance);
    }
}

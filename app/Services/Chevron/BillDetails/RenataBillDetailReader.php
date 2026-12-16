<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Renata bills. Three forms meet in the folder.
 *
 * Standard sheet (BIL in 2026, DHAKA ICE in the 2025 files; a few files use BILL): a C&F bill and, below it, often a
 * Transport bill, each with its own number. The number is in column A, sometimes after "BILL NO:" and with spaces
 * ("BILL NO:1646 /C/RP/CTG/2026"): the letter C or T is the type ("164/C/RP/CTG/2026", "1681/T/RP/CTG/2026"), and the
 * 2025 form has none ("01/RP/CTG/2025"). A Dhaka bill reads "372/C/RP/DK/2026". Lines are in column A with the amount in
 * the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL TK." and the advance is "LESS ADVANCE TK.",
 * both labelled in column F.
 *
 * "C & F Bill Report": the bill this system prints (see {@see ReadsBillReportSheet}).
 *
 * The sheets REPORT and Statement Info are not read, a blank form with no serial gives no block, and the file in the
 * folder WareHouse has none of these forms, so it gives no block.
 */
final class RenataBillDetailReader extends BillDetailReader
{
    use ReadsBillReportSheet;

    private const DEFAULT_AMOUNT_COLUMN = 8;

    public function sheetPattern(): string
    {
        return '/^(BIL|BILL|DHAKA ICE|C & F Bill Report)$/i';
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
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*(?:([CT])\s*/\s*)?RP\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
                $starts[] = [$row, $found[3], $this->branchSerial($text, (int) $found[1]), strtoupper($found[2])];
            }
        }

        $blocks = [];
        foreach ($starts as $position => [$first, $year, $serial, $letter]) {
            $last = isset($starts[$position + 1]) ? $starts[$position + 1][0] - 1 : $lastRow;
            $type = match ($letter) {
                'T'     => BillDetailBlock::TYPE_TRANSPORT,
                'C'     => BillDetailBlock::TYPE_CNF,
                default => $this->typeAbove($sheet, $first),
            };
            $blocks[] = $this->block($sheet, $file, $first, $last, $year, $serial, $type);
        }

        return $blocks;
    }

    private function block(Worksheet $sheet, string $file, int $first, int $last, string $year, int $serial, ?string $type): BillDetailBlock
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
        $heading = null;
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 1, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label !== null) {
                $heading = $label;
            } elseif ($amount !== null && $heading !== null) {
                $label = $heading;
            }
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

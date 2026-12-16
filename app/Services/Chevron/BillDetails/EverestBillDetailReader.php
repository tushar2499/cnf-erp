<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Everest Pharmaceuticals and Everest Agrogenics bills (sheet Bill). Both customers use one form. One C&F bill on the
 * sheet, starting at the cell "EPL/CTG/2026/1054" (Pharmaceuticals) or "EAL/CTG/2026/1217" (Agrogenics) in column A,
 * sometimes after "BILL NO:". A file can sit in the folder of the other customer, so the prefix is not used to pick
 * the customer: the bill number is unique in the database.
 *
 * Lines are in column A with the amount in the column headed TAKA (G), in two parts (Receiptable Charge, Non
 * Receiptable Charge) that end at "TAKA IN WORD". The customs duty line is often left without an amount because the
 * customer pays it. The file total is "GRAND TOTAL TK."; the advance is "LESS ADVANCE TK." (in 2025 files "LESS CASH
 * INDENT TK."). The commission block in column I and up is never read.
 */
final class EverestBillDetailReader extends BillDetailReader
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
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?E[PA]L\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)\s*/\s*0*(\d+)#i', $text, $found)) {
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
                } elseif (preg_match('/^LESS (ADVANCE|CASH INDENT|CUSTOMS DUTY)/i', $text)) {
                    $advance = $this->numberRight($sheet, $row, $column + 1, $amountColumn);
                }
            }
        }

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, true, $lines, $fileTotal, $advance);
    }
}

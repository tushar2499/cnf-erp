<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Radiant group bills (Radiant Nutraceuticals, Radiant Pharmaceuticals, Pharmacil, Jenphar). One workbook form is
 * used for the whole group: older files keep the bill on Sheet1, newer files on Radiant_Group. The other sheets of
 * a file (NUTRACEUTICALS, JENPHAR and so on) only hold an address, or a blank form with the number "00/RPL/DK/2020";
 * a bill with serial 0 is a blank form and gives no block.
 *
 * A bill starts at the cell "690/RNCL/CTG/2026" in column A, sometimes after "BILL NO:". The company letters change
 * with the company (RNCL, RPL, RPCL, PL), so they are not used to pick the customer: the bill number is unique in
 * the database. Lines are in column A with the amount in the column headed TAKA (G), up to "TAKA IN WORD". The file
 * total is "TOTAL TK.", the advance is "LESS ADVANCE TK." (usually empty: the customer pays the duty). Text in column
 * J and up is a stray copy and is never read.
 */
final class RadiantBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 7;

    public function sheetPattern(): string
    {
        return '/^(Sheet1|Radiant_Group|NUTRACEUTICALS?|PHARMACEUTICALS?|Pharmacil|JENPHAR)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*[A-Z]{1,6}\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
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

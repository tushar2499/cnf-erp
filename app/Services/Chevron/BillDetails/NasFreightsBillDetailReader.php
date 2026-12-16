<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * NAS Freights & Logistics bills (sheet BILL, and the printed sheet "C & F Bill Report" in a few files). On the sheet
 * BILL a bill starts at the cell "2687/NFL/CTG/2026" (or "399/NFL/DK/2026") in column A, sometimes after "BILL NO:". Lines
 * are in column A with the amount in the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL TK." and
 * the advance is "LESS ADVANCE TK.", both labelled in column F. The printed bill (see {@see ReadsBillReportSheet})
 * carries the number "CNF_EXCTG-RL-2026-000970".
 *
 * The sheets CUSTOMER NAME, Sheet1 (a list of bill numbers) and Statement Info are not read, and a blank form with no
 * serial gives no block.
 */
final class NasFreightsBillDetailReader extends BillDetailReader
{
    use ReadsBillReportSheet;

    private const DEFAULT_AMOUNT_COLUMN = 8;

    public function sheetPattern(): string
    {
        return '/^(BILL|C & F Bill Report)$/i';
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
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*(?:([CT])\s*/\s*)?NFL\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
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

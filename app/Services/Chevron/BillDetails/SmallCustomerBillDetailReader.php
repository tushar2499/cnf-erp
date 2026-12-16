<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The standard bill form of the small customers (Coats, RX Nutrivet, Transcom, United Aygaz, General Electronics, Dan
 * Foods, Xclusive Can, RF Engineering, Bridge Pharma and about thirty more, each with a few files). The company letters
 * in the number differ from customer to customer and are not used, because the bill number is unique in the database.
 *
 * A bill starts at a cell in column A like "1940/CBL/CTG/2026", "399/XCL/DK/2026", "BILL NO: 12/UAL/CTG/2026" or
 * "BILL NO: 95 /RFE/CTG/2026" (spaces are allowed). A letter C or T after the serial ("12/T/XYZ/CTG/2026") is the type;
 * without it the title above the number ("C&F BILL", "TRANSPORT BILL") decides. A customer form may write the branch
 * before the letters ("12/DK/SSC/2026"). The sheet name changes (BILL, RF, CDE, PPL, GSK, DHAKA ICE, ICEcream, New,
 * Sheet1...), so every sheet is read except the known side sheets, and a sheet without such a number gives no block.
 *
 * Lines are in column A with the amount in the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL
 * TK." and the advance is "LESS ADVANCE TK.", both labelled in column F. A transport bill with no line is an unused
 * copy of the form and gives no block. The printed sheet "C & F Bill Report" is read by {@see ReadsBillReportSheet}.
 *
 * A blank form (no serial) gives no block.
 */
final class SmallCustomerBillDetailReader extends BillDetailReader
{
    use ReadsBillReportSheet;

    private const DEFAULT_AMOUNT_COLUMN = 8;

    public function sheetPattern(): string
    {
        return '/^(?!(?:CUSTOMER NAME|Statement Info|REPORT|ACE T|DATA|Old|Remarks|Addi|Sea|Sheet[23])$).+$/i';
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
            if ($text === null) {
                continue;
            }
            if (preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*(?:([CT])\s*/\s*)?[A-Z]{1,8}\s*/\s*(CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
                $starts[] = [$row, $found[4], $this->dhakaSerial((int) $found[1], $found[3], $file), strtoupper($found[2])];
            } elseif (preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*(CTG|DK|DHK)\s*/\s*[A-Z]{1,8}\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
                $starts[] = [$row, $found[3], $this->dhakaSerial((int) $found[1], $found[2], $file), ''];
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
            $block = $this->block($sheet, $file, $first, $last, $year, $serial, $type);
            if ($block->type === BillDetailBlock::TYPE_TRANSPORT && $block->lines === []) {
                continue;
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * The serial the database has: a Dhaka bill is saved as the number plus 100,000. The branch word of the number
     * decides, and so does a folder named DK or DHK in the path, because some bills of the DK folders are written
     * with CTG (DSM 255). The company letters are never taken for a branch (Denim Agro Chemicals writes DAC).
     */
    private function dhakaSerial(int $serial, string $branch, string $file): int
    {
        $dhaka = in_array(strtoupper($branch), ['DK', 'DHK'], true) || preg_match('#(?:^|/)(?:DK|DHK)(?:/|$)#i', str_replace('\\', '/', $file)) === 1;

        return $dhaka ? $serial + self::DHAKA_SERIAL_OFFSET : $serial;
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

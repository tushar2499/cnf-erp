<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * PADMA group bills (Padma Lami Tube, Blowing, Cans & Closures, PET, Plastic, Paper Mills). Three forms meet in the
 * folder. The company letters (PLTL, PBL, PCCL, PPL, PCL, PPML) are not used to pick the customer, because the bill
 * number is unique in the database.
 *
 * Standard sheet (BILL in 2026, PADMA or PLTL in some 2025 files): a bill starts at the cell "175/PBL/CTG/2026" or
 * "02/PLTL/DK/2026" in column A, sometimes after "BILL NO:" and with spaces ("BILL NO: 41 /PLTL/CTG/2026"). Lines are
 * in column A with the amount in the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL TK." and
 * the advance is "LESS ADVANCE TK.", labelled in column F.
 *
 * "BILL (2)" (from August 2026): the same form, one column wider, with the number in column B right of "BILL NO:" as
 * "CNF_IMCTG_PCCL_2026_001630" (CTG, DK or DHK, the company letters, the year, the serial). The amount is in the column
 * headed TAKA (I) and the total and advance are labelled in column G. The sheet BILL of such a file is a blank form.
 *
 * "C & F Bill Report": the bill this system prints (see {@see ReadsBillReportSheet}).
 *
 * The sheets CUSTOMER NAME, Sheet1 and Statement Info are not read, and a blank form with no serial gives no block.
 */
final class PadmaBillDetailReader extends BillDetailReader
{
    use ReadsBillReportSheet;

    private const DEFAULT_AMOUNT_COLUMN = 8;

    public function sheetPattern(): string
    {
        return '/^(BILL|BILL \(2\)|PADMA|PLTL|C & F Bill Report)$/i';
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
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*P[A-Z]{2,4}\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)#i', $text, $found) && (int) $found[1] > 0) {
                $starts[] = [$row, $found[2], $this->branchSerial($text, (int) $found[1])];

                continue;
            }

            $text = $this->text($sheet, 2, $row);
            if ($text !== null && preg_match('/^CNF_[A-Z]{2}(CTG|DK|DHK)_[A-Z]+_(20\d\d)_0*(\d+)$/i', $text, $found) && (int) $found[3] > 0) {
                $serial = (int) $found[3];
                $starts[] = [$row, $found[2], strtoupper($found[1]) === 'CTG' ? $serial : $serial + self::DHAKA_SERIAL_OFFSET];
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

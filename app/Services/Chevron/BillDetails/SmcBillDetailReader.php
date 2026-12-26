<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * SMC Enterprise bills. The folder holds two forms.
 *
 * C&F bill (sheet RF in 2025 and early 2026, SMC after that): the bill starts at a cell in column A that reads
 * "324/CTG/SMC/2026", "95/DK/SMC/2026" or, in 2025, "BILL NO: 10/SMC/CTG/2025". Lines are in column A with the amount in
 * the column headed TAKA (H), up to "TAKA IN WORD". The file total is "TOTAL TK.", the advance is "LESS ADVANCE TK.". The
 * row "Less Income Tax On C&F Com." is a deduction, not an advance, and is left to the matcher. "SUB TOTAL" and
 * "TOTAL=" rows are not lines. "TOTAL PORT VAT TAKA=308.20" is a line when it has an amount in column H, because the
 * file total includes it (when the amount is only in the label text it is not a line). A blank form
 * ("/CTG/SMC/2026" with no serial) gives no block.
 *
 * Transport bill (sheet Sheet1, folder "SMC Transprot Bill"): a list of trucks. The number is in column F beside "BILL NO:"
 * and has five shapes ("02/T/SMC/2026", "29/CTG/T/SMC/2026", "28/SMC/CTG/T/2026", "14/2026", "2026/17"). The database
 * saves these bills as 200000 plus the number (2026/200002), as the transport jobs were loaded. One line is one truck: column F says where it went, column B is its
 * number, column G is the fare. The file total is "TOTAL TAKA =".
 */
final class SmcBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 8;

    private const TRANSPORT_SERIAL_OFFSET = 200000;

    public function sheetPattern(): string
    {
        return '/^(RF|SMC|Sheet1)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        return strcasecmp($sheet->getTitle(), 'Sheet1') === 0
            ? $this->transportBills($sheet, $file)
            : $this->cnfBills($sheet, $file);
    }

    /**
     * @return list<BillDetailBlock>
     */
    private function cnfBills(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text === null) {
                continue;
            }
            if (preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*(?:(?:CTG|DK|DHK)\s*/\s*SMT?C|SMT?C\s*/\s*(?:CTG|DK|DHK))\s*/\s*(20\d\d)#i', $text, $found)) {
                $starts[] = [$row, $found[2], $this->branchSerial($text, (int) $found[1])];
            }
        }

        $blocks = [];
        foreach ($starts as $position => [$first, $year, $serial]) {
            $last = isset($starts[$position + 1]) ? $starts[$position + 1][0] - 1 : $lastRow;
            $blocks[] = $this->cnfBlock($sheet, $file, $first, $last, $year, $serial);
        }

        return $blocks;
    }

    private function cnfBlock(Worksheet $sheet, string $file, int $first, int $last, string $year, int $serial): BillDetailBlock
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
            if (preg_match('/^(SUB ?TOTAL|GRAND TOTAL|TOTAL(?! PORT VAT))/i', $label)) {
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

    /**
     * The year and serial of a transport bill from the text right of "BILL NO:". The text has several shapes
     * ("02/T/SMC/2026", "29/CTG/T/SMC/2026", "28/SMC/CTG/T/2026", "14/2026", "2026/17"), so the year is the number
     * that looks like 20xx and the serial is the other number. A blank form with no serial gives null.
     *
     * @return array{0: int, 1: string, 2: int}|null The row, the year and the database serial.
     */
    private function transportNumber(string $text, int $row): ?array
    {
        preg_match_all('/\d+/', $text, $groups);

        $year = null;
        $serial = null;
        foreach ($groups[0] as $group) {
            if ($year === null && preg_match('/^20\d\d$/', $group) === 1) {
                $year = $group;
            } elseif ($serial === null && strlen($group) <= 6 && (int) $group > 0) {
                $serial = (int) $group;
            }
        }

        return $year !== null && $serial !== null ? [$row, $year, self::TRANSPORT_SERIAL_OFFSET + $serial] : null;
    }

    /**
     * @return list<BillDetailBlock>
     */
    private function transportBills(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $number = null;
        for ($row = 1; $row <= min(15, $lastRow) && $number === null; $row++) {
            for ($column = 1; $column <= 7; $column++) {
                if (preg_match('/^BILL NO/i', (string) $this->text($sheet, $column, $row)) !== 1) {
                    continue;
                }

                $number = $this->transportNumber((string) $this->text($sheet, $column + 1, $row), $row);
                break;
            }
        }

        if ($number === null) {
            return [];
        }

        [$first, $year, $serial] = $number;

        $header = null;
        for ($row = $first; $row <= $lastRow; $row++) {
            if (strcasecmp((string) $this->text($sheet, 1, $row), 'S/L') === 0) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return [new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', BillDetailBlock::TYPE_TRANSPORT, false, [], null, null)];
        }

        $amountColumn = 7;
        for ($column = 2; $column <= 10; $column++) {
            if (strcasecmp((string) $this->text($sheet, $column, $header), 'TAKA') === 0) {
                $amountColumn = $column;
                break;
            }
        }

        $lines = [];
        $fileTotal = null;
        for ($row = $header + 1; $row <= $lastRow; $row++) {
            $label = $this->text($sheet, 1, $row);
            if ($label !== null && preg_match('/^TOTAL TAKA/i', $label)) {
                $fileTotal = $this->numberRight($sheet, $row, 2, $amountColumn);
                break;
            }

            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($amount === null || abs($amount) < 0.005) {
                continue;
            }

            $where = $this->text($sheet, 6, $row) ?? 'TRANSPORT';
            $truck = $this->text($sheet, 2, $row);
            $lines[] = new BillDetailLine($truck === null ? $where : "{$where} ({$truck})", round($amount, 2));
        }

        return [new BillDetailBlock($file, $sheet->getTitle(), $number[0], $year, $serial, '', BillDetailBlock::TYPE_TRANSPORT, true, $lines, $fileTotal, null)];
    }
}

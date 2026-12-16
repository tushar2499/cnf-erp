<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the sheet "C & F Bill Report", the bill that this system prints itself (Renata and PADMA files from April
 * 2026). It is one form for every customer, so the two readers that meet it share this code.
 *
 * The number is in row 4, right of "Bill No :", in column E or F: "CNF_IMCTG-PLTL-2026-000459" (CTG for Chattogram,
 * DK or DHK for Dhaka, then the company letters, the year and the serial). A Transport bill prints "TRN_" instead of
 * "CNF_" ("TRN_IMCTG-RL-2026-000761") and the title "Transport Bill". A bill of customer charges only (jetty,
 * shipping, container repair) prints "DAM_" ("DAM_IMCTG-APL-2026-000731") and is saved as a C&F bill. The company
 * letters are not used. The
 * form has two widths: the header "Particulars" is in column B and "Amount (TK)" in H, or (from May 2026) in C and
 * O, where the commission and the total sit in the column left of the header (N). Lines end at the row "Total"; the
 * row below it that starts with "Less" (for example "Less Customs Duty & Tax") is the advance.
 */
trait ReadsBillReportSheet
{
    /**
     * @return list<BillDetailBlock>
     */
    private function reportBills(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $found = null;
        for ($row = 1; $row <= min(10, $lastRow) && $found === null; $row++) {
            for ($column = 1; $column <= 10; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text === null || preg_match('/(CNF|TRN|DAM)_[A-Z]{2}(CTG|DK|DHK)[-_][A-Z]+[-_](20\d\d)[-_]0*(\d+)/i', $text, $parts) !== 1) {
                    continue;
                }

                $serial = (int) $parts[4];
                if ($serial > 0) {
                    $found = [$row, $parts[3], strtoupper($parts[2]) === 'CTG' ? $serial : $serial + self::DHAKA_SERIAL_OFFSET, strtoupper($parts[1]) === 'TRN'];
                }
                break;
            }
        }

        if ($found === null) {
            return [];
        }

        [$first, $year, $serial, $isTransportNumber] = $found;

        $type = $isTransportNumber ? BillDetailBlock::TYPE_TRANSPORT : BillDetailBlock::TYPE_CNF;
        for ($row = 1; $row < $first; $row++) {
            for ($column = 1; $column <= 8; $column++) {
                if (preg_match('/TRANSPORT/i', (string) $this->text($sheet, $column, $row)) === 1) {
                    $type = BillDetailBlock::TYPE_TRANSPORT;
                }
            }
        }

        $header = null;
        $labelColumn = 2;
        for ($row = $first; $row <= $lastRow && $header === null; $row++) {
            for ($column = 1; $column <= 6; $column++) {
                if (preg_match('/^PARTICULARS?$/i', (string) $this->text($sheet, $column, $row)) === 1) {
                    $header = $row;
                    $labelColumn = $column;
                    break;
                }
            }
        }

        if ($header === null) {
            return [new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, false, [], null, null)];
        }

        $amountColumn = $labelColumn + 6;
        for ($column = $labelColumn + 1; $column <= 24; $column++) {
            if (preg_match('/^AMOUNT/i', (string) $this->text($sheet, $column, $header)) === 1) {
                $amountColumn = $column;
                break;
            }
        }

        $lines = [];
        $end = $lastRow + 1;
        for ($row = $header + 1; $row <= $lastRow; $row++) {
            $label = $this->text($sheet, $labelColumn, $row);
            if ($label !== null && preg_match('/^TOTAL$/i', $label) === 1) {
                $end = $row;
                break;
            }

            $amount = $this->reportAmount($sheet, $row, $amountColumn);
            if ($label === null || $amount === null || abs($amount) < 0.005 || preg_match('/^SUB ?TOTAL/i', $label) === 1) {
                continue;
            }
            $lines[] = new BillDetailLine($label, round($amount, 2));
        }

        $fileTotal = null;
        $advance = null;
        if ($end <= $lastRow) {
            $fileTotal = $this->reportAmount($sheet, $end, $amountColumn);

            for ($row = $end + 1; $row <= min($lastRow, $end + 6); $row++) {
                $label = (string) $this->text($sheet, $labelColumn, $row);
                if (preg_match('/^BALAN[CS]E/i', $label) === 1) {
                    break;
                }
                if (preg_match('/^LESS/i', $label) === 1) {
                    $advance = $this->reportAmount($sheet, $row, $amountColumn);
                }
            }
        }

        return [new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, '', $type, true, $lines, $fileTotal, $advance)];
    }

    /**
     * The amount of a row of the report: in the column headed "Amount (TK)", or in the column next to it (the wider
     * form puts the commission and the total one column to the left of the header).
     */
    private function reportAmount(Worksheet $sheet, int $row, int $amountColumn): ?float
    {
        foreach ([$amountColumn, $amountColumn - 1, $amountColumn + 1] as $column) {
            $amount = $this->amount($sheet, $column, $row);
            if ($amount !== null) {
                return round($amount, 2);
            }
        }

        return null;
    }
}

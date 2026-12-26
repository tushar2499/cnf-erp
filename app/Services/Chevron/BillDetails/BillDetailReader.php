<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the bills of one customer layout from one sheet (context/plans/046, section 5).
 *
 * A reader class belongs to one layout, so a fix for one customer cannot change another (plan 035, D14). This base
 * class has only cell helpers; it knows nothing about any layout.
 */
abstract class BillDetailReader
{
    /** No bill sheet has lines below this row; it keeps a sheet with thousands of empty styled rows cheap. */
    protected const LAST_ROW = 400;

    /** The number added to the serial of a Dhaka branch (DK) bill in the database. */
    protected const DHAKA_SERIAL_OFFSET = 100000;

    /**
     * A regular expression that the title of a sheet must match for this layout to read it.
     */
    abstract public function sheetPattern(): string;

    /**
     * Every bill found on the sheet, in sheet order.
     *
     * @return list<BillDetailBlock>
     */
    abstract public function read(Worksheet $sheet, string $file): array;

    /**
     * The letters in the bill number that name the company ("PLTL" in `459/PLTL/CTG/2026` and in
     * `CNF_IMCTG-PLTL-2026-000459`, "EPL" in `EPL/CTG/2026/1263`), read from the row of the bill number. A folder
     * that holds several companies (PADMA, Health Care) is told apart by them. Empty when the row has none.
     */
    public function partyOf(Worksheet $sheet, BillDetailBlock $block): ?string
    {
        for ($column = 1; $column <= 12; $column++) {
            $text = $this->text($sheet, $column, $block->row);
            if ($text === null) {
                continue;
            }

            // "12/NLP/IMP/CTG/2026": the import or export word is not the company.
            $text = (string) preg_replace('#\b(?:IM|EX|IMP|EXP)\s*[/_-]\s*(?=(?:CTG|DK|DHK|DAC)\b)#i', '', $text);

            if (preg_match('#\b([A-Z]{2,6})\s*[/_-]\s*(?:CTG|DK|DHK|DAC)\b#i', $text, $found) === 1 && ! in_array(strtoupper($found[1]), ['IM', 'EX', 'IMP', 'EXP'], true)) {
                return strtoupper($found[1]);
            }

            if (preg_match('#(?:CTG|DK|DHK|DAC)\s*[/_-]\s*([A-Z]{2,6})\b#i', $text, $found) === 1) {
                return strtoupper($found[1]);
            }
        }

        return null;
    }

    /**
     * The customer name the file shows near the bill number: right of "Party Name :", or under "TO." or "ADDRESS:"
     * (the three places the forms put it). The text is only a hint; the export accepts it when it names one customer
     * of the layout.
     */
    public function partyNameOf(Worksheet $sheet, BillDetailBlock $block): ?string
    {
        for ($row = max(1, $block->row - 3); $row <= $block->row + 6; $row++) {
            for ($column = 1; $column <= 8; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text === null) {
                    continue;
                }

                if (preg_match('/^PARTY NAME\s*:?$/i', $text) === 1) {
                    for ($next = $column + 1; $next <= $column + 6; $next++) {
                        $name = $this->text($sheet, $next, $row);
                        if ($name !== null) {
                            return $name;
                        }
                    }
                }

                if ($column <= 2 && preg_match('/^(TO\.?|ADDRESS\s*:?)$/i', $text) === 1) {
                    for ($below = $row + 1; $below <= $row + 2; $below++) {
                        $name = $this->text($sheet, $column, $below);
                        if ($name !== null) {
                            return $name;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * The value of a cell. A formula cell gives the value saved in the file, never a recalculated one (the files use
     * functions that this library cannot calculate). Text is trimmed and its spaces are collapsed; an Excel error is empty.
     */
    protected function value(Worksheet $sheet, int $column, int $row): mixed
    {
        if (! $sheet->cellExists([$column, $row])) {
            return null;
        }

        $cell = $sheet->getCell([$column, $row]);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if (is_string($value)) {
            $value = trim((string) preg_replace('/\s+/u', ' ', $value));

            return $value === '' || $value[0] === '#' ? null : $value;
        }

        return $value;
    }

    /**
     * The serial a bill has in the database. A Dhaka branch bill ("BAT-DK-2026-41", "EPL/DK/2026/126") is saved
     * as 2026/100041 and 2026/100126, the number on the bill plus 100,000, so it does not meet the Chattogram bill
     * of the same number.
     */
    protected function branchSerial(string $billNoCell, int $serial): int
    {
        return preg_match('#[/\-\s](?:DK|DHK|DAC)[/\-\s]#i', $billNoCell) === 1 ? $serial + self::DHAKA_SERIAL_OFFSET : $serial;
    }

    protected function text(Worksheet $sheet, int $column, int $row): ?string
    {
        $value = $this->value($sheet, $column, $row);

        return is_string($value) ? $value : null;
    }

    protected function amount(Worksheet $sheet, int $column, int $row): ?float
    {
        $value = $this->value($sheet, $column, $row);

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * The first number to the right of a label on the same row.
     */
    protected function numberRight(Worksheet $sheet, int $row, int $fromColumn, int $toColumn = 14): ?float
    {
        for ($column = $fromColumn; $column <= $toColumn; $column++) {
            $number = $this->amount($sheet, $column, $row);
            if ($number !== null) {
                return round($number, 2);
            }
        }

        return null;
    }

    /**
     * The last row to look at on the sheet.
     */
    protected function lastRow(Worksheet $sheet): int
    {
        return min($sheet->getHighestRow(), self::LAST_ROW);
    }

    /**
     * C&F or Transport, from the nearest title in the few rows above the bill number.
     */
    protected function typeAbove(Worksheet $sheet, int $row): ?string
    {
        $type = null;
        for ($r = max(1, $row - 8); $r <= $row; $r++) {
            for ($column = 1; $column <= 12; $column++) {
                $text = $this->text($sheet, $column, $r);
                if ($text === null) {
                    continue;
                }
                if (preg_match('/TRANSPORT BILL/i', $text)) {
                    $type = BillDetailBlock::TYPE_TRANSPORT;
                } elseif (preg_match('/C\s*&\s*F BILL/i', $text)) {
                    $type = BillDetailBlock::TYPE_CNF;
                }
            }
        }

        return $type;
    }
}

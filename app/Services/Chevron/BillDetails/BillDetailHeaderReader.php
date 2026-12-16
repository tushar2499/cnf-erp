<?php

namespace App\Services\Chevron\BillDetails;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the header of one bill block by its labels: job number, bill date, goods, L/C, B/E, B/L and invoice
 * (context/plans/046, phase 5). The forms put a value in the first filled cell right of its label, and every form
 * writes the labels in nearly the same words, so one reader serves all layouts.
 */
final class BillDetailHeaderReader
{
    /** Rows above the bill number that can hold the job number or the date. */
    private const ROWS_ABOVE = 2;

    /** Rows below the bill number that can hold the header. */
    private const ROWS_BELOW = 16;

    /** The date of the bill is written on the row of the bill number, or this many rows below it. */
    private const DATE_ROWS_BELOW = 1;

    private const LAST_COLUMN = 14;

    /** Columns a value can be away from its label. Nevian writes it ten columns to the right. */
    private const REACH = 10;

    private const LABELS = [
        'job'     => '/^JOB\s*(?:NO|NUMBER)\b\s*[:.]*\s*(.*)$/i',
        'goods'   => '/^(?:DESCRIPTION OF GOODS|GOODS NAME|GOODS\/MATERIAL NAME|NAME OF THE ITEM)\s*[:.]*\s*(.*)$/i',
        'lc'      => '/^L\.?\s?C\.?\s?(?:NO|NUMBER)\b\s*[:.]*\s*(.*)$/i',
        'be'      => '/^(?:B\/E|B\.E|BILL OF ENTRY)\s*\.?\s*(?:NO|NUM|NUMBER)\b\s*[:.]*\s*(.*)$/i',
        'bl'      => '/^(?:M\.?A\.?W\.?B?\.?\s*&?\s*B[\/.]L\s*NO|MAWB\W+B\.?L\s*NO|BL\s*NO|BILL OF LADING NO|AWB\/\s*BL\s*NUMBER)\b\s*[:.]*\s*(.*)$/i',
        'invoice' => '/^INVOICE\s*(?:NO|NUMBER)\b\s*[:.]*\s*(.*)$/i',
    ];

    private const DATE_LABEL = '/^(?:B\/E\s*|B\.E\s*|INVOICE\s*)?(?:DT|DATE)\s*[:.]*$/i';

    private const BILL_DATE_LABEL = '/^(?:BILL\s*|BILLING\s*|SHIPMENT\s*)?(?:DT|DATE)\s*[:.]*$/i';

    /** Words written where the bill has no such number. */
    private const EMPTY_WORDS = ['NO', 'N/A', 'NA', 'NIL', '-', 'SAMPLE'];

    public function read(Worksheet $sheet, int $row): BillDetailHeader
    {
        $found = [];
        $rowOf = [];
        $first = max(1, $row - self::ROWS_ABOVE);

        for ($r = $first; $r <= $row + self::ROWS_BELOW; $r++) {
            for ($column = 1; $column <= self::LAST_COLUMN; $column++) {
                $text = $this->value($sheet, $column, $r);
                if (! is_string($text)) {
                    continue;
                }

                if ($r > $row && preg_match('/^(?:PARTICULARS?|S\/L)\b/i', $text) === 1) {
                    break 2;
                }

                foreach (self::LABELS as $field => $pattern) {
                    if (isset($found[$field]) || preg_match($pattern, $text, $part) !== 1) {
                        continue;
                    }

                    $value = trim($part[1]) !== '' ? trim($part[1]) : $this->right($sheet, $column, $r);
                    if ($value !== null) {
                        $found[$field] = $this->text($value);
                        $rowOf[$field] = [$column, $r];
                    }
                }
            }
        }

        return new BillDetailHeader(
            jobNo: $found['job'] ?? '',
            billDate: $this->billDate($sheet, $first, $row),
            goods: $this->filled($found['goods'] ?? ''),
            lcNo: $this->filled($found['lc'] ?? ''),
            beNo: $this->filled($found['be'] ?? ''),
            beDate: $this->dateBeside($sheet, $rowOf['be'] ?? null),
            blNo: $this->filled($found['bl'] ?? ''),
            invoiceNo: $this->filled($found['invoice'] ?? ''),
            invoiceDate: $this->dateBeside($sheet, $rowOf['invoice'] ?? null),
        );
    }

    /**
     * A day-first text, a text such as `26 Apr 2026`, a `Y-m-d` text or an Excel day number as `Y-m-d`; empty when it
     * is none of them.
     */
    public static function date(mixed $value): string
    {
        if (is_numeric($value)) {
            // The day numbers of the years 2009 to 2064; a smaller number is a quantity or an amount.
            if ($value < 40000 || $value >= 60000) {
                return '';
            }

            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $text = is_string($value) ? trim($value) : '';

        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $text, $part) === 1) {
            return checkdate((int) $part[2], (int) $part[1], (int) $part[3]) ? sprintf('%04d-%02d-%02d', $part[3], $part[2], $part[1]) : '';
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $part) === 1) {
            return checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $text : '';
        }

        if (preg_match('/^\d{1,2}[ -][A-Z]{3}[A-Z]*[ -]\d{4}$/i', $text) === 1) {
            try {
                return (new DateTimeImmutable($text))->format('Y-m-d');
            } catch (Throwable) {
                return '';
            }
        }

        return '';
    }

    /**
     * The date beside a date label near the bill number, else a cell there that is formatted as a date.
     */
    private function billDate(Worksheet $sheet, int $first, int $row): string
    {
        for ($r = $first; $r <= $row + self::DATE_ROWS_BELOW; $r++) {
            for ($column = 1; $column <= self::LAST_COLUMN; $column++) {
                $text = $this->value($sheet, $column, $r);
                if (is_string($text) && preg_match(self::BILL_DATE_LABEL, $text) === 1) {
                    $date = self::date($this->right($sheet, $column, $r));
                    if ($date !== '') {
                        return $date;
                    }
                }
            }
        }

        for ($r = $first; $r <= $row + self::DATE_ROWS_BELOW; $r++) {
            for ($column = 1; $column <= self::LAST_COLUMN; $column++) {
                $value = $this->value($sheet, $column, $r);
                if (is_numeric($value) && ExcelDate::isDateTime($sheet->getCell([$column, $r])) && self::date($value) !== '') {
                    return self::date($value);
                }
            }
        }

        return '';
    }

    /**
     * The date right of a "DT:" label that follows the label at the place given, on its row or the next one.
     *
     * @param  array{0: int, 1: int}|null  $place  Column and row.
     */
    private function dateBeside(Worksheet $sheet, ?array $place): string
    {
        if ($place === null) {
            return '';
        }

        foreach ([[$place[0] + 1, $place[1]], [$place[0], $place[1] + 1]] as [$from, $r]) {
            for ($column = $from; $column <= self::LAST_COLUMN; $column++) {
                $text = $this->value($sheet, $column, $r);
                if (is_string($text) && preg_match(self::DATE_LABEL, $text) === 1) {
                    return self::date($this->right($sheet, $column, $r));
                }
            }
        }

        return '';
    }

    /**
     * The first filled cell right of a label, or null when the next filled cell is another label.
     */
    private function right(Worksheet $sheet, int $column, int $row): mixed
    {
        for ($next = $column + 1; $next <= $column + self::REACH; $next++) {
            $value = $this->value($sheet, $next, $row);
            if ($value === null) {
                continue;
            }

            return is_string($value) && str_ends_with($value, ':') ? null : $value;
        }

        return null;
    }

    private function value(Worksheet $sheet, int $column, int $row): mixed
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

    /** A whole number without a decimal point or an exponent, such as an L/C number. */
    private function text(mixed $value): string
    {
        return is_float($value) && floor($value) === $value ? number_format($value, 0, '.', '') : trim((string) $value);
    }

    private function filled(string $value): string
    {
        return in_array(strtoupper($value), self::EMPTY_WORDS, true) ? '' : $value;
    }
}

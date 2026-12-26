<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronBill;

/**
 * The bill number 0001/EPL/DK/2026 (context/plans/048): serial, customer prefix, branch of the job, year. A suffix
 * such as `_PB` follows the serial.
 *
 * The renumber migration has the same rules written out; BillRenumberMigrationTest holds the two together.
 */
class BillNumber
{
    /** 2026/000501_PB */
    private const STATEMENT = '#^(\d{4})/(\d+)([^/]*)$#';

    public static function format(int $serial, string $prefix, string $branchCode, int $year, string $suffix = '', int $width = 4): string
    {
        return sprintf(
            '%s%s/%s/%s/%d',
            str_pad((string) $serial, $width, '0', STR_PAD_LEFT),
            $suffix === '' ? '' : '_'.$suffix,
            $prefix,
            str_replace('/', '', trim($branchCode)) ?: 'XX',
            $year,
        );
    }

    /**
     * What an upload may not repeat: a serial with its suffix, in a job branch. Every year from
     * ChevronBill::SERIAL_CONTINUES_FROM on counts as one. An older year counts on its own.
     */
    public static function seriesKey(int $branchId, int $year, int $serial, string $suffix): string
    {
        return $branchId.'|'.min($year, ChevronBill::SERIAL_CONTINUES_FROM).'|'.$serial.'|'.strtoupper($suffix);
    }

    /**
     * The number written on the paper bill, with the Dhaka or transport start: 100235 of 2026/100235. 0 when it is not
     * a statement number.
     */
    public static function paperSerial(?string $number): int
    {
        return (int) self::paperDigits($number);
    }

    /**
     * The same as it is written, with its leading zeros: 002405. Empty when it is not a statement number.
     */
    public static function paperDigits(?string $number): string
    {
        return preg_match(self::STATEMENT, trim((string) $number), $parts) === 1 ? $parts[2] : '';
    }

    /**
     * The year, serial and suffix of a number of the statement file. The statement adds 100,000 to a Dhaka number and
     * 200,000 to an SMC transport number. Null when it is not such a number.
     *
     * @return array{year: int, serial: int, suffix: string}|null
     */
    public static function parseStatement(string $number): ?array
    {
        if (preg_match(self::STATEMENT, trim($number), $parts) !== 1) {
            return null;
        }

        $digits = (int) $parts[2];
        $tail = strtoupper(trim($parts[3], " _-\t"));

        if ($tail !== '' && preg_match('/^[A-Z0-9]{1,8}$/', $tail) !== 1) {
            return null;
        }

        return [
            'year'   => (int) $parts[1],
            'serial' => $digits % 100000,
            'suffix' => $digits >= 200000 ? 'T' : $tail,
        ];
    }
}

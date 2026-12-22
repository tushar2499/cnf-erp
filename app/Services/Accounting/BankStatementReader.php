<?php

namespace App\Services\Accounting;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the first sheet of a bank or cash statement into transaction lines, and checks what the file
 * alone can show. As a bank prints it, Debit is money out and Credit is money in.
 *
 * Columns are found by header name. Formula cells give the value saved in the file: the table formulas
 * of a statement cannot be calculated here.
 *
 * One sheet may hold several accounts one below another, each under its own header row and a title that
 * names it. Only the rows of the asked account are read. Total and title rows under the transactions
 * are not lines.
 */
class BankStatementReader
{
    /** Column key => header in the sheet, compared without capitals and surrounding spaces. */
    public const HEADERS = [
        'date'    => 'Date',
        'details' => 'Details',
        'chart'   => 'Chart_of_Accounts',
        'ledger'  => 'Ledger',
        'debit'   => 'Debit',
        'credit'  => 'Credit',
        'balance' => 'Balance',
    ];

    private const HEADER_SEARCH_ROWS = 50;

    /** Excel serial numbers of 1 January 2000 and 31 December 2099: a number outside is not a date. */
    private const DATE_SERIALS = [36526, 73051];

    public static function noLinesMessage(): string
    {
        return 'No transaction lines were found. The header row needs '.implode(', ', array_slice(self::HEADERS, 0, -1))
            .' and '.self::HEADERS['balance'].'.';
    }

    /**
     * "opening" is the balance before the first line and "closing" the balance after the last one.
     * When the sheet holds other accounts, "other_accounts" names them and "rows" says where the read
     * account stands.
     *
     * @return array{
     *     lines: list<array{row: int, date: ?string, details: string, chart: string, ledger: string, debit: float, credit: float, balance: ?float, errors: list<string>}>,
     *     opening: ?float,
     *     closing: ?float,
     *     other_accounts: list<string>,
     *     rows: ?array{0: int, 1: int}
     * }
     *
     * @throws StatementFileException when the file cannot be read, or holds accounts but not the asked one.
     */
    public function read(string $path, ?string $contraCode = null, ?string $accountNo = null): array
    {
        $sheet = $this->firstSheet($path);
        [$headerRow, $columns] = $this->header($sheet);

        [$rows, $otherAccounts] = $this->rowsOf($this->accounts($sheet, $columns, $headerRow), $contraCode, (string) $accountNo);

        $lines = [];
        $opening = null;
        $previous = null;

        foreach ($rows as $row => [$cells, $unsaved]) {
            $errors = [];
            $amounts = [];
            foreach (['debit', 'credit', 'balance'] as $key) {
                $amounts[$key] = $this->amount($cells[$key]);
                if ($amounts[$key] === false) {
                    $errors[] = self::HEADERS[$key].' is not a number.';
                    $amounts[$key] = null;
                }
            }

            $details = $this->text($cells['details']);
            $ledger = $this->text($cells['ledger']);
            $date = $this->date($cells['date']);
            $debit = $amounts['debit'] ?? 0.0;
            $credit = $amounts['credit'] ?? 0.0;
            $balance = $amounts['balance'];
            $hasAmount = $debit != 0.0 || $credit != 0.0 || $errors !== [] || array_intersect($unsaved, ['debit', 'credit']) !== [];

            // Spacer rows and the empty rows under a table, which often carry the last balance down.
            if (! $hasAmount && $date === null && $details === '' && $ledger === '') {
                continue;
            }

            foreach ($unsaved as $key) {
                $errors[] = self::HEADERS[$key].' is a formula with no saved value. Open and save the file in Excel.';
            }

            // A row without money, such as "Opening Balance", only fixes or repeats the balance.
            if (! $hasAmount) {
                if ($balance !== null) {
                    if ($previous === null) {
                        $opening = $previous = $balance;
                    } elseif (abs($balance - $previous) > 0.004) {
                        $errors[] = 'No Debit or Credit, but the balance changed.';
                        $previous = $balance;
                    }
                }
                if ($errors === []) {
                    continue;
                }
            } else {
                if ($debit != 0.0 && $credit != 0.0) {
                    $errors[] = 'Both Debit and Credit have an amount.';
                }
                if ($debit < 0 || $credit < 0) {
                    $errors[] = 'An amount cannot be negative.';
                }
                if ($date === null) {
                    $errors[] = 'Date is empty or not a date.';
                } elseif ($date > now()->toDateString()) {
                    $errors[] = 'Dated after today.';
                }

                if ($balance === null) {
                    if (! in_array('balance', $unsaved, true)) {
                        $errors[] = 'Balance is empty.';
                    }
                    $previous = $previous === null ? null : round($previous + $credit - $debit, 2);
                } else {
                    if ($previous === null) {
                        $opening = round($balance - $credit + $debit, 2);
                    } elseif (abs(round($previous + $credit - $debit, 2) - $balance) > 0.004) {
                        $errors[] = 'Balance should be '.number_format($previous + $credit - $debit, 2).', not '.number_format($balance, 2).'.';
                    }
                    $previous = $balance;
                }
            }

            $lines[] = [
                'row'     => $row,
                'date'    => $date,
                'details' => $details,
                'chart'   => $this->text($cells['chart']),
                'ledger'  => $ledger,
                'debit'   => $debit,
                'credit'  => $credit,
                'balance' => $balance,
                'errors'  => $errors,
            ];
        }

        $sheet->getParent()?->disconnectWorksheets();

        return [
            'lines'          => $lines,
            'opening'        => $opening,
            'closing'        => $previous,
            'other_accounts' => $otherAccounts,
            'rows'           => $otherAccounts && $rows ? [array_key_first($rows), array_key_last($rows)] : null,
        ];
    }

    /**
     * The transaction rows of each account of the sheet, keyed by the account number of its title
     * ("" when no title names one). A header row repeated without another number continues the account.
     *
     * @param  array<string, string>  $columns
     * @return array<int|string, array<int, array{0: array<string, mixed>, 1: list<string>}>>
     */
    private function accounts(Worksheet $sheet, array $columns, int $headerRow): array
    {
        $highestRow = $sheet->getHighestDataRow();
        $account = $this->accountNamedIn($sheet, $headerRow > 1 ? range($headerRow - 1, 1) : []) ?? '';
        $accounts = [];
        $page = [];

        // One step past the last row, to close the last page.
        for ($row = $headerRow + 1; $row <= $highestRow + 1; $row++) {
            if ($row <= $highestRow) {
                $cells = [];
                $unsaved = [];
                foreach ($columns as $key => $column) {
                    [$cells[$key], $saved] = $this->value($sheet, $column.$row);
                    if (! $saved) {
                        $unsaved[] = $key;
                    }
                }

                if (! $this->isHeader($cells)) {
                    $page[$row] = [$cells, $unsaved];

                    continue;
                }
            }

            $last = 0;
            foreach ($page as $number => [$pageCells]) {
                if ($this->date($pageCells['date']) !== null || $this->text($pageCells['chart']) !== '' || $this->text($pageCells['ledger']) !== '') {
                    $last = $number;
                }
            }
            $below = array_filter(array_keys($page), fn (int $number) => $number > $last);

            $accounts[$account] = ($accounts[$account] ?? []) + array_diff_key($page, array_flip($below));
            $account = $this->accountNamedIn($sheet, array_reverse($below)) ?? $account;
            $page = [];
        }

        return $accounts;
    }

    /**
     * The first account number written in these rows, digits only.
     *
     * @param  list<int>  $rows  nearest to the header first
     */
    private function accountNamedIn(Worksheet $sheet, array $rows): ?string
    {
        $highestColumn = $sheet->getHighestDataColumn();

        foreach ($rows as $row) {
            foreach ($sheet->getRowIterator($row, $row)->current()->getCellIterator('A', $highestColumn) as $cell) {
                [$value] = $this->value($sheet, $cell->getCoordinate());

                if ((is_string($value) || $value instanceof RichText)
                    && preg_match('/(?<!\d)\d(?:[- ]?\d){9,17}(?!\d)/', $this->text($value), $match)) {
                    return preg_replace('/\D/', '', $match[0]);
                }
            }
        }

        return null;
    }

    /**
     * The rows of the asked account: the one its title names, else the one whose contra lines use the
     * fund's contra ledger. A sheet of one account is read as it is.
     *
     * @param  array<int|string, array<int, array{0: array<string, mixed>, 1: list<string>}>>  $accounts
     * @return array{0: array<int, array{0: array<string, mixed>, 1: list<string>}>, 1: list<string>} rows and the accounts not read
     */
    private function rowsOf(array $accounts, ?string $contraCode, string $accountNo): array
    {
        if (count($accounts) === 1) {
            return [reset($accounts), []];
        }

        $digits = (string) preg_replace('/\D/', '', $accountNo);
        $usesContra = fn (array $rows) => $contraCode !== null && array_filter(
            $rows,
            fn (array $row) => str_starts_with($this->text($row[0]['ledger']), $contraCode.'_'),
        ) !== [];

        $mine = array_filter(
            $accounts,
            fn (array $rows, int|string $number) => ($digits !== '' && (string) $number === $digits) || ((string) $number === '' && $usesContra($rows)),
            ARRAY_FILTER_USE_BOTH,
        ) ?: array_filter($accounts, $usesContra);

        $names = fn (array $found) => array_map(fn (int|string $number) => (string) $number ?: 'without a number', array_keys($found));

        if (! $mine) {
            throw new StatementFileException('This file holds '.count($accounts).' accounts ('.implode(', ', $names($accounts))
                .'), and none of them is '.($accountNo ?: 'this fund').'. Select the fund of one of them.');
        }

        $rows = array_replace(...array_values($mine));
        ksort($rows);

        return [$rows, $names(array_diff_key($accounts, $mine))];
    }

    private function firstSheet(string $path): Worksheet
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            if (method_exists($reader, 'listWorksheetNames')) {
                $reader->setLoadSheetsOnly([$reader->listWorksheetNames($path)[0]]);
            }

            return $reader->load($path)->getSheet(0);
        } catch (Throwable $e) {
            report($e);

            throw new StatementFileException('The file could not be read. Save it again as an Excel .xlsx file.');
        }
    }

    /**
     * @return array{0: int, 1: array<string, string>} header row number and column letters
     */
    private function header(Worksheet $sheet): array
    {
        $highestRow = min($sheet->getHighestDataRow(), self::HEADER_SEARCH_ROWS);
        $highestColumn = $sheet->getHighestDataColumn();

        for ($row = 1; $row <= $highestRow; $row++) {
            $columns = [];
            foreach ($sheet->getRowIterator($row, $row)->current()->getCellIterator('A', $highestColumn) as $cell) {
                $key = $this->headerKey($cell->getValue());
                if ($key !== null) {
                    $columns[$key] ??= $cell->getColumn();
                }
            }

            if (count($columns) === count(self::HEADERS)) {
                return [$row, $columns];
            }
        }

        throw new StatementFileException(self::noLinesMessage());
    }

    private function headerKey(mixed $value): ?string
    {
        $text = mb_strtolower($this->text($value));

        foreach (self::HEADERS as $key => $header) {
            if ($text === mb_strtolower($header)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $cells
     */
    private function isHeader(array $cells): bool
    {
        foreach (['date', 'ledger', 'debit', 'credit', 'balance'] as $key) {
            if ($this->headerKey($cells[$key]) !== $key) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: mixed, 1: bool} the value, and false when it is a formula that was never calculated
     */
    private function value(Worksheet $sheet, string $address): array
    {
        $cell = $sheet->getCell($address);

        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            $saved = $cell->getOldCalculatedValue();

            return [$saved, $saved !== null];
        }

        return [$cell->getValue(), true];
    }

    private function text(mixed $value): string
    {
        $text = $value instanceof RichText ? $value->getPlainText() : (string) $value;

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * @return float|false|null null for an empty cell, false for text that is not a number
     */
    private function amount(mixed $value): float|false|null
    {
        if (! is_int($value) && ! is_float($value)) {
            $value = str_replace([',', ' '], '', $this->text($value));
            if ($value === '' || $value === '-') {
                return null;
            }
        }

        return is_numeric($value) ? round((float) $value, 2) : false;
    }

    /**
     * An Excel date number, or text written day first (27-10-2025, 27/10/2025, 27-Oct-2025) or as 2025-10-27.
     */
    private function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return $value >= self::DATE_SERIALS[0] && $value <= self::DATE_SERIALS[1]
                ? Date::excelToDateTimeObject($value)->format('Y-m-d')
                : null;
        }

        $text = $this->text($value);

        foreach (['d-m-Y', 'd/m/Y', 'd.m.Y', 'd-M-Y', 'Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);
            $problems = DateTimeImmutable::getLastErrors();

            if ($date !== false && ($problems === false || $problems['warning_count'] + $problems['error_count'] === 0) && $date->format('Y') >= 2000) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}

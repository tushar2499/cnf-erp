<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Reads the workbook that `chevron:export-bill-details` wrote, for the import (context/plans/046, section 6).
 *
 * Sheets are found by name and columns by their header text, so a user who moves a column or adds one of their own
 * does not break the import. Only the cell values are read; a formula cell gives the value saved in the file.
 */
final class BillDetailWorkbookReader
{
    /** The columns each sheet must have. */
    private const REQUIRED = [
        BillDetailWorkbookWriter::SHEET_BILLS => ['bill_no', 'bill_type', 'lines_total', 'advance', 'statement_net', 'deduction', 'status', 'advance_type'],
        BillDetailWorkbookWriter::SHEET_ITEMS => ['bill_no', 'line', 'particular', 'head_key', 'amount'],
        BillDetailWorkbookWriter::SHEET_HEADS => ['head_key', 'head', 'category'],
    ];

    /** The sheet of phase 5. A workbook made before it has none, and then there are no new bills. */
    private const NEW_BILLS = ['bill_no', 'customer', 'bill_type', 'branch', 'bill_date', 'job_in_file', 'job_no', 'lines_total', 'advance', 'status', 'advance_type'];

    /**
     * @return array{
     *     bills: list<array{row: int, bill_no: string, customer: string, bill_type: string, source_file: string, lines_total: ?float, advance: ?float, statement_net: ?float, deduction: ?float, advance_type: string, status: string}>,
     *     items: array<string, list<array{line: int, particular: string, head_key: string, amount: float}>>,
     *     heads: array<string, array{head: string, category: string}>,
     *     new_bills: list<array<string, mixed>>
     * }
     *
     * @throws RuntimeException When a sheet or a column is missing.
     */
    public function read(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $names = $reader->listWorksheetNames($path);

        foreach (array_keys(self::REQUIRED) as $sheetName) {
            if (! in_array($sheetName, $names, true)) {
                throw new RuntimeException('Sheet "'.$sheetName.'" was not found in the workbook. It must be a workbook made by chevron:export-bill-details.');
            }
        }

        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([...array_keys(self::REQUIRED), BillDetailWorkbookWriter::SHEET_NEW_BILLS, BillDetailWorkbookWriter::SHEET_CUSTOMERS]);
        $book = $reader->load($path);

        $newBills = $book->getSheetByName(BillDetailWorkbookWriter::SHEET_NEW_BILLS);
        $customers = $book->getSheetByName(BillDetailWorkbookWriter::SHEET_CUSTOMERS);

        $workbook = [
            'bills'     => $this->bills($book->getSheetByName(BillDetailWorkbookWriter::SHEET_BILLS)),
            'items'     => $this->items($book->getSheetByName(BillDetailWorkbookWriter::SHEET_ITEMS)),
            'heads'     => $this->heads($book->getSheetByName(BillDetailWorkbookWriter::SHEET_HEADS)),
            'new_bills' => $newBills === null ? [] : $this->newBills($newBills),
            'prefixes'  => $customers === null ? [] : $this->prefixes($customers),
        ];

        $book->disconnectWorksheets();

        return $workbook;
    }

    /**
     * @return list<array{row: int, bill_no: string, customer: string, bill_type: string, source_file: string, lines_total: ?float, advance: ?float, statement_net: ?float, deduction: ?float, advance_type: string, status: string}>
     */
    private function bills(Worksheet $sheet): array
    {
        $bills = [];

        foreach ($this->rows($sheet) as $row => $values) {
            $billNo = $this->text($values['bill_no'] ?? null);
            if ($billNo === '') {
                continue;
            }

            $bills[] = [
                'row'           => $row,
                'bill_no'       => $billNo,
                'customer'      => $this->text($values['customer'] ?? null),
                'bill_type'     => $this->text($values['bill_type'] ?? null),
                'source_file'   => $this->text($values['source_file'] ?? null),
                'lines_total'   => $this->number($values['lines_total'] ?? null),
                'advance'       => $this->number($values['advance'] ?? null),
                'statement_net' => $this->number($values['statement_net'] ?? null),
                'deduction'     => $this->number($values['deduction'] ?? null),
                'advance_type'  => strtoupper($this->text($values['advance_type'] ?? null)),
                'status'        => strtoupper($this->text($values['status'] ?? null)),
            ] + $this->creationColumns($values);
        }

        return $bills;
    }

    /**
     * What is needed to create a bill the database lacks. A workbook made before plan 078 has none of these.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function creationColumns(array $values): array
    {
        $columns = [];
        foreach (['branch', 'job_in_file', 'job_no', 'goods', 'lc_no', 'be_no', 'bl_no', 'invoice_no'] as $column) {
            $columns[$column] = $this->text($values[$column] ?? null);
        }
        foreach (['bill_date', 'be_date', 'invoice_date'] as $column) {
            $columns[$column] = BillDetailHeaderReader::date($values[$column] ?? null);
        }

        return $columns;
    }

    /**
     * The paper prefix of each customer, by the customer's name without spaces and punctuation.
     *
     * @return array<string, string>
     */
    private function prefixes(Worksheet $sheet): array
    {
        $prefixes = [];
        foreach ($this->rows($sheet) as $values) {
            $name = BillDetailJobFinder::normal($this->text($values['customer'] ?? null));
            $prefix = strtoupper($this->text($values['file_prefix'] ?? null));
            if ($name !== '' && $prefix !== '') {
                $prefixes[$name] = $prefix;
            }
        }

        return $prefixes;
    }

    /**
     * @return array<string, list<array{line: int, particular: string, head_key: string, amount: float}>>
     */
    private function items(Worksheet $sheet): array
    {
        $items = [];

        foreach ($this->rows($sheet) as $values) {
            $billNo = $this->text($values['bill_no'] ?? null);
            $amount = $this->number($values['amount'] ?? null);
            if ($billNo === '' || $amount === null) {
                continue;
            }

            $items[strtoupper($billNo)][] = [
                'line'       => (int) ($this->number($values['line'] ?? null) ?? 0),
                'particular' => $this->text($values['particular'] ?? null),
                'head_key'   => $this->text($values['head_key'] ?? null),
                'amount'     => $amount,
            ];
        }

        foreach ($items as $billNo => $lines) {
            usort($lines, fn (array $a, array $b) => $a['line'] <=> $b['line']);
            $items[$billNo] = $lines;
        }

        return $items;
    }

    /**
     * @return array<string, array{head: string, category: string}>
     */
    private function heads(Worksheet $sheet): array
    {
        $heads = [];

        foreach ($this->rows($sheet) as $values) {
            $key = $this->text($values['head_key'] ?? null);
            if ($key === '') {
                continue;
            }

            $heads[$key] = [
                'head'     => $this->text($values['head'] ?? null),
                'category' => $this->text($values['category'] ?? null),
            ];
        }

        return $heads;
    }

    /**
     * @return list<array<string, mixed>> Text columns are strings (empty when blank), dates `Y-m-d`, amounts ?float.
     */
    private function newBills(Worksheet $sheet): array
    {
        $bills = [];

        foreach ($this->rows($sheet) as $row => $values) {
            if ($this->text($values['bill_no'] ?? null) === '') {
                continue;
            }

            $bill = ['row' => $row];
            foreach (['bill_no', 'customer', 'bill_type', 'branch', 'job_in_file', 'job_no', 'goods', 'lc_no', 'be_no', 'bl_no', 'invoice_no'] as $column) {
                $bill[$column] = $this->text($values[$column] ?? null);
            }
            foreach (['bill_date', 'be_date', 'invoice_date'] as $column) {
                // A date typed in Excel arrives as a day number.
                $bill[$column] = BillDetailHeaderReader::date($values[$column] ?? null);
            }

            $bills[] = $bill + [
                'lines_total'  => $this->number($values['lines_total'] ?? null),
                'advance'      => $this->number($values['advance'] ?? null),
                'advance_type' => strtoupper($this->text($values['advance_type'] ?? null)),
                'status'       => strtoupper($this->text($values['status'] ?? null)),
            ];
        }

        return $bills;
    }

    /**
     * The rows under the header, by column name. The key is the row number in the sheet.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(Worksheet $sheet): array
    {
        $table = $sheet->toArray(null, false, false, false);
        $header = array_shift($table) ?? [];

        $columns = [];
        foreach ($header as $position => $title) {
            $name = strtolower(trim((string) $title));
            if ($name !== '' && ! isset($columns[$name])) {
                $columns[$name] = $position;
            }
        }

        $needed = self::REQUIRED[$sheet->getTitle()] ?? ($sheet->getTitle() === BillDetailWorkbookWriter::SHEET_NEW_BILLS ? self::NEW_BILLS : []);
        foreach ($needed as $required) {
            if (! isset($columns[$required])) {
                throw new RuntimeException('Sheet "'.$sheet->getTitle().'" has no column "'.$required.'".');
            }
        }

        $rows = [];
        foreach ($table as $index => $cells) {
            $values = [];
            foreach ($columns as $name => $position) {
                $values[$name] = $cells[$position] ?? null;
            }
            $rows[$index + 2] = $values;
        }

        return $rows;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }

    private function number(mixed $value): ?float
    {
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }

        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}

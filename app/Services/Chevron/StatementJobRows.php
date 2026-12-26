<?php

namespace App\Services\Chevron;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Models\Company;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lets the job imports read the "CNF Statement" workbook: the jobs it names that the ERP lacks, laid out the way each
 * import already reads its own sheet. A numbered row with nothing else on it is a number kept for later, not a job.
 */
class StatementJobRows
{
    private const SHEETS = ['CTG', 'DK', 'Other_Transport'];

    /** The job columns are all left of the money columns. */
    private const LAST_COLUMN = 20;

    public function isStatement(string $path): bool
    {
        $reader = IOFactory::createReaderForFile($path);

        return method_exists($reader, 'listWorksheetNames') && array_diff(self::SHEETS, $reader->listWorksheetNames($path)) === [];
    }

    /**
     * A header row and one row for each Chittagong job, as CtgJobImportController reads them.
     *
     * @return list<list<string>>
     */
    public function ctgRows(string $path): array
    {
        $rows = [['Job No', 'Type', 'Customer', 'Goods Name', 'B/E', 'B/E Date', 'B/L', 'LC']];

        foreach ($this->missingJobs($path, ['CTG', 'Other_Transport']) as $job) {
            $rows[] = [$job['job_no'], $job['type'], $job['customer'], $job['goods'], $job['be_no'], $job['be_date'], $job['bl_no'], $job['lc_no']];
        }

        return $rows;
    }

    /**
     * One row for each Dhaka job, in the columns A to AA of the Dhaka job sheet. The remark lets the Dhaka job list
     * fill the job in later.
     *
     * @return list<array<int, string|null>>
     */
    public function dhkRows(string $path): array
    {
        return array_map(function (array $job): array {
            $row = array_fill(0, 27, null);

            [$row[2], $row[5], $row[7], $row[8]] = [$job['job_no'], $job['type'], $job['customer'], $job['goods']];
            [$row[9], $row[10], $row[11], $row[12]] = [$job['be_no'], $job['be_date'], $job['bl_no'], $job['lc_no']];
            $row[24] = ChevronJob::REGISTERED_FROM_BILL;

            return $row;
        }, $this->missingJobs($path, ['DK']));
    }

    /**
     * @param  list<string>  $sheets
     * @return list<array<string, string>>
     */
    private function missingJobs(string $path, array $sheets): array
    {
        $book = $this->load($path, $sheets);
        $known = $this->knownJobs();
        $names = ChevronCustomer::pluck('name', 'id');
        $byLedgerCode = $this->customerIdsByLedgerCode();
        $jobs = [];

        foreach ($sheets as $sheet) {
            foreach ($this->records($book->getSheetByName($sheet)) as $record) {
                $importer = $record['importername'] ?? '';
                $billNo = $record['billnumber'] ?? '';
                $hasData = implode('', [$importer, $billNo, $record['lcnumber'] ?? '', $record['hblmawbno'] ?? '', $record['salesperson'] ?? '']) !== '';
                $job = $hasData ? $this->jobNumber($record['jobnumber'] ?? '', $sheet, str_starts_with(strtoupper($record['importexport'] ?? ''), 'EXPORT')) : null;

                // A number the ERP holds under the other direction is the same job, typed with the wrong Import/Export.
                if ($job === null || array_key_exists($job['key'], $known) || array_key_exists($job['other_key'], $known)) {
                    continue;
                }

                preg_match('/^\s*(\d{10})(?!\d)/', $importer, $code);
                $customerId = $byLedgerCode[$code[1] ?? ''] ?? $known[$job['parent_key']] ?? null;

                $values = [
                    'job_no'   => $job['job_no'],
                    'type'     => $job['export'] ? 'Export' : 'Import',
                    'customer' => (string) ($names[$customerId] ?? $this->importerName($importer)),
                    'goods'    => $record['descriptionofgoods'] ?? '',
                    'be_no'    => $record['billofentryno'] ?? '',
                    'be_date'  => $record['billofentrydate'] ?? '',
                    'bl_no'    => $record['hblmawbno'] ?? '',
                    'lc_no'    => $record['lcnumber'] ?? '',
                ];

                // A job billed twice has two rows: each fills what the other left blank.
                foreach ($values as $field => $value) {
                    $jobs[$job['key']][$field] = ($jobs[$job['key']][$field] ?? '') ?: $value;
                }
            }
        }

        $book->disconnectWorksheets();

        return array_values($jobs);
    }

    /**
     * @param  list<string>  $sheets
     */
    private function load(string $path, array $sheets): Spreadsheet
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly($sheets);
        $reader->setReadFilter(new class(self::LAST_COLUMN) implements IReadFilter
        {
            public function __construct(private int $lastColumn) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return Coordinate::columnIndexFromString($columnAddress) <= $this->lastColumn;
            }
        });

        return $reader->load($path);
    }

    /**
     * The rows under the "Job Number" header, keyed by their header without spaces and punctuation.
     *
     * @return \Generator<int, array<string, string>>
     */
    private function records(Worksheet $sheet): \Generator
    {
        $rows = $sheet->rangeToArray('A1:'.Coordinate::stringFromColumnIndex(self::LAST_COLUMN).$sheet->getHighestDataRow(), null, false, false, false);
        $headers = null;

        foreach ($rows as $rowIndex => $row) {
            if ($headers === null) {
                $normalized = array_map(fn ($value) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)), $row);
                $headers = in_array('jobnumber', $normalized, true) ? array_filter($normalized) : null;

                continue;
            }

            $record = [];
            foreach ($headers as $column => $header) {
                $value = $row[$column] ?? null;

                if (is_string($value) && str_starts_with($value, '=')) {
                    $value = $sheet->getCell([$column + 1, $rowIndex + 1])->getOldCalculatedValue();
                }

                $record[$header] = $this->text($value, $header === 'billofentrydate');
            }

            yield $record;
        }

        if ($headers === null) {
            throw new \RuntimeException('Column "Job Number" was not found in sheet "'.$sheet->getTitle().'".');
        }
    }

    private function text(mixed $value, bool $isDate): string
    {
        if ($isDate && is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        // An L/C or a Bill of Entry number is read without a decimal point or an exponent.
        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '.', '');
        }

        $value = trim((string) $value);

        return str_starts_with($value, '#') || in_array(strtoupper($value), ['N/A', 'NA', '-'], true) ? '' : $value;
    }

    /**
     * The ERP number of a statement number such as 2026/0668_PJ.
     *
     * @return array{job_no: string, export: bool, key: string, other_key: string, parent_key: string}|null
     */
    private function jobNumber(string $number, string $sheet, bool $export): ?array
    {
        if (! preg_match('/^(\d{4})\/0*(\d+)(?:[_-](PJ\d*))?$/i', $number, $part)) {
            return null;
        }

        $series = $sheet === 'Other_Transport' ? 'TR' : 'CF';
        $station = $sheet === 'DK' ? 'DHK' : 'CTG';
        $serial = (int) $part[2];
        $partial = strtoupper($part[3] ?? '');

        // Chittagong numbers from 8000 are export jobs, marked so or not. The ERP numbers them from 800000.
        if ($series === 'CF' && $station === 'CTG') {
            $export = $export || $serial >= 8000;
            $serial = $export ? 800000 + $serial - 8000 : $serial;
        }

        $key = fn (bool $isExport, string $suffix): string => implode('|', [$series, $isExport ? 'EX' : 'IM', $station, $part[1], $serial, $suffix]);

        return [
            'job_no'     => sprintf('%s_%s%s-%s-%06d', $series, $export ? 'EX' : 'IM', $station, $part[1], $serial).($partial === '' ? '' : '_'.$partial),
            'export'     => $export,
            'key'        => $key($export, $partial),
            'other_key'  => $key(! $export, $partial),
            'parent_key' => $key($export, ''),
        ];
    }

    /**
     * Every job of the ERP, also under the numbers it was once known by, with its customer.
     *
     * @return array<string, int|null>
     */
    private function knownJobs(): array
    {
        $live = ChevronJob::query()->toBase()->get(['job_no', 'customer_id']);
        $old = ChevronJobNumberChange::oldNumbers()->map(fn (ChevronJobNumberChange $change) => (object) ['job_no' => $change->old_job_no, 'customer_id' => null]);
        $known = [];

        foreach ($live->concat($old) as $job) {
            if (preg_match('/^(CF|TR)_(IM|EX)(CTG|DHK)-(\d{4})-0*(\d+)(?:_(PJ\d*))?$/i', trim((string) $job->job_no), $part)) {
                $known[strtoupper(implode('|', [$part[1], $part[2], $part[3], $part[4], (int) $part[5], $part[6] ?? '']))] ??= $job->customer_id;
            }
        }

        return $known;
    }

    /**
     * @return array<string, int> The 10-digit ledger code at the start of an importer name => customer id.
     */
    private function customerIdsByLedgerCode(): array
    {
        return AccPartyLedger::query()
            ->join('acc_accounts', 'acc_accounts.id', '=', 'acc_party_ledgers.account_id')
            ->where('acc_party_ledgers.company_id', Company::where('slug', 'chevron-lines')->value('id'))
            ->where('acc_party_ledgers.party_type', AccPartyControlHead::TYPE_CUSTOMER)
            ->pluck('acc_party_ledgers.party_id', 'acc_accounts.code')
            ->all();
    }

    /** "0102040004_BPL_BEXIMCO PHARMA_address" or, with no prefix, "0102040424_NAS Freight_address". */
    private function importerName(string $importer): string
    {
        $part = array_map('trim', explode('_', $importer)) + [1 => '', 2 => ''];

        return str_contains($part[1], ' ') || $part[2] === '' ? $part[1] : $part[2];
    }
}

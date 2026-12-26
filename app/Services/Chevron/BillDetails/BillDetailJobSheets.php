<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Sheets that bill by job and have no readable bill number. A row is matched to the saved bill of its job by the
 * amount, and a row without such a bill is left out, so nothing is ever created from these sheets (context/plans/078).
 *
 * Beximco "Additional Bill": one row for each job, saved as the job's `_PB` bill.
 * BAT "Survey Bill": one block for each job, saved as a bill of the job.
 */
final class BillDetailJobSheets
{
    private const ADDITIONAL = 'additional';

    private const SURVEY = 'survey';

    /** The tax a client keeps on a survey bill: 10% of the 10% service charge is below this share. */
    private const SURVEY_TAX = 0.02;

    /** @var array<string, array{folder: string, customer: string}> */
    private const SHEETS = [
        self::ADDITIONAL => ['folder' => 'Beximco/*/ADDITIONAL BILL', 'customer' => 'BEXIMCO'],
        self::SURVEY     => ['folder' => 'British American Tobacco/*/Survey Bill', 'customer' => 'BRITISH AMERICAN TOBACCO'],
    ];

    public function __construct(private readonly BillDetailJobFinder $jobs) {}

    /**
     * @param  list<BillDetailMatch>  $matches  The blocks of the other files; a bill one of them fills is not filled again.
     * @return list<BillDetailMatch>
     */
    public function matches(string $root, array $matches, ?string $customer = null): array
    {
        $taken = [];
        foreach ($matches as $match) {
            if ($match->status->hasLinesToWrite() && $match->bill !== null) {
                $taken[$match->bill->id] = true;
            }
        }

        $found = [];
        foreach (self::SHEETS as $kind => $sheets) {
            if ($customer !== null && ! str_contains(strtolower($sheets['customer']), strtolower($customer))) {
                continue;
            }

            $files = [];
            foreach (glob($root.'/'.$sheets['folder'].'/*.xlsx') ?: [] as $path) {
                if (! str_starts_with(basename($path), '~$')) {
                    $files[] = str_replace('\\', '/', $path);
                }
            }

            if ($files === []) {
                continue;
            }

            $open = $this->billsOf($sheets['customer'], $kind === self::ADDITIONAL);
            foreach ($files as $path) {
                $relative = substr($path, strlen($root) + 1);
                // The second folder of the path is the year of the bills.
                $year = preg_match('#/(20\d\d)/#', $relative, $folder) === 1 ? $folder[1] : '';

                foreach ($this->rowsOf($path, $kind) as $row) {
                    $match = $this->billOf($row, $kind, $year, $open, $taken);
                    if ($match === null) {
                        continue;
                    }

                    [$candidate, $total] = $match;
                    $bill = $candidate['bill'];
                    $taken[$bill->id] = true;
                    $block = new BillDetailBlock(
                        $relative, $row['sheet'], $row['row'], $year, $candidate['serial'], '', $bill->billType, true,
                        array_map(fn (array $line) => new BillDetailLine($line[0], $line[1]), $row['lines']), $total, null,
                    );
                    $found[] = new BillDetailMatch($block, BillDetailStatus::Ready, $bill, round($total - $bill->net, 2), 'Found by its job and amount in a sheet without bill numbers.');
                }
            }
        }

        return $found;
    }

    /**
     * The bill of the row's job whose amount is nearest: the same amount, or for a survey bill the amount less the tax.
     *
     * @param  array{sheet: string, row: int, job: string, lines: list<array{0: string, 1: float}>}  $row
     * @param  list<array{bill: BillDetailBillCandidate, serial: int, jobs: list<string>}>  $open
     * @param  array<int, true>  $taken
     * @return array{0: array{bill: BillDetailBillCandidate, serial: int, jobs: list<string>}, 1: float}|null
     */
    private function billOf(array $row, string $kind, string $year, array $open, array $taken): ?array
    {
        $total = round(array_sum(array_column($row['lines'], 1)), 2);
        $allowed = $kind === self::SURVEY ? $total * self::SURVEY_TAX : BillDetailMatcher::EXACT_TOLERANCE;
        // `65/26 Dk` is a Dhaka job; its number is found through a Dhaka bill number.
        $station = stripos($row['job'], 'dk') !== false ? $year.'/100000' : $year.'/1';
        $keys = $this->jobs->keysOf($row['job'], $station, '');

        $best = null;
        foreach ($open as $candidate) {
            $short = $total - $candidate['bill']->net;
            if (isset($taken[$candidate['bill']->id]) || $short < -BillDetailMatcher::EXACT_TOLERANCE || $short > $allowed || array_intersect($keys, $candidate['jobs']) === []) {
                continue;
            }

            if ($best === null || $short < $total - $best['bill']->net) {
                $best = $candidate;
            }
        }

        return $best === null ? null : [$best, $total];
    }

    /**
     * @return list<array{sheet: string, row: int, job: string, lines: list<array{0: string, 1: float}>}>
     */
    private function rowsOf(string $path, string $kind): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($book->getWorksheetIterator() as $sheet) {
            array_push($rows, ...($kind === self::SURVEY ? $this->surveyRows($sheet) : $this->additionalRows($sheet)));
        }

        $book->disconnectWorksheets();

        return array_values(array_filter($rows, fn (array $row) => $row['lines'] !== []));
    }

    /**
     * A row with an amount only belongs to the job above it.
     *
     * @return list<array{sheet: string, row: int, job: string, lines: list<array{0: string, 1: float}>}>
     */
    private function additionalRows(Worksheet $sheet): array
    {
        $rows = [];
        $columns = null;
        $current = null;
        foreach (range(1, $sheet->getHighestDataRow()) as $number) {
            if ($columns === null) {
                $columns = $this->headerColumns($sheet, $number);

                continue;
            }

            $job = $this->value($sheet, $columns['job'], $number);
            $amount = $this->value($sheet, $columns['amount'], $number);
            if (stripos($this->value($sheet, $columns['amount'] - 1, $number), 'TOTAL') !== false) {
                break;
            }

            if (preg_match('#^\d{1,6}\s*/\s*20\d\d#', $job) === 1) {
                $rows[] = ['sheet' => $sheet->getTitle(), 'row' => $number, 'job' => $job, 'lines' => []];
                $current = array_key_last($rows);
            }

            if ($current !== null && is_numeric($amount) && (float) $amount > 0) {
                $rows[$current]['lines'][] = ['Additional Bill', round((float) $amount, 2)];
            }
        }

        return $rows;
    }

    /**
     * Each block starts with `SURVEY BILL` and names its job. Its lines are the survey reports and the service charge;
     * VAT is printed below the total and is not part of the bill.
     *
     * @return list<array{sheet: string, row: int, job: string, lines: list<array{0: string, 1: float}>}>
     */
    private function surveyRows(Worksheet $sheet): array
    {
        $rows = [];
        $current = null;
        $table = false;
        foreach (range(1, $sheet->getHighestDataRow()) as $number) {
            $first = $this->value($sheet, 2, $number);
            if (strcasecmp($first, 'SURVEY BILL') === 0) {
                $rows[] = ['sheet' => $sheet->getTitle(), 'row' => $number, 'job' => '', 'lines' => []];
                $current = array_key_last($rows);
                $table = false;

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/Job\s*No\s*:?\s*(.+)$/i', $this->value($sheet, 6, $number), $job) === 1) {
                $rows[$current]['job'] = trim($job[1]);
            }

            if (strcasecmp($first, 'SL') === 0) {
                $table = true;

                continue;
            }

            $amount = $this->value($sheet, 7, $number);
            if (! $table || ! is_numeric($amount) || (float) $amount <= 0) {
                continue;
            }

            if (is_numeric($first)) {
                $rows[$current]['lines'][] = ['Survey Bill ('.$this->value($sheet, 6, $number).')', round((float) $amount, 2)];
            } elseif (stripos($this->value($sheet, 4, $number), 'Service Charge') !== false) {
                $rows[$current]['lines'][] = ['Service Charge For Survey Bill', round((float) $amount, 2)];
                $table = false;
            }
        }

        return $rows;
    }

    /**
     * @return array{job: int, amount: int}|null The columns, when this row is the header row.
     */
    private function headerColumns(Worksheet $sheet, int $row): ?array
    {
        $job = $amount = null;
        foreach (range(1, 12) as $column) {
            $title = strtoupper($this->value($sheet, $column, $row));
            $job ??= str_starts_with($title, 'JOB') ? $column : null;
            $amount ??= $title === 'AMOUNT' ? $column : null;
        }

        return $job !== null && $amount !== null ? ['job' => $job, 'amount' => $amount] : null;
    }

    private function value(Worksheet $sheet, int $column, int $row): string
    {
        if ($column < 1 || ! $sheet->cellExists([$column, $row])) {
            return '';
        }

        $cell = $sheet->getCell([$column, $row]);

        return trim((string) ($cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue()));
    }

    /**
     * The bills of a customer, with the job keys of each.
     *
     * @return list<array{bill: BillDetailBillCandidate, serial: int, jobs: list<string>}>
     */
    private function billsOf(string $customer, bool $suffixedOnly): array
    {
        $rows = DB::table('chevron_bills as b')
            ->join('chevron_customers as c', 'c.id', '=', 'b.customer_id')
            ->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->where('c.name', 'like', $customer.'%')
            ->orderBy('b.id')
            ->get(['b.id', DB::raw('COALESCE(b.statement_bill_no, b.bill_no) as bill_no'), 'b.bill_type', 'b.net_payable', 'b.advance_amount', 'c.name as customer', 'j.job_no']);

        $bills = [];
        foreach ($rows as $row) {
            if (preg_match($suffixedOnly ? '#^\d{4}/0*(\d+)[_-]#' : '#^\d{4}/0*(\d+)#', (string) $row->bill_no, $part) !== 1) {
                continue;
            }

            $bills[] = [
                'bill'   => new BillDetailBillCandidate((int) $row->id, (string) $row->bill_no, (string) $row->bill_type, round((float) $row->net_payable - (float) $row->advance_amount, 2), false, (string) $row->customer),
                'serial' => (int) $part[1],
                'jobs'   => $this->jobs->keysOf((string) $row->job_no, (string) $row->bill_no, (string) $row->customer),
            ];
        }

        return $bills;
    }
}

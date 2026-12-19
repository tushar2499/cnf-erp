<?php

namespace App\Services\Chevron\BillDetails;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Services\Chevron\BillHeaderFields;
use App\Services\Chevron\BillNumber;
use Illuminate\Support\Facades\DB;

/**
 * Whether a row of the NewBills sheet may become a bill, and with what values (context/plans/046, phase 5).
 *
 * The file is the only source of the amount, so nothing is guessed: the customer must exist, the job must belong to it
 * or be one the ERP lacks (it is then registered from the bill, phase 8), the date must be a likely one, and no bill of
 * that job may have the same amount already.
 */
final class BillDetailNewBillRules
{
    private const TOLERANCE = 0.015;

    /** Bills of one year are dated until this month and day of the next year. */
    public const LAST_DATE_NEXT_YEAR = '-03-31';

    private const TYPES = [BillDetailBlock::TYPE_CNF, BillDetailBlock::TYPE_TRANSPORT];

    /** What `existing` returns when there is nothing to look up. */
    public const NOTHING = ['numbers' => [], 'by_job' => [], 'series' => [], 'job_branches' => []];

    /** @var array<string, list<int>>|null Customer ids by name without spaces, dots and case. */
    private ?array $customers = null;

    /** @var array<string, int>|null Job type id by name in lower case. */
    private ?array $jobTypes = null;

    /** @var array<string, int>|null Branch id by code. */
    private ?array $branches = null;

    public function __construct(private readonly BillDetailJobFinder $jobs) {}

    /**
     * The same rules with nothing read yet, so that an upload sees the jobs and customers added since the last one.
     */
    public function fresh(): self
    {
        return new self(new BillDetailJobFinder);
    }

    /**
     * The job of every row, by upper case bill number. `register` is the number of a job the ERP lacks; two bills that
     * name it must have the same customer and B/E number, else one of the files has the job number of another bill.
     *
     * @param  list<array<string, mixed>>  $bills
     * @return array<string, array{job: array{id: int, job_no: string, customer_id: ?int}|null, reason: string, message: string, register?: string}>
     */
    public function jobsOf(array $bills): array
    {
        $jobs = [];
        $named = [];
        foreach ($bills as $bill) {
            // A job number in the job_no column wins. Otherwise the text of the file is tried again, because the job
            // may have been added after the workbook was made.
            $text = $bill['job_no'] !== '' ? $bill['job_no'] : $bill['job_in_file'];
            $jobs[strtoupper($bill['bill_no'])] = $this->jobs->find($text, $bill['bill_no'], $bill['customer'], $bill['be_no'], $bill['bl_no']);

            $missing = $jobs[strtoupper($bill['bill_no'])]['job'] === null ? $this->jobs->missingJob($text, $bill['bill_no'], $bill['customer']) : null;
            if ($missing !== null) {
                $jobs[strtoupper($bill['bill_no'])]['register'] = $missing;
                $named[$missing][BillDetailJobFinder::normal($bill['customer']).'|'.preg_replace('/\D/', '', $bill['be_no'])][] = strtoupper($bill['bill_no']);
            }
        }

        foreach ($named as $jobNo => $users) {
            if (count($users) > 1) {
                foreach (array_merge(...array_values($users)) as $key) {
                    $jobs[$key] = ['job' => null, 'reason' => 'job_conflict', 'message' => 'Different bills name the missing job '.$jobNo.': '.implode(', ', array_merge(...array_values($users))).'. Type the right number in the job_no column.'];
                }
            }
        }

        return $jobs;
    }

    /**
     * The bills the database has now with these numbers, those of these jobs, the serials in use and the branches of
     * the jobs.
     *
     * @param  list<string>  $billNos  The numbers of the workbook, which are the statement's.
     * @param  list<int>  $jobIds
     * @return array{numbers: array<string, true>, by_job: array<int, list<array{bill_no: string, bill_type: string, sub_total: float, net: float, in_erp: bool}>>, series: array<string, true>, job_branches: array<int, int>}
     */
    public function existing(array $billNos, array $jobIds, bool $lock = false): array
    {
        $numbers = DB::table('chevron_bills')->where(fn ($query) => $query->whereIn('statement_bill_no', $billNos)->orWhereIn('bill_no', $billNos));
        if ($lock) {
            $numbers->lockForUpdate();
        }

        $found = self::NOTHING;
        foreach ($numbers->get(['bill_no', 'statement_bill_no']) as $bill) {
            foreach (array_filter([$bill->bill_no, $bill->statement_bill_no]) as $number) {
                $found['numbers'][strtoupper((string) $number)] = true;
            }
        }

        foreach (DB::table('chevron_bills')->whereIn('job_id', $jobIds)->get(['job_id', 'bill_no', 'statement_bill_no', 'bill_type', 'bill_serial', 'sub_total', 'net_payable', 'advance_amount']) as $bill) {
            $found['by_job'][(int) $bill->job_id][] = [
                'bill_no'   => (string) $bill->bill_no,
                'bill_type' => (string) $bill->bill_type,
                'sub_total' => (float) $bill->sub_total,
                'net'       => round((float) $bill->net_payable - (float) $bill->advance_amount, 2),
                // A bill of the statement has its serial from there; one made in the ERP has a serial of its own.
                'in_erp' => $bill->statement_bill_no === null && $bill->bill_serial !== null,
            ];
        }

        $serials = array_filter(array_map(fn (string $billNo) => BillNumber::parseStatement($billNo)['serial'] ?? null, $billNos));
        $found['series'] = ChevronBill::seriesTaken(array_values($serials), $lock);
        $found['job_branches'] = DB::table('chevron_jobs')->whereIn('id', $jobIds)->pluck('branch_id', 'id')->map(fn ($branchId) => (int) $branchId)->all();

        return $found;
    }

    /**
     * @param  array<string, mixed>  $bill  The row of the NewBills sheet.
     * @param  list<array<string, mixed>>  $items
     * @param  array{job: array{id: int, job_no: string, customer_id: ?int}|null, reason: string, message: string}  $job
     * @param  array{numbers: array<string, true>, by_job: array<int, list<array<string, mixed>>>}  $existing
     * @return array{outcome: string, message: string, lines?: float, advance?: float, net?: float, customer_id?: int, branch_id?: int, job_id?: int}
     */
    public function judge(array $bill, array $items, array $job, array $existing): array
    {
        $stop = fn (string $outcome, string $message): array => ['outcome' => $outcome, 'message' => $message];

        if (isset($existing['numbers'][strtoupper($bill['bill_no'])])) {
            return $stop('bill_exists', 'The database already has this bill.');
        }

        if (! in_array($bill['bill_type'], self::TYPES, true)) {
            return $stop('type_unknown', 'The bill type must be C&F or Transport.');
        }

        if ($items === []) {
            return $stop('no_lines', 'The Items sheet has no lines for this bill.');
        }

        $lines = round(array_sum(array_column($items, 'amount')), 2);
        if ($bill['lines_total'] === null || abs($lines - $bill['lines_total']) > self::TOLERANCE) {
            return $stop('lines_mismatch', 'The lines add up to '.$this->money($lines).' but the NewBills sheet says '.($bill['lines_total'] === null ? 'nothing' : $this->money($bill['lines_total'])).'.');
        }

        $advance = round(max((float) ($bill['advance'] ?? 0.0), 0.0), 2);
        $net = round($lines - $advance, 2);
        if ($net < 0 && $bill['advance_type'] !== BillDetailAdvanceReceipts::TYPE_ADVANCE) {
            return $stop('net_negative', 'The duty the customer paid is '.$this->money(-$net).' more than the lines.');
        }
        // The customer gave more than the bill: nothing is due, and the rest stays in the customer's advance balance.
        $net = max($net, 0.0);

        if ($bill['bill_date'] === '') {
            return $stop('no_bill_date', 'The bill has no date. Type it in the bill_date column.');
        }

        $year = (int) substr($bill['bill_no'], 0, 4);
        if ($bill['bill_date'] < $year.'-01-01' || $bill['bill_date'] > ($year + 1).self::LAST_DATE_NEXT_YEAR || $bill['bill_date'] > now()->toDateString()) {
            return $stop('bill_date_odd', 'The date '.$bill['bill_date'].' does not fit the bill number '.$bill['bill_no'].', or it is after today.');
        }

        $customers = $this->customersNamed($bill['customer']);
        // Two customer records with one name (HEALTH CARE and HEALTHCARE PHARMACEUTICALS): the job says which one.
        if (count($customers) > 1 && in_array($job['job']['customer_id'] ?? null, $customers, true)) {
            $customers = [$job['job']['customer_id']];
        }
        if (count($customers) !== 1) {
            return $stop('customer_not_found', $customers === []
                ? 'No customer has the name "'.$bill['customer'].'". Add the customer first.'
                : 'Several customers have the name "'.$bill['customer'].'".');
        }

        $branchId = $this->branchId($bill['branch']);
        if ($branchId === null) {
            return $stop('branch_not_found', 'No branch has the code "'.$bill['branch'].'".');
        }

        if ($job['job'] === null && ! isset($job['register'])) {
            return $stop($job['reason'], $job['message']);
        }

        foreach ($existing['by_job'][$job['job']['id'] ?? 0] ?? [] as $other) {
            if ($other['in_erp']) {
                return $stop('job_billed_in_erp', 'The job '.$job['job']['job_no'].' was billed in the ERP as '.$other['bill_no'].'.');
            }

            if ($other['bill_type'] === $bill['bill_type'] && (abs($other['sub_total'] - $lines) <= self::TOLERANCE || ($net > 0 && abs($other['net'] - $net) <= self::TOLERANCE))) {
                return $stop('same_bill_exists', 'The job '.$job['job']['job_no'].' already has the bill '.$other['bill_no'].' with this amount.');
            }
        }

        $seriesKey = null;
        if (($number = BillNumber::parseStatement($bill['bill_no'])) !== null) {
            $seriesBranch = ($existing['job_branches'][$job['job']['id'] ?? 0] ?? 0) ?: $branchId;
            $seriesKey = BillNumber::seriesKey($seriesBranch, $number['year'], $number['serial'], $number['suffix']);

            if (isset($existing['series'][$seriesKey])) {
                return $stop('serial_taken', 'Another bill of that branch and year has the serial '.$number['serial'].'.');
            }
        }

        return ['outcome' => 'create', 'message' => '', 'lines' => $lines, 'advance' => $advance, 'net' => $net, 'customer_id' => $customers[0], 'branch_id' => $branchId, 'job_id' => $job['job']['id'] ?? null, 'register' => $job['register'] ?? null, 'series_key' => $seriesKey];
    }

    /**
     * Registers the job a bill names and the ERP lacks, with what the file says about it. The Dhaka job import knows
     * such a job by its remark and fills in the rest later.
     *
     * @param  array<string, mixed>  $bill  The row of the NewBills sheet.
     * @param  array<string, mixed>  $judged
     */
    public function registerJob(array $bill, array $judged): ChevronJob
    {
        $jobNo = (string) $judged['register'];
        $export = str_starts_with($jobNo, 'CF_EX');
        $this->jobTypes ??= DB::table('chevron_job_types')->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtolower(trim((string) $name)) => (int) $id])->all();
        $text = fn (string $value): ?string => $value !== '' ? mb_substr($value, 0, 255) : null;

        return (new ChevronJob)->saveWithAudit([
            'job_no'       => $jobNo,
            'job_category' => ChevronJob::categoryForJobNo($jobNo),
            'branch_id'    => $judged['branch_id'],
            'service_id'   => 1,
            'job_type_id'  => $this->jobTypes[$export ? 'export' : 'import'] ?? null,
            'job_date'     => $bill['be_date'] !== '' && $bill['be_date'] <= $bill['bill_date'] ? $bill['be_date'] : $bill['bill_date'],
            'customer_id'  => $judged['customer_id'],
            'party_name'   => (string) DB::table('chevron_customers')->where('id', $judged['customer_id'])->value('name'),
            'goods_name'   => $text($bill['goods']),
            'lc_no'        => $text($bill['lc_no']),
            'be_no'        => $text($bill['be_no']),
            'be_date'      => $bill['be_date'] ?: null,
            'bl_no'        => $text($bill['bl_no']),
            'invoice_no'   => $text($bill['invoice_no']),
            'invoice_date' => $bill['invoice_date'] ?: null,
            'remarks'      => ChevronJob::REGISTERED_FROM_BILL,
            'status'       => 'Active',
        ]);
    }

    /**
     * The columns of the new bill. The print header is copied from the job as the bill form does it, and a paper
     * number that the file shows wins over the job, as in the statement import (plan 041).
     *
     * @param  array<string, mixed>  $bill
     * @param  array<string, mixed>  $judged  What `judge` returned for a bill to create.
     * @return array<string, mixed>
     */
    public function attributes(array $bill, array $judged, ChevronJob $job): array
    {
        $header = BillHeaderFields::copyFromJob($job);
        $used = $bill['advance_type'] === BillDetailAdvanceReceipts::TYPE_ADVANCE ? min($judged['advance'], $judged['lines']) : 0.0;
        $duty = $bill['advance_type'] === BillDetailAdvanceReceipts::TYPE_ADVANCE ? 0.0 : $judged['advance'];
        $text = fn (mixed $value, int $length = 255): ?string => filled($value) ? mb_substr((string) $value, 0, $length) : null;
        $first = fn (string $file, mixed $fromJob): mixed => $file !== '' ? $file : $fromJob;

        return $this->numberColumns($bill['bill_no'], $judged, $job) + [
            'statement_bill_no'     => $bill['bill_no'],
            'branch_id'             => $judged['branch_id'],
            'bill_type'             => $bill['bill_type'],
            'bill_date'             => $bill['bill_date'],
            'delivery_date'         => $header['delivery_date'],
            'job_id'                => $job->id,
            'customer_id'           => $judged['customer_id'],
            'goods_description'     => $text($first($bill['goods'], $header['goods_name'])),
            'mate_code'             => $header['mate_code'],
            'po_no'                 => $header['po_no'],
            'quantity'              => $header['quantity'] ?: null,
            'quantity_unit'         => $header['quantity_unit'] ?: 'KG',
            'gross_weight'          => $header['gross_weight'] ?: null,
            'gross_weight_unit'     => $header['gross_weight_unit'],
            'lc_no'                 => $text($first($bill['lc_no'], $header['lc_no'])),
            'lc_ref'                => $header['lc_ref'],
            'be_no'                 => $text($first($bill['be_no'], $header['be_no'])),
            'be_date'               => $first($bill['be_date'], $header['be_date']),
            'invoice_no'            => $text($first($bill['invoice_no'], $header['invoice_no'])),
            'invoice_ref'           => $header['invoice_ref'],
            'invoice_date'          => $first($bill['invoice_date'], $header['invoice_date']),
            'bl_no'                 => $text($first($bill['bl_no'], $header['bl_no'])),
            'bl_ref'                => $header['bl_ref'],
            'bl_date'               => $header['bl_date'],
            'assessable_value'      => $header['assessable_value'] ?: null,
            'invoice_value'         => $header['invoice_value'] ?: null,
            'invoice_value_bdt'     => $header['invoice_value_bdt'] ?: null,
            'currency_type'         => $text($header['currency_type'], 10),
            'currency_rate'         => $header['currency_rate'] ?: null,
            'sub_total'             => $judged['lines'],
            'commission_on'         => 'FIXED',
            'commission_amount'     => 0,
            'total_payable'         => $judged['lines'],
            'less_customs_duty_tax' => $duty,
            'income_tax_cnf_com'    => 0,
            'net_payable'           => round($judged['lines'] - $duty, 2),
            'advance_amount'        => $used,
            'due_amount'            => $judged['net'],
            'status'                => BillDetailAdvanceReceipts::billStatus($used, $judged['net']),
        ];
    }

    /**
     * The ERP number of a new bill and its series (context/plans/048). A number that is not of the statement's form is
     * kept as it is.
     *
     * @param  array<string, mixed>  $judged
     * @return array<string, mixed>
     */
    private function numberColumns(string $statementNo, array $judged, ChevronJob $job): array
    {
        $number = BillNumber::parseStatement($statementNo);
        if ($number === null) {
            return ['bill_no' => $statementNo];
        }

        $branchId = (int) ($job->branch_id ?: $judged['branch_id']);

        return [
            'bill_no' => BillNumber::format(
                $number['serial'],
                (string) DB::table('chevron_customers')->where('id', $judged['customer_id'])->value('prefix'),
                (string) DB::table('chevron_branches')->where('id', $branchId)->value('code'),
                $number['year'],
                $number['suffix'],
            ),
            'bill_serial'      => $number['serial'],
            'serial_branch_id' => $branchId,
            'bill_year'        => $number['year'],
            'bill_suffix'      => $number['suffix'],
        ];
    }

    /**
     * @return list<int>
     */
    private function customersNamed(string $name): array
    {
        if ($this->customers === null) {
            $this->customers = [];
            foreach (DB::table('chevron_customers')->orderBy('id')->get(['id', 'name']) as $customer) {
                $this->customers[BillDetailJobFinder::normal((string) $customer->name)][] = (int) $customer->id;
            }
        }

        $key = BillDetailJobFinder::normal($name);

        return $key === '' ? [] : ($this->customers[$key] ?? []);
    }

    private function branchId(string $code): ?int
    {
        $this->branches ??= DB::table('chevron_branches')->pluck('id', 'code')->mapWithKeys(fn ($id, $branch) => [strtoupper(trim((string) $branch)) => (int) $id])->all();

        return $this->branches[strtoupper($code)] ?? null;
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}

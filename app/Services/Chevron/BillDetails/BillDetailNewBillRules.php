<?php

namespace App\Services\Chevron\BillDetails;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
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
    public const NOTHING = ['numbers' => [], 'by_job' => [], 'series' => [], 'job_branches' => [], 'job_prefixes' => []];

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
     * @return array{numbers: array<string, true>, by_job: array<int, list<array{bill_no: string, bill_type: string, sub_total: float, net: float, in_erp: bool}>>, series: array<string, true>, job_branches: array<int, int>, job_prefixes: array<int, string>}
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

        foreach (DB::table('chevron_bills')->whereIn('job_id', $jobIds)->get(['id', 'job_id', 'bill_no', 'statement_bill_no', 'bill_type', 'bill_serial', 'sub_total', 'net_payable', 'advance_amount']) as $bill) {
            $found['by_job'][(int) $bill->job_id][] = [
                'id'        => (int) $bill->id,
                'bill_no'   => (string) $bill->bill_no,
                'bill_type' => (string) $bill->bill_type,
                'sub_total' => (float) $bill->sub_total,
                'net'       => round((float) $bill->net_payable - (float) $bill->advance_amount, 2),
                // A bill of the statement has its serial from there; one made in the ERP has a serial of its own.
                'in_erp' => $bill->statement_bill_no === null && $bill->bill_serial !== null,
            ];
        }

        $serials = array_filter(array_map(fn (string $billNo) => BillNumber::parseStatement($billNo)['serial'] ?? null, $billNos));
        $found['series'] = ChevronBill::seriesTaken(ChevronBill::writtenSerials(array_values($serials)), $lock);
        $found['job_prefixes'] = ChevronJob::billSeriesPrefixesOf($jobIds);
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
        $left = round($lines - $advance, 2);
        $saved = $bill['statement_net'] ?? null;
        if ($saved === null && $left < 0 && $bill['advance_type'] !== BillDetailAdvanceReceipts::TYPE_ADVANCE) {
            return $stop('net_negative', 'The duty the customer paid is '.$this->money(-$left).' more than the lines.');
        }
        // The customer gave more than the bill: nothing is due, and the rest stays in the customer's advance balance.
        $net = max($saved ?? $left, 0.0);
        $subTotal = $lines;
        $deduction = 0.0;
        // A saved amount of the statement is kept: the gap below the lines is the deduction, and lines that do not
        // reach it leave the sub total at the saved amount (context/plans/078, D7).
        if ($saved !== null && ! ($net <= self::TOLERANCE && $left < 0)) {
            $deduction = max(round($left - $net, 2), 0.0);
            $subTotal = $left - $net < -self::TOLERANCE ? round($net + $advance, 2) : $lines;
        }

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
        // A customer the database lacks is created by the upload (context/plans/078).
        if (count($customers) > 1 || BillDetailJobFinder::normal($bill['customer']) === '') {
            return $stop('customer_not_found', $customers === []
                ? 'The bill names no customer. Type it in the customer column.'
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
                return ['other' => $other['bill_no']] + $stop('same_bill_exists', 'The job '.$job['job']['job_no'].' already has the bill '.$other['bill_no'].' with this amount.');
            }
        }

        // A suffixed number (`_PB`) is knowingly a second bill. Else a second bill of one job and type may be a double.
        if (! str_contains($bill['bill_no'], '_')) {
            foreach ($existing['by_job'][$job['job']['id'] ?? 0] ?? [] as $other) {
                if ($other['bill_type'] === $bill['bill_type']) {
                    return $stop('job_has_same_type', 'The job '.$job['job']['job_no'].' already has the '.$other['bill_type'].' bill '.$other['bill_no'].' with another amount, so this may be a double.');
                }
            }
        }

        $seriesKey = null;
        if (($number = BillNumber::parseStatement($bill['bill_no'])) !== null) {
            $jobId = $job['job']['id'] ?? 0;
            $seriesBranch = ($existing['job_branches'][$jobId] ?? 0) ?: $branchId;
            $written = BillNumber::written($number, $existing['job_prefixes'][$jobId] ?? $this->newJobPrefix((string) ($job['register'] ?? ''), $branchId), $seriesBranch);
            $seriesKey = BillNumber::seriesKey($seriesBranch, $number['year'], (int) $written['serial'], $written['suffix']);

            if (isset($existing['series'][$seriesKey])) {
                return $stop('serial_taken', 'Another bill already has the serial '.$written['serial'].'.');
            }
        }

        return ['outcome' => 'create', 'message' => '', 'lines' => $lines, 'sub_total' => $subTotal, 'deduction' => $deduction, 'advance' => $advance, 'net' => $net, 'customer_id' => $customers[0] ?? null, 'branch_id' => $branchId, 'job_id' => $job['job']['id'] ?? null, 'register' => $job['register'] ?? null, 'series_key' => $seriesKey];
    }

    /**
     * Creates the customer a bill names and the database lacks, with the prefix of its paper bills when that is free.
     * A second bill of the same customer finds it.
     */
    public function registerCustomer(string $name, ?string $prefix, bool &$made = false): int
    {
        $found = $this->customersNamed($name);
        if ($found !== []) {
            return $found[0];
        }

        $customer = ChevronCustomer::create([
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
            'id_prefix'   => 'CUS-',
            'customer_id' => ChevronCustomer::generateCustomerId('CUS-'),
            'name'        => mb_substr($name, 0, 255),
            'prefix'      => $prefix,
            'status'      => 'Active',
        ]);
        $this->customers[BillDetailJobFinder::normal($name)] = [(int) $customer->id];
        $made = true;

        return (int) $customer->id;
    }

    /**
     * After a rolled back chunk the customers it created are gone, so the names are read again.
     */
    public function forgetCustomers(): void
    {
        $this->customers = null;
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
        $text = fn (string $value): ?string => $value !== '' ? mb_substr($value, 0, 255) : null;

        return (new ChevronJob)->saveWithAudit([
            'job_no'       => $jobNo,
            'job_category' => ChevronJob::categoryForJobNo($jobNo),
            'branch_id'    => $judged['branch_id'],
            'service_id'   => 1,
            'job_type_id'  => $this->jobTypeId($jobNo),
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
        $used = $bill['advance_type'] === BillDetailAdvanceReceipts::TYPE_ADVANCE ? min($judged['advance'], round($judged['sub_total'] - $judged['deduction'], 2)) : 0.0;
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
            'sub_total'             => $judged['sub_total'],
            'commission_on'         => 'FIXED',
            'commission_amount'     => 0,
            'total_payable'         => $judged['sub_total'],
            'less_customs_duty_tax' => $duty,
            'income_tax_cnf_com'    => $judged['deduction'],
            'net_payable'           => round($judged['sub_total'] - $duty - $judged['deduction'], 2),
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

        return BillNumber::columns(
            $number,
            $job->billSeriesPrefix(),
            (string) DB::table('chevron_customers')->where('id', $judged['customer_id'])->value('prefix'),
            $branchId,
            (string) DB::table('chevron_branches')->where('id', $branchId)->value('code'),
        );
    }

    /** The job type a registered job takes from the IM or EX part of its number. */
    private function jobTypeId(string $jobNo): ?int
    {
        $this->jobTypes ??= DB::table('chevron_job_types')->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtolower(trim((string) $name)) => (int) $id])->all();

        return $this->jobTypes[str_starts_with($jobNo, 'CF_EX') ? 'export' : 'import'] ?? null;
    }

    /** The bill prefix of a job that is not registered yet. */
    private function newJobPrefix(string $jobNo, int $branchId): string
    {
        return (new ChevronJob)->forceFill([
            'job_no'       => $jobNo,
            'job_category' => ChevronJob::categoryForJobNo($jobNo),
            'job_type_id'  => $this->jobTypeId($jobNo),
            'branch_id'    => $branchId,
        ])->billSeriesPrefix();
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
        $this->branches ??= DB::table('chevron_branches')->pluck('id', 'code')->mapWithKeys(fn ($id, $branch) => [$this->branchCode((string) $branch) => (int) $id])->all();

        return $this->branches[$this->branchCode($code)] ?? null;
    }

    /** Dhaka is `DK`, `D/K` or `DAC` on the paper bills and `DHK` or `D/K` as a branch code. */
    private function branchCode(string $code): string
    {
        $code = strtoupper(str_replace('/', '', trim($code)));

        return in_array($code, ['DK', 'DAC'], true) ? 'DHK' : $code;
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}

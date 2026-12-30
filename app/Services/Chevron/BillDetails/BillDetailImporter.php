<?php

namespace App\Services\Chevron\BillDetails;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the lines of the statement bills from the workbook that `chevron:export-bill-details` made
 * (context/plans/046, section 6).
 *
 * For every bill the workbook marks READY the import saves the lines, and moves the file's "less" row and the
 * derived deduction into the two deduction fields, so that the bill still adds up the way the bill form adds it up:
 *
 *   sub_total = total_payable = the lines
 *   less_customs_duty_tax = the advance row of a file that says the customer paid the duty itself (`DUTY`)
 *   income_tax_cnf_com    = the deduction (VAT, VDS, TDS)
 *   net_payable           = total_payable - both deductions
 *   advance_amount        = the advance row of every other file (`ADVANCE`)
 *   due_amount            = net_payable - advance_amount = the statement amount, unchanged
 *
 * An `ADVANCE` is money the customer gave first, so an Advance receipt of that amount and date is saved before the bill
 * uses it, in the same transaction (decision D16, see BillDetailAdvanceReceipts).
 *
 * A bill that has lines, has a posted voucher, or is no longer in the state the statement left it in is skipped, so the
 * same file can be uploaded again until nothing is left.
 *
 * A bill the workbook marks NEW_BILL on the NewBills sheet is created with its lines, when its job and customer exist
 * (phase 5, see BillDetailNewBillRules). Its amount is the lines less the advance, because no statement has it yet. A job
 * the ERP lacks is registered first (phase 8). An advance above the bill is received in full; the bill uses what it needs.
 */
final class BillDetailImporter
{
    /** The most bills one call writes. The response says how many are `remaining`. */
    public const MAX_BILLS_PER_CALL = 500;

    /** Bills written in one transaction. */
    public const CHUNK_SIZE = 200;

    /** Money is compared to this many currency units. */
    private const TOLERANCE = 0.015;

    /** Less than one paisa: the saved amount of a bill must not move at all. */
    private const EXACT = 0.005;

    /** How many bill numbers a skipped or failed group shows. */
    private const SAMPLE_SIZE = 10;

    /** A bill that is saved already, or must not be touched. It is counted, not reported as a failure. */
    private const SKIPPED = ['details_exist', 'posted', 'bill_exists', 'same_bill_exists'];

    /** The type of a head the import creates. The other imports use the same default. */
    private const NEW_HEAD_TYPE = 'External';

    public function __construct(private BillDetailNewBillRules $newBillRules, private BillDetailAdvanceReceipts $receipts) {}

    /**
     * What the import would do. Nothing is written.
     *
     * @param  array{bills: list<array<string, mixed>>, items: array<string, list<array<string, mixed>>>, heads: array<string, array{head: string, category: string}>}  $workbook
     * @return array<string, mixed>
     */
    public function preview(array $workbook): array
    {
        $plan = $this->plan($workbook);

        $fill = $this->writable($plan['rows'], 'fill');
        $create = $this->writable($plan['rows'], 'create');
        $write = [...$fill, ...$create];
        $newHeads = $this->uniqueHeads($this->usedHeads($plan, $write, 'create'));

        return [
            'summary'               => $this->summary($workbook, $plan),
            'heads_to_create'       => array_map(fn (array $head) => ['head' => $head['name'], 'category' => $head['category'], 'new_category' => $head['new_category']], array_slice($newHeads, 0, 200)),
            'heads_to_create_total' => count($newHeads),
            'categories_to_create'  => count(array_unique(array_map(fn (array $head) => $this->normal($head['category']), array_filter($newHeads, fn (array $head) => $head['new_category'])))),
            'jobs_to_create'        => $this->jobsToCreate($create),
            'heads_to_enable'       => count($this->usedHeads($plan, $write, 'enable')),
            'skipped'               => $this->groups($plan['rows']),
            'failed'                => $this->failed($plan['rows']),
            'preview'               => array_map(fn (array $row) => [
                'bill_no'      => $row['bill']['bill_no'],
                'customer'     => $row['bill']['customer'],
                'bill_type'    => $row['bill']['bill_type'],
                'lines'        => count($row['items']),
                'lines_total'  => $row['lines'],
                'advance'      => $row['advance'],
                'advance_type' => $row['bill']['advance_type'],
                'deduction'    => $row['deduction'],
                'net_amount'   => $row['db']['due_amount'],
            ], array_slice($fill, 0, 100)),
            'preview_new'           => array_map(fn (array $row) => [
                'bill_no'      => $row['bill']['bill_no'],
                'customer'     => $row['bill']['customer'],
                'bill_type'    => $row['bill']['bill_type'],
                'bill_date'    => $row['bill']['bill_date'],
                'job_no'       => $row['job_no'],
                'new_job'      => isset($row['register']),
                'lines'        => count($row['items']),
                'lines_total'  => $row['lines'],
                'advance'      => $row['advance'],
                'advance_type' => $row['bill']['advance_type'],
                'net_amount'   => $row['net'],
            ], array_slice($create, 0, 100)),
        ];
    }

    /**
     * Creates the missing heads, then fills and creates up to MAX_BILLS_PER_CALL bills in all.
     *
     * @param  array{bills: list<array<string, mixed>>, items: array<string, list<array<string, mixed>>>, heads: array<string, array{head: string, category: string}>}  $workbook
     * @return array<string, mixed>
     */
    public function import(array $workbook): array
    {
        $plan = $this->plan($workbook);
        $write = [...$this->writable($plan['rows'], 'fill'), ...$this->writable($plan['rows'], 'create')];

        $stats = ['heads_created' => 0, 'categories_created' => 0, 'heads_enabled' => 0];
        $headIds = [];
        if ($write !== []) {
            [$headIds, $stats] = $this->saveHeads($plan, $write);
        }

        $batch = array_slice($write, 0, self::MAX_BILLS_PER_CALL);
        $filled = 0;
        $created = 0;
        $receiptsCreated = 0;
        $jobsCreated = 0;
        $customersCreated = 0;
        $late = [];

        foreach (array_chunk($batch, self::CHUNK_SIZE) as $chunk) {
            [$done, $new, $notDone, $receipts, $jobs, $customers] = $this->saveChunk($chunk, $headIds, $plan);
            $customersCreated += $customers;
            $jobsCreated += $jobs;
            $receiptsCreated += $receipts;
            $filled += $done;
            $created += $new;
            array_push($late, ...$notDone);
        }

        $rows = $plan['rows'];
        $byBill = [];
        foreach ($late as $row) {
            $byBill[strtoupper($row['bill']['bill_no'])] = $row;
        }
        $rows = array_map(fn (array $row) => $byBill[strtoupper($row['bill']['bill_no'])] ?? $row, $rows);

        // A bill that was read as ready but could not be written is not "left": it is reported.
        $remaining = max(count($write) - count($batch), 0);

        return $stats + [
            'summary'           => $this->summary($workbook, $plan),
            'bills_filled'      => $filled,
            'bills_created'     => $created,
            'receipts_created'  => $receiptsCreated,
            'jobs_created'      => $jobsCreated,
            'customers_created' => $customersCreated,
            'remaining'         => $remaining,
            'skipped'           => $this->groups($rows),
            'failed'            => $this->failed($rows),
        ];
    }

    // ─── The plan ─────────────────────────────────────────────────────────────

    /**
     * Every bill of the workbook that has lines, judged against the database as it is now: a bill it has is filled, a
     * bill it lacks is created (context/plans/078). The Bills sheet and the NewBills sheet are read alike.
     *
     * @param  array<string, mixed>  $workbook
     * @return array{rows: list<array<string, mixed>>, heads: array<string, array<string, mixed>>, rules: BillDetailNewBillRules, prefixes: array<string, string>}
     */
    private function plan(array $workbook): array
    {
        $bills = $this->rowsWithLines($workbook);

        $used = [];
        $times = [];
        foreach ($bills as $bill) {
            $key = strtoupper($bill['bill_no']);
            $times[$key] = ($times[$key] ?? 0) + 1;
            foreach ($workbook['items'][$key] ?? [] as $item) {
                $used[$item['head_key']] = true;
            }
        }

        $heads = $this->resolveHeads($workbook['heads'], array_keys($used));

        $database = [];
        foreach (array_chunk(array_map(fn (array $bill) => $bill['bill_no'], $bills), 500) as $numbers) {
            $database += $this->databaseBills($numbers);
        }
        $receipts = $this->receiptsOf($bills);

        $rows = [];
        $new = [];
        foreach ($bills as $bill) {
            $key = strtoupper($bill['bill_no']);
            if (! isset($database[$key]) && $bill['creatable']) {
                $new[] = $bill;

                continue;
            }

            $items = $workbook['items'][$key] ?? [];
            $rows[] = ['bill' => $bill, 'items' => $items] + $this->judge($bill, $database[$key] ?? null, $items, $heads, $times[$key] > 1, $receipts[$key] ?? null);
        }

        $rules = $this->newBillRules->fresh();
        $jobs = $rules->jobsOf($new);
        $existing = BillDetailNewBillRules::NOTHING;
        foreach (array_chunk($new, 500) as $part) {
            foreach ($this->existingFor($rules, $part, $jobs) as $group => $found) {
                $existing[$group] += $found;
            }
        }

        foreach ($new as $bill) {
            $key = strtoupper($bill['bill_no']);
            $items = $workbook['items'][$key] ?? [];
            $row = $this->judgeNew($rules, $bill, $items, $jobs[$key], $existing, $heads, $times[$key] > 1, $receipts[$key] ?? null);

            // The job has this bill under another number: its lines go there when it has none.
            if ($row['outcome'] === 'same_bill_exists' && isset($row['other'])) {
                $other = $this->databaseBills([$row['other']])[strtoupper($row['other'])] ?? null;
                if ($other !== null && ! $other['has_items']) {
                    $row = ['bill' => ['target' => $row['other'], 'customer' => ''] + $bill, 'items' => $items]
                        + $this->judge(['customer' => ''] + $bill, $other, $items, $heads, false, $receipts[$key] ?? null);
                }
            }

            // A later row of the workbook cannot take the same serial.
            if (($row['series_key'] ?? null) !== null) {
                $existing['series'][$row['series_key']] = true;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'heads' => $heads, 'rules' => $rules, 'prefixes' => $workbook['prefixes'] ?? []];
    }

    /**
     * The Bills rows whose lines can be written, then the NEW_BILL rows. A Bills row of an older workbook has no date
     * or branch, so it can only be filled.
     *
     * @param  array<string, mixed>  $workbook
     * @return list<array<string, mixed>>
     */
    private function rowsWithLines(array $workbook): array
    {
        $rows = [];
        foreach ($workbook['bills'] as $bill) {
            if (BillDetailStatus::tryFrom($bill['status'])?->hasLinesToWrite()) {
                $rows[] = $bill + ['creatable' => ($bill['branch'] ?? '') !== ''];
            }
        }

        $listed = array_flip(array_map(fn (array $bill) => strtoupper($bill['bill_no']), $rows));
        foreach ($workbook['new_bills'] ?? [] as $bill) {
            if ($bill['status'] === BillDetailStatus::NewBill->value && ! isset($listed[strtoupper($bill['bill_no'])])) {
                $rows[] = $bill + ['creatable' => true, 'new_row' => true, 'statement_net' => null, 'deduction' => null];
            }
        }

        // Two NEW_BILL rows of one number are a mistake in the workbook, so both stay to be reported.
        $numbers = array_count_values(array_map(fn (array $bill) => strtoupper($bill['bill_no']), array_filter($workbook['new_bills'] ?? [], fn (array $bill) => $bill['status'] === BillDetailStatus::NewBill->value)));
        foreach ($workbook['new_bills'] ?? [] as $bill) {
            $key = strtoupper($bill['bill_no']);
            if ($bill['status'] === BillDetailStatus::NewBill->value && isset($listed[$key]) && $numbers[$key] > 1) {
                $rows[] = $bill + ['creatable' => true, 'new_row' => true, 'statement_net' => null, 'deduction' => null];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $bill  The row of the NewBills sheet.
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $job
     * @param  array<string, mixed>  $existing
     * @param  array<string, array<string, mixed>>  $heads
     * @return array<string, mixed> `new` is true on these rows, so that a row can be judged again before it is written.
     */
    private function judgeNew(BillDetailNewBillRules $rules, array $bill, array $items, array $job, array $existing, array $heads, bool $twice, ?string $receiptNo): array
    {
        $judged = $twice
            ? ['outcome' => 'duplicate_in_workbook', 'message' => 'The workbook has this bill more than once. Keep one row.']
            : $rules->judge($bill, $items, $job, $existing);

        if ($judged['outcome'] === 'create' && ($problem = $this->advanceProblem($bill, $receiptNo) ?? $this->headProblem($items, $heads)) !== null) {
            $judged = $problem;
        }

        return ['bill' => $bill, 'items' => $items, 'new' => true, 'job' => $job, 'job_no' => $job['job']['job_no'] ?? $job['register'] ?? ''] + $judged + ['lines' => 0.0, 'advance' => 0.0, 'deduction' => 0.0, 'net' => 0.0];
    }

    /**
     * @param  list<array<string, mixed>>  $bills
     * @param  array<string, array<string, mixed>>  $jobs
     * @return array{numbers: array<string, true>, by_job: array<int, list<array<string, mixed>>>, series: array<string, true>, job_branches: array<int, int>}
     */
    private function existingFor(BillDetailNewBillRules $rules, array $bills, array $jobs, bool $lock = false): array
    {
        $jobIds = array_filter(array_map(fn (array $bill) => $jobs[strtoupper($bill['bill_no'])]['job']['id'] ?? null, $bills));

        return $rules->existing(array_column($bills, 'bill_no'), array_values(array_unique($jobIds)), $lock);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function writable(array $rows, string $outcome): array
    {
        return array_values(array_filter($rows, fn (array $row) => $row['outcome'] === $outcome));
    }

    /**
     * The receipts made before for the bills that have an advance, by upper case bill number.
     *
     * @param  list<array<string, mixed>>  $bills
     * @return array<string, string>
     */
    private function receiptsOf(array $bills): array
    {
        $numbers = array_column(array_filter($bills, fn (array $bill) => $this->usesAdvance($bill)), 'bill_no');

        $receipts = [];
        foreach (array_chunk($numbers, 500) as $part) {
            $receipts += $this->receipts->existing($part);
        }

        return $receipts;
    }

    /**
     * Whether the bill gets an Advance receipt.
     *
     * @param  array<string, mixed>  $bill
     */
    private function usesAdvance(array $bill): bool
    {
        return (float) ($bill['advance'] ?? 0.0) > 0 && $bill['advance_type'] === BillDetailAdvanceReceipts::TYPE_ADVANCE;
    }

    /**
     * @param  array<string, mixed>  $bill
     * @return array{outcome: string, message: string}|null
     */
    private function advanceProblem(array $bill, ?string $receiptNo): ?array
    {
        if ((float) ($bill['advance'] ?? 0.0) <= 0) {
            return null;
        }

        if (! in_array($bill['advance_type'], [BillDetailAdvanceReceipts::TYPE_ADVANCE, BillDetailAdvanceReceipts::TYPE_DUTY], true)) {
            return ['outcome' => 'advance_type_unknown', 'message' => 'The bill has an advance, so advance_type must be ADVANCE (the customer gave the money to Chevron) or DUTY (the customer paid customs itself).'];
        }

        // The bill was filled once and then emptied or deleted by hand. A second receipt would give the advance twice.
        if ($receiptNo !== null && $this->usesAdvance($bill)) {
            return ['outcome' => 'receipt_exists', 'message' => 'The advance of this bill was already received in '.$receiptNo.'. Delete that receipt first.'];
        }

        return null;
    }

    /**
     * The first line whose head cannot be used, or null.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $heads
     * @return array{outcome: string, message: string}|null
     */
    private function headProblem(array $items, array $heads): ?array
    {
        foreach ($items as $item) {
            $head = $heads[$item['head_key']] ?? null;

            if ($head === null) {
                return ['outcome' => 'head_unknown', 'message' => 'The line "'.$item['particular'].'" has a head key that the Heads sheet does not have.'];
            }

            if ($head['action'] === 'missing') {
                return ['outcome' => 'head_missing', 'message' => 'The head "'.$head['name'].'" does not exist and the Heads sheet gives no category for it.'];
            }
        }

        return null;
    }

    /**
     * Whether one bill can be filled, and with what. The same judgement is made again inside the transaction that
     * writes the bill.
     *
     * @param  array<string, mixed>  $bill  The workbook row.
     * @param  ?array<string, mixed>  $database  The bill as the database has it now.
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $heads
     * @return array{outcome: string, message: string, db: ?array<string, mixed>, lines: float, advance: float, deduction: float}
     */
    private function judge(array $bill, ?array $database, array $items, array $heads, bool $twice, ?string $receiptNo): array
    {
        $none = ['db' => $database, 'lines' => 0.0, 'advance' => 0.0, 'deduction' => 0.0];
        $stop = fn (string $outcome, string $message): array => ['outcome' => $outcome, 'message' => $message] + $none;

        if ($twice) {
            return $stop('duplicate_in_workbook', 'The workbook has this bill more than once as READY. Keep one row.');
        }

        if ($database === null) {
            return $stop('not_found', 'The database has no bill with this number.');
        }

        if (strcasecmp(trim($bill['bill_type']), trim((string) $database['bill_type'])) !== 0) {
            return $stop('type_mismatch', 'The workbook says '.$bill['bill_type'].' but the bill is '.$database['bill_type'].'.');
        }

        // The number of a new bill was free in the database the workbook was made from. Here it may be another customer's.
        $named = BillDetailJobFinder::normal((string) $bill['customer']);
        if (($bill['new_row'] ?? false) && $named !== '' && $database['customer'] !== '' && $named !== BillDetailJobFinder::normal($database['customer'])) {
            return $stop('customer_mismatch', 'The workbook says '.$bill['customer'].' but the bill is of '.$database['customer'].'.');
        }

        if ($database['has_items']) {
            return $stop('details_exist', 'The bill already has lines.');
        }

        if ($database['posted']) {
            return $stop('posted', 'A voucher is posted for this bill.');
        }

        if ($items === []) {
            return $stop('no_lines', 'The Items sheet has no lines for this bill.');
        }

        $lines = round(array_sum(array_column($items, 'amount')), 2);

        if (($bill['lines_total'] ?? null) === null || abs($lines - $bill['lines_total']) > self::TOLERANCE) {
            return $stop('lines_mismatch', 'The lines add up to '.$this->money($lines).' but the workbook says '.(($bill['lines_total'] ?? null) === null ? 'nothing' : $this->money($bill['lines_total'])).'.');
        }

        if (($problem = $this->headProblem($items, $heads)) !== null) {
            return $stop($problem['outcome'], $problem['message']);
        }

        // Lines only: the amounts of the bill stay as they are (context/plans/078, D7).
        $linesOnly = ['outcome' => 'fill', 'message' => '', 'db' => $database, 'lines' => $lines, 'advance' => 0.0, 'deduction' => 0.0, 'rounding' => 0.0, 'lines_only' => true];

        // Money was collected, or an advance, deduction, commission or round off was entered since the statement.
        if (abs($database['net_payable'] - $database['due_amount']) > self::EXACT || $database['advance_amount'] != 0.0 || $database['less_customs_duty_tax'] != 0.0 || $database['income_tax_cnf_com'] != 0.0 || $database['commission_amount'] != 0.0 || $database['round_off'] != 0.0) {
            return $linesOnly;
        }

        // The saved amount of the database that receives the file, not of the one the workbook was made from.
        $net = $database['net_payable'];
        $advance = max((float) ($bill['advance'] ?? 0.0), 0.0);
        $over = $this->usesAdvance($bill) && $net <= self::EXACT ? max(round($advance - $lines, 2), 0.0) : 0.0;
        $deduction = round($lines - $advance + $over - $net, 2);

        if ($deduction < -self::TOLERANCE) {
            return $linesOnly;
        }

        if ($this->usesAdvance($bill) && ! $database['can_receive']) {
            return $linesOnly;
        }

        if (($problem = $this->advanceProblem($bill, $receiptNo)) !== null) {
            return $stop($problem['outcome'], $problem['message']);
        }

        // The files keep more decimals than two, so lines rounded one by one can add up to a paisa less than the saved
        // amount. That paisa goes to the biggest line, because the saved amount never changes.
        $rounding = max(-$deduction, 0.0);

        return ['outcome' => 'fill', 'message' => '', 'db' => $database, 'lines' => round($lines + $rounding, 2), 'advance' => round($advance, 2), 'deduction' => max($deduction, 0.0), 'rounding' => $rounding, 'lines_only' => false];
    }

    /**
     * The bills of the database that the numbers name, with what the judgement needs.
     *
     * @param  list<string>  $billNos  The numbers of the workbook: the statement's, or the bill's own.
     * @return array<string, array<string, mixed>> By upper case number, each of the two the bill goes by.
     */
    private function databaseBills(array $billNos, bool $lock = false): array
    {
        $query = DB::table('chevron_bills')->where(fn ($query) => $query->whereIn('statement_bill_no', $billNos)->orWhereIn('bill_no', $billNos));
        if ($lock) {
            $query->lockForUpdate();
        }

        $bills = $query->get(['id', 'bill_no', 'statement_bill_no', 'bill_type', 'net_payable', 'due_amount', 'advance_amount', 'less_customs_duty_tax', 'income_tax_cnf_com', 'commission_amount', 'round_off', 'customer_id', 'branch_id', 'job_id', 'bill_date']);
        $ids = $bills->pluck('id')->all();

        $withItems = array_flip(DB::table('chevron_bill_items')->whereIn('bill_id', $ids)->distinct()->pluck('bill_id')->all());

        $vouchers = DB::table('acc_vouchers')
            ->where('source_type', ChevronBill::ACCOUNTING_SOURCE)
            ->where('status', 'posted')
            ->whereIn('source_id', $ids);
        if ($lock) {
            $vouchers->sharedLock();
        }
        $posted = array_flip($vouchers->pluck('source_id')->all());
        $customers = DB::table('chevron_customers')->whereIn('id', $bills->pluck('customer_id')->filter()->unique()->all())->pluck('name', 'id');

        $found = [];
        foreach ($bills as $bill) {
            $data = [
                'id'                    => (int) $bill->id,
                'bill_no'               => (string) $bill->bill_no,
                'bill_type'             => (string) $bill->bill_type,
                'net_payable'           => (float) $bill->net_payable,
                'due_amount'            => (float) $bill->due_amount,
                'advance_amount'        => (float) $bill->advance_amount,
                'less_customs_duty_tax' => (float) $bill->less_customs_duty_tax,
                'income_tax_cnf_com'    => (float) $bill->income_tax_cnf_com,
                'commission_amount'     => (float) $bill->commission_amount,
                'round_off'             => (float) $bill->round_off,
                'customer_id'           => $bill->customer_id === null ? null : (int) $bill->customer_id,
                'customer'              => (string) ($customers[$bill->customer_id] ?? ''),
                'can_receive'           => $bill->customer_id !== null && $bill->branch_id !== null && $bill->job_id !== null && $bill->bill_date !== null,
                'has_items'             => isset($withItems[$bill->id]),
                'posted'                => isset($posted[$bill->id]),
            ];

            foreach (array_filter([$bill->bill_no, $bill->statement_bill_no]) as $number) {
                $found[strtoupper((string) $number)] = $data;
            }
        }

        return $found;
    }

    // ─── Heads ────────────────────────────────────────────────────────────────

    /**
     * What each head key of the workbook is in the database. A head the database already has by name is used, so the
     * second upload finds the heads the first one created.
     *
     * @param  array<string, array{head: string, category: string}>  $sheet
     * @param  list<string|int>  $keys  The keys the READY lines use.
     * @return array<string, array<string, mixed>> By head key.
     */
    private function resolveHeads(array $sheet, array $keys): array
    {
        $existing = [];
        foreach (DB::table('chevron_expense_heads')->orderBy('id')->get(['id', 'name', 'expense_category_id', 'is_bill', 'is_active']) as $head) {
            $name = $this->normal((string) $head->name);
            $better = ! isset($existing[$name])
                || ((bool) $head->is_bill && ! $existing[$name]['is_bill'])
                || ((bool) $head->is_bill === $existing[$name]['is_bill'] && (bool) $head->is_active && ! $existing[$name]['is_active']);

            if ($better) {
                $existing[$name] = ['id' => (int) $head->id, 'category_id' => (int) $head->expense_category_id, 'is_bill' => (bool) $head->is_bill, 'is_active' => (bool) $head->is_active];
            }
        }

        $categories = [];
        foreach (DB::table('chevron_expense_categories')->orderBy('id')->get(['id', 'name']) as $category) {
            $categories[$this->normal((string) $category->name)] ??= (int) $category->id;
        }

        $resolved = [];
        foreach ($keys as $key) {
            $key = (string) $key;
            $row = $sheet[$key] ?? null;

            if ($row === null) {
                continue;
            }

            $name = $this->normal($row['head']);
            $found = $name === '' ? null : ($existing[$name] ?? null);

            if ($found !== null) {
                $resolved[$key] = ['action' => $found['is_bill'] ? 'use' : 'enable', 'name' => $row['head'], 'category' => $row['category'], 'new_category' => false, 'head_id' => $found['id'], 'category_id' => $found['category_id']];

                continue;
            }

            if ($name === '' || $this->normal($row['category']) === '') {
                $resolved[$key] = ['action' => 'missing', 'name' => $row['head'] !== '' ? $row['head'] : $key, 'category' => $row['category'], 'new_category' => false, 'head_id' => null, 'category_id' => null];

                continue;
            }

            $categoryId = $categories[$this->normal($row['category'])] ?? null;
            $resolved[$key] = ['action' => 'create', 'name' => $row['head'], 'category' => $row['category'], 'new_category' => $categoryId === null, 'head_id' => null, 'category_id' => $categoryId];
        }

        return $resolved;
    }

    /**
     * Creates the categories and heads the filled bills need, and turns on `is_bill` for a head that was job-only.
     *
     * @param  array{rows: list<array<string, mixed>>, heads: array<string, array<string, mixed>>}  $plan
     * @param  list<array<string, mixed>>  $fill
     * @return array{0: array<string, array{head: int, category: int}>, 1: array{heads_created: int, categories_created: int, heads_enabled: int}}
     */
    private function saveHeads(array $plan, array $fill): array
    {
        $stats = ['heads_created' => 0, 'categories_created' => 0, 'heads_enabled' => 0];

        $keys = [];
        foreach ($fill as $row) {
            foreach ($row['items'] as $item) {
                $keys[$item['head_key']] = true;
            }
        }

        $ids = [];
        DB::transaction(function () use ($plan, $keys, &$ids, &$stats) {
            $headByName = [];
            $categoryByName = [];

            foreach (array_keys($keys) as $key) {
                $head = $plan['heads'][$key];
                $name = $this->normal($head['name']);

                if (isset($headByName[$name])) {
                    $ids[$key] = $headByName[$name];

                    continue;
                }

                if ($head['action'] === 'create') {
                    // Another call may have made it a moment ago.
                    $found = ChevronExpenseHead::query()->whereRaw('UPPER(name) = ?', [$name])->orderBy('id')->first();

                    if ($found === null) {
                        $categoryId = $head['category_id'];

                        if ($categoryId === null) {
                            $categoryName = $this->normal($head['category']);
                            $categoryId = $categoryByName[$categoryName] ?? ChevronExpenseCategory::query()->whereRaw('UPPER(name) = ?', [$categoryName])->orderBy('id')->value('id');

                            if ($categoryId === null) {
                                $category = (new ChevronExpenseCategory)->saveWithAudit(['name' => $head['category'], 'is_bill' => true, 'is_job' => false, 'is_active' => true]);
                                $categoryId = $category->id;
                                $stats['categories_created']++;
                            }

                            $categoryByName[$categoryName] = (int) $categoryId;
                        }

                        $found = (new ChevronExpenseHead)->saveWithAudit([
                            'name'                => $head['name'],
                            'expense_category_id' => $categoryId,
                            'is_bill'             => true,
                            'is_job'              => false,
                            'type'                => self::NEW_HEAD_TYPE,
                            'is_active'           => true,
                        ]);
                        $stats['heads_created']++;
                    }

                    $ids[$key] = $headByName[$name] = ['head' => (int) $found->id, 'category' => (int) $found->expense_category_id];

                    continue;
                }

                if ($head['action'] === 'enable') {
                    $existing = ChevronExpenseHead::query()->findOrFail($head['head_id']);

                    if (! $existing->is_bill) {
                        $existing->saveWithAudit(['is_bill' => true]);
                        $stats['heads_enabled']++;
                    }
                }

                $ids[$key] = $headByName[$name] = ['head' => (int) $head['head_id'], 'category' => (int) $head['category_id']];
            }
        });

        return [$ids, $stats];
    }

    /**
     * @param  list<array<string, mixed>>  $heads
     * @return list<array<string, mixed>>
     */
    private function uniqueHeads(array $heads): array
    {
        $unique = [];
        foreach ($heads as $head) {
            $unique[$this->normal($head['name'])] ??= $head;
        }

        return array_values($unique);
    }

    /**
     * The heads of one action (`create` or `enable`) that the bills about to be filled use, once each by name.
     *
     * @param  array{rows: list<array<string, mixed>>, heads: array<string, array<string, mixed>>}  $plan
     * @param  list<array<string, mixed>>  $fill
     * @return list<array<string, mixed>>
     */
    private function usedHeads(array $plan, array $fill, string $action): array
    {
        $heads = [];
        foreach ($fill as $row) {
            foreach ($row['items'] as $item) {
                $head = $plan['heads'][$item['head_key']] ?? null;
                if ($head !== null && $head['action'] === $action) {
                    $heads[$this->normal($head['name'])] ??= $head;
                }
            }
        }

        return array_values($heads);
    }

    // ─── Bills ────────────────────────────────────────────────────────────────

    /**
     * Writes one chunk in one transaction. Each bill is judged again first, under a lock, because a voucher or an edit
     * may have come in since the plan was made.
     *
     * @param  list<array<string, mixed>>  $chunk
     * @param  array<string, array{head: int, category: int}>  $headIds
     * @param  array{rows: list<array<string, mixed>>, heads: array<string, array<string, mixed>>}  $plan
     * @return array{0: int, 1: int, 2: list<array<string, mixed>>, 3: int, 4: int} Bills filled, bills created, the rows that were stopped on the way, receipts created and jobs created.
     */
    private function saveChunk(array $chunk, array $headIds, array $plan): array
    {
        $stopped = [];
        $done = 0;
        $created = 0;
        $receipts = 0;
        $jobsCreated = 0;
        $customersCreated = 0;

        try {
            DB::transaction(function () use ($chunk, $headIds, $plan, &$stopped, &$done, &$created, &$receipts, &$jobsCreated, &$customersCreated) {
                $customerIds = array_values(array_filter(array_map(fn (array $row) => $this->usesAdvance($row['bill']) ? ($row['customer_id'] ?? $row['db']['customer_id'] ?? null) : null, $chunk)));
                $this->receipts->lockCustomers($customerIds);
                $new = array_values(array_filter($chunk, fn (array $row) => isset($row['new'])));
                $filling = array_values(array_filter($chunk, fn (array $row) => ! isset($row['new'])));
                $database = $this->databaseBills(array_map(fn (array $row) => $row['bill']['target'] ?? $row['bill']['bill_no'], $filling), lock: true);
                $newJobs = [];
                foreach ($new as $row) {
                    $newJobs[strtoupper($row['bill']['bill_no'])] = $row['job'];
                }
                $existing = $new === [] ? BillDetailNewBillRules::NOTHING : $this->existingFor($plan['rules'], array_column($new, 'bill'), $newJobs, lock: true);
                $jobs = $new === [] ? collect() : ChevronJob::query()->whereIn('id', array_column($new, 'job_id'))->get()->keyBy('id');
                $madeBefore = $this->receiptsOf(array_column($chunk, 'bill'));
                $now = now();
                $rows = [];

                foreach ($new as $row) {
                    $again = $this->judgeNew($plan['rules'], $row['bill'], $row['items'], $row['job'], $existing, $plan['heads'], false, $madeBefore[strtoupper($row['bill']['bill_no'])] ?? null);

                    if ($again['outcome'] !== 'create') {
                        $stopped[] = $again;

                        continue;
                    }

                    if ($again['customer_id'] === null) {
                        $made = false;
                        $again['customer_id'] = $plan['rules']->registerCustomer($row['bill']['customer'], $plan['prefixes'][BillDetailJobFinder::normal($row['bill']['customer'])] ?? null, $made);
                        $customerIds[] = $again['customer_id'];
                        $customersCreated += $made ? 1 : 0;
                    }

                    if ($again['register'] !== null) {
                        $job = ChevronJob::query()->where('job_no', $again['register'])->first();

                        if ($job === null) {
                            $job = $plan['rules']->registerJob($row['bill'], $again);
                            $jobsCreated++;
                        } elseif ((int) $job->customer_id !== $again['customer_id'] || $job->remarks !== ChevronJob::REGISTERED_FROM_BILL) {
                            $stopped[] = ['outcome' => 'job_changed', 'message' => 'The job '.$again['register'].' was added during the upload. Upload the file again.'] + $again;

                            continue;
                        }

                        $again['job_id'] = $job->id;
                        $jobs[$job->id] = $job;
                    }

                    if ($this->usesAdvance($row['bill'])) {
                        $this->receipts->create($row['bill']['bill_no'], $row['bill']['bill_date'], $again['branch_id'], $again['customer_id'], $again['job_id'], $again['advance']);
                        $receipts++;
                    }

                    $job = $jobs[$again['job_id']];
                    $job->fillBlanksFromBill(BillDetailNewBillRules::jobValues($row['bill']));
                    $bill = (new ChevronBill)->saveWithAudit($plan['rules']->attributes($row['bill'], $again, $job));
                    array_push($rows, ...$this->itemRows($bill->id, $row['items'], $headIds, $now));
                    $created++;
                }

                foreach ($filling as $row) {
                    $key = strtoupper($row['bill']['target'] ?? $row['bill']['bill_no']);
                    $again = ['bill' => $row['bill'], 'items' => $row['items']] + $this->judge($row['bill'], $database[$key] ?? null, $row['items'], $plan['heads'], false, $madeBefore[strtoupper($row['bill']['bill_no'])] ?? null);

                    if ($again['outcome'] !== 'fill') {
                        $stopped[] = $again;

                        continue;
                    }

                    if ($again['lines_only']) {
                        array_push($rows, ...$this->itemRows($again['db']['id'], $row['items'], $headIds, $now));
                        $done++;

                        continue;
                    }

                    $bill = ChevronBill::query()->findOrFail($again['db']['id']);
                    $lines = $again['lines'];
                    $total = round($lines + (float) $bill->commission_amount, 2);
                    $received = $this->usesAdvance($row['bill']) ? $again['advance'] : 0.0;
                    $duty = round($again['advance'] - $received, 2);
                    $net = round($total - $duty - $again['deduction'], 2);
                    $used = min($received, $net);
                    $due = round($net - $used, 2);

                    // The bill form adds a bill up the same way. If this does not give the saved amount, nothing is written.
                    if (abs($due - $again['db']['due_amount']) > self::EXACT) {
                        $stopped[] = ['outcome' => 'amount_changed', 'message' => 'The lines, advance and deduction give '.$this->money($due).', not the saved '.$this->money($again['db']['due_amount']).'.'] + $again;

                        continue;
                    }

                    // The customer was locked before the bill. If the bill moved to another one in between, it is left alone.
                    if ($used > 0 && ! in_array((int) $bill->customer_id, $customerIds, true)) {
                        $stopped[] = ['outcome' => 'bill_changed', 'message' => 'The customer of the bill changed during the upload. Upload the file again.'] + $again;

                        continue;
                    }

                    if ($used > 0) {
                        // The receipt is found again by the number of the workbook, so it is named by that one.
                        $this->receipts->create($row['bill']['bill_no'], $bill->bill_date->format('Y-m-d'), (int) $bill->branch_id, (int) $bill->customer_id, (int) $bill->job_id, $received);
                        $receipts++;
                    }

                    $items = $row['items'];
                    if ($again['rounding'] > 0) {
                        $biggest = array_search(max(array_column($items, 'amount')), array_column($items, 'amount'), true);
                        $items[$biggest]['amount'] = round($items[$biggest]['amount'] + $again['rounding'], 2);
                    }
                    array_push($rows, ...$this->itemRows($bill->id, $items, $headIds, $now));

                    $bill->saveWithAudit([
                        'sub_total'             => $lines,
                        'total_payable'         => $total,
                        'less_customs_duty_tax' => $duty,
                        'income_tax_cnf_com'    => $again['deduction'],
                        'net_payable'           => $net,
                        'advance_amount'        => $used,
                    ] + ($used > 0 ? ['status' => BillDetailAdvanceReceipts::billStatus($used, $due)] : []));
                    $done++;
                }

                foreach (array_chunk($rows, 500) as $part) {
                    DB::table('chevron_bill_items')->insert($part);
                }

                $this->receipts->refreshBalances($customerIds);
            });
        } catch (Throwable $error) {
            $message = 'The chunk could not be saved and was rolled back: '.mb_substr($error->getMessage(), 0, 200);

            $plan['rules']->forgetCustomers();

            return [0, 0, array_map(fn (array $row) => ['outcome' => 'write_error', 'message' => $message] + $row, $chunk), 0, 0, 0];
        }

        return [$done, $created, $stopped, $receipts, $jobsCreated, $customersCreated];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, array{head: int, category: int}>  $headIds
     * @return list<array<string, mixed>>
     */
    private function itemRows(int $billId, array $items, array $headIds, CarbonInterface $now): array
    {
        return array_map(fn (array $item) => [
            'bill_id'             => $billId,
            'expense_category_id' => $headIds[$item['head_key']]['category'],
            'expense_head_id'     => $headIds[$item['head_key']]['head'],
            'amount'              => $item['amount'],
            'note'                => mb_substr($item['particular'], 0, 255),
            'created_at'          => $now,
            'updated_at'          => $now,
        ], $items);
    }

    // ─── The answer ───────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $workbook
     * @param  array{rows: list<array<string, mixed>>, heads: array<string, array<string, mixed>>}  $plan
     * @return array<string, mixed>
     */
    private function summary(array $workbook, array $plan): array
    {
        $notReady = [];
        foreach ($workbook['bills'] as $bill) {
            if (! BillDetailStatus::tryFrom($bill['status'])?->hasLinesToWrite()) {
                $notReady[$bill['status']] = ($notReady[$bill['status']] ?? 0) + 1;
            }
        }
        arsort($notReady);

        $newNotReady = [];
        foreach ($workbook['new_bills'] ?? [] as $bill) {
            if ($bill['status'] !== BillDetailStatus::NewBill->value) {
                $newNotReady[$bill['status']] = ($newNotReady[$bill['status']] ?? 0) + 1;
            }
        }
        arsort($newNotReady);

        $fill = $this->writable($plan['rows'], 'fill');
        $create = $this->writable($plan['rows'], 'create');
        $lines = fn (array $rows): int => array_sum(array_map(fn (array $row) => count($row['items']), $rows));
        $withAdvance = array_filter([...$fill, ...$create], fn (array $row) => $this->usesAdvance($row['bill']) && ! ($row['lines_only'] ?? false));
        $sum = fn (array $rows, string $field): float => round(array_sum(array_column($rows, $field)), 2);

        return [
            'bills_in_workbook'   => count($workbook['bills']),
            'ready'               => count(array_filter($plan['rows'], fn (array $row) => ! isset($row['new']))),
            'not_ready'           => $notReady,
            'to_fill'             => count($fill),
            'to_fill_lines_only'  => count(array_filter($fill, fn (array $row) => $row['lines_only'])),
            'lines_to_save'       => $lines($fill),
            'lines_total'         => $sum($fill, 'lines'),
            'deduction_total'     => $sum($fill, 'deduction'),
            'new_bills'           => count(array_filter($plan['rows'], fn (array $row) => isset($row['new']))),
            'new_not_ready'       => $newNotReady,
            'to_create'           => count($create),
            'new_lines_to_save'   => $lines($create),
            'new_net_total'       => $sum($create, 'net'),
            'receipts_to_create'  => count($withAdvance),
            'receipts_total'      => $sum($withAdvance, 'advance'),
            'jobs_to_create'      => count($this->jobsToCreate($create)),
            'customers_to_create' => count(array_unique(array_map(fn (array $row) => BillDetailJobFinder::normal($row['bill']['customer']), array_filter($create, fn (array $row) => $row['customer_id'] === null)))),
        ];
    }

    /**
     * The jobs the ERP lacks and the new bills name, once each.
     *
     * @param  list<array<string, mixed>>  $create
     * @return list<array{job_no: string, customer: string, be_no: string}>
     */
    private function jobsToCreate(array $create): array
    {
        $jobs = [];
        foreach ($create as $row) {
            if (($row['register'] ?? null) !== null) {
                $jobs[$row['register']] ??= ['job_no' => $row['register'], 'customer' => $row['bill']['customer'], 'be_no' => $row['bill']['be_no']];
            }
        }
        ksort($jobs);

        return array_values($jobs);
    }

    /**
     * The bills that are skipped on purpose (they have lines already, or a voucher), by reason.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{reason: string, count: int, sample: list<string>}>
     */
    private function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (in_array($row['outcome'], self::SKIPPED, true)) {
                $groups[$row['outcome']][] = $row['bill']['bill_no'];
            }
        }

        $list = [];
        foreach ($groups as $reason => $numbers) {
            $list[] = ['reason' => $reason, 'count' => count($numbers), 'sample' => array_slice($numbers, 0, self::SAMPLE_SIZE)];
        }

        return $list;
    }

    /**
     * The bills a person has to look at, with the reason in words.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{bill_no: string, row: int, reason: string, message: string}>
     */
    private function failed(array $rows): array
    {
        $failed = [];
        foreach ($rows as $row) {
            if (! in_array($row['outcome'], ['fill', 'create', ...self::SKIPPED], true)) {
                $failed[] = ['bill_no' => $row['bill']['bill_no'], 'row' => $row['bill']['row'], 'reason' => $row['outcome'], 'message' => $row['message']];
            }
        }

        return $failed;
    }

    private function normal(string $text): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}

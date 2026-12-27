<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Posts one bill from the bill list, in one voucher: debit the customer's Accounts Receivable and credit Sales; debit
 * the two Cost of Service ledgers and credit Work in Process with the job's expense cost; and, when the bill used
 * advance, debit the customer's advance and credit the receivable by that amount. A job without approved expense cost
 * gets only the receivable and Sales lines. The customs duty and tax and income tax deductions are not posted: the
 * receivable and Sales carry the whole bill amount. Approved job expenses and Advance
 * receipts needed by the bill are posted with it. The heads come from the ledger head cards. The bill amount is the sum
 * of the charge rows plus the commission and the VAT. The VAT is credited to VAT Payable, not to Sales. The posted
 * voucher locks the bill.
 */
class BillVoucherService extends LedgerHeadVoucherService
{
    /** How many unposted expense numbers a message names. */
    private const LISTED_EXPENSES = 10;

    public function __construct(
        VoucherService $vouchers,
        private JobCostService $jobCosts,
        private JobExpenseVoucherService $expenses,
        private MoneyReceiptVoucherService $receipts,
    ) {
        parent::__construct($vouchers);
    }

    /**
     * What posting the bill would create. "problems" is empty only when it can be posted. "notes" do not block.
     * "cost" is the job cost moved to Cost of Service. "prerequisites" are the documents posted with the bill.
     * Creates nothing.
     *
     * @return array{problems: list<string>, lines: list<array<string, mixed>>, notes: list<string>, cost: array{receiptable: float, non_receiptable: float}, prerequisites: array{expenses: list<int>, receipts: list<int>}}
     */
    public function preview(ChevronBill $bill): array
    {
        if ($bill->postedVoucher) {
            return $this->blocked(["This bill is already posted as {$bill->postedVoucher->voucher_no}."]);
        }

        if ($bill->bill_type === ChevronBill::TYPE_ADVANCE) {
            return $this->blocked(['A bill of type Advance cannot be posted, because it is not earned revenue yet.']);
        }

        $company = $this->company();
        $problems = [];
        $total = $this->total($bill, $problems);
        $advance = $this->advance($bill, $total, $problems);
        $customer = $this->customer($bill, $problems);

        $receivable = $customer ? $this->customerLedger($company, $customer, AccPartyControlHead::ROLE_RECEIVABLE, $problems) : null;
        $advanceLedger = $customer && $advance > 0 ? $this->customerLedger($company, $customer, AccPartyControlHead::ROLE_ADVANCE, $problems) : null;
        $sales = $this->companyLedger($company, AccPartyControlHead::ROLE_SALES, $problems);
        $vat = round((float) $bill->vat_amount, 2);
        $vatPayable = $vat > 0 ? $this->companyLedger($company, AccPartyControlHead::ROLE_VAT_PAYABLE, $problems) : null;

        // The cost ledgers are needed only when there is cost to move.
        $costNotes = [];
        $costData = $this->jobCost($bill, $problems, $costNotes);
        $cost = $costData['cost'];
        $expenseIds = $costData['expense_ids'];
        $receiptable = $cost[JobCostService::RECEIPTABLE];
        $nonReceiptable = $cost[JobCostService::NON_RECEIPTABLE];
        $totalCost = round($receiptable + $nonReceiptable, 2);

        $receiptableLedger = $receiptable > 0 ? $this->companyLedger($company, AccPartyControlHead::ROLE_COSS_RECEIPTABLE, $problems) : null;
        $nonReceiptableLedger = $nonReceiptable > 0 ? $this->companyLedger($company, AccPartyControlHead::ROLE_COSS_NON_RECEIPTABLE, $problems) : null;
        $workInProcess = $totalCost > 0 ? $this->companyLedger($company, AccPartyControlHead::ROLE_WIP, $problems) : null;
        $this->unpostedExpenseProblems($expenseIds, $problems);

        $receiptIds = [];
        $receiptNotes = [];
        $covered = 0.0;
        if ($advance > 0 && $customer && $advanceLedger) {
            [$receiptIds, $receiptNotes, $covered] = $this->advancePrerequisites($bill, $customer, $advanceLedger, $advance, $problems);
        }

        if ($problems !== []) {
            return $this->blocked(array_values(array_unique($problems)));
        }

        $lines = [
            $this->line($receivable, $customer, debit: $total),
            $this->line($sales, $customer, credit: round($total - $vat, 2)),
        ];

        if ($vat > 0) {
            $lines[] = $this->line($vatPayable, $customer, credit: $vat);
        }

        if ($receiptable > 0) {
            $lines[] = $this->line($receiptableLedger, $customer, debit: $receiptable);
        }
        if ($nonReceiptable > 0) {
            $lines[] = $this->line($nonReceiptableLedger, $customer, debit: $nonReceiptable);
        }
        if ($totalCost > 0) {
            $lines[] = $this->line($workInProcess, $customer, credit: $totalCost);
        }

        if ($advance > 0) {
            $lines[] = $this->line($advanceLedger, $customer, debit: $advance);
            $lines[] = $this->line($receivable, $customer, credit: $advance);
        }

        $advanceNotes = $advance > 0 ? $this->advanceNotes($advanceLedger, $advance, $covered) : [];

        return [
            'problems'      => [],
            'lines'         => $lines,
            'notes'         => [...$receiptNotes, ...$advanceNotes, ...$costNotes],
            'cost'          => $cost,
            'prerequisites' => ['expenses' => $expenseIds, 'receipts' => $receiptIds],
        ];
    }

    /**
     * Post the bill's voucher.
     *
     * @throws ValidationException when the bill cannot be posted
     */
    public function post(ChevronBill $bill, ?int $userId): AccVoucher
    {
        return DB::transaction(function () use ($bill, $userId) {
            // Customers, bills and receipts are locked in that order everywhere a bill's advance can change.
            $this->lockCustomers($bill);

            // Edit and delete take the same row lock, so the bill cannot change or be posted twice meanwhile.
            $bill = ChevronBill::lockForUpdate()->findOrFail($bill->id);

            // Bills of one job take turns, so two of them cannot move the same cost.
            if ($bill->job_id) {
                ChevronJob::whereKey($bill->job_id)->lockForUpdate()->first();
            }

            $preview = $this->preview($bill);
            if ($preview['problems'] !== []) {
                throw ValidationException::withMessages(['bill' => $preview['problems']]);
            }

            $this->postPrerequisites($preview['prerequisites'], $userId);

            // Posting the prerequisites can change ledger balances, so the voucher is built from a fresh preview.
            $preview = $this->preview($bill);
            if ($preview['problems'] !== []) {
                throw ValidationException::withMessages(['bill' => $preview['problems']]);
            }

            return $this->vouchers->create([
                'company_id'    => $this->company()->id,
                'branch_id'     => $bill->branch_id,
                'voucher_type'  => 'journal',
                'voucher_date'  => $bill->bill_date,
                'narration'     => $this->narration($bill),
                'source_type'   => ChevronBill::ACCOUNTING_SOURCE,
                'source_id'     => $bill->id,
                // Same reference the Posting screen uses, so one bill can never have two posted vouchers.
                'source_ref'        => ChevronBill::ACCOUNTING_SOURCE.':'.$bill->id,
                'source_doc_no'     => $bill->bill_no,
                'source_updated_at' => $bill->updated_at,
                'is_auto'           => true,
                'lines'             => $preview['lines'],
            ], $userId);
        });
    }

    /**
     * Customers, bills and receipts are locked in that order everywhere an advance can change.
     */
    private function lockCustomers(ChevronBill $bill): void
    {
        $ids = collect([$bill->customer_id, $bill->job?->customer_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isNotEmpty()) {
            ChevronCustomer::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }
    }

    /**
     * @param  array{expenses: list<int>, receipts: list<int>}  $prerequisites
     */
    private function postPrerequisites(array $prerequisites, ?int $userId): void
    {
        foreach ($prerequisites['expenses'] as $id) {
            $expense = ChevronJobExpense::findOrFail($id);
            if (! $expense->wipVoucher()) {
                $this->expenses->post($expense, $userId);
            }
        }

        foreach ($prerequisites['receipts'] as $id) {
            $receipt = ChevronMoneyReceipt::findOrFail($id);
            if (! $receipt->postedVoucher) {
                $this->receipts->post($receipt, $userId);
            }
        }
    }

    /**
     * @param  list<string>  $problems
     * @return array{problems: list<string>, lines: array{}, notes: array{}, cost: array{receiptable: float, non_receiptable: float}, prerequisites: array{expenses: list<int>, receipts: list<int>}}
     */
    private function blocked(array $problems): array
    {
        return $this->refused($problems) + [
            'notes'         => [],
            'cost'          => JobCostService::none(),
            'prerequisites' => ['expenses' => [], 'receipts' => []],
        ];
    }

    /**
     * The job cost this voucher moves to Cost of Service: what the approved expenses of the bill's job, of every
     * branch, put into Work in Process, less what earlier vouchers already moved. An approved expense that is not
     * posted yet is posted with the bill, to the Parking ledger of its own branch, so its cost is included here.
     *
     * @param  list<string>  $problems
     * @param  list<string>  $notes
     * @return array{cost: array{receiptable: float, non_receiptable: float}, expense_ids: list<int>}
     */
    private function jobCost(ChevronBill $bill, array &$problems, array &$notes): array
    {
        if (! $bill->job_id) {
            $notes[] = 'This bill has no job, so no job cost is posted.';

            return ['cost' => JobCostService::none(), 'expense_ids' => []];
        }

        $job = $bill->job_no ?: "#{$bill->job_id}";
        $jobIds = collect([(int) $bill->job_id]);
        $rows = $this->jobCosts->expenseRows($jobIds)->get($bill->job_id, collect());

        $unposted = $this->unpostedExpenses($rows);
        $this->unpostedExpenseNotes($unposted, $job, $notes);
        array_push($notes, ...$this->notApprovedNotes($rows));

        $moved = $this->jobCosts->moved($jobIds, withTransfers: true)->get((int) $bill->job_id);
        $approved = $rows->where('status', ChevronJobExpense::STATUS_APPROVED)
            ->map(function (object $row) {
                $ready = clone $row;
                $ready->in_wip = true;

                return $ready;
            });
        $cost = $this->jobCosts->left($this->jobCosts->inWorkInProcess($approved), $moved);

        if (min($cost) < 0) {
            $problems[] = "More cost of job {$job} was moved to Cost of Service (".implode(', ', $moved['vouchers']).') than is now in Work in Process. Cancel that voucher, then post again.';

            return ['cost' => JobCostService::none(), 'expense_ids' => []];
        }

        if (array_sum($cost) <= 0) {
            $notes[] = $moved
                ? "The cost of job {$job} is already in Cost of Service (".implode(', ', $moved['vouchers']).'), so it is not posted again.'
                : "Job {$job} has no approved expense cost, so no job cost is posted.";
        }

        return [
            'cost'        => $cost,
            'expense_ids' => $unposted->keys()->map(fn ($id) => (int) $id)->values()->all(),
        ];
    }

    /**
     * Approved expenses of a job and branch that have no posted Work in Process voucher and will be posted with the bill.
     *
     * @param  Collection<int, object>  $rows  expense item rows
     * @return Collection<int, Collection<int, object>> keyed by expense id
     */
    private function unpostedExpenses(Collection $rows): Collection
    {
        return $rows->where('status', ChevronJobExpense::STATUS_APPROVED)
            ->where('in_wip', false)
            ->groupBy('id')
            ->filter(fn (Collection $items) => round((float) $items->sum('approved_amount'), 2) > 0);
    }

    /**
     * @param  Collection<int, Collection<int, object>>  $unposted
     * @param  list<string>  $notes
     */
    private function unpostedExpenseNotes(Collection $unposted, string $job, array &$notes): void
    {
        if ($unposted->isEmpty()) {
            return;
        }

        $numbers = $unposted->map(fn (Collection $items) => $items->first()->expense_no)
            ->sort()
            ->values();
        $more = $numbers->count() - self::LISTED_EXPENSES;
        $label = $numbers->take(self::LISTED_EXPENSES)->implode(', ').($more > 0 ? " and {$more} more" : '');

        $notes[] = "Posting this bill will also post approved expenses of job {$job}: {$label}.";
    }

    /**
     * Expenses of the job whose cost this voucher leaves out.
     *
     * @param  Collection<int, object>  $rows  expense item rows of the job, every branch
     * @return list<string>
     */
    private function notApprovedNotes(Collection $rows): array
    {
        $notApproved = $rows->where('status', '!=', ChevronJobExpense::STATUS_APPROVED)->unique('id')->count();

        return $notApproved > 0
            ? ["Not counted, because not approved: {$notApproved} ".Str::plural('expense', $notApproved).' of this job.']
            : [];
    }

    /**
     * What stops an expense posted with this bill, for example a branch with no Parking ledger. Problems the bill
     * already reports itself, such as a missing Work in Process ledger, are not repeated.
     *
     * @param  list<int>  $expenseIds
     * @param  list<string>  $problems
     */
    private function unpostedExpenseProblems(array $expenseIds, array &$problems): void
    {
        if ($expenseIds === []) {
            return;
        }

        $blocked = [];
        foreach (ChevronJobExpense::with('branch')->whereKey($expenseIds)->orderBy('id')->get() as $expense) {
            foreach ($this->expenses->preview($expense)['problems'] as $problem) {
                if (! in_array($problem, $problems, true)) {
                    $blocked[$problem][] = (string) $expense->expense_no;
                }
            }
        }

        foreach ($blocked as $problem => $numbers) {
            $more = count($numbers) - self::LISTED_EXPENSES;
            $label = implode(', ', array_slice($numbers, 0, self::LISTED_EXPENSES)).($more > 0 ? " and {$more} more" : '');
            $problems[] = Str::plural('Expense', count($numbers))." {$label} cannot be posted with this bill: {$problem}";
        }
    }

    /**
     * The bill amount: charge rows plus commission and VAT. The stored sub total must agree, because the advance and the due
     * amount were worked out from it.
     *
     * @param  list<string>  $problems
     */
    private function total(ChevronBill $bill, array &$problems): float
    {
        if (! $bill->bill_date) {
            $problems[] = 'This bill has no bill date.';
        }

        $items = $bill->items()->with('expenseHead')->orderBy('id')->get()->values();
        foreach ($items as $index => $item) {
            // A Less E-Payment row is a deduction of the bill, so it is a minus amount by nature.
            if ((float) $item->amount < 0 && ! $item->expenseHead?->is_less_e_payment) {
                $problems[] = 'Row '.($index + 1).': the amount is negative. Correct it before posting.';
            }
        }

        // A bill saved by its sub total has no rows to check it against.
        $rows = round((float) ($items->isEmpty() ? $bill->sub_total : $items->sum('amount')), 2);
        if (abs($rows - (float) $bill->sub_total) > 0.004) {
            $problems[] = 'The charge rows add up to '.number_format($rows, 2).' but the sub total is '.number_format((float) $bill->sub_total, 2).'. Open the bill, check the rows and save it again.';
        }

        if ((float) $bill->commission_amount < 0) {
            $problems[] = 'The commission is negative. Correct it before posting.';
        }

        $total = round($rows + (float) $bill->commission_amount + (float) $bill->vat_amount, 2);
        if ($total <= 0) {
            $problems[] = 'This bill has no amount to post.';
        }

        return $total;
    }

    /**
     * @param  list<string>  $problems
     */
    private function advance(ChevronBill $bill, float $total, array &$problems): float
    {
        $advance = round((float) $bill->advance_amount, 2);

        if ($advance < 0) {
            $problems[] = 'The advance applied is negative. Correct it before posting.';
        } elseif ($total > 0 && $advance - $total > 0.004) {
            $problems[] = 'The advance applied ('.number_format($advance, 2).') is more than the bill amount ('.number_format($total, 2).').';
        }

        return $advance;
    }

    /**
     * The customer of the bill, or of its job when the bill carries none and used no advance.
     *
     * @param  list<string>  $problems
     */
    private function customer(ChevronBill $bill, array &$problems): ?ChevronCustomer
    {
        $customerId = $bill->customer_id ?: $bill->job?->customer_id;
        $customer = $customerId ? ChevronCustomer::find($customerId) : null;

        if (! $customer) {
            $problems[] = 'No customer is linked to this bill. Link a customer to the job, then save the bill again.';
        } elseif (! $bill->customer_id && (float) $bill->advance_amount > 0) {
            $problems[] = 'The advance on this bill is not linked to a customer. Open the bill and save it again.';
        }

        return $customer;
    }

    /**
     * The customer's own receivable or advance ledger.
     *
     * @param  list<string>  $problems
     */
    private function customerLedger(Company $company, ChevronCustomer $customer, string $role, array &$problems): ?AccAccount
    {
        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_CUSTOMER, $customer->id, $role);
        $label = AccPartyControlHead::ROLES[$role]['label'];

        return $this->usable($ledger, "{$customer->name} has no {$label} ledger", 'Customer ledger heads', $problems);
    }

    /**
     * One of the company's own ledgers: Sales, Work in Process or Cost of Service.
     *
     * @param  list<string>  $problems
     */
    private function companyLedger(Company $company, string $role, array &$problems): ?AccAccount
    {
        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_JOB_COST, $company->id, $role);
        $label = AccPartyControlHead::JOB_COST_ROLES[$role]['label'];

        return $this->usable($ledger, "The {$label} ledger is not set up", 'Company ledger heads', $problems);
    }

    /**
     * The unposted Advance receipts posted with this bill. Receipts allocated to the bill's job come first, then the
     * oldest receipts of the customer. Only whole receipts needed to cover the bill's advance are selected.
     *
     * @param  list<string>  $problems
     * @return array{0: list<int>, 1: list<string>, 2: float}
     */
    private function advancePrerequisites(ChevronBill $bill, ChevronCustomer $customer, AccAccount $ledger, float $advance, array &$problems): array
    {
        $needed = round($advance - $this->postedAdvance($ledger), 2);
        if ($needed <= 0.004) {
            return [[], [], 0.0];
        }

        $ids = [];
        $numbers = [];
        $covered = 0.0;
        $blockers = [];

        foreach ($this->candidateAdvanceReceipts($bill, $customer) as $receipt) {
            if ($covered >= $needed - 0.004) {
                break;
            }

            $preview = $this->receipts->preview($receipt);
            if ($preview['problems'] !== []) {
                $blockers[(string) $receipt->receipt_no] = "Receipt {$receipt->receipt_no} cannot be posted with this bill: ".implode(' ', $preview['problems']);

                continue;
            }

            $ids[] = (int) $receipt->id;
            $numbers[] = (string) $receipt->receipt_no;
            $covered = round($covered + (float) array_sum(array_column($preview['lines'], 'debit')), 2);
        }

        if ($covered < $needed - 0.004) {
            array_push($problems, ...array_values($blockers));
        }

        $notes = $numbers === []
            ? []
            : ['Posting this bill will also post Advance receipt(s) '.implode(', ', $numbers).'.'];

        return [$ids, $notes, $covered];
    }

    /**
     * @return Collection<int, ChevronMoneyReceipt>
     */
    private function candidateAdvanceReceipts(ChevronBill $bill, ChevronCustomer $customer): Collection
    {
        return ChevronMoneyReceipt::query()
            ->where('branch_id', $bill->branch_id)
            ->where('party_id', $customer->id)
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->whereDoesntHave('postedVoucher')
            ->with('allocations')
            ->get()
            ->sortBy(function (ChevronMoneyReceipt $receipt) use ($bill) {
                $forJob = $receipt->allocations->contains(fn ($allocation) => $bill->job_id && (int) $allocation->job_id === (int) $bill->job_id) ? '0' : '1';

                return $forJob.'-'.($receipt->receipt_date?->format('Y-m-d') ?? '').'-'.str_pad((string) $receipt->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();
    }

    private function postedAdvance(AccAccount $ledger): float
    {
        return round((float) AccVoucherLine::where('account_id', $ledger->id)
            ->whereHas('voucher', fn ($voucher) => $voucher->posted())
            ->sum(DB::raw('credit - debit')), 2);
    }

    /**
     * A warning when the advance ledger, with the receipts posted by this bill, holds less than the bill uses.
     *
     * @return list<string>
     */
    private function advanceNotes(AccAccount $ledger, float $advance, float $covered = 0.0): array
    {
        $ready = round($this->postedAdvance($ledger) + $covered, 2);

        if ($advance - $ready <= 0.004) {
            return [];
        }

        $state = $covered > 0 ? 'posted or will be posted' : 'posted';

        return ['Only '.number_format(max($ready, 0), 2)." of advance is {$state} for this customer and the bill uses ".number_format($advance, 2).'. The advance ledger will show a debit balance until the advance receipts are posted.'];
    }

    private function narration(ChevronBill $bill): string
    {
        return collect([
            trim("{$bill->bill_type} bill {$bill->bill_no}"),
            $bill->job_no ? "job {$bill->job_no}" : null,
            $bill->party_name,
        ])->filter()->implode(' — ');
    }

    /**
     * One voucher line. The customer goes on the customer's own ledgers, not on the company's.
     *
     * @return array<string, mixed>
     */
    private function line(AccAccount $ledger, ChevronCustomer $customer, float $debit = 0.0, float $credit = 0.0): array
    {
        $hasParty = $ledger->party_type !== null;

        return [
            'account_id'   => $ledger->id,
            'account_code' => $ledger->code,
            'account_name' => $ledger->name,
            'debit'        => $debit,
            'credit'       => $credit,
            'party_type'   => $hasParty ? AccPartyControlHead::TYPE_CUSTOMER : null,
            'party_id'     => $hasParty ? $customer->id : null,
            'party_name'   => $hasParty ? $customer->name : null,
            'narration'    => null,
        ];
    }
}

<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Company;
use App\Observers\ChevronCustomerObserver;
use App\Services\Accounting\Sources\Chevron\JobCostTransferSource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A job's cost as accounting sees it, so the bill voucher and the Job Cost Transfer count it the same way. Expense
 * vouchers put the cost into Work in Process; bill vouchers and transfer vouchers move it to Cost of Service.
 * Receiptable and non-receiptable cost are kept apart.
 */
class JobCostService
{
    public const RECEIPTABLE = 'receiptable';

    public const NON_RECEIPTABLE = 'non_receiptable';

    /**
     * One key per job and branch, because the cost of each branch is moved on its own.
     */
    public static function key(int $jobId, int $branchId): string
    {
        return "{$jobId}-{$branchId}";
    }

    /**
     * @return array{receiptable: float, non_receiptable: float}
     */
    public static function none(): array
    {
        return [self::RECEIPTABLE => 0.0, self::NON_RECEIPTABLE => 0.0];
    }

    /**
     * The expense item rows of the jobs, every status. "in_wip" says whether the expense has a posted list voucher,
     * and "updated_at" is the later of the expense and its list vouchers.
     *
     * @param  Collection<int, int>  $jobIds
     * @return Collection<int, Collection<int, object>> keyed by job id
     */
    public function expenseRows(Collection $jobIds): Collection
    {
        $vouchers = DB::table('acc_vouchers')
            ->where('source_type', ChevronJobExpense::WIP_SOURCE)
            ->whereIn('source_id', DB::table('chevron_job_expenses')->whereIn('job_id', $jobIds)->select('id'))
            ->get(['source_id', 'status', 'updated_at'])
            ->groupBy('source_id');

        return DB::table('chevron_job_expenses as e')
            ->join('chevron_job_expense_items as i', 'i.job_expense_id', '=', 'e.id')
            ->whereIn('e.job_id', $jobIds)
            ->get(['e.id', 'e.expense_no', 'e.job_id', 'e.branch_id', 'e.status', 'e.updated_at', 'i.receiptable', 'i.approved_amount'])
            ->map(function (object $row) use ($vouchers) {
                $history = $vouchers->get($row->id) ?? collect();
                $row->in_wip = $history->contains('status', 'posted');
                $row->updated_at = max($row->updated_at, $history->max('updated_at'));

                return $row;
            })
            ->groupBy('job_id');
    }

    /**
     * The cost these rows have put into Work in Process: approved rows of expenses with a posted list voucher.
     *
     * @param  Collection<int, object>  $rows
     * @return array{receiptable: float, non_receiptable: float}
     */
    public function inWorkInProcess(Collection $rows): array
    {
        [$receiptable, $nonReceiptable] = $rows
            ->where('status', ChevronJobExpense::STATUS_APPROVED)
            ->where('in_wip', true)
            ->partition(fn (object $row) => strtolower((string) $row->receiptable) === 'yes');

        return [
            self::RECEIPTABLE     => round((float) $receiptable->sum('approved_amount'), 2),
            self::NON_RECEIPTABLE => round((float) $nonReceiptable->sum('approved_amount'), 2),
        ];
    }

    /**
     * What posted vouchers have already moved from the jobs into Cost of Service. Bill vouchers always count;
     * transfer vouchers only when asked for.
     *
     * @param  Collection<int, int>  $jobIds
     * @return Collection<string, array{receiptable: float, non_receiptable: float, vouchers: list<string>}> keyed by key()
     */
    public function moved(Collection $jobIds, bool $withTransfers): Collection
    {
        $kinds = $this->costLedgerKinds();
        if ($kinds->isEmpty()) {
            return collect();
        }

        $posted = fn () => DB::table('acc_vouchers as v')
            ->join('acc_voucher_lines as l', 'l.voucher_id', '=', 'v.id')
            ->where('v.status', 'posted')
            ->whereIn('l.account_id', $kinds->keys());
        $columns = ['v.branch_id', 'v.voucher_no', 'l.account_id', 'l.debit', 'l.credit'];

        $lines = $posted()
            ->join('chevron_bills as b', 'b.id', '=', 'v.source_id')
            ->where('v.source_type', ChevronBill::ACCOUNTING_SOURCE)
            ->whereIn('b.job_id', $jobIds)
            ->get(['b.job_id', ...$columns]);

        if ($withTransfers) {
            // A transfer voucher's source id is the job.
            $lines = $lines->concat($posted()
                ->where('v.source_type', JobCostTransferSource::KEY)
                ->whereIn('v.source_id', $jobIds)
                ->get(['v.source_id as job_id', ...$columns]));
        }

        return $lines
            ->groupBy(fn (object $line) => self::key((int) $line->job_id, (int) $line->branch_id))
            ->map(function (Collection $group) use ($kinds) {
                $amount = fn (string $kind) => round((float) $group
                    ->filter(fn (object $line) => $kinds[$line->account_id] === $kind)
                    ->sum(fn (object $line) => (float) $line->debit - (float) $line->credit), 2);

                return [
                    self::RECEIPTABLE     => $amount(self::RECEIPTABLE),
                    self::NON_RECEIPTABLE => $amount(self::NON_RECEIPTABLE),
                    'vouchers'            => $group->pluck('voucher_no')->unique()->values()->all(),
                ];
            });
    }

    /**
     * What is still in Work in Process. A negative amount means more was moved than Work in Process now holds.
     *
     * @param  array{receiptable: float, non_receiptable: float}  $inWip
     * @param  ?array{receiptable: float, non_receiptable: float}  $moved
     * @return array{receiptable: float, non_receiptable: float}
     */
    public function left(array $inWip, ?array $moved): array
    {
        $moved ??= self::none();

        return [
            self::RECEIPTABLE     => round($inWip[self::RECEIPTABLE] - $moved[self::RECEIPTABLE], 2),
            self::NON_RECEIPTABLE => round($inWip[self::NON_RECEIPTABLE] - $moved[self::NON_RECEIPTABLE], 2),
        ];
    }

    /**
     * The Cost of Service ledgers and the kind of cost each one holds: the two on the company ledger heads card, then
     * any other ledger a Job Cost Transfer rule debits.
     *
     * @return Collection<int, string> account id => kind
     */
    private function costLedgerKinds(): Collection
    {
        $companyId = Company::where('slug', ChevronCustomerObserver::COMPANY_SLUG)->value('id');

        $card = AccPartyLedger::query()
            ->where(['company_id' => $companyId, 'party_type' => AccPartyControlHead::TYPE_JOB_COST, 'party_id' => $companyId])
            ->whereIn('role', [AccPartyControlHead::ROLE_COSS_RECEIPTABLE, AccPartyControlHead::ROLE_COSS_NON_RECEIPTABLE])
            ->pluck('role', 'account_id')
            ->map(fn (string $role) => $role === AccPartyControlHead::ROLE_COSS_RECEIPTABLE ? self::RECEIPTABLE : self::NON_RECEIPTABLE);

        return $card->union(AccTransactionMapping::where('source_type', JobCostTransferSource::KEY)->pluck('component', 'debit_account_id'));
    }
}

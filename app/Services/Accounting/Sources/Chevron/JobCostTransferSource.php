<?php

namespace App\Services\Accounting\Sources\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Services\Accounting\JobCostService;
use App\Services\Accounting\Sources\AccountingSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Catch-up for job cost. The voucher posted from the bill list already moves a job's cost from Work in Process into
 * Cost of Service, so this offers only what is left: for example an expense posted after the bill, an expense of another
 * branch, or a bill posted from the Posting screen. A job is billed once one of its bills has a posted voucher. The cost
 * is put into Work in Process earlier, by the voucher posted from the job expense list, so only expenses with such a
 * posted voucher are counted and Work in Process cannot go below zero. The entry is dated by the job's first posted
 * bill, one per job and expense branch. It is keyed by job, not bill: when an earlier bill is posted later, the posted
 * transfer shows as changed instead of being posted a second time. A cancelled bill voucher or a changed, posted or
 * cancelled expense does the same.
 */
class JobCostTransferSource extends AccountingSource
{
    /** Registry key, also the source type of the posted transfer vouchers. */
    public const KEY = 'chevron.job_cost_transfer';

    public function __construct(private JobCostService $jobCosts) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'C&F Operation — Job Cost Transfer';
    }

    public function companySlug(): string
    {
        return 'chevron-lines';
    }

    public function components(): array
    {
        return [
            JobCostService::RECEIPTABLE     => ['label' => 'Receiptable cost of service'],
            JobCostService::NON_RECEIPTABLE => ['label' => 'Non-receiptable cost of service'],
        ];
    }

    public function entries(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $bills = DB::table('chevron_bills as b')
            ->whereBetween('b.bill_date', self::range($from, $to))
            ->whereNotNull('b.job_id')
            ->whereExists(fn (Builder $q) => $this->postedVoucherOf($q, 'b'))
            ->whereNotExists(fn (Builder $q) => $q->select(DB::raw(1))
                ->from('chevron_bills as earlier')
                ->whereColumn('earlier.job_id', 'b.job_id')
                ->whereExists(fn (Builder $voucher) => $this->postedVoucherOf($voucher, 'earlier'))
                ->where(fn (Builder $w) => $w->whereColumn('earlier.bill_date', '<', 'b.bill_date')
                    ->orWhere(fn (Builder $same) => $same->whereColumn('earlier.bill_date', 'b.bill_date')->whereColumn('earlier.id', '<', 'b.id'))))
            ->orderBy('b.bill_date')->orderBy('b.id')
            ->get(['b.id', 'b.bill_no', 'b.bill_date', 'b.job_id', 'b.job_no', 'b.party_name']);

        $jobIds = $bills->pluck('job_id');
        $costs = $this->jobCosts->expenseRows($jobIds);
        // Only bill vouchers: a posted transfer must keep matching its own entry.
        $moved = $this->jobCosts->moved($jobIds, withTransfers: false);
        $billed = $this->billedAt($jobIds);

        return $bills->flatMap(function ($bill) use ($costs, $moved, $billed) {
            return ($costs[$bill->job_id] ?? collect())
                ->groupBy(fn ($cost) => (int) $cost->branch_id)
                ->map(function (Collection $rows, int $branchId) use ($bill, $moved, $billed) {
                    $left = $this->jobCosts->left(
                        $this->jobCosts->inWorkInProcess($rows),
                        $moved->get(JobCostService::key((int) $bill->job_id, $branchId)),
                    );

                    $bill = clone $bill;
                    $bill->updated_at = max($billed->get($bill->job_id), $rows->max('updated_at'));

                    $entry = $this->entry($bill, "{$bill->job_id}-{$branchId}", $bill->bill_date, $bill->bill_no, $branchId ?: null,
                        null, null, $bill->party_name, "Job cost of job {$bill->job_no} — bill {$bill->bill_no}", (string) $bill->job_id);

                    return $entry
                        ->addPart(JobCostService::RECEIPTABLE, max($left[JobCostService::RECEIPTABLE], 0.0))
                        ->addPart(JobCostService::NON_RECEIPTABLE, max($left[JobCostService::NON_RECEIPTABLE], 0.0));
                })
                ->filter(fn ($entry) => $entry->parts !== [])
                ->values();
        })->values();
    }

    /**
     * Narrows a subquery to the posted voucher of the bill in the outer query.
     */
    private function postedVoucherOf(Builder $query, string $billAlias): void
    {
        $query->select(DB::raw(1))
            ->from('acc_vouchers as v')
            ->whereColumn('v.source_id', "{$billAlias}.id")
            ->where('v.source_type', ChevronBill::ACCOUNTING_SOURCE)
            ->where('v.status', 'posted');
    }

    /**
     * When each job's bill vouchers last changed. Cancelled ones count too, so cancelling or posting a bill of a job
     * marks its transfer as changed.
     *
     * @param  Collection<int, int>  $jobIds
     * @return Collection<int, string> keyed by job id
     */
    private function billedAt(Collection $jobIds): Collection
    {
        return DB::table('acc_vouchers as v')
            ->join('chevron_bills as b', 'b.id', '=', 'v.source_id')
            ->where('v.source_type', ChevronBill::ACCOUNTING_SOURCE)
            ->whereIn('b.job_id', $jobIds)
            ->groupBy('b.job_id')
            ->selectRaw('b.job_id, MAX(v.updated_at) as changed_at')
            ->pluck('changed_at', 'job_id');
    }
}

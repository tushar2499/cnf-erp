<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;

/**
 * Looks once more at the blocks that met no database bill by customer, type and number (context/plans/046, phase 8).
 * Many of them are not missing:
 *
 * 1. The statement saved the C&F bill and the Transport bill of one file as one amount. The lines of both blocks
 *    belong to that one bill.
 * 2. The bill is saved under the same number, but with another type or another customer name. The job says it is the same.
 * 3. The bill is saved under another number: same customer, same job, and the same amount to the paisa.
 *
 * Creating a bill for such a block would bill the customer twice. It reads the database and never writes.
 */
final class BillDetailSecondLook
{
    public function __construct(
        private readonly BillDetailMatcher $matcher,
        private readonly BillDetailJobFinder $jobs,
    ) {}

    /**
     * @param  list<BillDetailMatch>  $matches  Every block of the export.
     * @return list<BillDetailMatch>
     */
    public function improve(array $matches): array
    {
        if (array_filter($matches, fn (BillDetailMatch $match) => $match->status === BillDetailStatus::NoDbBill) === []) {
            return $matches;
        }

        $byFile = [];
        foreach ($matches as $position => $match) {
            $byFile[$match->block->file][] = $position;
        }

        foreach ($byFile as $positions) {
            $matches = $this->joinTransport($matches, $positions);
        }

        $open = $this->openBills($matches);
        foreach ($byFile as $positions) {
            $matches = $this->bySameNumber($matches, $positions, $open);
        }

        return $this->matcher->onePerBill($this->matcher->markDuplicates($this->bySameJobAndAmount($matches, $open)));
    }

    /**
     * The saved amount is above the lines of its own block, and the other block of the file has no bill: both blocks
     * together explain it.
     *
     * @param  list<BillDetailMatch>  $matches
     * @param  list<int>  $positions  The blocks of one file.
     * @return list<BillDetailMatch>
     */
    private function joinTransport(array $matches, array $positions): array
    {
        $bigger = array_values(array_filter($positions, fn (int $p) => $matches[$p]->status === BillDetailStatus::NetAboveFile && $matches[$p]->bill !== null));

        foreach ($bigger as $main) {
            $others = array_values(array_filter($positions, fn (int $p) => $matches[$p]->status === BillDetailStatus::NoDbBill
                && ($matches[$p]->block->type ?? '') !== ($matches[$main]->block->type ?? '')
                && (count($bigger) === 1 || $matches[$p]->block->serial === $matches[$main]->block->serial)));

            $matches = $this->join($matches, [$main, ...$others], $matches[$main]->bill);
        }

        return $matches;
    }

    /**
     * @param  list<BillDetailMatch>  $matches
     * @param  list<int>  $positions  The blocks of one file.
     * @param  list<array{bill: BillDetailBillCandidate, number: string, jobs: list<string>}>  $open
     * @return list<BillDetailMatch>
     */
    private function bySameNumber(array $matches, array $positions, array $open): array
    {
        $blocksOf = [];
        $bills = [];
        foreach ($positions as $p) {
            if ($matches[$p]->status !== BillDetailStatus::NoDbBill) {
                continue;
            }

            $keys = $this->jobKeys($matches[$p]);
            $customer = BillDetailJobFinder::normal($matches[$p]->customerName());
            $found = array_values(array_filter($open, fn (array $row) => $row['number'] === $matches[$p]->block->key()
                && (array_intersect($keys, $row['jobs']) !== [] || BillDetailJobFinder::normal($row['bill']->customer) === $customer)));

            if (count($found) === 1) {
                $blocksOf[$found[0]['bill']->id][] = $p;
                $bills[$found[0]['bill']->id] = $found[0]['bill'];
            }
        }

        foreach ($blocksOf as $id => $own) {
            foreach ($own as $p) {
                $match = $this->matcher->against($matches[$p]->block, $bills[$id]);
                if ($match->status->isReady()) {
                    $matches[$p] = $match->withStatus($match->status, $this->savedAs($bills[$id]));

                    continue 2;
                }
            }

            $matches = $this->join($matches, $own, $bills[$id]);
        }

        return $matches;
    }

    /**
     * @param  list<BillDetailMatch>  $matches
     * @param  list<array{bill: BillDetailBillCandidate, number: string, jobs: list<string>}>  $open
     * @return list<BillDetailMatch>
     */
    private function bySameJobAndAmount(array $matches, array $open): array
    {
        $taken = [];
        foreach ($matches as $match) {
            if ($match->status->isReady() && $match->bill !== null) {
                $taken[$match->bill->id] = true;
            }
        }

        foreach ($matches as $p => $match) {
            if ($match->status !== BillDetailStatus::NoDbBill) {
                continue;
            }

            $keys = $this->jobKeys($match);
            $customer = BillDetailJobFinder::normal($match->customerName());
            $due = round($match->block->linesTotal() - ($match->block->advance ?? 0.0), 2);
            $found = array_values(array_filter($open, fn (array $row) => ! isset($taken[$row['bill']->id])
                && $due > 0 && abs($row['bill']->net - $due) <= BillDetailMatcher::EXACT_TOLERANCE
                && array_intersect($keys, $row['jobs']) !== []
                && BillDetailJobFinder::normal($row['bill']->customer) === $customer));

            if (count($found) !== 1) {
                continue;
            }

            $again = $this->matcher->against($match->block, $found[0]['bill']);
            if ($again->status->isReady()) {
                $matches[$p] = $again->withStatus($again->status, $this->savedAs($found[0]['bill']));
            }
        }

        return $matches;
    }

    /**
     * The first block gets the lines of all of them, when they explain the saved amount together.
     *
     * @param  list<BillDetailMatch>  $matches
     * @param  list<int>  $positions
     * @return list<BillDetailMatch>
     */
    private function join(array $matches, array $positions, BillDetailBillCandidate $bill): array
    {
        if (count($positions) < 2) {
            return $matches;
        }

        $block = $matches[$positions[0]]->block;
        foreach (array_slice($positions, 1) as $p) {
            $block = $block->joinedWith($matches[$p]->block);
        }

        $joined = $this->matcher->against($block, $bill);
        // A saved amount still above the lines of both takes them too: the upload keeps the amount as it is.
        if (! $joined->status->isReady() && $joined->status !== BillDetailStatus::NetAboveFile) {
            return $matches;
        }

        $matches[$positions[0]] = $joined->withStatus($joined->status, 'The statement saved the C&F and the Transport bill of this file as one amount, so this bill has the lines of both.');
        foreach (array_slice($positions, 1) as $p) {
            $matches[$p] = $matches[$p]->withStatus(BillDetailStatus::InOtherBill, 'Its lines are saved in the bill '.$bill->billNo.', whose amount has this bill in it.');
        }

        return $matches;
    }

    private function savedAs(BillDetailBillCandidate $bill): string
    {
        return 'Found by its job: the database has this bill as '.$bill->billNo.' ('.$bill->billType.', '.$bill->customer.').';
    }

    /**
     * @return list<string>
     */
    private function jobKeys(BillDetailMatch $match): array
    {
        $header = $match->block->header;

        return $header === null ? [] : $this->jobs->keysOf($header->jobNo, $match->block->billNo(), $match->customerName());
    }

    /**
     * The bills of the database that no block is ready for. A bill that has lines already counts too, so the workbook
     * is the same whatever the database holds (context/plans/078).
     *
     * @param  list<BillDetailMatch>  $matches
     * @return list<array{bill: BillDetailBillCandidate, number: string, jobs: list<string>}>
     */
    private function openBills(array $matches): array
    {
        $ready = [];
        foreach ($matches as $match) {
            if ($match->status->isReady() && $match->bill !== null) {
                $ready[$match->bill->id] = true;
            }
        }

        $rows = DB::table('chevron_bills as b')
            ->leftJoin('chevron_customers as c', 'c.id', '=', 'b.customer_id')
            ->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->orderBy('b.id')
            ->get(['b.id', DB::raw('COALESCE(b.statement_bill_no, b.bill_no) as bill_no'), 'b.bill_type', 'b.net_payable', 'b.advance_amount', 'c.name as customer', 'j.job_no']);

        $open = [];
        foreach ($rows as $row) {
            if (isset($ready[$row->id]) || preg_match('#^(\d{4})/0*(\d+)#', (string) $row->bill_no, $part) !== 1) {
                continue;
            }

            $open[] = [
                'bill' => new BillDetailBillCandidate(
                    id: (int) $row->id,
                    billNo: (string) $row->bill_no,
                    billType: (string) $row->bill_type,
                    net: round((float) $row->net_payable - (float) $row->advance_amount, 2),
                    hasItems: false,
                    customer: (string) $row->customer,
                ),
                'number' => $part[1].'|'.$part[2],
                'jobs'   => $this->jobs->keysOf((string) $row->job_no, (string) $row->bill_no, (string) $row->customer),
            ];
        }

        return $open;
    }
}

<?php

namespace App\Services\Chevron\BillDetails;

/**
 * Everything one export run found, ready for the workbook writer.
 */
final readonly class BillDetailExport
{
    /**
     * @param  list<BillDetailMatch>  $matches  Every bill block read, in file order.
     * @param  list<array{key: string, example: string, head: string, category: string, head_exists: string, nearest: string, rows: int}>  $heads
     * @param  list<string>  $categories  The category names the Heads sheet offers.
     * @param  list<string>  $skippedFolders  Folders not read (WORK BIN and the like), as paths inside the root.
     * @param  list<array{file: string, error: string}>  $unreadable  Files that could not be opened.
     * @param  int  $filesRead  Spreadsheet files opened.
     * @param  list<BillDetailNewBill>  $newBills  The blocks with no database bill, judged as new bills.
     */
    public function __construct(
        public array $matches,
        public array $heads,
        public array $categories,
        public array $skippedFolders = [],
        public array $unreadable = [],
        public int $filesRead = 0,
        public array $newBills = [],
        public array $billFacts = [],
        public array $customers = [],
    ) {}

    /**
     * Blocks by status value, and the unreadable files under FILE_UNREADABLE.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->matches as $match) {
            $counts[$match->status->value] = ($counts[$match->status->value] ?? 0) + 1;
        }
        if ($this->unreadable !== []) {
            $counts[BillDetailStatus::FileUnreadable->value] = count($this->unreadable);
        }
        arsort($counts);

        return $counts;
    }

    /**
     * The blocks with no database bill, by status value on the NewBills sheet.
     *
     * @return array<string, int>
     */
    public function newBillCounts(): array
    {
        $counts = array_count_values(array_map(fn (BillDetailNewBill $bill) => $bill->status->value, $this->newBills));
        arsort($counts);

        return $counts;
    }

    /**
     * The new bills the import may create.
     *
     * @return list<BillDetailNewBill>
     */
    public function creatable(): array
    {
        return array_values(array_filter($this->newBills, fn (BillDetailNewBill $bill) => $bill->status === BillDetailStatus::NewBill));
    }

    /**
     * @return list<BillDetailMatch>
     */
    public function ready(): array
    {
        return array_values(array_filter($this->matches, fn (BillDetailMatch $match) => $match->status->isReady()));
    }

    /**
     * The matches whose lines go into the Items sheet.
     *
     * @return list<BillDetailMatch>
     */
    public function writable(): array
    {
        return array_values(array_filter($this->matches, fn (BillDetailMatch $match) => $match->status->hasLinesToWrite()));
    }
}

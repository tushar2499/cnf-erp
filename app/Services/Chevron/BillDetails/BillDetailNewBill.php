<?php

namespace App\Services\Chevron\BillDetails;

/**
 * One bill of the files that the database does not have: a row of the NewBills sheet (context/plans/046, phase 5).
 */
final readonly class BillDetailNewBill
{
    /**
     * @param  string  $billNo  The number the bill gets in the database (`2026/000700_PB` for a Transport bill whose
     *                          number the C&F bill already has).
     * @param  string  $jobNo  The ERP job number, empty when no job was found.
     * @param  string  $billDate  The date in the file, or the likely one when the file has none or a wrong one.
     */
    public function __construct(
        public BillDetailBlock $block,
        public BillDetailStatus $status,
        public string $billNo,
        public string $customer,
        public string $billType,
        public string $branch,
        public string $jobNo,
        public string $note,
        public string $billDate = '',
    ) {}

    public function header(): BillDetailHeader
    {
        return $this->block->header ?? new BillDetailHeader;
    }

    public function net(): float
    {
        return round(max($this->block->linesTotal() - ($this->block->advance ?? 0.0), 0.0), 2);
    }

    public function withStatus(BillDetailStatus $status, string $note): self
    {
        return new self($this->block, $status, $this->billNo, $this->customer, $this->billType, $this->branch, $this->jobNo, $note, $this->billDate);
    }

    public function withBillNo(string $billNo): self
    {
        return new self($this->block, $this->status, $billNo, $this->customer, $this->billType, $this->branch, $this->jobNo, $this->note, $this->billDate);
    }
}

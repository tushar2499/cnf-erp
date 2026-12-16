<?php

namespace App\Services\Chevron\BillDetails;

/**
 * What the matcher decided about one block.
 */
final readonly class BillDetailMatch
{
    public function __construct(
        public BillDetailBlock $block,
        public BillDetailStatus $status,
        public ?BillDetailBillCandidate $bill = null,
        public ?float $deduction = null,
        public string $note = '',
        public ?string $customerGuess = null,
    ) {}

    public function withStatus(BillDetailStatus $status, string $note): self
    {
        return new self($this->block, $status, $this->bill, $this->deduction, $note, $this->customerGuess);
    }

    /**
     * For a block with no database bill: the customer its folder belongs to.
     */
    public function withCustomerGuess(string $customer, string $addToNote = ''): self
    {
        return new self($this->block, $this->status, $this->bill, $this->deduction, trim($this->note.' '.$addToNote), $customer);
    }

    /**
     * The customer of the database bill, or the customer taken from the folder, or empty.
     */
    public function customerName(): string
    {
        return $this->bill?->customer ?? $this->customerGuess ?? '';
    }
}

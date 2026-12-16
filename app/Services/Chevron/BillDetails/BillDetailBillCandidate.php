<?php

namespace App\Services\Chevron\BillDetails;

/**
 * A bill already in the database that a file block may belong to.
 */
final readonly class BillDetailBillCandidate
{
    public function __construct(
        public int $id,
        public string $billNo,
        public string $billType,
        public float $net,
        public bool $hasItems,
        public string $customer,
    ) {}

    public function isTransport(): bool
    {
        return $this->billType === BillDetailBlock::TYPE_TRANSPORT;
    }
}

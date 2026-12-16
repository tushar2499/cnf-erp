<?php

namespace App\Services\Chevron\BillDetails;

/**
 * One line of a bill as written in the file: the particular and its amount.
 */
final readonly class BillDetailLine
{
    public function __construct(
        public string $particular,
        public float $amount,
    ) {}
}

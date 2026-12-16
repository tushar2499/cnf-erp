<?php

namespace App\Services\Chevron\BillDetails;

/**
 * What a bill file says above its lines, for a bill the database does not have yet (context/plans/046, phase 5).
 * A value the file does not show is an empty string. Dates are `Y-m-d`.
 */
final readonly class BillDetailHeader
{
    public function __construct(
        public string $jobNo = '',
        public string $billDate = '',
        public string $goods = '',
        public string $lcNo = '',
        public string $beNo = '',
        public string $beDate = '',
        public string $blNo = '',
        public string $invoiceNo = '',
        public string $invoiceDate = '',
    ) {}
}

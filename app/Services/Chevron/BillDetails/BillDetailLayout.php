<?php

namespace App\Services\Chevron\BillDetails;

/**
 * One bill layout the export can read: the folders inside the bill folder that use it, the customers whose bills are
 * in them, and its reader. Two customers that share one workbook form (Everest Pharmaceuticals and Everest
 * Agrogenics) are one layout with two folders, so a bill that sits in the wrong folder is still found once.
 */
final readonly class BillDetailLayout
{
    /**
     * @param  string  $code  The `bill_format` code of plan 035 (`bat`, `aristopharma`).
     * @param  list<string>  $folders  The folders inside the bill folder.
     * @param  list<string>  $customerPatterns  SQL `like` patterns of the customer names whose bills are in the folders.
     * @param  class-string<BillDetailReader>  $reader
     */
    public function __construct(
        public string $code,
        public array $folders,
        public array $customerPatterns,
        public string $reader,
    ) {}

    /**
     * The folder names for a message to the person running the export.
     */
    public function label(): string
    {
        return implode(' and ', $this->folders);
    }
}

<?php

namespace App\Enums\NasFreights;

/**
 * The line of business a NAS Freights customer belongs to. Stored as a plain string,
 * so a new type needs no migration. A new case also needs its record tables in
 * NasFreightsCustomer::recordsOfBusiness().
 */
enum CustomerBusinessTypeEnum: string
{
    case TRANSPORT = 'transport';
    case IMPORT = 'import';
    case EXPORT = 'export';

    public function label(): string
    {
        return match ($this) {
            self::TRANSPORT => 'Transport',
            self::IMPORT    => 'Import',
            self::EXPORT    => 'Export',
        };
    }
}

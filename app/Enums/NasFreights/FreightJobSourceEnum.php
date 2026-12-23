<?php

namespace App\Enums\NasFreights;

/**
 * Where a freight booking job comes from (plan 058). Stored as a plain string.
 * The meaning of CFQ is not confirmed yet: it is treated as a job typed by hand, with no RFQ.
 */
enum FreightJobSourceEnum: string
{
    case RFQ = 'rfq';
    case CFQ = 'cfq';

    public function label(): string
    {
        return match ($this) {
            self::RFQ => 'RFQ Booking Job',
            self::CFQ => 'CFQ Booking Job',
        };
    }
}

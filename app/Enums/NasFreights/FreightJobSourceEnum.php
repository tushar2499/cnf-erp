<?php

namespace App\Enums\NasFreights;

/**
 * Where a freight booking job comes from (plan 058). Stored as a plain string.
 * CFR is a job typed by hand, with no RFQ.
 */
enum FreightJobSourceEnum: string
{
    case RFQ = 'rfq';
    case CFR = 'cfr';

    public function label(): string
    {
        return match ($this) {
            self::RFQ => 'RFQ Booking Job',
            self::CFR => 'CFR Booking Job',
        };
    }
}

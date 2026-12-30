<?php

namespace App\Enums\NasFreights;

/** Status of one van of a transport booking (plan 130). Only an Active van can be billed. */
enum BookingItemStatusEnum: string
{
    case Active = 'Active';
    case Rejected = 'Rejected';
    case Refunded = 'Refunded';

    /** @return list<string> */
    public static function blockedValues(): array
    {
        return [self::Rejected->value, self::Refunded->value];
    }
}

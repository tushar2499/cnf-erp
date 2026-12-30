<?php

namespace App\Enums\Activity;

enum BookingActivityEnum: string
{
    case CREATE = 'Created booking';
    case UPDATE = 'Updated booking';
    case DELETE = 'Deleted booking';
    case CONFIRM = 'Confirmed booking';
    case REJECT = 'Rejected booking';
    case REJECT_VAN = 'Rejected cover van of booking';
    case REFUND_VAN = 'Refunded cover van of booking';
    case RESTORE_VAN = 'Restored cover van of booking';
    case CORRECT_VAN = 'Corrected billed cover van of booking';
}

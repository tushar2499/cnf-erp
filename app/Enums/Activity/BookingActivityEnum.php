<?php

namespace App\Enums\Activity;

enum BookingActivityEnum: string
{
    case CREATE = 'Created booking';
    case UPDATE = 'Updated booking';
    case DELETE = 'Deleted booking';
    case CONFIRM = 'Confirmed booking';
    case REJECT = 'Rejected booking';
}

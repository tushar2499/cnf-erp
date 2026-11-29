<?php

namespace App\Enums\Activity;

enum BookingExpenseActivityEnum: string
{
    case CREATE = 'Created booking expense';
    case UPDATE = 'Updated booking expense';
    case DELETE = 'Deleted booking expense';
}

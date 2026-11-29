<?php

namespace App\Enums\Activity;

enum MoneyReceiptActivityEnum: string
{
    case CREATE = 'Created money receipt';
    case UPDATE = 'Updated money receipt';
    case DELETE = 'Deleted money receipt';
}

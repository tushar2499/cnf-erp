<?php

namespace App\Enums\Activity;

enum ExpenseHeadActivityEnum: string
{
    case CREATE = 'Created expense head';
    case UPDATE = 'Updated expense head';
    case DELETE = 'Deleted expense head';
    case EMPLOYEES = 'Changed expense head employees';
}

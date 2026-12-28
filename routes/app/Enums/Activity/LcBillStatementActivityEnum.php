<?php

namespace App\Enums\Activity;

enum LcBillStatementActivityEnum: string
{
    case CREATE = 'Created LC bill statement';
    case UPDATE = 'Updated LC bill statement';
    case DELETE = 'Deleted LC bill statement';
    case CONFIRM = 'Confirmed LC bill statement';
}

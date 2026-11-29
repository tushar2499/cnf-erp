<?php

namespace App\Enums\Activity;

enum BillActivityEnum: string
{
    case CREATE = 'Created bill';
    case UPDATE = 'Updated bill';
    case DELETE = 'Deleted bill';
    case CONFIRM = 'Confirmed bill';
}

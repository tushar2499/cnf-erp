<?php

namespace App\Enums\Activity;

enum JobExpenseActivityEnum: string
{
    case CREATE = 'Created job expense';
    case UPDATE = 'Updated job expense';
    case DELETE = 'Deleted job expense';
    case APPROVE = 'Approved job expense';
}

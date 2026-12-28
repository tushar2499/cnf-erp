<?php

namespace App\Enums\Activity;

enum LcExpenseActivityEnum: string
{
    case CREATE = 'Created LC expense';
    case UPDATE = 'Updated LC expense';
    case DELETE = 'Deleted LC expense';
}

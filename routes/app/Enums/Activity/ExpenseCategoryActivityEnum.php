<?php

namespace App\Enums\Activity;

enum ExpenseCategoryActivityEnum: string
{
    case CREATE = 'Created expense category';
    case UPDATE = 'Updated expense category';
    case DELETE = 'Deleted expense category';
}

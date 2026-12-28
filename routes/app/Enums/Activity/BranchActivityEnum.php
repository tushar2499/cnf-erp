<?php

namespace App\Enums\Activity;

enum BranchActivityEnum: string
{
    case CREATE = 'Created branch';
    case UPDATE = 'Updated branch';
    case DELETE = 'Deleted branch';
}

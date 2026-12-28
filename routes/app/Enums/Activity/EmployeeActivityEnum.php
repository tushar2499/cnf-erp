<?php

namespace App\Enums\Activity;

enum EmployeeActivityEnum: string
{
    case CREATE = 'Created employee';
    case UPDATE = 'Updated employee';
    case DELETE = 'Deleted employee';
    case BRANCH_ACCESS = 'Changed branch access';
}

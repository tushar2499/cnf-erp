<?php

namespace App\Enums\Activity;

enum UserActivityEnum: string
{
    case CREATE = 'Created user';
    case UPDATE = 'Updated user';
    case DELETE = 'Deleted user';
}

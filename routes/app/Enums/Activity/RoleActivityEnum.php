<?php

namespace App\Enums\Activity;

enum RoleActivityEnum: string
{
    case CREATE = 'Created role';
    case UPDATE = 'Updated role';
    case DELETE = 'Deleted role';
}

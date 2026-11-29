<?php

namespace App\Enums\Activity;

enum AccountActivityEnum: string
{
    case CREATE = 'Created account';
    case UPDATE = 'Updated account';
    case DELETE = 'Deleted account';
}

<?php

namespace App\Enums\Activity;

enum ItemActivityEnum: string
{
    case CREATE = 'Created item';
    case UPDATE = 'Updated item';
    case DELETE = 'Deleted item';
}

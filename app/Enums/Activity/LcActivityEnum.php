<?php

namespace App\Enums\Activity;

enum LcActivityEnum: string
{
    case CREATE = 'Created LC';
    case UPDATE = 'Updated LC';
    case DELETE = 'Deleted LC';
}

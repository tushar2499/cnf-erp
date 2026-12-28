<?php

namespace App\Enums\Activity;

enum JobActivityEnum: string
{
    case CREATE = 'Created job';
    case UPDATE = 'Updated job';
    case DELETE = 'Deleted job';
}

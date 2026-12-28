<?php

namespace App\Enums\Activity;

enum JobTypeActivityEnum: string
{
    case CREATE = 'Created job type';
    case UPDATE = 'Updated job type';
    case DELETE = 'Deleted job type';
}

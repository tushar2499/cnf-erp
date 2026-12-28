<?php

namespace App\Enums\Activity;

enum PackageTypeActivityEnum: string
{
    case CREATE = 'Created package type';
    case UPDATE = 'Updated package type';
    case DELETE = 'Deleted package type';
}

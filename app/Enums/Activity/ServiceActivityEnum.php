<?php

namespace App\Enums\Activity;

enum ServiceActivityEnum: string
{
    case CREATE = 'Created service';
    case UPDATE = 'Updated service';
    case DELETE = 'Deleted service';
}

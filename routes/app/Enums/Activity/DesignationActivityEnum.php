<?php

namespace App\Enums\Activity;

enum DesignationActivityEnum: string
{
    case CREATE = 'Created designation';
    case UPDATE = 'Updated designation';
    case DELETE = 'Deleted designation';
}

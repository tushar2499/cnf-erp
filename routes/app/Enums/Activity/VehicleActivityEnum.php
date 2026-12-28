<?php

namespace App\Enums\Activity;

enum VehicleActivityEnum: string
{
    case CREATE = 'Created vehicle';
    case UPDATE = 'Updated vehicle';
    case DELETE = 'Deleted vehicle';
}

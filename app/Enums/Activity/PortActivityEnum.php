<?php

namespace App\Enums\Activity;

enum PortActivityEnum: string
{
    case CREATE = 'Created port';
    case UPDATE = 'Updated port';
    case DELETE = 'Deleted port';
}

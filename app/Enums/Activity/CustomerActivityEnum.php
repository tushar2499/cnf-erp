<?php

namespace App\Enums\Activity;

enum CustomerActivityEnum: string
{
    case CREATE = 'Created customer';
    case UPDATE = 'Updated customer';
    case DELETE = 'Deleted customer';
}

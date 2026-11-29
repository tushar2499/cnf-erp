<?php

namespace App\Enums\Activity;

enum DeliveryActivityEnum: string
{
    case CREATE = 'Created delivery';
    case UPDATE = 'Updated delivery';
    case DELIVER = 'Marked as delivered';
    case DISPATCH = 'Marked as dispatched';
}

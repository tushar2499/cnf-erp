<?php

namespace App\Enums\Activity;

enum ShipmentActivityEnum: string
{
    case CREATE = 'Created shipment';
    case UPDATE = 'Updated shipment';
    case DELETE = 'Deleted shipment';
}

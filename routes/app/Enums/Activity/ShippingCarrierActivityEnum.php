<?php

namespace App\Enums\Activity;

enum ShippingCarrierActivityEnum: string
{
    case CREATE = 'Created shipping carrier';
    case UPDATE = 'Updated shipping carrier';
    case DELETE = 'Deleted shipping carrier';
}

<?php

namespace App\Enums\Activity;

enum MoneyRefundActivityEnum: string
{
    case CREATE = 'Created money refund';
    case UPDATE = 'Updated money refund';
    case DELETE = 'Deleted money refund';
}

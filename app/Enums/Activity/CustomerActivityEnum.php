<?php

namespace App\Enums\Activity;

enum CustomerActivityEnum: string
{
    case CREATE = 'Created customer';
    case UPDATE = 'Updated customer';
    case BILL_RULES = 'Updated bill rules';
    case DELETE = 'Deleted customer';
}

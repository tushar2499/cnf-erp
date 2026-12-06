<?php

namespace App\Enums\Activity;

enum CustomerActivityEnum: string
{
    case CREATE = 'Created customer';
    case UPDATE = 'Updated customer';
    case BILL_RULES = 'Updated bill rules';
    case COMMISSION_RULES = 'Updated commission rules';
    case HEAD_AMOUNTS = 'Updated fixed charge amounts';
    case DELETE = 'Deleted customer';
}

<?php

namespace App\Enums\Activity;

enum PaymentOrderActivityEnum: string
{
    case CREATE = 'Created payment order';
    case UPDATE = 'Updated payment order';
    case DELETE = 'Deleted payment order';
    case CONFIRM = 'Confirmed payment order';
}

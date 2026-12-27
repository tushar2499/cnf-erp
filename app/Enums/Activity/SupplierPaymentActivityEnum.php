<?php

namespace App\Enums\Activity;

enum SupplierPaymentActivityEnum: string
{
    case CREATE = 'Created supplier payment';
    case UPDATE = 'Updated supplier payment';
    case DELETE = 'Deleted supplier payment';
}

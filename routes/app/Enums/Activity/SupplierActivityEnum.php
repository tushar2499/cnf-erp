<?php

namespace App\Enums\Activity;

enum SupplierActivityEnum: string
{
    case CREATE = 'Created supplier';
    case UPDATE = 'Updated supplier';
    case DELETE = 'Deleted supplier';
}

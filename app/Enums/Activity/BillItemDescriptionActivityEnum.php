<?php

namespace App\Enums\Activity;

enum BillItemDescriptionActivityEnum: string
{
    case CREATE = 'Created bill item description';
    case UPDATE = 'Updated bill item description';
    case DELETE = 'Deleted bill item description';
}

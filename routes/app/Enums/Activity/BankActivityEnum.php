<?php

namespace App\Enums\Activity;

enum BankActivityEnum: string
{
    case CREATE = 'Created bank';
    case UPDATE = 'Updated bank';
    case DELETE = 'Deleted bank';
}

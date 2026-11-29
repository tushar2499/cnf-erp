<?php

namespace App\Enums\Activity;

enum TransportCompanyActivityEnum: string
{
    case CREATE = 'Created transport company';
    case UPDATE = 'Updated transport company';
    case DELETE = 'Deleted transport company';
}

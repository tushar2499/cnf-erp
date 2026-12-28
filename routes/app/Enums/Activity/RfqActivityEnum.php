<?php

namespace App\Enums\Activity;

enum RfqActivityEnum: string
{
    case CREATE = 'Created RFQ';
    case UPDATE = 'Updated RFQ';
    case DELETE = 'Deleted RFQ';
    case STATUS_CHANGE = 'Changed RFQ status';
    case CONVERT = 'Converted RFQ';
}

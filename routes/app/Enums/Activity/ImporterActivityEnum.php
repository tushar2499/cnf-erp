<?php

namespace App\Enums\Activity;

enum ImporterActivityEnum: string
{
    case CREATE = 'Created importer';
    case UPDATE = 'Updated importer';
    case DELETE = 'Deleted importer';
}

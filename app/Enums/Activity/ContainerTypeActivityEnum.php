<?php

namespace App\Enums\Activity;

enum ContainerTypeActivityEnum: string
{
    case CREATE = 'Created container type';
    case UPDATE = 'Updated container type';
    case DELETE = 'Deleted container type';
}

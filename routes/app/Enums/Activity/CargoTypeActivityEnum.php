<?php

namespace App\Enums\Activity;

/** Container types and package types of the Chevron job form. */
enum CargoTypeActivityEnum: string
{
    case CREATE = 'Created';
    case UPDATE = 'Updated';
    case DELETE = 'Deleted';
}

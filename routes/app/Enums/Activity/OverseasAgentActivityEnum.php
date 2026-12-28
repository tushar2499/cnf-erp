<?php

namespace App\Enums\Activity;

enum OverseasAgentActivityEnum: string
{
    case CREATE = 'Created overseas agent';
    case UPDATE = 'Updated overseas agent';
    case DELETE = 'Deleted overseas agent';
}

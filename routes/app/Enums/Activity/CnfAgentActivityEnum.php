<?php

namespace App\Enums\Activity;

enum CnfAgentActivityEnum: string
{
    case CREATE = 'Created CNF agent';
    case UPDATE = 'Updated CNF agent';
    case DELETE = 'Deleted CNF agent';
}

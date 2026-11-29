<?php

namespace App\Enums\Activity;

enum ProfileActivityEnum: string
{
    case UPDATE = 'Updated profile';
    case PASSWORD_CHANGE = 'Changed password';
}

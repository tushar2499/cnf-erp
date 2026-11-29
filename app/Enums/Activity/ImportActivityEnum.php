<?php

namespace App\Enums\Activity;

enum ImportActivityEnum: string
{
    case IMPORT = 'Imported';
    case DELETE = 'Removed existing records before import';
}

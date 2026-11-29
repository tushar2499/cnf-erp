<?php

namespace App\Enums\Activity;

enum PsiCompanyActivityEnum: string
{
    case CREATE = 'Created PSI company';
    case UPDATE = 'Updated PSI company';
    case DELETE = 'Deleted PSI company';
}

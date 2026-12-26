<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Shared\FundController;
use App\Models\Accounting\AccFund;

class AccountController extends FundController
{
    public const COMPANY_SLUG = 'chevron-lines';

    protected function label(AccFund $fund): string
    {
        return (string) $fund->account_name;
    }
}

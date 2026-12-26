<?php

namespace App\Http\Controllers\NasTrading;

use App\Http\Controllers\Shared\FundController;
use App\Models\Accounting\AccFund;

class BankController extends FundController
{
    public const COMPANY_SLUG = 'nas-trading';

    protected function label(AccFund $fund): string
    {
        return (string) $fund->bank_name;
    }
}

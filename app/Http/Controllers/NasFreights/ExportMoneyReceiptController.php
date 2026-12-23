<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\NasFreights\FreightReceiptDirectionEnum;

class ExportMoneyReceiptController extends FreightMoneyReceiptController
{
    protected function direction(): FreightReceiptDirectionEnum
    {
        return FreightReceiptDirectionEnum::EXPORT;
    }
}

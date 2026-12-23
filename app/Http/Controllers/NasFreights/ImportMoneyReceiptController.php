<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\NasFreights\FreightReceiptDirectionEnum;

class ImportMoneyReceiptController extends FreightMoneyReceiptController
{
    protected function direction(): FreightReceiptDirectionEnum
    {
        return FreightReceiptDirectionEnum::IMPORT;
    }
}

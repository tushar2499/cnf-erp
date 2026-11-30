<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingImporter extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_importers';

    protected $fillable = [
        'name', 'bin_no', 'address', 'status',
    ];
}

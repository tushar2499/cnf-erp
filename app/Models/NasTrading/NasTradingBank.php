<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingBank extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_banks';

    protected $fillable = [
        'name', 'branch', 'swift_code', 'account_no', 'status',
    ];
}

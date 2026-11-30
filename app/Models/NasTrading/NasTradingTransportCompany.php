<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingTransportCompany extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_transport_companies';

    protected $fillable = [
        'name', 'phone', 'address', 'status',
    ];
}

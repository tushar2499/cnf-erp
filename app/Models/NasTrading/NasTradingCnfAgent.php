<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingCnfAgent extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_cnf_agents';

    protected $fillable = [
        'name', 'phone', 'address', 'status',
    ];
}

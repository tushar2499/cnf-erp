<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingPsiCompany extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_psi_companies';

    protected $fillable = [
        'name', 'country', 'status',
    ];
}

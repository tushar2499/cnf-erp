<?php

namespace App\Models\NasTrading;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasTradingDesignation extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_trading_designations';

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees()
    {
        return $this->hasMany(NasTradingEmployee::class, 'designation_id');
    }
}

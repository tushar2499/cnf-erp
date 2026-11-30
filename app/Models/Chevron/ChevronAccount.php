<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class ChevronAccount extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'account_no', 'account_name', 'bank_name', 'branch_name', 'account_type', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function accountTypes(): array
    {
        return ['Bank', 'Cash', 'Mobile Banking', 'Others'];
    }
}

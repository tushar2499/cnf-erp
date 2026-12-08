<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class ChevronBranch extends Model
{
    use HasAuditUsers;

    protected $fillable = ['name', 'code', 'address', 'phone', 'is_active', 'is_main'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_main' => 'boolean'];
    }

    /**
     * The main branch may put a job expense or a bill on a job of any branch. At most one branch is main.
     */
    public static function isMain(int $branchId): bool
    {
        return static::whereKey($branchId)->where('is_main', true)->exists();
    }
}

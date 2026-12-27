<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class ChevronBranch extends Model
{
    use HasAuditUsers;

    protected $fillable = ['name', 'code', 'address', 'phone', 'is_active', 'is_main', 'transport_job_prefix', 'transport_bill_prefix'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_main' => 'boolean'];
    }

    /**
     * The 2-digit start of the transport job or bill serial of a branch (context/plans/080), else 20. The model is
     * read whole, so a table without the columns gives 20 too.
     *
     * @param  'job_prefix'|'bill_prefix'  $column
     */
    public static function transportPrefix(int $branchId, string $column): string
    {
        return static::find($branchId)?->getAttribute('transport_'.$column) ?: ChevronJobTypeSeries::TRANSPORT_PREFIX;
    }

    /**
     * The main branch may put a job expense or a bill on a job of any branch. At most one branch is main.
     */
    public static function isMain(int $branchId): bool
    {
        return static::whereKey($branchId)->where('is_main', true)->exists();
    }
}

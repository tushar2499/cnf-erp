<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The 2-digit start of the job and bill serial of a job type in a branch (context/plans/070). A pair without a row has
 * 00. Transport jobs and their bills do not follow these rules: their prefix is on the branch, 20 by default
 * (context/plans/080).
 *
 * A serial is the prefix and a running number of at least 4 digits, so the first two digits are always the prefix:
 * after 109999 comes 1010000.
 */
class ChevronJobTypeSeries extends Model
{
    use HasAuditUsers;

    public const DEFAULT_PREFIX = '00';

    public const TRANSPORT_PREFIX = '20';

    protected $table = 'chevron_job_type_series';

    protected $fillable = ['job_type_id', 'branch_id', 'job_prefix', 'bill_prefix'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    /**
     * @param  'job_prefix'|'bill_prefix'  $column
     */
    public static function prefixFor(?int $jobTypeId, int $branchId, string $column): string
    {
        $prefix = $jobTypeId === null ? null : static::where('job_type_id', $jobTypeId)->where('branch_id', $branchId)->value($column);

        return $prefix ?? self::DEFAULT_PREFIX;
    }

    public static function serial(string $prefix, int $running): string
    {
        return $prefix.str_pad((string) $running, 4, '0', STR_PAD_LEFT);
    }

    /**
     * The running number of a serial of this prefix, else null. A serial under 6 digits is from before the prefixes
     * and counts as 00.
     */
    public static function running(string $serial, string $prefix): ?int
    {
        if (strlen($serial) < 6) {
            return $prefix === self::DEFAULT_PREFIX ? (int) $serial : null;
        }

        return str_starts_with($serial, $prefix) ? (int) substr($serial, 2) : null;
    }
}

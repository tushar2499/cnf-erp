<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A job number that was replaced (context/plans/072). An upload that still has it reaches the renamed job, and the
 * automatic numbering passes over it. A user may give it to another job; its row is then removed.
 */
class ChevronJobNumberChange extends Model
{
    use HasAuditUsers;

    protected $fillable = ['job_id', 'old_job_no'];

    /**
     * The number today of the job that had $jobNo, or $jobNo itself when it is not an old number.
     */
    public static function current(string $jobNo): string
    {
        $numbers = once(fn (): array => static::oldNumbers()
            ->mapWithKeys(fn (self $change) => [self::key($change->old_job_no) => $change->job_no])
            ->all());

        if (isset($numbers[self::key($jobNo)])) {
            return $numbers[self::key($jobNo)];
        }

        // A partial job the ERP does not have yet, named after a number its parent had.
        if (preg_match('/^(.+?)(_PJ\d*)$/i', trim($jobNo), $part) === 1 && isset($numbers[self::key($part[1])])) {
            return $numbers[self::key($part[1])].strtoupper($part[2]);
        }

        return $jobNo;
    }

    /**
     * The old numbers no job has now, each with the job it belongs to: old_job_no, job_id and job_no.
     *
     * @return Collection<int, self>
     */
    public static function oldNumbers(): Collection
    {
        return static::query()
            ->join('chevron_jobs as j', 'j.id', '=', 'chevron_job_number_changes.job_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('chevron_jobs as live')
                ->whereColumn('live.job_no', 'chevron_job_number_changes.old_job_no'))
            ->orderBy('chevron_job_number_changes.id')
            ->get(['chevron_job_number_changes.old_job_no', 'chevron_job_number_changes.job_id', 'j.job_no']);
    }

    /**
     * The old numbers starting with $start, as keys.
     *
     * @return array<string, true>
     */
    public static function reserved(string $start): array
    {
        return static::query()
            ->where('old_job_no', 'like', $start.'%')
            ->pluck('old_job_no')
            ->mapWithKeys(fn (string $jobNo) => [self::key($jobNo) => true])
            ->all();
    }

    /**
     * How two job numbers are compared: case and spaces do not count.
     */
    public static function key(string $jobNo): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $jobNo));
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The job prefixes the job numbers already have (context/plans/070), so that no series restarts. Bill prefixes
     * stay 00.
     */
    public function up(): void
    {
        $branches = DB::table('chevron_branches')->pluck('code', 'id');

        foreach (DB::table('chevron_job_types')->pluck('code', 'id') as $typeId => $typeCode) {
            foreach ($branches as $branchId => $branchCode) {
                $prefix = $this->commonStart("CF_{$typeCode}{$branchCode}-");

                if ($prefix !== null) {
                    DB::table('chevron_job_type_series')->insertOrIgnore([
                        'job_type_id' => $typeId,
                        'branch_id'   => $branchId,
                        'job_prefix'  => $prefix,
                        'bill_prefix' => '00',
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('chevron_job_type_series')->delete();
    }

    /**
     * The most common first two digits of the 6-digit serials in the latest year that has jobs. The most common, not
     * the highest, so that a few stray jobs do not count.
     */
    private function commonStart(string $series): ?string
    {
        $pattern = '/^'.preg_quote($series, '/').'(\d{4})-(\d{2})\d{4}(?!\d)/i';
        $starts = [];

        // The "_" of the LIKE pattern matches any character; the regular expression is exact.
        foreach (DB::table('chevron_jobs')->whereNull('parent_job_id')->where('job_no', 'like', $series.'%')->pluck('job_no') as $jobNo) {
            if (preg_match($pattern, $jobNo, $part) === 1) {
                $starts[$part[1]][] = $part[2];
            }
        }

        if ($starts === []) {
            return null;
        }

        krsort($starts);
        $counts = array_count_values(reset($starts));
        arsort($counts);

        return str_pad((string) array_key_first($counts), 2, '0', STR_PAD_LEFT);
    }
};

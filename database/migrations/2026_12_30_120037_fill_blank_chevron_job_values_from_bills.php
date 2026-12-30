<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bill reads these values from its job (context/plans/131). The uploads wrote many of them on the bill only, so a
 * job with a blank field takes the value of its C&F bill first, else of its oldest bill that has one. A filled job
 * field is never changed. A partial job does not repeat what its main job already gives. Every filled field is noted
 * in chevron_fix_131 for the rollback.
 */
return new class extends Migration
{
    private const SAVED = 'chevron_fix_131';

    /** Bill column => [job column, kind of value] */
    private const VALUES = [
        'delivery_date'     => ['delivery_date', 'date'],
        'goods_description' => ['goods_name', 'text'],
        'mate_code'         => ['mate_code', 'text'],
        'po_no'             => ['po_no', 'text'],
        'quantity'          => ['pack_quantity', 'number'],
        'gross_weight'      => ['gross_weight', 'number'],
        'lc_no'             => ['lc_no', 'text'],
        'lc_ref'            => ['lca_no', 'text'],
        'be_no'             => ['be_no', 'text'],
        'be_date'           => ['be_date', 'date'],
        'invoice_no'        => ['invoice_no', 'text'],
        'invoice_ref'       => ['hbi_hawb_no', 'text'],
        'invoice_date'      => ['invoice_date', 'date'],
        'bl_no'             => ['bl_no', 'text'],
        'bl_ref'            => ['mbl_mawb_no', 'text'],
        'bl_date'           => ['bl_date', 'date'],
        'assessable_value'  => ['assessable_value', 'number'],
        'invoice_value_bdt' => ['invoice_value_2', 'number'],
        'invoice_value'     => ['invoice_value_1', 'number'],
        'currency_type'     => ['currency_type', 'text'],
        'currency_rate'     => ['currency_rate', 'number'],
    ];

    /** A quantity and a weight go with their unit: bill column => [unit on the bill, unit on the job] */
    private const UNITS = [
        'quantity'     => ['quantity_unit', 'pack_unit'],
        'gross_weight' => ['gross_weight_unit', 'gross_weight_unit'],
    ];

    /** A partial job with one of these numbers does not read the other from its main job (context/plans/094). */
    private const STAND_INS = ['bl_no' => 'mbl_mawb_no', 'mbl_mawb_no' => 'bl_no'];

    public function up(): void
    {
        if (! Schema::hasColumn('chevron_bills', 'goods_description')) {
            return;
        }

        DB::transaction(function (): void {
            $jobs = DB::table('chevron_jobs')
                ->get(['id', 'parent_job_id', ...array_column(self::VALUES, 0), ...array_column(self::UNITS, 1)])
                ->keyBy('id');
            $billsOfJob = DB::table('chevron_bills')
                ->whereIn('job_id', $jobs->keys())
                ->orderByRaw("CASE WHEN bill_type = 'C&F' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->get(['job_id', ...array_keys(self::VALUES), ...array_column(self::UNITS, 0)])
                ->groupBy('job_id');
            $saved = [];

            // Main jobs first: a partial job is compared with what its main job holds after the fill.
            foreach ($billsOfJob->sortBy(fn (Collection $bills, int $jobId) => $jobs[$jobId]->parent_job_id === null ? 0 : 1) as $jobId => $bills) {
                $job = $jobs[$jobId];
                $filled = $this->blanksOf($job, $bills, $jobs->get($job->parent_job_id));

                if ($filled === []) {
                    continue;
                }

                $saved[] = [
                    'kind'      => 'job',
                    'record_id' => $job->id,
                    'payload'   => json_encode(['old' => Arr::only((array) $job, array_keys($filled)), 'new' => $filled], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ];
                DB::table('chevron_jobs')->where('id', $job->id)->update($filled);

                foreach ($filled as $column => $value) {
                    $job->{$column} = $value;
                }
            }

            foreach (array_chunk($saved, 500) as $rows) {
                DB::table(self::SAVED)->insert($rows);
            }
        });
    }

    /** Gives a filled field its old value back, unless it was changed since. */
    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table(self::SAVED)->where('kind', 'job')->get() as $row) {
                ['old' => $old, 'new' => $new] = json_decode($row->payload, true);
                $job = (array) DB::table('chevron_jobs')->where('id', $row->record_id)->first(array_keys($new));
                $undo = array_filter($old, fn (string $column): bool => $job !== [] && (string) $job[$column] === (string) $new[$column], ARRAY_FILTER_USE_KEY);

                if ($undo !== []) {
                    DB::table('chevron_jobs')->where('id', $row->record_id)->update($undo);
                }
            }

            DB::table(self::SAVED)->where('kind', 'job')->delete();
        });
    }

    /**
     * @param  Collection<int, object>  $bills
     * @return array<string, mixed> what the job takes from its bills, by job column
     */
    private function blanksOf(object $job, Collection $bills, ?object $parent): array
    {
        $filled = [];

        foreach (self::VALUES as $billColumn => [$jobColumn, $kind]) {
            if ($this->hasValue($jobColumn, $kind, $job->{$jobColumn})) {
                continue;
            }

            $bill = $bills->first(fn (object $bill): bool => $this->hasValue($jobColumn, $kind, $bill->{$billColumn}));

            if (! $bill || ($parent && $this->parentGives($job, $parent, $jobColumn, $kind, $bill->{$billColumn}))) {
                continue;
            }

            $filled[$jobColumn] = $bill->{$billColumn};

            if (isset(self::UNITS[$billColumn])) {
                [$billUnit, $jobUnit] = self::UNITS[$billColumn];
                $filled[$jobUnit] = $bill->{$billUnit};
            }
        }

        return $filled;
    }

    /** Whether the bill of a partial job reads the same value from the main job, so the partial job stays blank. */
    private function parentGives(object $job, object $parent, string $jobColumn, string $kind, mixed $value): bool
    {
        $isBlank = $kind === 'number' ? (float) $job->{$jobColumn} <= 0 : blank($job->{$jobColumn});
        $standIn = self::STAND_INS[$jobColumn] ?? null;

        if (! $isBlank || ($standIn && filled($job->{$standIn}))) {
            return false;
        }

        return match ($kind) {
            'number' => (float) $parent->{$jobColumn} === (float) $value,
            'date'   => substr((string) $parent->{$jobColumn}, 0, 10) === substr((string) $value, 0, 10),
            default  => mb_strtoupper(trim((string) $parent->{$jobColumn})) === mb_strtoupper(trim((string) $value)),
        };
    }

    /** A text of only zeros and dashes says nothing, and a B/E No without a digit is only its prefix "C-". */
    private function hasValue(string $jobColumn, string $kind, mixed $value): bool
    {
        return match ($kind) {
            'number' => (float) $value > 0,
            'date'   => filled($value),
            default  => preg_match($jobColumn === 'be_no' ? '/[1-9]/' : '/[^0\s.\-]/u', (string) $value) === 1,
        };
    }
};

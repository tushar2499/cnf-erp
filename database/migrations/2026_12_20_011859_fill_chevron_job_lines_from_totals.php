<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Line table => the job columns that one line of it holds. */
    private const LINES = [
        'chevron_job_packings'          => ['pack_quantity', 'gross_weight', 'net_weight'],
        'chevron_job_assessable_values' => ['assessable_value'],
    ];

    /**
     * Gives every job its lines from the totals it already holds (context/plans/049): one packing line for the pack
     * quantity and weights, and one assessable value line. A job with no value gets none, and a job that has lines
     * is left alone, so running this again changes nothing. chevron_jobs is only read.
     */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::LINES as $table => $columns) {
                $copied = [...$columns, 'created_at', 'updated_at'];

                DB::table($table)->insertUsing(
                    ['job_id', ...$copied],
                    DB::table('chevron_jobs as job')
                        ->leftJoin($table.' as line', 'line.job_id', '=', 'job.id')
                        ->whereNull('line.id')
                        ->where(function ($query) use ($columns) {
                            foreach ($columns as $column) {
                                $query->orWhereNotNull('job.'.$column);
                            }
                        })
                        ->orderBy('job.id')
                        ->select(['job.id', ...array_map(fn (string $column) => 'job.'.$column, $copied)])
                );
            }
        });
    }

    /**
     * Cannot be undone on its own: a copied line cannot be told from a typed one. Rolling back the table
     * migration removes both tables, and the job totals stay.
     */
    public function down(): void {}
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Gives a job that already has a container number or count one container line (context/plans/091). The
     * quantity is filled only when the saved count is a plain number. A job with lines is left alone, so
     * running this again changes nothing. chevron_jobs is only read.
     */
    public function up(): void
    {
        DB::table('chevron_jobs as job')
            ->leftJoin('chevron_job_cargo_lines as line', 'line.job_id', '=', 'job.id')
            ->whereNull('line.id')
            ->where(function ($query) {
                $query->where('job.container_no', '<>', '')->orWhere('job.no_of_container', '<>', '');
            })
            ->select(['job.id', 'job.container_no', 'job.no_of_container', 'job.created_at', 'job.updated_at'])
            ->chunkById(500, function ($jobs) {
                DB::table('chevron_job_cargo_lines')->insert($jobs->map(fn (object $job) => [
                    'job_id'       => $job->id,
                    'load_type'    => 'container',
                    'quantity'     => preg_match('/^[1-9]\d{0,8}$/', (string) $job->no_of_container) ? (int) $job->no_of_container : null,
                    'container_no' => $job->container_no === '' ? null : $job->container_no,
                    'created_at'   => $job->created_at,
                    'updated_at'   => $job->updated_at,
                ])->all());
            }, 'job.id', 'id');
    }

    /** Cannot be undone on its own: a copied line cannot be told from a typed one. */
    public function down(): void {}
};

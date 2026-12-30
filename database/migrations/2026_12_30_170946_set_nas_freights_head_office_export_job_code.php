<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Head Office branch (code DK) writes DHK in its export Booking/Job numbers.
     */
    public function up(): void
    {
        DB::table('nas_freights_branches')
            ->where('code', 'DK')
            ->whereNull('export_job_code')
            ->update(['export_job_code' => 'DHK']);
    }

    public function down(): void
    {
        DB::table('nas_freights_branches')
            ->where('code', 'DK')
            ->where('export_job_code', 'DHK')
            ->update(['export_job_code' => null]);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Existing branches get the number the import debit note printed until now.
 * There is no down(): the columns are dropped by the migration that added them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('nas_freights_branches')->update([
            'sea_license_no'  => '0683/2026',
            'air_license_no'  => '0683/2026',
            'road_license_no' => '0683/2026',
        ]);
    }
};

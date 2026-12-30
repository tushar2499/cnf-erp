<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The branch part of an export Booking/Job No (NF_EX{code}-…). Blank means the branch code.
     */
    public function up(): void
    {
        Schema::table('nas_freights_branches', function (Blueprint $table) {
            $table->string('export_job_code', 20)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_branches', function (Blueprint $table) {
            $table->dropColumn('export_job_code');
        });
    }
};

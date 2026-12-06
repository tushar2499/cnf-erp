<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A job is either "regular" (job number CF_...) or "transport" (job number TR_...). Every job that
     * exists is regular, except one whose number already starts with TR_.
     */
    public function up(): void
    {
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->string('job_category', 20)->default('regular')->after('job_type_id');
        });

        DB::table('chevron_jobs')->where('job_no', 'like', 'TR\\_%')->update(['job_category' => 'transport']);

        // An earlier draft of plan 027 added a Transport job type. Job Type stays Import or Export, so an unused one is removed.
        $draftTypeId = DB::table('chevron_job_types')->where('code', 'TR')->where('name', 'Transport')->value('id');

        if ($draftTypeId !== null && ! DB::table('chevron_jobs')->where('job_type_id', $draftTypeId)->exists()) {
            DB::table('chevron_job_types')->where('id', $draftTypeId)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->dropColumn('job_category');
        });
    }
};

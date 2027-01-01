<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The chargeable weight of a job (context/plans/152). It is in the job's gross weight unit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->decimal('chargeable_weight', 15, 3)->nullable()->after('net_weight');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->dropColumn('chargeable_weight');
        });
    }
};

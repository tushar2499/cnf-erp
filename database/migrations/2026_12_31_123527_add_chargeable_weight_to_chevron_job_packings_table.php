<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The chargeable weight of each packing line (context/plans/152). The job's chargeable_weight keeps the total, as it
 * does for the other weights.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_job_packings', function (Blueprint $table) {
            $table->decimal('chargeable_weight', 15, 3)->nullable()->after('net_weight');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_job_packings', function (Blueprint $table) {
            $table->dropColumn('chargeable_weight');
        });
    }
};

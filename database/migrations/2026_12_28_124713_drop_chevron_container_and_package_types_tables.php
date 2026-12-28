<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Their rows are in chevron_cargo_types (context/plans/091). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['container_type_id', 'package_type_id'] as $column) {
            if (Schema::hasColumn('chevron_job_cargo_lines', $column)) {
                Schema::table('chevron_job_cargo_lines', function (Blueprint $table) use ($column) {
                    $table->dropConstrainedForeignId($column);
                });
            }
        }

        Schema::dropIfExists('chevron_container_types');
        Schema::dropIfExists('chevron_package_types');
    }

    /** Not reversible: one list cannot be split back without the old ids. */
    public function down(): void {}
};

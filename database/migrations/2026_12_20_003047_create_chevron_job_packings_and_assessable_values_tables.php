<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The lines of a job's pack quantity, weights and assessable value (context/plans/049). The columns of
     * chevron_jobs keep the totals. This only creates the tables: the lines of older jobs are filled by
     * the fill_chevron_job_lines_from_totals migration.
     */
    public function up(): void
    {
        if (! Schema::hasTable('chevron_job_packings')) {
            Schema::create('chevron_job_packings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_id')->constrained('chevron_jobs')->cascadeOnDelete();
                $table->decimal('pack_quantity', 15, 3)->nullable();
                $table->decimal('gross_weight', 15, 3)->nullable();
                $table->decimal('net_weight', 15, 3)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('chevron_job_assessable_values')) {
            Schema::create('chevron_job_assessable_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_id')->constrained('chevron_jobs')->cascadeOnDelete();
                $table->decimal('assessable_value', 15, 2)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_job_assessable_values');
        Schema::dropIfExists('chevron_job_packings');
    }
};

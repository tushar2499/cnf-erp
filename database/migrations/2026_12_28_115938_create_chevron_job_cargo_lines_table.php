<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The container and LCL lines of a job (context/plans/091). chevron_jobs keeps the totals in
 * no_of_container and container_no.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chevron_job_cargo_lines')) {
            return;
        }

        Schema::create('chevron_job_cargo_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('chevron_jobs')->cascadeOnDelete();
            $table->string('load_type', 10);
            $table->foreignId('container_type_id')->nullable()->constrained('chevron_container_types')->restrictOnDelete();
            $table->foreignId('package_type_id')->nullable()->constrained('chevron_package_types')->restrictOnDelete();
            $table->unsignedInteger('quantity')->nullable();
            $table->text('container_no')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_job_cargo_lines');
    }
};

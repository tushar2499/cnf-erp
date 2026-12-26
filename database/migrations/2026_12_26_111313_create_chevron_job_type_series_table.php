<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The 2-digit start of the job and bill serial of a job type in a branch (context/plans/070). The unique key
     * allows one rule for a pair; job and bill numbers get no key.
     */
    public function up(): void
    {
        Schema::create('chevron_job_type_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_type_id')->constrained('chevron_job_types')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('chevron_branches')->cascadeOnDelete();
            $table->char('job_prefix', 2)->default('00');
            $table->char('bill_prefix', 2)->default('00');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['job_type_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_job_type_series');
    }
};

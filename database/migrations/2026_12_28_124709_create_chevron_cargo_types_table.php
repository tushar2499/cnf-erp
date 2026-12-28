<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One list for container types and package types, told apart by load_type (context/plans/091). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chevron_cargo_types')) {
            Schema::create('chevron_cargo_types', function (Blueprint $table) {
                $table->id();
                $table->string('load_type', 10);
                $table->string('name', 100);
                $table->string('description')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['load_type', 'name']);
            });
        }

        if (! Schema::hasColumn('chevron_job_cargo_lines', 'cargo_type_id')) {
            Schema::table('chevron_job_cargo_lines', function (Blueprint $table) {
                $table->foreignId('cargo_type_id')->nullable()->after('load_type')->constrained('chevron_cargo_types')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('chevron_job_cargo_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cargo_type_id');
        });
        Schema::dropIfExists('chevron_cargo_types');
    }
};

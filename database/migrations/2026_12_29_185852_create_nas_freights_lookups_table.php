<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One table for the simple dropdown lists: `type` says which list a row belongs to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_lookups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->string('name', 100);
            $table->string('description')->nullable();
            // Any other detail a list needs later, without a new column.
            $table->json('extra')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['type', 'name']);
        });

        // The export Incoterms that were fixed in code until now.
        foreach (['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'] as $index => $name) {
            DB::table('nas_freights_lookups')->insert([
                'type'       => 'export_incoterm',
                'name'       => $name,
                'sort_order' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_lookups');
    }
};

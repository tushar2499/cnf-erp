<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_cargo_service_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique();
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // The list that was fixed in code until now.
        foreach (['FCL', 'LCL', 'BBK', 'BULK', 'RORO', 'OOG', 'PROJECT'] as $index => $name) {
            DB::table('nas_freights_cargo_service_types')->insert([
                'name'       => $name,
                'sort_order' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_cargo_service_types');
    }
};

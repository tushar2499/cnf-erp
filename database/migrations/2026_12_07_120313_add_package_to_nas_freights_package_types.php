<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Package" is one of the package units the client's booking list names (context/plans/028).
 * There is no down(): the row cannot be told apart from one added on the settings screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('nas_freights_package_types')->where('name', 'Package')->exists()) {
            return;
        }

        DB::table('nas_freights_package_types')->insert([
            'name'       => 'Package',
            'sort_order' => 0,
            'is_active'  => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};

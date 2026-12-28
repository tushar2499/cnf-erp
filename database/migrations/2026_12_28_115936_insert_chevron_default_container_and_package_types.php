<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAMES = [
        'chevron_container_types' => ['20GP', '20HC', '40GP', '40HC', '40RF', "40'HR", "20'RF", "40'HQ"],
        'chevron_package_types'   => ['Carton', 'Pallet', 'Drum', 'Bag', 'Crate', 'Roll', 'Bundle', 'Package'],
    ];

    /** A name already in the list is left alone. There is no down(): an added row cannot be told from a typed one. */
    public function up(): void
    {
        foreach (self::NAMES as $table => $names) {
            foreach ($names as $index => $name) {
                if (DB::table($table)->where('name', $name)->exists()) {
                    continue;
                }

                DB::table($table)->insert(['name' => $name, 'sort_order' => $index + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
};

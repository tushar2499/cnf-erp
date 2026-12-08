<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The forms pick a salesperson from the central `employees` table, but on some databases
 * `salesperson_id` still references `nas_freights_employees`, although
 * 2026_10_25_211800 is recorded as run (context/plans/028). A key that already points at
 * `employees` is left alone, and no row is changed.
 */
return new class extends Migration
{
    private const TABLES = [
        'nas_freights_freight_bookings',
        'nas_freights_rfqs',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $foreignKey = collect(Schema::getForeignKeys($table))
                ->first(fn (array $key) => $key['columns'] === ['salesperson_id']);

            if ($foreignKey && $foreignKey['foreign_table'] === 'employees') {
                continue;
            }

            // Checked first: MySQL cannot undo the drop below if the new key is then refused.
            $unknown = DB::table($table)
                ->whereNotNull('salesperson_id')
                ->whereNotIn('salesperson_id', DB::table('employees')->select('id'))
                ->count();

            if ($unknown > 0) {
                throw new RuntimeException("{$table}: {$unknown} row(s) hold a salesperson_id that is not in employees. Correct them, then run the migration again.");
            }

            if ($foreignKey) {
                Schema::table($table, function (Blueprint $blueprint) use ($foreignKey) {
                    $blueprint->dropForeign($foreignKey['name']);
                });
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('salesperson_id')->references('id')->on('employees')->nullOnDelete();
            });
        }
    }

    /**
     * Nothing to undo: this only repairs a key that should already point at `employees`.
     */
    public function down(): void {}
};

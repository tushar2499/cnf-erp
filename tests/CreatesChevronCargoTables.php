<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cargo types and job cargo lines of the job form (plan 091). */
trait CreatesChevronCargoTables
{
    protected function createCargoTables(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $migrations = [
            'create_chevron_container_and_package_types_tables', 'create_chevron_job_cargo_lines_table',
            'create_chevron_cargo_types_table', 'drop_chevron_container_and_package_types_tables',
        ];

        foreach ($migrations as $migration) {
            (require glob(database_path("migrations/*_{$migration}.php"))[0])->up();
        }
    }
}

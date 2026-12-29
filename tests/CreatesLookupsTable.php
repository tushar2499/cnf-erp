<?php

namespace Tests;

trait CreatesLookupsTable
{
    /** The shared dropdown table (context/plans/121), with the export Incoterms its migration fills in. */
    protected function createLookupsTable(): void
    {
        (require database_path('migrations/2026_12_29_185852_create_nas_freights_lookups_table.php'))->up();
    }
}

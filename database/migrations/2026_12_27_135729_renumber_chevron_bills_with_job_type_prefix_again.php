<?php

use Illuminate\Database\Migrations\Migration;

/**
 * 2026_12_26_230704 is recorded as run on a database where it renamed nothing, so it runs once more
 * (context/plans/080). Where it did its work, no bill is left to rename.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->renumber()->up();
    }

    public function down(): void
    {
        $this->renumber()->down();
    }

    private function renumber(): Migration
    {
        return require __DIR__.'/2026_12_26_230704_renumber_chevron_bills_with_job_type_prefix.php';
    }
};

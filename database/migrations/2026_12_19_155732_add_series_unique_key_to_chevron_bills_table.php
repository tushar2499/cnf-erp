<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One serial and suffix is used once in the series of a job branch and year (context/plans/048).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->unique(['serial_branch_id', 'bill_year', 'bill_serial', 'bill_suffix'], 'chevron_bills_series_unique');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropUnique('chevron_bills_series_unique');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A row saved before it had a quantity and a rate is one unit at its amount, which is how it printed.
 * There is no down(): the columns are dropped by the migration that added them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Only rows without a rate, so running it again never overwrites a typed one.
        DB::table('nas_freights_freight_import_booking_bill_items')
            ->where('rate', 0)
            ->update(['rate' => DB::raw('amount')]);
    }
};

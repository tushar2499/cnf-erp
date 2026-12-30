<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A bill's status no longer follows its advance (context/plans/138). Safe to run twice.
     * The query builder keeps updated_at, so a posted bill does not show as changed.
     */
    public function up(): void
    {
        DB::table('chevron_bills')->whereIn('status', ['Submitted', 'Approved'])->update(['status' => 'Active']);
    }

    /**
     * The old status was worked out from the advance and the due amount, so it can be worked out again.
     */
    public function down(): void
    {
        DB::table('chevron_bills')->where('advance_amount', '>', 0)->where('due_amount', '>', 0)->update(['status' => 'Submitted']);
        DB::table('chevron_bills')->where('advance_amount', '>', 0)->where('due_amount', '<=', 0)->update(['status' => 'Approved']);
    }
};

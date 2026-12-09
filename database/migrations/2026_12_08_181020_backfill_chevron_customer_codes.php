<?php

use App\Services\Chevron\CustomerCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing customer its code (context/plans/034), oldest first, so the oldest keeps the plain
 * initials. The query builder is used: updated_at must not move and no ledger work should run.
 * There is no down(): the migration before this one drops the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('chevron_customers')->whereNull('code')->orderBy('id')->get(['id', 'name']) as $customer) {
                DB::table('chevron_customers')
                    ->where('id', $customer->id)
                    ->update(['code' => CustomerCode::unique((string) $customer->name, (int) $customer->id)]);
            }
        });
    }
};

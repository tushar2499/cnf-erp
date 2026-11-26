<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rules saved while a group could hold only one kind of head get that kind written on them, so they keep their
     * meaning after another kind is saved on the same group.
     */
    public function up(): void
    {
        $types = DB::table('acc_party_control_heads')
            ->whereIn('party_type', ['customer', 'fund', 'branch'])
            ->get(['group_account_id', 'party_type'])
            ->groupBy('group_account_id')
            ->map(fn ($heads) => $heads->pluck('party_type')->unique())
            ->filter(fn ($types) => $types->count() === 1)
            ->map(fn ($types) => $types->first());

        foreach ($types as $groupId => $type) {
            foreach (['debit', 'credit'] as $side) {
                DB::table('acc_transaction_mappings')
                    ->where("{$side}_account_id", $groupId)
                    ->whereNull("{$side}_head_type")
                    ->update(["{$side}_head_type" => $type]);
            }
        }
    }

    /**
     * Nothing to undo: the column migration drops the values.
     */
    public function down(): void {}
};

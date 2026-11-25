<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The Contra Assets branch of the chart, with the codes and names of the chart spreadsheet: code => [name, level]. */
    private const GROUPS = [
        '06'     => ['Asset', 1],
        '0601'   => ['Contra Assets', 2],
        '060101' => ['Contra Assets', 3],
    ];

    /**
     * The chart import skips master 06, so the group that Cash and Bank accounts get their contra ledger under
     * is added here. Existing accounts with these codes are left as they are.
     */
    public function up(): void
    {
        $parentId = null;

        foreach (self::GROUPS as $code => [$name, $level]) {
            $id = DB::table('acc_accounts')->where('code', (string) $code)->value('id');

            $parentId = $id ?? DB::table('acc_accounts')->insertGetId([
                'parent_id'    => $parentId,
                'code'         => (string) $code,
                'name'         => $name,
                'level'        => $level,
                'type'         => 'asset',
                'nature'       => 'dr',
                'is_group'     => true,
                'is_cash_bank' => false,
                'is_active'    => true,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }
    }

    /**
     * Removes the groups only while they are empty, deepest first.
     */
    public function down(): void
    {
        foreach (array_reverse(array_keys(self::GROUPS)) as $code) {
            $id = DB::table('acc_accounts')->where('code', (string) $code)->value('id');

            if ($id && ! DB::table('acc_accounts')->where('parent_id', $id)->exists() && ! DB::table('acc_party_control_heads')->where('group_account_id', $id)->exists()) {
                DB::table('acc_accounts')->where('id', $id)->delete();
            }
        }
    }
};

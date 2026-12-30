<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A fund account can no longer be deleted (context/plans/132), so its delete permissions go. Role links follow by
 * cascade; down() puts the permissions back but not the role links.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['company_id' => 1, 'module' => 'Accounts', 'name' => 'cnf.account.delete', 'sorting_order' => 123],
        ['company_id' => 2, 'module' => 'Banks', 'name' => 'freight.bank.delete', 'sorting_order' => 253],
        ['company_id' => 3, 'module' => 'Banks', 'name' => 'banks.delete', 'sorting_order' => 124],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('company_id', $permission['company_id'])
                ->delete();
        }
    }

    public function down(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            $key = ['name' => $permission['name'], 'company_id' => $permission['company_id']];

            if (! DB::table('companies')->where('id', $permission['company_id'])->exists() || DB::table('permissions')->where($key)->exists()) {
                continue;
            }

            DB::table('permissions')->insert($permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permissions of the Chevron Money Refunds screen (context/plans/133).
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'cnf.money-refund.list'         => 45,
        'cnf.money-refund.create'       => 46,
        'cnf.money-refund.edit'         => 47,
        'cnf.money-refund.delete'       => 48,
        'cnf.money-refund.post-voucher' => 49,
    ];

    public function up(): void
    {
        if (! DB::table('companies')->where('id', 1)->exists()) {
            return;
        }

        foreach (self::PERMISSIONS as $name => $order) {
            $key = ['name' => $name, 'company_id' => 1];

            if (DB::table('permissions')->where($key)->exists()) {
                continue;
            }

            DB::table('permissions')->insert($key + [
                'module'        => 'Money Refunds',
                'sorting_order' => $order,
                'guard_name'    => 'web',
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('company_id', 1)->whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};

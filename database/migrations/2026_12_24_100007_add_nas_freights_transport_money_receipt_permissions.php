<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COMPANY_ID = 2;

    private const PERMISSIONS = [
        'freight.money-receipt.edit'   => 84,
        'freight.money-receipt.delete' => 85,
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => $sortingOrder) {
            $permission = ['name' => $name, 'company_id' => self::COMPANY_ID];

            if (DB::table('permissions')->where($permission)->exists()) {
                continue;
            }

            DB::table('permissions')->insert($permission + [
                'guard_name'    => 'web',
                'module'        => 'Money Receipts',
                'sorting_order' => $sortingOrder,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', array_keys(self::PERMISSIONS))
            ->where('company_id', self::COMPANY_ID)
            ->delete();
    }
};

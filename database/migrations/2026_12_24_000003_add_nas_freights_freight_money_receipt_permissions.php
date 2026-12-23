<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COMPANY_ID = 2;

    private const PERMISSIONS = [
        'Export Money Receipts' => [
            'freight.export-money-receipt.list'   => 270,
            'freight.export-money-receipt.view'   => 271,
            'freight.export-money-receipt.create' => 272,
            'freight.export-money-receipt.edit'   => 273,
            'freight.export-money-receipt.delete' => 274,
            'freight.export-money-receipt.print'  => 275,
        ],
        'Import Money Receipts' => [
            'freight.import-money-receipt.list'   => 276,
            'freight.import-money-receipt.view'   => 277,
            'freight.import-money-receipt.create' => 278,
            'freight.import-money-receipt.edit'   => 279,
            'freight.import-money-receipt.delete' => 280,
            'freight.import-money-receipt.print'  => 281,
        ],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $module => $permissions) {
            foreach ($permissions as $name => $sortingOrder) {
                $permission = ['name' => $name, 'company_id' => self::COMPANY_ID];

                if (DB::table('permissions')->where($permission)->exists()) {
                    continue;
                }

                DB::table('permissions')->insert($permission + [
                    'guard_name'    => 'web',
                    'module'        => $module,
                    'sorting_order' => $sortingOrder,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', array_keys(array_merge(...array_values(self::PERMISSIONS))))
            ->where('company_id', self::COMPANY_ID)
            ->delete();
    }
};

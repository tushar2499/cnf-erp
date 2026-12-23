<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COMPANY_ID = 2;

    private const PERMISSIONS = [
        'freight.import-booking-bill.list'   => 224,
        'freight.import-booking-bill.view'   => 225,
        'freight.import-booking-bill.create' => 226,
        'freight.import-booking-bill.edit'   => 227,
        'freight.import-booking-bill.delete' => 228,
        'freight.import-booking-bill.print'  => 229,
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
                'module'        => 'Import Booking Bills',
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

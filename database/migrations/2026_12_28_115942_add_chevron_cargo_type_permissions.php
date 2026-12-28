<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COMPANY_ID = 1;

    private const PERMISSIONS = [
        'cnf.container-type.list'   => ['Container Types', 150],
        'cnf.container-type.create' => ['Container Types', 151],
        'cnf.container-type.edit'   => ['Container Types', 152],
        'cnf.container-type.delete' => ['Container Types', 153],
        'cnf.package-type.list'     => ['Package Types', 154],
        'cnf.package-type.create'   => ['Package Types', 155],
        'cnf.package-type.edit'     => ['Package Types', 156],
        'cnf.package-type.delete'   => ['Package Types', 157],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => [$module, $sortingOrder]) {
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

    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', array_keys(self::PERMISSIONS))
            ->where('company_id', self::COMPANY_ID)
            ->delete();
    }
};

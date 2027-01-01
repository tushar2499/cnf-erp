<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSION = 'freight.report.export-job-expense';

    private const COMPANY_ID = 2;

    public function up(): void
    {
        $exists = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('company_id', self::COMPANY_ID)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('permissions')->insert([
            'name'          => self::PERMISSION,
            'guard_name'    => 'web',
            'company_id'    => self::COMPANY_ID,
            'module'        => 'Reports',
            'sorting_order' => 133,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('company_id', self::COMPANY_ID)
            ->delete();
    }
};

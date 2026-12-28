<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Copies both old type tables into chevron_cargo_types and points the job lines, the activity log and the role
 * permissions at the new records (context/plans/091). Running it again adds nothing.
 */
return new class extends Migration
{
    private const COMPANY_ID = 1;

    /** Load type => [old table, old line column, old model class]. */
    private const SOURCES = [
        'container' => ['chevron_container_types', 'container_type_id', 'App\\Models\\Chevron\\ChevronContainerType'],
        'lcl'       => ['chevron_package_types', 'package_type_id', 'App\\Models\\Chevron\\ChevronPackageType'],
    ];

    private const PERMISSIONS = ['list' => 150, 'create' => 151, 'edit' => 152, 'delete' => 153];

    public function up(): void
    {
        DB::transaction(function () {
            $this->moveTypes();
            $this->movePermissions();
        });
    }

    /** The old tables are dropped by the next migration, so there is nothing to move back into. */
    public function down(): void {}

    private function moveTypes(): void
    {
        foreach (self::SOURCES as $loadType => [$table, $column, $oldClass]) {
            foreach (DB::table($table)->orderBy('id')->get() as $old) {
                $match = ['load_type' => $loadType, 'name' => $old->name];
                $id = DB::table('chevron_cargo_types')->where($match)->value('id')
                    ?? DB::table('chevron_cargo_types')->insertGetId($match + Arr::only((array) $old, [
                        'description', 'sort_order', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at',
                    ]));

                DB::table('chevron_job_cargo_lines')->where($column, $old->id)->update(['cargo_type_id' => $id]);
                DB::table('activity_log')->where('subject_type', $oldClass)->where('subject_id', $old->id)->update([
                    'subject_type' => 'App\\Models\\Chevron\\ChevronCargoType',
                    'subject_id'   => $id,
                    'log_name'     => 'chevron_cargo_type',
                ]);
            }
        }
    }

    /** A role that could use either old page can do the same on the Cargo Types page. */
    private function movePermissions(): void
    {
        foreach (self::PERMISSIONS as $action => $sortingOrder) {
            $permission = ['name' => "cnf.cargo-type.{$action}", 'company_id' => self::COMPANY_ID];
            $id = DB::table('permissions')->where($permission)->value('id')
                ?? DB::table('permissions')->insertGetId($permission + [
                    'guard_name'    => 'web',
                    'module'        => 'Cargo Types',
                    'sorting_order' => $sortingOrder,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);

            $oldIds = DB::table('permissions')
                ->where('company_id', self::COMPANY_ID)
                ->whereIn('name', ["cnf.container-type.{$action}", "cnf.package-type.{$action}"])
                ->pluck('id');

            DB::table('role_has_permissions')->whereIn('permission_id', $oldIds)->pluck('role_id')->unique()
                ->each(fn (int $roleId) => DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]));

            DB::table('role_has_permissions')->whereIn('permission_id', $oldIds)->delete();
            DB::table('permissions')->whereIn('id', $oldIds)->delete();
        }
    }
};

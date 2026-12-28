<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Container types and package types become one cargo type list without losing a row (plan 091). */
class CargoTypeMergeMigrationTest extends TestCase
{
    private function migrate(string $name): void
    {
        (require glob(database_path("migrations/*_{$name}.php"))[0])->up();
    }

    public function test_types_lines_log_and_role_permissions_move_to_the_one_list(): void
    {
        Schema::create('users', fn (Blueprint $table) => $table->id());
        Schema::create('chevron_jobs', fn (Blueprint $table) => $table->id());
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'guard_name', 'module'] as $column) {
                $table->string($column);
            }
            $table->unsignedBigInteger('company_id')->nullable();
            $table->integer('sorting_order')->default(0);
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        $this->createActivityLogTable();

        $this->migrate('create_chevron_container_and_package_types_tables');
        $this->migrate('create_chevron_job_cargo_lines_table');
        $this->migrate('add_chevron_cargo_type_permissions');

        DB::table('chevron_jobs')->insert(['id' => 1]);
        DB::table('chevron_container_types')->insert(['id' => 9, 'name' => '45HC', 'sort_order' => 3]);
        DB::table('chevron_package_types')->insert(['id' => 9, 'name' => 'Sack', 'is_active' => 0]);
        DB::table('chevron_job_cargo_lines')->insert([
            ['id' => 1, 'job_id' => 1, 'load_type' => 'container', 'container_type_id' => 9, 'package_type_id' => null],
            ['id' => 2, 'job_id' => 1, 'load_type' => 'lcl', 'container_type_id' => null, 'package_type_id' => 9],
        ]);
        DB::table('activity_log')->insert([
            'log_name'     => 'chevron_container_type', 'description' => 'Created container type: 45HC',
            'subject_type' => 'App\\Models\\Chevron\\ChevronContainerType', 'subject_id' => 9,
        ]);
        $old = DB::table('permissions')->where('name', 'cnf.package-type.create')->value('id');
        DB::table('role_has_permissions')->insert(['permission_id' => $old, 'role_id' => 7]);

        $this->migrate('create_chevron_cargo_types_table');
        $this->migrate('move_chevron_container_and_package_types_into_cargo_types');
        $this->migrate('move_chevron_container_and_package_types_into_cargo_types');
        $this->migrate('drop_chevron_container_and_package_types_tables');

        $this->assertSame(2, DB::table('chevron_cargo_types')->count());
        $names = DB::table('chevron_job_cargo_lines as line')
            ->join('chevron_cargo_types as type', 'type.id', '=', 'line.cargo_type_id')
            ->orderBy('line.id')
            ->get(['type.load_type', 'type.name', 'type.sort_order', 'type.is_active'])
            ->map(fn (object $row) => [$row->load_type, $row->name, (int) $row->sort_order, (int) $row->is_active])
            ->all();
        $this->assertSame([['container', '45HC', 3, 1], ['lcl', 'Sack', 0, 0]], $names);

        $log = DB::table('activity_log')->first();
        $this->assertSame(['chevron_cargo_type', 'App\\Models\\Chevron\\ChevronCargoType'], [$log->log_name, $log->subject_type]);

        $create = DB::table('permissions')->where('name', 'cnf.cargo-type.create')->value('id');
        $this->assertSame([$create], DB::table('role_has_permissions')->where('role_id', 7)->pluck('permission_id')->all());
        $this->assertSame(4, DB::table('permissions')->count());

        $this->assertFalse(Schema::hasTable('chevron_container_types'));
        $this->assertFalse(Schema::hasTable('chevron_package_types'));
        $this->assertFalse(Schema::hasColumn('chevron_job_cargo_lines', 'container_type_id'));
    }
}

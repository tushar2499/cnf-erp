<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermissionSeederTest extends TestCase
{
    private const SYSTEM = 45;

    private const CHEVRON = 63;

    private const NAS_FREIGHTS = 118;

    private const NAS_TRADING = 92;

    private const TOTAL = self::SYSTEM + self::CHEVRON + self::NAS_FREIGHTS + self::NAS_TRADING;

    protected function setUp(): void
    {
        parent::setUp();

        // The full migration chain is MySQL-only.
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('module');
            $table->integer('sorting_order');
            $table->timestamps();
            $table->unique(['name', 'company_id']);
        });
    }

    public function test_it_seeds_every_permission(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->assertSame(318, self::TOTAL);
        $this->assertSame(self::TOTAL, Permission::count());
        $this->assertSame(self::SYSTEM, Permission::whereNull('company_id')->count());
        $this->assertSame(self::CHEVRON, Permission::where('company_id', 1)->count());
        $this->assertSame(self::NAS_FREIGHTS, Permission::where('company_id', 2)->count());
        $this->assertSame(self::NAS_TRADING, Permission::where('company_id', 3)->count());
    }

    public function test_the_upload_permissions_belong_to_nas_freights(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->assertSame(
            [
                'freight.import.bookings',
                'freight.import.booking-updates',
                'freight.import.vehicles',
                'freight.import.customer-bills',
                'freight.import.customer-bill-summary',
                'freight.import.supplier-payments',
            ],
            Permission::where('company_id', 2)->where('module', 'Data Upload')->orderBy('sorting_order')->pluck('name')->all()
        );
    }

    public function test_running_it_twice_adds_nothing(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->assertSame(self::TOTAL, Permission::count());
    }

    public function test_a_changed_module_and_order_are_put_back_on_the_same_row(): void
    {
        $this->seed(PermissionSeeder::class);

        $company = Permission::where('name', 'freight.vehicle.list')->sole();
        $system = Permission::where('name', 'admin.roles.list')->sole();
        $company->update(['module' => 'Old Module', 'sorting_order' => 999]);
        $system->update(['module' => 'Old Module', 'sorting_order' => 999]);

        $this->seed(PermissionSeeder::class);

        $this->assertSame(['Vehicles', 100], [$company->refresh()->module, $company->sorting_order]);
        $this->assertSame(['Roles', 20], [$system->refresh()->module, $system->sorting_order]);
    }

    public function test_every_permission_the_code_checks_is_seeded(): void
    {
        $checked = collect([app_path(), resource_path()])
            ->flatMap(fn (string $path) => File::allFiles($path))
            ->flatMap(function ($file) {
                preg_match_all('/hasPermission\(\s*[\'"]([a-z0-9._-]+)[\'"]\s*\)/', $file->getContents(), $matches);

                return $matches[1];
            })
            ->unique();

        $this->seed(PermissionSeeder::class);

        $this->assertGreaterThan(100, $checked->count());
        $this->assertSame([], $checked->diff(Permission::pluck('name'))->sort()->values()->all());
    }
}

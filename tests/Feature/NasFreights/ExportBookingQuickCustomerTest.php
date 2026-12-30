<?php

namespace Tests\Feature\NasFreights;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesLookupsTable;
use Tests\TestCase;

class ExportBookingQuickCustomerTest extends TestCase
{
    use CreatesLookupsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();
        $this->createLookupsTable();

        $this->withSession([
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    /**
     * The full migration chain is MySQL-only.
     */
    private function createSchema(): void
    {
        // The create page previews the next Booking/Job No.
        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('export_job_code', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('export_booking_no');
            $table->unsignedBigInteger('branch_id')->nullable();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('type');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('id_prefix')->nullable();
            $table->string('customer_id')->unique();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('status')->default('Active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        foreach (['nas_freights_container_types', 'nas_freights_package_types'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    private function actingWithPermissions(string ...$names): void
    {
        $role = Role::create(['name' => 'Export Desk', 'guard_name' => 'web']);

        foreach ($names as $name) {
            $role->permissions()->attach(Permission::create(['name' => $name])->id);
        }

        $user = User::create(['name' => 'Clerk', 'username' => 'clerk', 'password' => 'secret-pass', 'is_active' => true]);
        $user->forceFill(['role_id' => $role->id])->save();

        $this->actingAs($user);
    }

    public function test_the_quick_add_is_refused_without_the_permission(): void
    {
        $this->actingWithPermissions('freight.export-booking.create', 'freight.customer.list');

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => 'Quick Co'])
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to create customers.');

        $this->assertDatabaseCount('nas_freights_customers', 0);
    }

    public function test_the_customer_is_created_with_the_permission(): void
    {
        $this->actingWithPermissions('freight.customer.create');

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => 'Quick Co', 'phone' => '01700000000'])
            ->assertOk()
            ->assertJsonPath('name', 'Quick Co');

        $this->assertDatabaseHas('nas_freights_customers', ['name' => 'Quick Co', 'phone' => '01700000000', 'branch_id' => 1]);
    }

    public function test_a_blank_name_is_still_rejected(): void
    {
        $this->actingWithPermissions('freight.customer.create');

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => ''])
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('nas_freights_customers', 0);
    }

    public function test_the_booking_page_hides_the_button_and_modal_without_the_permission(): void
    {
        $this->actingWithPermissions('freight.export-booking.create');

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertDontSee('id="btnQuickCustomer"', false)
            ->assertDontSee('id="quickCustomerModal"', false)
            ->assertSee('id="customerSelect"', false);
    }

    public function test_the_booking_page_shows_the_button_and_modal_with_the_permission(): void
    {
        $this->actingWithPermissions('freight.export-booking.create', 'freight.customer.create');

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSee('id="btnQuickCustomer"', false)
            ->assertSee('id="quickCustomerModal"', false);
    }
}

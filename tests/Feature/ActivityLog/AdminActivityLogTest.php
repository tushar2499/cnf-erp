<?php

namespace Tests\Feature\ActivityLog;

use App\Models\Chevron\ChevronEmployee;
use App\Models\Company;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\NasFreights\NasFreightsEmployee;
use App\Models\NasTrading\NasTradingEmployee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;

class AdminActivityLogTest extends ActivityLogTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        $this->admin = $this->user('admin', super: true);
        $this->actingAs($this->admin);
    }

    private function schema(): void
    {
        $table = function (string $name, array $strings, array $extra = []): void {
            Schema::create($name, function (Blueprint $table) use ($strings, $extra) {
                $table->id();
                foreach ($strings as $column) {
                    $table->string($column)->nullable();
                }
                foreach ($extra as $column) {
                    $table->unsignedBigInteger($column)->nullable();
                }
                $table->timestamps();
            });
        };

        $table('companies', ['name', 'slug', 'type', 'logo', 'address', 'phone', 'email', 'is_active']);
        $table('roles', ['name', 'guard_name']);
        $table('permissions', ['name', 'guard_name', 'module', 'sorting_order'], ['company_id']);
        $table('designations', ['name', 'is_active']);
        $table('employees', ['name', 'code', 'joining_date', 'short_name', 'father_name', 'mother_name', 'phone', 'email', 'address',
            'current_status', 'type', 'is_active'], ['designation_id', 'team_leader_id']);
        $table('employee_branch_access', [], ['employee_id', 'company_id', 'branch_id']);
        $table('chevron_branches', ['name']);
        $table('nas_freights_branches', ['name']);
        $table('nas_trading_branches', ['name']);
        $table('chevron_employees', ['employee_prefix', 'employee_id', 'name', 'joining_date', 'short_name', 'father_name', 'mother_name',
            'phone', 'email', 'address', 'current_status', 'status', 'is_active', 'type'], ['designation_id', 'department_id', 'branch_id', 'team_leader_id']);
        $table('chevron_customers', ['name']);

        foreach (['nas_freights_employees', 'nas_trading_employees'] as $name) {
            $table($name, ['employee_prefix', 'code', 'name', 'short_name', 'father_name', 'mother_name', 'joining_date', 'designation',
                'phone', 'email', 'address', 'status', 'is_active'], ['branch_id', 'designation_id', 'department_id']);
        }

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });
        Schema::create('role_company', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('company_id');
        });
        Schema::create('chevron_employee_customers', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('customer_id');
        });
    }

    private function company(string $name = 'Chevron Lines', string $slug = 'chevron-lines', string $type = 'cnf'): Company
    {
        return Company::create(['name' => $name, 'slug' => $slug, 'type' => $type, 'is_active' => true]);
    }

    private function assertLogged(string $module, string $event, string $description): Activity
    {
        $activity = $this->lastActivity();

        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertTrue($activity->causer->is($this->admin));

        return $activity;
    }

    public function test_user_create_update_and_delete(): void
    {
        $employeeId = Employee::create(['name' => 'E1'])->id;
        $clerk = Role::create(['name' => 'Clerk']);
        $manager = Role::create(['name' => 'Manager']);

        $this->post(route('admin.users.store'), [
            'name' => 'Karim', 'username' => 'karim', 'password' => 'secret-new', 'role_id' => $clerk->id, 'employee_id' => $employeeId,
        ])->assertSessionHasNoErrors();

        $user = User::where('username', 'karim')->firstOrFail();
        $activity = $this->assertLogged('user', 'CREATE', 'Created user: Karim');
        $this->assertSame('karim', $activity->properties['attributes']['username']);
        $this->assertSame('Clerk', $activity->properties['attributes']['role']);
        $this->assertStringNotContainsString($user->password, $activity->properties->toJson());
        $this->assertStringNotContainsString('secret-new', $activity->properties->toJson());

        $this->put(route('admin.users.update', $user), [
            'name'        => 'Karim Mia', 'username' => 'karim', 'password' => 'another-pass', 'role_id' => $manager->id,
            'employee_id' => $employeeId, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $activity = $this->assertLogged('user', 'UPDATE', 'Updated user: Karim Mia');
        $this->assertSame('Karim', $activity->properties['old']['name']);
        $this->assertSame('Clerk', $activity->properties['old']['role']);
        $this->assertSame('Manager', $activity->properties['attributes']['role']);
        $this->assertSame('[REDACTED]', $activity->properties['attributes']['password'], 'Shows that the password changed, not what it is.');

        $this->delete(route('admin.users.destroy', $user))->assertOk();

        $activity = $this->assertLogged('user', 'DELETE', 'Deleted user: Karim Mia');
        $this->assertSame('karim', $activity->properties['old']['username']);
        $this->assertSame((int) $user->id, (int) $activity->subject_id);
    }

    public function test_role_changes_show_which_permissions_and_companies_were_added_or_removed(): void
    {
        $company = $this->company();
        $view = Permission::create(['name' => 'cnf.job.view', 'company_id' => $company->id]);
        $edit = Permission::create(['name' => 'cnf.job.edit', 'company_id' => $company->id]);
        $users = Permission::create(['name' => 'admin.users.list']);

        $this->post(route('admin.roles.store'), ['name' => 'Ops', 'permission_ids' => [$view->id]])->assertSessionHasNoErrors();

        $role = Role::where('name', 'Ops')->firstOrFail();
        $activity = $this->assertLogged('role', 'CREATE', 'Created role: Ops');
        $this->assertSame('Chevron Lines: cnf.job.view', $activity->properties['attributes']['permissions_added']);
        $this->assertSame('Chevron Lines', $activity->properties['attributes']['companies_added']);

        $this->put(route('admin.roles.update', $role), ['name' => 'Operations', 'permission_ids' => [$edit->id, $users->id]])
            ->assertSessionHasNoErrors();

        $activity = $this->assertLogged('role', 'UPDATE', 'Updated role: Operations');
        $this->assertSame('Ops', $activity->properties['old']['name']);
        $this->assertSame('Chevron Lines: cnf.job.view', $activity->properties['old']['permissions_removed']);
        $this->assertSame('Chevron Lines: cnf.job.edit, admin.users.list', $activity->properties['attributes']['permissions_added']);
        $this->assertArrayNotHasKey('companies_added', $activity->properties['attributes']);

        $this->delete(route('admin.roles.destroy', $role))->assertOk();

        $activity = $this->assertLogged('role', 'DELETE', 'Deleted role: Operations');
        $this->assertSame('Chevron Lines: cnf.job.edit, admin.users.list', $activity->properties['old']['permissions_removed']);
        $this->assertSame('Chevron Lines', $activity->properties['old']['companies_removed']);
    }

    public function test_designation_create_update_and_delete(): void
    {
        $this->postJson(route('admin.designations.store'), ['name' => 'Officer'])->assertOk();
        $designation = Designation::firstOrFail();
        $this->assertSame('Officer', $this->assertLogged('designation', 'CREATE', 'Created designation: Officer')->properties['attributes']['name']);

        $this->putJson(route('admin.designations.update', $designation), ['name' => 'Senior Officer'])->assertOk();
        $this->assertSame('Officer', $this->assertLogged('designation', 'UPDATE', 'Updated designation: Senior Officer')->properties['old']['name']);

        $this->deleteJson(route('admin.designations.destroy', $designation))->assertOk();
        $this->assertLogged('designation', 'DELETE', 'Deleted designation: Senior Officer');
    }

    public function test_company_update_belongs_to_that_company(): void
    {
        $company = $this->company();

        $this->postJson(route('admin.companies.update', $company), ['name' => 'Chevron Lines Ltd', 'is_active' => 1])->assertOk();

        $activity = $this->assertLogged('company', 'UPDATE', 'Updated company: Chevron Lines Ltd');
        $this->assertSame('Chevron Lines', $activity->properties['old']['name']);
        $this->assertSame($company->id, (int) $activity->company_id);
    }

    public function test_central_employee_create_update_and_delete(): void
    {
        $this->postJson(route('admin.employees.store'), ['name' => 'Salma', 'type' => 'team_leader'])->assertOk();
        $employee = Employee::firstOrFail();
        $this->assertLogged('employee', 'CREATE', 'Created employee: Salma');

        $this->putJson(route('admin.employees.unified.update', $employee), ['name' => 'Salma Begum', 'type' => 'team_leader'])->assertOk();
        $this->assertSame('Salma', $this->assertLogged('employee', 'UPDATE', 'Updated employee: Salma Begum')->properties['old']['name']);

        $this->deleteJson(route('admin.employees.unified.destroy', $employee))->assertOk();
        $this->assertLogged('employee', 'DELETE', 'Deleted employee: Salma Begum');
    }

    public function test_a_refused_delete_is_not_logged(): void
    {
        $employee = Employee::create(['name' => 'Has login']);
        $this->user('linked')->update(['employee_id' => $employee->id]);

        $this->deleteJson(route('admin.employees.unified.destroy', $employee))->assertUnprocessable();

        $this->assertSame(0, Activity::count());
    }

    public function test_branch_access_change_lists_branches_by_name(): void
    {
        $company = $this->company();
        $head = DB::table('chevron_branches')->insertGetId(['name' => 'Head Office']);
        $port = DB::table('chevron_branches')->insertGetId(['name' => 'Chittagong']);
        $employee = Employee::create(['name' => 'Salma']);
        DB::table('employee_branch_access')->insert(['employee_id' => $employee->id, 'company_id' => $company->id, 'branch_id' => $head]);

        $this->postJson(route('admin.employees.unified.branch-access.save', $employee), [
            'access' => [['company_id' => $company->id, 'branch_ids' => [$port]]],
        ])->assertOk();

        $activity = $this->assertLogged('employee', 'BRANCH_ACCESS', 'Changed branch access: Salma');
        $this->assertSame('Chevron Lines: Head Office', $activity->properties['old']['branches_removed']);
        $this->assertSame('Chevron Lines: Chittagong', $activity->properties['attributes']['branches_added']);
    }

    public function test_chevron_employee_update_with_customers_and_delete(): void
    {
        $designation = Designation::create(['name' => 'Officer']);
        $abc = DB::table('chevron_customers')->insertGetId(['name' => 'ABC']);
        $xyz = DB::table('chevron_customers')->insertGetId(['name' => 'XYZ']);
        $employee = ChevronEmployee::create(['name' => 'Rafiq', 'type' => 'team_leader']);
        $employee->customers()->sync([$abc]);

        $this->putJson(route('admin.employees.update', $employee), [
            'name' => 'Rafiq Islam', 'designation_id' => $designation->id, 'joining_date' => '2026-01-15', 'type' => 'team_leader', 'customer_ids' => [$xyz],
        ])->assertOk();

        $activity = $this->assertLogged('chevron_employee', 'UPDATE', 'Updated employee: Rafiq Islam');
        $this->assertSame('Rafiq', $activity->properties['old']['name']);
        $this->assertSame('ABC', $activity->properties['old']['customers_removed']);
        $this->assertSame('XYZ', $activity->properties['attributes']['customers_added']);

        $this->deleteJson(route('admin.employees.destroy', $employee))->assertOk();
        $this->assertLogged('chevron_employee', 'DELETE', 'Deleted employee: Rafiq Islam');
    }

    /**
     * @return array<string, array{string, class-string, string}>
     */
    public static function companyEmployees(): array
    {
        return [
            'nas freights' => ['nas-freights', NasFreightsEmployee::class, 'nas_freights_employee'],
            'nas trading'  => ['nas-trading', NasTradingEmployee::class, 'nas_trading_employee'],
        ];
    }

    #[DataProvider('companyEmployees')]
    public function test_company_employee_create_update_and_delete(string $slug, string $model, string $module): void
    {
        // The code generator uses MySQL-compatible max(code), which SQLite also understands.
        $this->postJson(route("admin.employees.{$slug}.store"), ['name' => 'Nadia'])->assertOk();
        $employee = $model::firstOrFail();
        $this->assertLogged($module, 'CREATE', 'Created employee: Nadia');

        $this->putJson(route("admin.employees.{$slug}.update", $employee), ['name' => 'Nadia Khan'])->assertOk();
        $this->assertSame('Nadia', $this->assertLogged($module, 'UPDATE', 'Updated employee: Nadia Khan')->properties['old']['name']);

        $this->deleteJson(route("admin.employees.{$slug}.destroy", $employee))->assertOk();
        $this->assertLogged($module, 'DELETE', 'Deleted employee: Nadia Khan');
    }
}

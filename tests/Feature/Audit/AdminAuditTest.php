<?php

namespace Tests\Feature\Audit;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Changes that touch no audited column of their own (access lists, passwords), and system changes
 * that must not look like an edit.
 */
class AdminAuditTest extends AuditTestCase
{
    private User $creator;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Chevron', 'NasFreights', 'NasTrading');

        foreach (['role_has_permissions'     => ['role_id', 'permission_id'], 'role_company' => ['role_id', 'company_id'],
            'chevron_expense_head_employees' => ['expense_head_id', 'employee_id']] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->unsignedBigInteger($column);
                }
            });
        }

        $this->addAuditColumns();

        $this->creator = $this->user('karim', super: true);
        $this->editor = $this->user('salam', super: true);
        $this->actingAs($this->editor);
    }

    /**
     * @return array<string, int>
     */
    private function createdByCreator(): array
    {
        return ['created_by' => $this->creator->id, 'updated_by' => $this->creator->id];
    }

    private function assertStamped(object $record, ?int $createdBy, ?int $updatedBy): void
    {
        $record = $record->fresh();

        $this->assertSame([$createdBy, $updatedBy], [$record->created_by, $record->updated_by], $record->getTable());
    }

    public function test_saving_branch_access_names_the_user_on_the_employee(): void
    {
        $employee = Employee::create(['name' => 'Rahim'] + $this->createdByCreator());
        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => 1, 'name' => 'Office']);

        $this->postJson(route('admin.employees.unified.branch-access.save', $employee), ['access' => [['company_id' => 1, 'branch_ids' => [1]]]])->assertOk();

        $this->assertStamped($employee, $this->creator->id, $this->editor->id);
    }

    public function test_changing_the_employees_of_an_expense_head_names_the_user_on_the_head(): void
    {
        $head = ChevronExpenseHead::create(['name' => 'Wharf'] + $this->createdByCreator());
        $employee = Employee::create(['name' => 'Rahim', 'is_active' => 1]);

        $this->signIn('salam', 1, 'chevron-lines', 'cnf', 'active_branch_id', 1);
        $this->postJson(route('chevron.settings.expense-heads.employees.sync', $head), ['employee_ids' => [$employee->id]])->assertOk();

        $this->assertStamped($head, $this->creator->id, $this->editor->id);
    }

    public function test_changing_only_the_permissions_of_a_role_names_the_user_on_the_role(): void
    {
        $role = Role::create(['name' => 'Clerk', 'guard_name' => 'web'] + $this->createdByCreator());
        DB::table('permissions')->insert(['id' => 1, 'name' => 'cnf.job.view']);

        $this->put(route('admin.roles.update', $role), ['name' => 'Clerk', 'permission_ids' => [1]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, DB::table('role_has_permissions')->count());
        $this->assertStamped($role, $this->creator->id, $this->editor->id);
    }

    public function test_a_password_change_names_the_user_themselves(): void
    {
        $user = $this->user('nadia');
        $this->actingAs($user);

        $this->put(route('profile.password'), ['current_password' => 'secret-pass', 'password' => 'another-pass', 'password_confirmation' => 'another-pass'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertStamped($user, null, $user->id);
    }

    public function test_the_employee_import_names_the_importer_on_new_rows_and_unlinked_users(): void
    {
        $linked = $this->user('nadia');
        $linked->forceFill(['employee_id' => 40])->save();
        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf', 'is_active' => 1]);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['Company', 'Emp. ID', 'Name', 'Designation', 'J. Date'], ['Chevron', 'CL001', 'Mr. New', 'Officer', '1/Dec/2025']]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $this->postJson('/api/admin/employees/import', [
            'file' => new UploadedFile($path, 'employees.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertOk();

        $this->assertStamped(Employee::sole(), $this->editor->id, $this->editor->id);
        $this->assertNull($linked->fresh()->employee_id);
        $this->assertStamped($linked, null, $this->editor->id);
    }

    public function test_recalculating_a_customers_advance_balance_is_not_an_edit(): void
    {
        $this->createModelTables('Accounting');
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));
        DB::table('chevron_customers')->insert(['id' => 1, 'name' => 'Acme', 'updated_at' => '2026-01-01 00:00:00'] + $this->createdByCreator());

        ChevronCustomer::refreshAdvanceBalance(1);

        $row = DB::table('chevron_customers')->find(1);
        $this->assertSame('2026-01-01 00:00:00', $row->updated_at);
        $this->assertSame($this->creator->id, (int) $row->updated_by);
    }
}

<?php

namespace Tests\Feature\ActivityLog;

use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronItem;
use App\Models\Employee;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;

class ChevronMasterActivityLogTest extends ActivityLogTestCase
{
    use CreatesFundsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        $this->actingAs($this->user('boss', super: true))->withSession([
            'active_company_id'   => 1,
            'active_company_slug' => 'chevron-lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => 5,
        ]);
    }

    private function schema(): void
    {
        $table = function (string $name, array $strings): void {
            Schema::create($name, function (Blueprint $table) use ($strings) {
                $table->id();
                foreach ($strings as $column) {
                    $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        };

        // Empty on purpose: the ledger observers find no company and do nothing.
        $table('companies', ['name', 'slug']);
        $table('chevron_branches', ['name', 'code', 'address', 'phone', 'is_active', 'is_main']);
        $table('chevron_job_types', ['name', 'code', 'is_active']);
        $table('chevron_job_type_series', ['job_type_id', 'branch_id', 'job_prefix', 'bill_prefix', 'created_by', 'updated_by']);
        $table('chevron_ports', ['branch_id', 'name', 'code', 'prefix', 'is_active']);
        $table('chevron_services', ['name', 'is_active']);
        $table('chevron_expense_categories', ['name', 'is_bill', 'is_job', 'description', 'is_active']);
        $table('chevron_expense_heads', ['name', 'expense_category_id', 'is_bill', 'is_job', 'type', 'amount', 'is_active', 'is_customs_duty', 'is_less_e_payment']);
        $table('chevron_items', ['item_code', 'item_name', 'supplier', 'purchase_unit', 'description', 'remarks', 'status', 'item_price',
            'availability_in_po', 'availability_in_so', 'image']);
        $table('chevron_customers', ['id_prefix', 'customer_id', 'code', 'bill_format', 'name', 'branch_id', 'owner_name', 'address', 'phone', 'fax', 'mobile', 'email',
            'sales_person', 'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid', 'contact_person_details', 'country', 'division', 'district',
            'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password', 'status', 'taxscope', 'discount', 'commission',
            'credit_limit', 'limit_days', 'security_deposit', 'maturity_days', 'prefix', 'advance_balance']);
        $table('employees', ['name', 'code', 'is_active']);

        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
        });

        $this->createFundsTable('chevron-lines');
    }

    private function assertLogged(string $module, string $event, string $description): Activity
    {
        $activity = $this->lastActivity();

        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame([1, 5], [(int) $activity->company_id, (int) $activity->branch_id]);

        return $activity;
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>, array<string, mixed>, string}>
     */
    public static function masters(): array
    {
        return [
            'fund account' => ['chevron.settings.accounts', 'chevron_account', 'account',
                ['account_no' => '100', 'account_name' => 'Main', 'fund_type' => 'Bank'],
                ['account_no' => '100', 'account_name' => 'Second', 'fund_type' => 'Bank'], 'account_name'],
            'branch' => ['chevron.settings.branches', 'chevron_branch', 'branch',
                ['name' => 'Dhaka', 'code' => 'DHK'], ['name' => 'Dhaka HQ', 'code' => 'DHK'], 'name'],
            'job type' => ['chevron.settings.job-types', 'chevron_job_type', 'job type',
                ['name' => 'Import', 'code' => 'IMP'], ['name' => 'Import Sea', 'code' => 'IMP'], 'name'],
            'port' => ['chevron.settings.ports', 'chevron_port', 'port',
                ['name' => 'CTG', 'code' => 'CTG'], ['name' => 'Chittagong', 'code' => 'CTG'], 'name'],
            'service' => ['chevron.settings.services', 'chevron_service', 'service',
                ['name' => 'Sea'], ['name' => 'Air'], 'name'],
            'expense category' => ['chevron.settings.expense-categories', 'chevron_expense_category', 'expense category',
                ['name' => 'Port', 'is_job' => 1], ['name' => 'Port Charges', 'is_job' => 1], 'name'],
        ];
    }

    #[DataProvider('masters')]
    public function test_master_create_update_and_delete(string $route, string $module, string $noun, array $create, array $update, string $field): void
    {
        $this->postJson(route("{$route}.store"), $create)->assertOk();
        $id = (int) Activity::query()->value('subject_id');
        $this->assertSame($create[$field], $this->assertLogged($module, 'CREATE', "Created {$noun}: {$create[$field]}")->properties['attributes'][$field]);

        $this->putJson(route("{$route}.update", $id), $update)->assertOk();
        $activity = $this->assertLogged($module, 'UPDATE', "Updated {$noun}: {$update[$field]}");
        $this->assertSame($create[$field], $activity->properties['old'][$field]);
        $this->assertSame([$field], array_keys($activity->properties['attributes']), 'Only the changed field.');

        $this->deleteJson(route("{$route}.destroy", $id))->assertOk();
        $this->assertSame($update[$field], $this->assertLogged($module, 'DELETE', "Deleted {$noun}: {$update[$field]}")->properties['old'][$field]);
    }

    public function test_only_one_branch_stays_the_main_branch(): void
    {
        $this->postJson(route('chevron.settings.branches.store'), ['name' => 'Dhaka', 'code' => 'DHK', 'is_main' => 1])->assertOk();
        $this->postJson(route('chevron.settings.branches.store'), ['name' => 'Chittagong', 'code' => 'CTG', 'is_main' => 1])->assertOk();

        [$dhaka, $port] = ChevronBranch::orderBy('id')->get()->all();
        $this->assertSame([false, true], [$dhaka->is_main, $port->is_main]);
        $this->assertSame(['is_main'], array_keys($this->assertLogged('chevron_branch', 'UPDATE', 'Updated branch: Dhaka')->properties['old']));

        $this->putJson(route('chevron.settings.branches.update', $dhaka), ['name' => 'Dhaka', 'code' => 'DHK', 'is_main' => 1])->assertOk();
        $this->assertSame([true, false], [$dhaka->fresh()->is_main, $port->fresh()->is_main]);

        $rows = $this->getJson(route('chevron.settings.branches.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data');
        $badges = array_column($rows, 'main_badge', 'name');
        $this->assertStringContainsString('>Main</span>', $badges['Dhaka']);
        $this->assertStringNotContainsString('>Main</span>', $badges['Chittagong']);

        $this->putJson(route('chevron.settings.branches.update', $dhaka), ['name' => 'Dhaka', 'code' => 'DHK', 'is_main' => 0])->assertOk();
        $this->assertSame([false, false], [$dhaka->fresh()->is_main, $port->fresh()->is_main]);
    }

    public function test_customer_changes_never_store_the_portal_password(): void
    {
        $this->postJson(route('chevron.stakeholders.customers.store'), [
            'id_prefix' => 'CL', 'name' => 'ABC', 'prefix' => 'ABC', 'portal_password' => 'secret-portal', 'portal_password_confirm' => 'secret-portal',
        ])->assertOk();

        $customer = ChevronCustomer::firstOrFail();
        $activity = $this->assertLogged('chevron_customer', 'CREATE', 'Created customer: ABC');
        $this->assertSame('[REDACTED]', $activity->properties['attributes']['portal_password']);

        $this->putJson(route('chevron.stakeholders.customers.update', $customer), [
            'name' => 'ABC Ltd', 'prefix' => 'ABC', 'portal_password' => 'another-portal', 'portal_password_confirm' => 'another-portal',
        ])->assertOk();

        $activity = $this->assertLogged('chevron_customer', 'UPDATE', 'Updated customer: ABC Ltd');
        $this->assertSame('ABC', $activity->properties['old']['name']);
        $this->assertSame('[REDACTED]', $activity->properties['attributes']['portal_password']);
        $this->assertStringNotContainsString('portal-', $activity->properties->toJson());
        $this->assertStringNotContainsString($customer->fresh()->portal_password, $activity->properties->toJson());

        $this->deleteJson(route('chevron.stakeholders.customers.destroy', $customer))->assertOk();
        $this->assertLogged('chevron_customer', 'DELETE', 'Deleted customer: ABC Ltd');
    }

    public function test_item_create_quick_create_update_and_delete(): void
    {
        $this->postJson(route('chevron.settings.items.store'), ['item_name' => 'Seal', 'purchase_unit' => 'pcs', 'item_price' => 5])->assertOk();
        $item = ChevronItem::firstOrFail();
        $this->assertLogged('chevron_item', 'CREATE', "Created item: {$item->item_code} Seal");

        $this->postJson(route('chevron.settings.items.quick-store'), ['item_name' => 'Tape'])->assertOk();
        $this->assertLogged('chevron_item', 'CREATE', 'Created item: '.ChevronItem::where('item_name', 'Tape')->value('item_code').' Tape');

        $this->putJson(route('chevron.settings.items.update', $item), [
            'item_code' => $item->item_code, 'item_name' => 'Seal Big', 'purchase_unit' => 'pcs', 'item_price' => 7,
        ])->assertOk();
        $this->assertSame('Seal', $this->assertLogged('chevron_item', 'UPDATE', "Updated item: {$item->item_code} Seal Big")->properties['old']['item_name']);

        $this->deleteJson(route('chevron.settings.items.destroy', $item))->assertOk();
        $this->assertLogged('chevron_item', 'DELETE', "Deleted item: {$item->item_code} Seal Big");
    }

    public function test_expense_head_changes_show_the_employees_added_and_removed(): void
    {
        $categoryId = DB::table('chevron_expense_categories')->insertGetId(['name' => 'Port', 'is_job' => 1, 'is_bill' => 0]);
        $rahim = Employee::create(['name' => 'Rahim', 'code' => 'E1', 'is_active' => true]);
        $karim = Employee::create(['name' => 'Karim', 'is_active' => true]);
        $payload = ['name' => 'Wharf', 'expense_category_id' => $categoryId, 'type' => 'External', 'is_job' => 1, 'employee_ids' => [$rahim->id]];

        $this->postJson(route('chevron.settings.expense-heads.store'), $payload)->assertOk();
        $head = ChevronExpenseHead::firstOrFail();
        $this->assertSame('Rahim (E1)', $this->assertLogged('chevron_expense_head', 'CREATE', 'Created expense head: Wharf')->properties['attributes']['employees_added']);

        $this->putJson(route('chevron.settings.expense-heads.update', $head), ['name' => 'Wharfage', 'employee_ids' => [$karim->id]] + $payload)->assertOk();
        $activity = $this->assertLogged('chevron_expense_head', 'UPDATE', 'Updated expense head: Wharfage');
        $this->assertSame('Wharf', $activity->properties['old']['name']);
        $this->assertSame('Rahim (E1)', $activity->properties['old']['employees_removed']);
        $this->assertSame('Karim', $activity->properties['attributes']['employees_added']);

        $this->postJson(route('chevron.settings.expense-heads.employees.sync', $head), ['employee_ids' => [$karim->id, $rahim->id]])->assertOk();
        $activity = $this->assertLogged('chevron_expense_head', 'EMPLOYEES', 'Changed expense head employees: Wharfage');
        $this->assertSame('Rahim (E1)', $activity->properties['attributes']['employees_added']);
        $this->assertArrayNotHasKey('old', $activity->properties->toArray());

        $this->deleteJson(route('chevron.settings.expense-heads.destroy', $head))->assertOk();
        $activity = $this->assertLogged('chevron_expense_head', 'DELETE', 'Deleted expense head: Wharfage');
        $this->assertStringContainsString('Karim', $activity->properties['old']['employees_removed']);
    }
}

<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesFundsTable;

/**
 * Every list with an edit dialog sends the names with its rows, and its edit button is one the
 * dialog script (shared/audit/_modal-script) knows.
 */
class AuditListDialogTest extends AuditTestCase
{
    use CreatesFundsTable;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron', 'NasFreights', 'NasTrading');
        $this->addAuditColumns();
        // acc_funds has audit columns of its own, so it comes from its migration and not from the model.
        Schema::drop('acc_funds');
        $this->createFundsTable(null);

        foreach (['role_has_permissions'     => ['role_id', 'permission_id'], 'role_company' => ['role_id', 'company_id'],
            'chevron_expense_head_employees' => ['expense_head_id', 'employee_id'],
            'chevron_employee_customers'     => ['employee_id', 'customer_id']] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->unsignedBigInteger($column);
                }
            });
        }

        $this->user = $this->user('karim', super: true);

        foreach ([1 => ['chevron-lines', 'cnf'], 2 => ['nas-freights', 'freight'], 3 => ['nas-trading', 'trading']] as $id => [$slug, $type]) {
            DB::table('companies')->insert(['id' => $id, 'name' => $slug, 'slug' => $slug, 'type' => $type, 'is_active' => 1]);
        }
    }

    /**
     * @return array<string, array{string, string}> list route => its table
     */
    public static function lists(): array
    {
        $lists = [
            'admin.accounting.accounts'                    => 'acc_accounts',
            'admin.designations'                           => 'designations',
            'admin.employees'                              => 'employees',
            'admin.employees.nas-freights'                 => 'nas_freights_employees',
            'admin.employees.nas-trading'                  => 'nas_trading_employees',
            'chevron.settings.accounts'                    => 'acc_funds',
            'chevron.settings.branches'                    => 'chevron_branches',
            'chevron.settings.expense-categories'          => 'chevron_expense_categories',
            'chevron.settings.expense-heads'               => 'chevron_expense_heads',
            'chevron.settings.items'                       => 'chevron_items',
            'chevron.settings.job-types'                   => 'chevron_job_types',
            'chevron.settings.ports'                       => 'chevron_ports',
            'chevron.settings.services'                    => 'chevron_services',
            'chevron.stakeholders.customers'               => 'chevron_customers',
            'nas-freights.settings.banks'                  => 'acc_funds',
            'nas-freights.settings.bill-item-descriptions' => 'nas_freights_bill_item_descriptions',
            'nas-freights.settings.branches'               => 'nas_freights_branches',
            'nas-freights.settings.container-types'        => 'nas_freights_container_types',
            'nas-freights.settings.expense-categories'     => 'nas_freights_expense_categories',
            'nas-freights.settings.expense-heads'          => 'nas_freights_expense_heads',
            'nas-freights.settings.overseas-agents'        => 'nas_freights_overseas_agents',
            'nas-freights.settings.package-types'          => 'nas_freights_package_types',
            'nas-freights.settings.shipping-carriers'      => 'nas_freights_shipping_carriers',
            'nas-freights.stakeholders.customers'          => 'nas_freights_customers',
            'nas-freights.stakeholders.suppliers'          => 'nas_freights_suppliers',
            'nas-freights.vehicles'                        => 'nas_freights_vehicles',
            'nas-trading.banks'                            => 'acc_funds',
            'nas-trading.cnf-agents'                       => 'nas_trading_cnf_agents',
            'nas-trading.customers'                        => 'nas_trading_customers',
            'nas-trading.expense-heads'                    => 'nas_trading_expense_heads',
            'nas-trading.importers'                        => 'nas_trading_importers',
            'nas-trading.items'                            => 'nas_trading_items',
            'nas-trading.ports'                            => 'nas_trading_ports',
            'nas-trading.psi-companies'                    => 'nas_trading_psi_companies',
            'nas-trading.settings.branches'                => 'nas_trading_branches',
            'nas-trading.suppliers'                        => 'nas_trading_suppliers',
            'nas-trading.transport-companies'              => 'nas_trading_transport_companies',
        ];

        return array_map(null, array_combine(array_keys($lists), array_map(null, array_keys($lists), array_values($lists))));
    }

    /**
     * One row filled for whatever the list filters or joins on.
     */
    private function row(string $table, int $companyId): void
    {
        $row = ['created_by' => $this->user->id, 'updated_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()];
        $values = [
            'branch_id'    => 1, 'is_active' => 1, 'status' => 'Active', 'current_status' => 'Active', 'name' => 'Sample',
            'company_name' => 'Sample', 'level' => 4, 'is_group' => 0, 'code' => '0101010001', 'type' => 'asset', 'nature' => 'dr',
        ];

        // Funds of all companies share one table, so the row says whose it is.
        if ($table === 'acc_funds') {
            $values += ['company_id' => $companyId, 'fund_type' => 'Bank', 'account_name' => 'Sample'];
        }

        DB::table($table)->insert($row + array_intersect_key($values, array_flip(Schema::getColumnListing($table))));
    }

    #[DataProvider('lists')]
    public function test_list_rows_carry_the_names_and_a_known_edit_button(string $route, string $table): void
    {
        $this->row($table, str_starts_with($route, 'nas-freights') ? 2 : (str_starts_with($route, 'nas-trading') ? 3 : 1));

        $this->actingAs($this->user)->withSession([
            'active_company_id'       => str_starts_with($route, 'nas-freights') ? 2 : (str_starts_with($route, 'nas-trading') ? 3 : 1),
            'active_company_slug'     => str_starts_with($route, 'nas-freights') ? 'nas-freights' : (str_starts_with($route, 'nas-trading') ? 'nas-trading' : 'chevron-lines'),
            'active_company_type'     => str_starts_with($route, 'nas-freights') ? 'freight' : (str_starts_with($route, 'nas-trading') ? 'trading' : 'cnf'),
            'active_branch_id'        => 1,
            'nas_freights_branch_id'  => 1,
            'nas_trading_branch_id'   => 1,
        ]);

        $row = $this->get(route("{$route}.index", ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data.0');

        $this->assertNotNull($row, 'The list returned no row.');
        $this->assertSame('Karim', $row['audit_info']['created_by'] ?? null);
        $this->assertSame('Karim', $row['audit_info']['updated_by'] ?? null);
        $this->assertMatchesRegularExpression('/class="[^"]*\bbtn-(edit|edit-nf|edit-nt|view-employee|manage-access)\b/', implode(' ', array_filter($row, 'is_string')));
    }
}

<?php

namespace Tests\Feature\Audit;

use App\Models\Chevron\ChevronBranch;
use App\Models\NasTrading\NasTradingLc;
use App\Models\NasTrading\NasTradingLcExpense;
use App\Models\NasTrading\NasTradingShipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\CreatesFundsTable;

/**
 * Who created and last updated a record is shown on its view page and sent with list rows.
 */
class AuditScreenTest extends AuditTestCase
{
    use CreatesFundsTable;

    private User $creator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Chevron', 'NasTrading');
        $this->addAuditColumns();
        $this->createFundsTable(null);

        $this->creator = $this->user('karim', super: true);
        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf', 'is_active' => 1]);
        DB::table('companies')->insert(['id' => 3, 'name' => 'NAS Trading', 'slug' => 'nas-trading', 'type' => 'trading', 'is_active' => 1]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function branchRows(): array
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', 1);

        return $this->get(route('chevron.settings.branches.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }

    public function test_list_rows_name_the_creator_and_updater(): void
    {
        $editor = User::create(['name' => 'Salam <b>', 'username' => 'salam', 'password' => 'secret-pass']);
        ChevronBranch::create(['name' => 'Office', 'code' => 'CTG', 'is_active' => 1, 'created_by' => $this->creator->id, 'updated_by' => $editor->id]);
        DB::table('chevron_branches')->update(['created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-02 18:30:00']);

        $info = $this->branchRows()[0]['audit_info'];

        // The dialog writes these as text, so a name with markup stays harmless.
        $this->assertSame(['Karim', 'Salam <b>'], [$info['created_by'], $info['updated_by']]);
        $this->assertSame(['01 Nov 2026, 10:00 AM', '02 Nov 2026, 06:30 PM'], [$info['created_at'], $info['updated_at']]);
    }

    public function test_an_old_row_reads_not_recorded(): void
    {
        ChevronBranch::create(['name' => 'Office', 'code' => 'CTG', 'is_active' => 1]);

        $info = $this->branchRows()[0]['audit_info'];

        $this->assertSame(['Not recorded', 'Not recorded'], [$info['created_by'], $info['updated_by']]);
    }

    public function test_a_view_page_shows_both_names(): void
    {
        $this->signIn('karim', 3, 'nas-trading', 'trading', 'nas_trading_branch_id');
        $shipment = NasTradingShipment::create(['shipment_no' => 'SH-1', 'created_by' => $this->creator->id]);

        $this->get(route('nas-trading.shipments.show', $shipment))
            ->assertOk()
            ->assertSeeInOrder(['Created by', 'Karim', 'Last updated by', 'Not recorded']);
    }

    public function test_the_lc_page_names_who_added_each_expense(): void
    {
        $this->signIn('karim', 3, 'nas-trading', 'trading', 'nas_trading_branch_id');
        $lc = NasTradingLc::create(['lc_no_system' => 'LC-1', 'created_by' => $this->creator->id]);
        NasTradingLcExpense::create(['lc_id' => $lc->id, 'expense_head_name' => 'Wharf', 'amount' => 10, 'created_by' => $this->creator->id]);

        $this->get(route('nas-trading.lcs.show', $lc))
            ->assertOk()
            ->assertSeeInOrder(['Wharf', 'Added by Karim']);
    }

    public function test_every_company_layout_loads_the_dialog_script(): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', 1);

        $this->get(route('chevron.settings.branches.index'))->assertOk()->assertSee('data-audit-block', false);
    }
}

<?php

namespace Tests\Feature\Audit;

use App\Models\Chevron\ChevronBill;
use App\Models\Employee;
use App\Models\NasTrading\NasTradingShipment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Last updated by" is shown with a date, so the date must move even when the same user changes
 * only the rows or the access list of a record.
 */
class AuditDateTest extends AuditTestCase
{
    /** The guard clears updated_by before a request, which would hide what these tests look for. */
    protected bool $checksAuditStamps = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron', 'NasFreights', 'NasTrading');
        $this->addAuditColumns();

        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));
        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => 1, 'name' => 'Office', 'code' => 'CTG']);
        $this->travelTo('2026-11-01 10:00:00');
    }

    public function test_editing_only_the_rows_of_a_bill_moves_its_date(): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', 1);
        DB::table('chevron_jobs')->insert(['id' => 1, 'job_no' => 'JOB-1', 'party_name' => 'Acme', 'branch_id' => 1]);
        $payload = fn (string $note) => [
            'bill_type'       => 'C&F', 'bill_date' => '2026-11-01', 'job_id' => 1, 'commission_on' => 'ASSESSABLE',
            'commission_rate' => 0, 'assessable_value' => 0, 'advance_amount' => 0,
            'rows'            => [['expense_category_id' => null, 'expense_head_id' => null, 'amount' => 500, 'note' => $note]],
        ];
        $this->post(route('chevron.cnf.bills.store'), $payload('first'))->assertSessionHasNoErrors()->assertRedirect();

        $this->travelTo('2026-11-02 10:00:00');
        $this->put(route('chevron.cnf.bills.update', ChevronBill::sole()), $payload('second'))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('2026-11-02 10:00:00', ChevronBill::sole()->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_editing_only_the_rows_of_a_shipment_moves_its_date(): void
    {
        DB::table('nas_trading_lcs')->insert(['id' => 1]);
        $this->signIn('karim', 1, 'nas-trading', 'trading', 'nas_trading_branch_id');
        $payload = fn (int $quantity) => ['lc_id' => 1, 'items' => [['item_name' => 'Cotton', 'grn_qty' => $quantity]]];
        $this->postJson(route('nas-trading.shipments.store'), $payload(5))->assertOk();

        $this->travelTo('2026-11-02 10:00:00');
        $this->putJson(route('nas-trading.shipments.update', NasTradingShipment::sole()), $payload(8))->assertOk();

        $this->assertSame('2026-11-02 10:00:00', NasTradingShipment::sole()->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_saving_branch_access_again_moves_the_employee_date(): void
    {
        $user = $this->user('karim', super: true);
        $this->actingAs($user);
        $employee = Employee::create(['name' => 'Rahim', 'created_by' => $user->id, 'updated_by' => $user->id]);

        $this->travelTo('2026-11-02 10:00:00');
        $this->postJson(route('admin.employees.unified.branch-access.save', $employee), ['access' => [['company_id' => 1, 'branch_ids' => [1]]]])->assertOk();

        $this->assertSame('2026-11-02 10:00:00', $employee->fresh()->updated_at->format('Y-m-d H:i:s'));
    }
}

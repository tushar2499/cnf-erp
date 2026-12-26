<?php

namespace Tests\Feature\ActivityLog;

use App\Models\NasTrading\NasTradingCustomerBill;
use App\Models\NasTrading\NasTradingDelivery;
use App\Models\NasTrading\NasTradingLc;
use App\Models\NasTrading\NasTradingLcBillStatement;
use App\Models\NasTrading\NasTradingLcExpense;
use App\Models\NasTrading\NasTradingShipment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;

class NasTradingActivityLogTest extends ActivityLogTestCase
{
    use CreatesFundsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        // The bill statement numbers use a MySQL function.
        DB::connection()->getPdo()->sqliteCreateFunction('SUBSTRING_INDEX', fn (?string $value, string $delimiter, int $count) => $value === null ? null : explode($delimiter, $value)[0], 3);

        $this->actingAs($this->user('boss', super: true))->withSession([
            'active_company_id'     => 3,
            'active_company_slug'   => 'nas-trading',
            'active_company_type'   => 'trading',
            'nas_trading_branch_id' => 9,
        ]);
    }

    /**
     * One table per NAS Trading model, with the columns the model may fill.
     */
    private function schema(): void
    {
        $columns = [];

        foreach (glob(app_path('Models/NasTrading/*.php')) as $file) {
            $class = 'App\\Models\\NasTrading\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;
            $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
        }

        foreach ($columns as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') ? $table->unsignedBigInteger($column)->nullable() : $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }

        $this->createFundsTable('nas-trading');
    }

    private function assertLogged(string $module, string $event, string $description): Activity
    {
        $activity = $this->lastActivity();

        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame([3, 9], [(int) $activity->company_id, (int) $activity->branch_id]);

        return $activity;
    }

    /**
     * @return array<string, array{string, string, string, string, array<string, mixed>}>
     */
    public static function masters(): array
    {
        return [
            'bank'              => ['banks', 'bank', 'bank', 'bank_name', []],
            'branch'            => ['settings.branches', 'branch', 'branch', 'name', []],
            'cnf agent'         => ['cnf-agents', 'cnf_agent', 'CNF agent', 'name', []],
            'customer'          => ['customers', 'customer', 'customer', 'company_name', []],
            'expense head'      => ['expense-heads', 'expense_head', 'expense head', 'name', ['category' => 'LC']],
            'importer'          => ['importers', 'importer', 'importer', 'name', []],
            'item'              => ['items', 'item', 'item', 'name', []],
            'port'              => ['ports', 'port', 'port', 'name', ['type' => 'Sea']],
            'psi company'       => ['psi-companies', 'psi_company', 'PSI company', 'name', []],
            'supplier'          => ['suppliers', 'supplier', 'supplier', 'company_name', []],
            'transport company' => ['transport-companies', 'transport_company', 'transport company', 'name', []],
        ];
    }

    #[DataProvider('masters')]
    public function test_master_create_update_and_delete(string $route, string $module, string $noun, string $field, array $extra): void
    {
        $route = "nas-trading.{$route}";
        $module = "nas_trading_{$module}";

        $this->postJson(route("{$route}.store"), [$field => 'First'] + $extra)->assertSuccessful();
        $id = (int) Activity::query()->value('subject_id');
        $this->assertSame('First', $this->assertLogged($module, 'CREATE', "Created {$noun}: First")->properties['attributes'][$field]);

        $this->putJson(route("{$route}.update", $id), [$field => 'Second'] + $extra)->assertOk();
        $activity = $this->assertLogged($module, 'UPDATE', "Updated {$noun}: Second");
        $this->assertSame('First', $activity->properties['old'][$field]);
        $this->assertSame('Second', $activity->properties['attributes'][$field]);

        $this->deleteJson(route("{$route}.destroy", $id))->assertOk();
        $this->assertSame('Second', $this->assertLogged($module, 'DELETE', "Deleted {$noun}: Second")->properties['old'][$field]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lcPayload(int $quantity): array
    {
        return [
            'customer_id'        => 1, 'pfi_no' => 'PFI-1',
            'items'              => [['product_name' => 'Cotton', 'qty_count' => $quantity, 'unit_price' => 5, 'line_amount' => 5 * $quantity]],
            'payments'           => [['payment_type' => 'advance', 'amount' => 100]],
            'other_charge_items' => [['name' => 'Swift', 'amount' => 20]],
            'invoices'           => [['invoice_no' => 'INV-1', 'invoice_value' => 500]],
            'bill_paid'          => [['amount' => 50]],
            'rt_values'          => [['amount' => 10]],
            'bill_of_entries'    => [['be_no' => 'BE-1', 'be_date' => '2026-11-29', 'duty_advances' => [['amount' => 30, 'date' => '2026-11-29']]]],
        ];
    }

    private function lc(): NasTradingLc
    {
        $this->postJson(route('nas-trading.lcs.store'), $this->lcPayload(10))->assertOk();

        return NasTradingLc::query()->latest('id')->firstOrFail();
    }

    public function test_lc_create_update_and_delete_with_its_rows(): void
    {
        $lc = $this->lc();
        $activity = $this->assertLogged('nas_trading_lc', 'CREATE', "Created LC: {$lc->lc_no_system}");
        $this->assertSame('Cotton, qty 10, price 5, amount 50', $activity->properties['attributes']['items']);
        $this->assertSame('advance, amount 100', $activity->properties['attributes']['payments']);
        $this->assertStringContainsString('BE-1', $activity->properties['attributes']['bills_of_entry']);
        $this->assertStringContainsString('amount 30', $activity->properties['attributes']['duty_advances']);

        $this->putJson(route('nas-trading.lcs.update', $lc), $this->lcPayload(12))->assertOk();
        $activity = $this->assertLogged('nas_trading_lc', 'UPDATE', "Updated LC: {$lc->lc_no_system}");
        $this->assertStringContainsString('qty 10', $activity->properties['old']['items']);
        $this->assertStringContainsString('qty 12', $activity->properties['attributes']['items']);
        $this->assertArrayNotHasKey('payments', $activity->properties['attributes'], 'Only what changed.');

        $this->deleteJson(route('nas-trading.lcs.destroy', $lc))->assertOk();
        $this->assertStringContainsString('qty 12', $this->assertLogged('nas_trading_lc', 'DELETE', "Deleted LC: {$lc->lc_no_system}")->properties['old']['items']);
    }

    public function test_lc_expense_create_update_and_delete(): void
    {
        $lc = $this->lc();
        $payload = fn (int $amount) => ['lc_id' => $lc->id, 'expense_head_name' => 'Wharf', 'amount' => $amount, 'posting_type' => 'Cash'];

        $this->postJson(route('nas-trading.lc-expenses.store'), $payload(100))->assertOk();
        $expense = NasTradingLcExpense::firstOrFail();
        $this->assertSame($lc->lc_no_system, $this->assertLogged('nas_trading_lc_expense', 'CREATE', 'Created LC expense: Wharf')->properties['attributes']['lc']);

        $this->putJson(route('nas-trading.lc-expenses.update', $expense), $payload(150))->assertOk();
        $this->assertSame('150', (string) $this->assertLogged('nas_trading_lc_expense', 'UPDATE', 'Updated LC expense: Wharf')->properties['attributes']['amount']);

        $this->deleteJson(route('nas-trading.lc-expenses.destroy', $expense))->assertOk();
        $this->assertLogged('nas_trading_lc_expense', 'DELETE', 'Deleted LC expense: Wharf');
    }

    public function test_shipment_create_update_and_delete(): void
    {
        $lc = $this->lc();
        $payload = fn (int $quantity) => ['lc_id' => $lc->id, 'items' => [['item_name' => 'Cotton', 'grn_qty' => $quantity]], 'costs' => [['cost_head' => 'Freight', 'amount' => 70]]];

        $this->postJson(route('nas-trading.shipments.store'), $payload(5))->assertOk();
        $shipment = NasTradingShipment::firstOrFail();
        $activity = $this->assertLogged('nas_trading_shipment', 'CREATE', "Created shipment: {$shipment->shipment_no}");
        $this->assertSame('Cotton, qty 5', $activity->properties['attributes']['items']);
        $this->assertSame('Freight, amount 70', $activity->properties['attributes']['costs']);

        $this->putJson(route('nas-trading.shipments.update', $shipment), $payload(8))->assertOk();
        $this->assertSame('Cotton, qty 8', $this->assertLogged('nas_trading_shipment', 'UPDATE', "Updated shipment: {$shipment->shipment_no}")->properties['attributes']['items']);

        $this->deleteJson(route('nas-trading.shipments.destroy', $shipment))->assertOk();
        $this->assertLogged('nas_trading_shipment', 'DELETE', "Deleted shipment: {$shipment->shipment_no}");
    }

    public function test_customer_bill_receipt_and_delivery(): void
    {
        $lc = $this->lc();
        $payload = fn (int $amount) => ['customer_id' => 1, 'bill_date' => '2026-11-29', 'lc_id' => $lc->id, 'total_amount' => $amount,
            'items'                                   => [['description' => 'Commission', 'qty' => 1, 'unit_price' => $amount, 'amount' => $amount]]];

        $this->postJson(route('nas-trading.customer-bills.store'), $payload(900))->assertOk();
        $bill = NasTradingCustomerBill::firstOrFail();
        $this->assertSame('Commission, qty 1, price 900, amount 900', $this->assertLogged('nas_trading_customer_bill', 'CREATE', "Created bill: {$bill->bill_no}")->properties['attributes']['rows']);

        $this->putJson(route('nas-trading.customer-bills.update', $bill), $payload(950))->assertOk();
        $this->assertLogged('nas_trading_customer_bill', 'UPDATE', "Updated bill: {$bill->bill_no}");

        $this->patchJson(route('nas-trading.customer-bills.confirm', $bill))->assertOk();
        $this->assertLogged('nas_trading_customer_bill', 'CONFIRM', "Confirmed bill: {$bill->bill_no}");

        $this->postJson(route('nas-trading.deliveries.store'), ['bill_id' => $bill->id, 'delivery_address' => 'Dhaka'])->assertOk();
        $delivery = NasTradingDelivery::firstOrFail();
        $this->assertStringContainsString('Cotton', $this->assertLogged('nas_trading_delivery', 'CREATE', "Created delivery: {$delivery->delivery_no}")->properties['attributes']['rows']);

        $this->putJson(route('nas-trading.deliveries.update', $delivery), ['delivery_address' => 'Chittagong'])->assertOk();
        $this->assertSame('Dhaka', $this->assertLogged('nas_trading_delivery', 'UPDATE', "Updated delivery: {$delivery->delivery_no}")->properties['old']['delivery_address']);

        $this->patchJson(route('nas-trading.deliveries.dispatch', $delivery))->assertOk();
        $this->assertLogged('nas_trading_delivery', 'DISPATCH', "Marked as dispatched: {$delivery->delivery_no}");

        $this->patchJson(route('nas-trading.deliveries.deliver', $delivery))->assertOk();
        $this->assertSame('Delivered', $this->assertLogged('nas_trading_delivery', 'DELIVER', "Marked as delivered: {$delivery->delivery_no}")->properties['attributes']['delivery_status']);

        $this->postJson(route('nas-trading.money-receipts.store'), [
            'receipt_date' => '2026-11-29', 'customer_id' => 1, 'bill_id' => $bill->id, 'amount_received' => 950,
        ])->assertOk();
        $this->assertSame('nas_trading_money_receipt', $this->lastActivity()->log_name);
        $this->assertStringStartsWith('Created money receipt: ', $this->lastActivity()->description);
        $this->assertSame('Paid', $this->lastActivity()->properties['attributes']['bill_status']);

        // A paid bill cannot be deleted, so nothing is logged for it.
        $count = Activity::count();
        $this->deleteJson(route('nas-trading.customer-bills.destroy', $bill))->assertUnprocessable();
        $this->assertSame($count, Activity::count());

        $this->postJson(route('nas-trading.customer-bills.store'), $payload(10))->assertOk();
        $draft = NasTradingCustomerBill::query()->latest('id')->firstOrFail();
        $this->deleteJson(route('nas-trading.customer-bills.destroy', $draft))->assertOk();
        $this->assertLogged('nas_trading_customer_bill', 'DELETE', "Deleted bill: {$draft->bill_no}");
    }

    public function test_lc_bill_statement_create_update_confirm_and_delete(): void
    {
        $lc = $this->lc();
        $payload = ['customer_id' => 1, 'bill_date' => '2026-11-29', 'lc_ids' => [$lc->id], 'bill_nos' => ['B-1'], 'note' => 'first'];

        $this->postJson(route('nas-trading.lc-bill-statements.store'), $payload)->assertOk();
        $statement = NasTradingLcBillStatement::firstOrFail();
        $activity = $this->assertLogged('nas_trading_lc_bill_statement', 'CREATE', "Created LC bill statement: {$statement->bill_no}");
        $this->assertStringContainsString("LC {$lc->lc_no_system}, bill B-1", $activity->properties['attributes']['rows']);

        $this->putJson(route('nas-trading.lc-bill-statements.update', $statement), ['note' => 'second'] + $payload)->assertOk();
        $this->assertSame('second', $this->assertLogged('nas_trading_lc_bill_statement', 'UPDATE', "Updated LC bill statement: {$statement->bill_no}")->properties['attributes']['note']);

        $this->deleteJson(route('nas-trading.lc-bill-statements.destroy', $statement))->assertOk();
        $this->assertLogged('nas_trading_lc_bill_statement', 'DELETE', "Deleted LC bill statement: {$statement->bill_no}");

        $this->postJson(route('nas-trading.lc-bill-statements.store'), $payload)->assertOk();
        $second = NasTradingLcBillStatement::query()->latest('id')->firstOrFail();
        $this->patchJson(route('nas-trading.lc-bill-statements.confirm', $second))->assertOk();
        $this->assertLogged('nas_trading_lc_bill_statement', 'CONFIRM', "Confirmed LC bill statement: {$second->bill_no}");
    }
}

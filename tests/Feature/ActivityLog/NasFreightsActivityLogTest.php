<?php

namespace Tests\Feature\ActivityLog;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsRfq;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;

class NasFreightsActivityLogTest extends ActivityLogTestCase
{
    use CreatesFundsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        // Some number queries use REGEXP, which SQLite does not have built in.
        DB::connection()->getPdo()->sqliteCreateFunction('REGEXP', fn (string $pattern, ?string $value) => (int) preg_match("~{$pattern}~", (string) $value), 2);

        $this->actingAs($this->user('boss', super: true))->withSession([
            'active_company_id'      => 2,
            'active_company_slug'    => 'nas-freights',
            'active_company_type'    => 'freight',
            'nas_freights_branch_id' => 7,
        ]);
    }

    /**
     * One table per NAS Freights model, with the columns the model may fill.
     */
    private function schema(): void
    {
        $columns = [];

        foreach (glob(app_path('Models/NasFreights/*.php')) as $file) {
            $class = 'App\\Models\\NasFreights\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;
            $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
        }

        foreach ($columns + ['employees' => ['name']] as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') ? $table->unsignedBigInteger($column)->nullable() : $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }

        // Written by money receipts, supplier payments and the voucher check, so no model lists them as fillable.
        foreach (['nas_freights_customer_bills', 'nas_freights_supplier_bills'] as $bills) {
            Schema::table($bills, function (Blueprint $table) {
                foreach (['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'] as $column) {
                    $table->decimal($column, 15, 2)->default(0);
                }
            });
        }
        // The partial job link is set by the model, so it is not fillable either.
        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_booking_id')->nullable();
            $table->unsignedSmallInteger('partial_seq')->nullable();
        });
        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('source_ref')->nullable();
            $table->string('status')->nullable();
        });

        $this->createFundsTable();
    }

    private function assertLogged(string $module, string $event, string $description): Activity
    {
        $activity = $this->lastActivity();

        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame([2, 7], [(int) $activity->company_id, (int) $activity->branch_id]);

        return $activity;
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>, array<string, mixed>, string, string, string}>
     */
    public static function masters(): array
    {
        $bank = ['account_name' => 'Main', 'account_no' => '100', 'account_category' => 'Current', 'bank_name' => 'DBBL'];
        $vehicle = ['vehicle_number' => 'DHK-11', 'vehicle_class' => 'A', 'vehicle_type' => 'Truck', 'vehicle_name' => 'Old'];

        return [
            'bank'                  => ['settings.banks', 'bank', 'bank', $bank, ['account_name' => 'Second'] + $bank, 'account_name', 'DBBL 100', 'DBBL 100'],
            'bill item description' => ['settings.bill-item-descriptions', 'bill_item_description', 'bill item description',
                ['name' => 'Port fee'], ['name' => 'Port charge'], 'name', 'Port fee', 'Port charge'],
            'branch'             => ['settings.branches', 'branch', 'branch', ['name' => 'Dhaka'], ['name' => 'Chittagong'], 'name', 'Dhaka', 'Chittagong'],
            'container type'     => ['settings.container-types', 'container_type', 'container type', ['name' => '20FT'], ['name' => '40FT'], 'name', '20FT', '40FT'],
            'expense category'   => ['settings.expense-categories', 'expense_category', 'expense category', ['name' => 'Port'], ['name' => 'Sea'], 'name', 'Port', 'Sea'],
            'expense head'       => ['settings.expense-heads', 'expense_head', 'expense head',
                ['name' => 'Wharf', 'type' => 'External'], ['name' => 'Wharfage', 'type' => 'External'], 'name', 'Wharf', 'Wharfage'],
            'overseas agent' => ['settings.overseas-agents', 'overseas_agent', 'overseas agent',
                ['name' => 'Li', 'country' => 'CN'], ['name' => 'Li Wei', 'country' => 'CN'], 'name', 'Li', 'Li Wei'],
            'package type'     => ['settings.package-types', 'package_type', 'package type', ['name' => 'Box'], ['name' => 'Carton'], 'name', 'Box', 'Carton'],
            'shipping carrier' => ['settings.shipping-carriers', 'shipping_carrier', 'shipping carrier', ['name' => 'Maersk'], ['name' => 'MSC'], 'name', 'Maersk', 'MSC'],
            'supplier'         => ['stakeholders.suppliers', 'supplier', 'supplier',
                ['company_name' => 'ABC', 'taxscope' => 'Exempted'], ['company_name' => 'ABC Ltd', 'taxscope' => 'Exempted'], 'company_name', 'ABC', 'ABC Ltd'],
            'vehicle' => ['vehicles', 'vehicle', 'vehicle', $vehicle, ['vehicle_name' => 'New'] + $vehicle, 'vehicle_name', 'DHK-11', 'DHK-11'],
        ];
    }

    public function test_saving_a_lookup_returns_its_name_for_add_new(): void
    {
        foreach (['container-types' => '45FT', 'package-types' => 'Drum'] as $route => $name) {
            $this->postJson(route('nas-freights.settings.'.$route.'.store'), ['name' => $name])
                ->assertOk()
                ->assertJsonPath('name', $name);
        }
    }

    #[DataProvider('masters')]
    public function test_master_create_update_and_delete(string $route, string $module, string $noun, array $create, array $update, string $field, string $labelBefore, string $labelAfter): void
    {
        $route = "nas-freights.{$route}";
        $module = "nas_freights_{$module}";

        $this->postJson(route("{$route}.store"), $create)->assertOk();
        $id = (int) Activity::query()->value('subject_id');
        $this->assertSame($create[$field], $this->assertLogged($module, 'CREATE', "Created {$noun}: {$labelBefore}")->properties['attributes'][$field]);

        $this->putJson(route("{$route}.update", $id), $update)->assertOk();
        $activity = $this->assertLogged($module, 'UPDATE', "Updated {$noun}: {$labelAfter}");
        $this->assertSame($create[$field], $activity->properties['old'][$field]);
        $this->assertSame($update[$field], $activity->properties['attributes'][$field]);

        $this->deleteJson(route("{$route}.destroy", $id))->assertOk();
        $this->assertSame($update[$field], $this->assertLogged($module, 'DELETE', "Deleted {$noun}: {$labelAfter}")->properties['old'][$field]);
    }

    public function test_customer_changes_never_store_the_portal_password(): void
    {
        $this->postJson(route('nas-freights.stakeholders.customers.store'), [
            'business_type' => 'transport', 'id_prefix' => 'CUS-', 'name' => 'ABC', 'portal_password' => 'secret-portal', 'portal_password_confirm' => 'secret-portal',
        ])->assertOk();

        $customer = NasFreightsCustomer::firstOrFail();
        $this->assertSame('[REDACTED]', $this->assertLogged('nas_freights_customer', 'CREATE', 'Created customer: ABC')->properties['attributes']['portal_password']);

        $this->putJson(route('nas-freights.stakeholders.customers.update', $customer), ['name' => 'ABC Ltd'])->assertOk();
        $this->assertSame('ABC', $this->assertLogged('nas_freights_customer', 'UPDATE', 'Updated customer: ABC Ltd')->properties['old']['name']);

        $this->deleteJson(route('nas-freights.stakeholders.customers.destroy', $customer))->assertOk();
        $this->assertLogged('nas_freights_customer', 'DELETE', 'Deleted customer: ABC Ltd');
    }

    public function test_transport_booking_create_confirm_reject_update_and_delete(): void
    {
        $item = ['cover_van_no' => 'VAN-1', 'supplier_id' => null, 'supplier_name' => 'Rahman', 'qty' => 1, 'customer_rate' => 150, 'amount' => 150];
        $payload = [
            'booking_prefix' => 'TR', 'sales_type' => 'Local', 'job_date' => '2026-11-29', 'delivery_date' => '2026-11-30',
            'customer_id'    => DB::table('nas_freights_customers')->insertGetId(['name' => 'Shipper']),
            'cover_van_no'   => 'VAN-1', 'items' => [$item], 'products' => [['goods_name' => 'Yarn', 'qty' => 10]],
        ];

        $this->postJson(route('nas-freights.bookings.store'), $payload)->assertOk();
        $booking = NasFreightsBooking::firstOrFail();
        $activity = $this->assertLogged('nas_freights_booking', 'CREATE', "Created booking: {$booking->job_no}");
        $this->assertSame('VAN-1, Rahman, qty 1, buy 0, sell 150, amount 150', $activity->properties['attributes']['rows']);
        $this->assertSame('Yarn, qty 10', $activity->properties['attributes']['products']);

        $this->putJson(route('nas-freights.bookings.update', $booking), ['items' => [['amount' => 175] + $item]] + $payload)->assertOk();
        $activity = $this->assertLogged('nas_freights_booking', 'UPDATE', "Updated booking: {$booking->job_no}");
        $this->assertStringContainsString('amount 150', $activity->properties['old']['rows']);
        $this->assertStringContainsString('amount 175', $activity->properties['attributes']['rows']);

        $this->patchJson(route('nas-freights.bookings.confirm', $booking))->assertOk();
        $activity = $this->assertLogged('nas_freights_booking', 'CONFIRM', "Confirmed booking: {$booking->job_no}");
        $this->assertSame(['Draft', 'Approved'], [$activity->properties['old']['status'], $activity->properties['attributes']['status']]);

        $this->patchJson(route('nas-freights.bookings.reject', $booking))->assertOk();
        $this->assertLogged('nas_freights_booking', 'REJECT', "Rejected booking: {$booking->job_no}");

        $this->deleteJson(route('nas-freights.bookings.destroy', $booking))->assertOk();
        $this->assertStringContainsString('VAN-1', $this->assertLogged('nas_freights_booking', 'DELETE', "Deleted booking: {$booking->job_no}")->properties['old']['rows']);
    }

    public function test_import_and_export_bookings_with_quick_created_parties(): void
    {
        $customerId = DB::table('nas_freights_customers')->insertGetId(['name' => 'Shipper']);

        foreach ([
            ['freight-import-bookings', NasFreightsFreightBooking::class, 'freight_booking_no', 'nas_freights_import_booking'],
            ['freight-export-bookings', NasFreightsFreightExportBooking::class, 'export_booking_no', 'nas_freights_export_booking'],
        ] as [$route, $model, $number, $module]) {
            $payload = ['booking_date' => '2026-11-29', 'customer_id' => $customerId, 'service_type' => 'Sea', 'currency' => 'USD', 'exchange_rate' => 100, 'status' => 'Draft', 'remarks' => 'first',
                'items'                => [['item_type' => 'container', 'container_size' => '20FT', 'quantity' => 2]]];

            $this->post(route("nas-freights.{$route}.store"), $payload)->assertSessionHasNoErrors();
            $booking = $model::firstOrFail();
            $activity = $this->assertLogged($module, 'CREATE', "Created booking: {$booking->$number}");
            $this->assertStringContainsString('container, 20FT', $activity->properties['attributes']['rows']);

            $this->put(route("nas-freights.{$route}.update", $booking), ['remarks' => 'second'] + $payload)->assertSessionHasNoErrors();
            $activity = $this->assertLogged($module, 'UPDATE', "Updated booking: {$booking->fresh()->$number}");
            $this->assertSame(['first', 'second'], [$activity->properties['old']['remarks'], $activity->properties['attributes']['remarks']]);

            $this->deleteJson(route("nas-freights.{$route}.destroy", $booking))->assertOk();
            $this->assertSame('DELETE', $this->lastActivity()->event);
        }

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => 'Quick Co'])->assertOk();
        $this->assertLogged('nas_freights_customer', 'CREATE', 'Created customer: Quick Co');

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), ['name' => 'Quick Agent', 'country' => 'CN'])->assertOk();
        $this->assertLogged('nas_freights_overseas_agent', 'CREATE', 'Created overseas agent: Quick Agent');
    }

    /**
     * One Party Document as the export booking form posts it; a part left out posts empty values.
     *
     * @param  array<string, array{0: string, 1: string}>  $parts  part => [number, date]
     * @return array<string, array{no: string, date: string}>
     */
    private function partyDocument(array $parts): array
    {
        return collect(array_keys(NasFreightsFreightExportBooking::PARTY_DOCUMENT_PARTS))
            ->mapWithKeys(fn (string $part) => [$part => ['no' => $parts[$part][0] ?? '', 'date' => $parts[$part][1] ?? '']])
            ->all();
    }

    public function test_export_booking_party_documents_are_logged_one_line_each_and_only_the_changed_one_is_in_the_update(): void
    {
        $customerId = DB::table('nas_freights_customers')->insertGetId(['name' => 'Shipper']);
        $payload = ['booking_date' => '2026-11-29', 'customer_id' => $customerId, 'service_type' => 'Sea', 'currency' => 'USD', 'exchange_rate' => 100, 'status' => 'Draft',
            'party_documents'      => [$this->partyDocument(['export_bl' => ['BL-1', '2026-09-01'], 'exp' => ['EXP-1', '']])],
            'items'                => [['item_type' => 'container', 'container_size' => '20FT', 'quantity' => 2]]];

        $this->post(route('nas-freights.freight-export-bookings.store'), $payload)->assertSessionHasNoErrors();
        $booking = NasFreightsFreightExportBooking::firstOrFail();
        $attributes = $this->assertLogged('nas_freights_export_booking', 'CREATE', "Created booking: {$booking->export_booking_no}")->properties['attributes'];
        $this->assertSame('Export B/L BL-1 (01-09-2026), EXP EXP-1', $attributes['party_document_1']);
        $this->assertArrayNotHasKey('export_bls', $attributes);
        $this->assertArrayNotHasKey('exps', $attributes);

        $added = ['party_documents' => [
            $this->partyDocument(['export_bl' => ['BL-1', '2026-09-01'], 'exp' => ['EXP-1', '']]),
            $this->partyDocument(['party_invoice' => ['PI-2', '2026-09-05'], 'exp' => ['EXP-2', '']]),
        ]] + $payload;
        $this->put(route('nas-freights.freight-export-bookings.update', $booking), $added)->assertSessionHasNoErrors();
        $activity = $this->assertLogged('nas_freights_export_booking', 'UPDATE', "Updated booking: {$booking->export_booking_no}");
        $this->assertSame([], $activity->properties['old']);
        $this->assertSame(['party_document_2' => 'Party Invoice PI-2 (05-09-2026), EXP EXP-2'], $activity->properties['attributes']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking), ['party_documents' => [$this->partyDocument([])]] + $added)->assertSessionHasNoErrors();
        $activity = $this->assertLogged('nas_freights_export_booking', 'UPDATE', "Updated booking: {$booking->export_booking_no}");
        $this->assertSame([
            'party_document_1' => 'Export B/L BL-1 (01-09-2026), EXP EXP-1',
            'party_document_2' => 'Party Invoice PI-2 (05-09-2026), EXP EXP-2',
        ], $activity->properties['old']);
        $this->assertSame([], $activity->properties['attributes']);
    }

    public function test_an_update_without_the_party_documents_field_logs_no_party_document_change(): void
    {
        $customerId = DB::table('nas_freights_customers')->insertGetId(['name' => 'Shipper']);
        $payload = ['booking_date' => '2026-11-29', 'customer_id' => $customerId, 'service_type' => 'Sea', 'currency' => 'USD', 'exchange_rate' => 100, 'status' => 'Draft',
            'party_documents'      => [$this->partyDocument(['export_bl' => ['BL-1', '2026-09-01']])],
            'items'                => [['item_type' => 'container', 'container_size' => '20FT', 'quantity' => 2]]];

        $this->post(route('nas-freights.freight-export-bookings.store'), $payload)->assertSessionHasNoErrors();
        $booking = NasFreightsFreightExportBooking::firstOrFail();

        $this->put(route('nas-freights.freight-export-bookings.update', $booking), ['remarks' => 'changed'] + Arr::except($payload, ['party_documents']))->assertSessionHasNoErrors();

        $activity = $this->assertLogged('nas_freights_export_booking', 'UPDATE', "Updated booking: {$booking->export_booking_no}");
        $this->assertSame(['remarks' => 'changed'], $activity->properties['attributes']);
        $this->assertSame(1, $booking->documents()->count(), 'The B/L row is still there.');
    }

    public function test_export_booking_expense_transport_and_bill(): void
    {
        $booking = NasFreightsFreightExportBooking::create(['export_booking_no' => 'NASEXP2600001', 'branch_id' => 7]);
        $head = DB::table('nas_freights_expense_heads')->insertGetId(['name' => 'Wharf']);
        $expense = fn (int $amount) => ['date' => '2026-11-29', 'rows' => [['expense_head_id' => $head, 'expense_amount' => $amount, 'approved_amount' => $amount]]];

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), $expense(100))->assertOk();
        $this->assertSame('nas_freights_export_booking_expense', $this->lastActivity()->log_name);
        $this->assertSame('CREATE', $this->lastActivity()->event);

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), $expense(250))->assertOk();
        $activity = $this->lastActivity();
        $this->assertSame('UPDATE', $activity->event);
        $this->assertStringContainsString('expense 100', $activity->properties['old']['rows']);
        $this->assertStringContainsString('Wharf', $activity->properties['attributes']['rows']);
        $this->assertStringContainsString('expense 250', $activity->properties['attributes']['rows']);

        $this->putJson(route('nas-freights.freight-export-bookings.transport.update', $booking), [
            'items' => [['cover_van_no' => 'VAN-9', 'supplier_id' => null, 'amount' => 500]],
        ])->assertOk();
        $activity = $this->assertLogged('nas_freights_export_booking_transport', 'UPDATE', 'Updated transport details: NASEXP2600001');
        $this->assertStringContainsString('VAN-9', $activity->properties['attributes']['rows']);

        $bill = fn (int $amount) => ['export_booking_id' => $booking->id, 'bill_type' => 'Customer', 'bill_date' => '2026-11-29', 'currency' => 'USD',
            'exchange_rate'                              => 100, 'items' => [['name' => 'Freight', 'amount' => $amount]]];

        $this->post(route('nas-freights.freight-export-booking-bills.store'), $bill(10))->assertSessionHasNoErrors();
        $exportBill = NasFreightsFreightExportBookingBill::firstOrFail();
        $activity = $this->assertLogged('nas_freights_export_booking_bill', 'CREATE', "Created bill: {$exportBill->bill_no}");
        $this->assertSame('Freight, amount 10.00, bdt 1000.00', $activity->properties['attributes']['rows']);

        $this->put(route('nas-freights.freight-export-booking-bills.update', $exportBill), $bill(20))->assertSessionHasNoErrors();
        $this->assertStringContainsString('amount 20', $this->assertLogged('nas_freights_export_booking_bill', 'UPDATE', "Updated bill: {$exportBill->bill_no}")->properties['attributes']['rows']);

        $this->deleteJson(route('nas-freights.freight-export-booking-bills.destroy', $exportBill))->assertOk();
        $this->assertLogged('nas_freights_export_booking_bill', 'DELETE', "Deleted bill: {$exportBill->bill_no}");
    }

    public function test_import_booking_expense_create_update_and_delete_with_its_job(): void
    {
        $job = NasFreightsFreightBooking::create(['freight_booking_no' => 'FIB-1', 'branch_id' => 7]);
        $head = DB::table('nas_freights_expense_heads')->insertGetId(['name' => 'Wharf']);
        $url = route('nas-freights.freight-import-bookings.expense.update', $job);
        $payload = fn (int $amount) => ['date' => '2026-11-29', 'rows' => [['expense_head_id' => $head, 'expense_amount' => $amount, 'approved_amount' => $amount]]];

        $this->putJson($url, $payload(100))->assertOk();
        $expense = NasFreightsFreightBookingExpense::firstOrFail();
        $this->assertLogged('nas_freights_booking_expense', 'CREATE', "Created booking expense: {$expense->expense_no}");

        $this->putJson($url, $payload(300))->assertOk();
        $activity = $this->assertLogged('nas_freights_booking_expense', 'UPDATE', "Updated booking expense: {$expense->expense_no}");
        $this->assertStringContainsString('expense 300', $activity->properties['attributes']['rows']);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $job))->assertOk();
        $this->assertSame(0, NasFreightsFreightBookingExpense::count());
        $this->assertTrue(Activity::where('log_name', 'nas_freights_booking_expense')->where('event', 'DELETE')->exists());
    }

    public function test_customer_bill_and_its_money_receipt(): void
    {
        $customer = NasFreightsCustomer::create(['name' => 'Acme Traders', 'branch_id' => 7]);
        $payload = fn (string $note) => [
            'from_date'   => '2026-11-01', 'to_date' => '2026-11-29', 'bill_date' => '2026-11-29', 'delivery_type' => 'Local', 'bill_type' => 'Regular',
            'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'note'        => $note,
            'items'       => json_encode([['booking_id' => null, 'booking_item_id' => null, 'booking_date' => null, 'delivery_date' => null,
                'item_code'                             => 'I1', 'item_name' => 'Haulage', 'location' => 'Dhaka', 'b_qty' => 1, 'd_qty' => 1, 'due_qty' => 0, 'price' => 100,
                'disc_percent'                          => 0, 'discount' => 0, 'demurrage_day' => 0, 'demurrage_amount' => 0, 'line_amount' => 100]]),
        ];

        $this->postJson(route('nas-freights.customer-bills.store'), $payload('one'))->assertOk();
        $bill = NasFreightsCustomerBill::firstOrFail();
        $activity = $this->assertLogged('nas_freights_customer_bill', 'CREATE', "Created bill: {$bill->bill_no}");
        $this->assertStringContainsString('Haulage, Dhaka', $activity->properties['attributes']['rows']);

        $this->putJson(route('nas-freights.customer-bills.update', $bill), $payload('two'))->assertOk();
        $this->assertSame('one', $this->assertLogged('nas_freights_customer_bill', 'UPDATE', "Updated bill: {$bill->bill_no}")->properties['old']['note']);

        $this->patchJson(route('nas-freights.customer-bills.confirm', $bill))->assertOk();
        $this->assertLogged('nas_freights_customer_bill', 'CONFIRM', "Confirmed bill: {$bill->bill_no}");

        $this->postJson(route('nas-freights.transport-money-receipts.store'), [
            'receipt_date' => '2026-11-29', 'receipt_type' => 'Bill', 'party_id' => $customer->id,
            'allocations'  => [['bill_id' => $bill->id, 'amount' => 100]],
            'items'        => [['payment_type' => 'Cash', 'amount' => 100]],
        ])->assertRedirect(route('nas-freights.transport-money-receipts.index'));
        $this->assertSame('nas_freights_money_receipt', $this->lastActivity()->log_name);
        $this->assertStringStartsWith('Created money receipt: ', $this->lastActivity()->description);
        $this->assertStringContainsString('100.00', $this->lastActivity()->properties['attributes']['allocations']);
        $this->assertSame('Paid', $bill->fresh()->status);

        $receipt = NasFreightsTransportMoneyReceipt::firstOrFail();
        $this->deleteJson(route('nas-freights.transport-money-receipts.destroy', $receipt))->assertOk();
        $this->assertStringStartsWith('Deleted money receipt: ', $this->lastActivity()->description);

        $this->deleteJson(route('nas-freights.customer-bills.destroy', $bill))->assertOk();
        $this->assertLogged('nas_freights_customer_bill', 'DELETE', "Deleted bill: {$bill->bill_no}");
    }

    public function test_payment_order_and_supplier_payment(): void
    {
        $supplierId = DB::table('nas_freights_suppliers')->insertGetId(['company_name' => 'Carrier', 'branch_id' => 7]);
        $payload = fn (int $amount) => [
            'from_date'   => '2026-11-01', 'to_date' => '2026-11-29', 'bill_date' => '2026-11-29',
            'supplier_id' => $supplierId, 'supplier_name' => 'Carrier',
            'items'       => [['booking_id' => null, 'booking_item_id' => null, 'booking_date' => null, 'entry_date' => null, 'item_name' => 'Haulage', 'line_amount' => $amount]],
        ];

        $this->postJson(route('nas-freights.supplier-bills.store'), $payload(100))->assertOk();
        $bill = NasFreightsSupplierBill::firstOrFail();
        $this->assertLogged('nas_freights_supplier_bill', 'CREATE', "Created payment order: {$bill->pay_order_no}");

        $this->putJson(route('nas-freights.supplier-bills.update', $bill), $payload(180))->assertOk();
        $this->assertStringContainsString('amount 180', $this->assertLogged('nas_freights_supplier_bill', 'UPDATE', "Updated payment order: {$bill->pay_order_no}")->properties['attributes']['rows']);

        $this->patchJson(route('nas-freights.supplier-bills.confirm', $bill))->assertOk();
        $this->assertLogged('nas_freights_supplier_bill', 'CONFIRM', "Confirmed payment order: {$bill->pay_order_no}");

        $payment = fn (int $amount) => [
            'payment_date' => '2026-11-29', 'payment_for' => 'Bill', 'party_id' => $supplierId,
            'allocations'  => [['bill_id' => $bill->id, 'amount' => $amount]],
            'items'        => [['payment_type' => 'Cash', 'amount' => $amount]],
        ];

        $this->post(route('nas-freights.supplier-payments.store'), $payment(180))->assertSessionHasNoErrors();
        $saved = NasFreightsSupplierPayment::firstOrFail();
        $this->assertLogged('nas_freights_supplier_payment', 'CREATE', "Created supplier payment: {$saved->payment_no}");

        $this->put(route('nas-freights.supplier-payments.update', $saved), $payment(100))->assertSessionHasNoErrors();
        $this->assertLogged('nas_freights_supplier_payment', 'UPDATE', "Updated supplier payment: {$saved->payment_no}");

        // A paid bill is deleted only after its payments are.
        $this->deleteJson(route('nas-freights.supplier-payments.destroy', $saved))->assertOk();
        $this->assertLogged('nas_freights_supplier_payment', 'DELETE', "Deleted supplier payment: {$saved->payment_no}");

        $this->deleteJson(route('nas-freights.supplier-bills.destroy', $bill))->assertOk();
        $this->assertLogged('nas_freights_supplier_bill', 'DELETE', "Deleted payment order: {$bill->pay_order_no}");
    }

    public function test_rfq_create_status_convert_update_and_delete(): void
    {
        $payload = ['rfq_date' => '2026-11-29', 'type' => 'import', 'service_type' => 'Sea', 'remarks' => 'first', 'items' => [['item_type' => 'container', 'container_size' => '40FT', 'quantity' => 1]]];

        $this->post(route('nas-freights.rfqs.store'), $payload)->assertSessionHasNoErrors();
        $rfq = NasFreightsRfq::firstOrFail();
        $this->assertStringContainsString('40FT', $this->assertLogged('nas_freights_rfq', 'CREATE', "Created RFQ: {$rfq->rfq_no}")->properties['attributes']['rows']);

        $this->patch(route('nas-freights.rfqs.update-status', $rfq), ['status' => 'Win'])->assertSessionHasNoErrors();
        $this->assertSame('Win', $this->assertLogged('nas_freights_rfq', 'STATUS_CHANGE', "Changed RFQ status: {$rfq->rfq_no}")->properties['attributes']['status']);

        $this->post(route('nas-freights.rfqs.booking-jobs.store', $rfq), [
            'booking_date' => '2026-11-29', 'service_type' => 'Sea',
            'customer_id'  => DB::table('nas_freights_customers')->insertGetId(['name' => 'Shipper']),
        ])->assertSessionHasNoErrors();
        $number = NasFreightsFreightBooking::value('freight_booking_no');
        $this->assertSame($number, $this->assertLogged('nas_freights_rfq', 'CONVERT', "Converted RFQ: {$rfq->rfq_no}")->properties['attributes']['freight_booking']);

        $this->put(route('nas-freights.rfqs.update', $rfq), ['remarks' => 'second'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('second', $this->assertLogged('nas_freights_rfq', 'UPDATE', "Updated RFQ: {$rfq->rfq_no}")->properties['attributes']['remarks']);

        $this->deleteJson(route('nas-freights.rfqs.destroy', $rfq))->assertOk();
        $this->assertLogged('nas_freights_rfq', 'DELETE', "Deleted RFQ: {$rfq->rfq_no}");
    }
}

<?php

namespace Tests\Feature\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBank;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsExportMoneyReceipt as Receipt;
use App\Models\NasFreights\NasFreightsExportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsExportMoneyReceiptItem;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingBillItem;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Models\NasFreights\NasFreightsImportMoneyReceipt;
use App\Models\NasFreights\NasFreightsImportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsImportMoneyReceiptItem;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use ReflectionProperty;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class ExportMoneyReceiptTest extends TestCase
{
    use CreatesFundsTable;

    private const BRANCH = 1;

    private const MIGRATIONS = [
        '2026_11_12_111641_create_nas_freights_banks_table',
        '2026_09_28_213002_create_nas_freights_freight_export_booking_bills_table',
        '2026_09_28_213003_create_nas_freights_freight_export_booking_bill_items_table',
        '2026_10_06_123637_add_vat_to_nas_freights_freight_export_booking_bills_table',
        '2026_11_08_113050_add_bill_prefix_columns_to_nas_freights_freight_export_booking_bills_table',
        '2026_11_11_173822_add_attention_designation_to_nas_freights_freight_export_booking_bills_table',
        '2026_11_12_113329_add_bank_id_to_nas_freights_freight_export_booking_bills_table',
        '2026_12_23_134306_add_note_to_nas_freights_freight_export_booking_bill_items_table',
        '2026_12_23_150001_create_nas_freights_freight_import_booking_bills_table',
        '2026_12_24_000002_create_nas_freights_freight_receipts_tables',
        '2026_12_24_100001_create_nas_freights_export_money_receipt_tables',
        '2026_12_24_100003_create_nas_freights_import_money_receipt_tables',
    ];

    private const ROUTE = 'nas-freights.export-money-receipts.';

    private NasFreightsCustomer $customer;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();

        $this->actingAs($this->makeUser('boss', true))->withSession([
            'active_company_id'        => 2,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => self::BRANCH,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);

        $this->customer = NasFreightsCustomer::create(['name' => 'Acme Traders', 'branch_id' => self::BRANCH]);
    }

    /**
     * Bill, bank and receipt tables come from their migrations; every other NAS Freights table gets the
     * columns its model may fill (the full migration chain is MySQL-only).
     */
    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        $fromMigrations = array_map(fn (string $class) => (new $class)->getTable(), [
            NasFreightsBank::class, NasFreightsFreightExportBookingBill::class, NasFreightsFreightExportBookingBillItem::class,
            NasFreightsFreightImportBookingBill::class,
            Receipt::class, NasFreightsExportMoneyReceiptItem::class, NasFreightsExportMoneyReceiptAllocation::class,
            NasFreightsImportMoneyReceipt::class, NasFreightsImportMoneyReceiptItem::class, NasFreightsImportMoneyReceiptAllocation::class,
        ]);
        $fromMigrations[] = (new NasFreightsFreightImportBookingBill)->items()->getRelated()->getTable();
        $columns = ['employees' => ['name'], 'companies' => ['name', 'slug', 'address', 'phone']];

        foreach (glob(app_path('Models/NasFreights/*.php')) as $file) {
            $class = 'App\\Models\\NasFreights\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;

            if (! in_array($model->getTable(), $fromMigrations, true)) {
                $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
            }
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

        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->createFundsTable();
    }

    public function test_the_receipt_link_sits_in_its_own_freight_menu(): void
    {
        $html = $this->get(route(self::ROUTE.'index'))->assertOk()->getContent();

        $this->assertLinkOnlyInMenu($html);
    }

    public function test_the_receipt_permission_alone_shows_its_freight_menu(): void
    {
        $clerk = $this->makeUser('clerk', false);
        (new ReflectionProperty(User::class, 'resolvedPermissionsCache'))
            ->setValue($clerk, ['freight.export-money-receipt.list']);
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($clerk);

        $html = $this->get(route(self::ROUTE.'index'))->assertOk()->getContent();

        $this->assertLinkOnlyInMenu($html);
        $this->assertStringNotContainsString('id="freightOperationsMenu"', $html);
    }

    private function assertLinkOnlyInMenu(string $html): void
    {
        $page = new DOMDocument;
        @$page->loadHTML($html);
        $links = (new DOMXPath($page))->query('//a[@href="'.route(self::ROUTE.'index').'" and contains(@class, "nav-link")]');

        $this->assertSame(1, $links->length);
        $this->assertStringContainsString('active', $links->item(0)->getAttribute('class'));
        $this->assertSame(
            'freightFreightExportMenu',
            $links->item(0)->parentNode->getAttribute('id'),
        );
        $this->assertSame('collapse show', $links->item(0)->parentNode->getAttribute('class'));
    }

    private function makeUser(string $username, bool $isSuper): User
    {
        $user = User::create(['name' => $username, 'username' => $username, 'email' => "{$username}@example.com", 'password' => 'secret']);
        $user->forceFill(['is_super' => $isSuper])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function booking(array $attributes = []): Model
    {
        $number = sprintf('FEB-%04d', ++$this->sequence);

        return NasFreightsFreightExportBooking::create($attributes + [
            'export_booking_no'           => $number, 'branch_id' => self::BRANCH, 'customer_id' => $this->customer->id,
            'booking_date'                => '2026-12-01', 'service_type' => 'Sea', 'currency' => 'BDT', 'status' => 'Draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(float $total, array $attributes = [], ?Model $booking = null): Model
    {
        $booking ??= $this->booking();

        $bill = NasFreightsFreightExportBookingBill::create($attributes + [
            'bill_no'                    => sprintf('BILL-%04d', ++$this->sequence),
            'export_booking_id'          => $booking->id,
            'branch_id'                  => self::BRANCH,
            'bill_date'                  => '2026-12-05',
            'currency'                   => 'BDT',
            'exchange_rate'              => 1,
            'total_amount'               => $total,
            'total_bdt_amount'           => $total,
            'status'                     => 'Draft',
        ] + ['bill_type' => 'Customer']);

        return $bill->fresh();
    }

    /**
     * A Bill receipt form: each row is [bill, amount, extra inputs]. Money rows default to one Cash row.
     *
     * @param  list<array{0: Model, 1: float, 2?: array<string, mixed>}>  $rows
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $rows, array $overrides = []): array
    {
        $money = array_sum(array_column($rows, 1));

        return $overrides + [
            'receipt_date'  => '2026-12-10',
            'receipt_type'  => 'Bill',
            'party_type'    => 'Customer',
            'party_id'      => $this->customer->id,
            'currency'      => 'BDT',
            'exchange_rate' => 1,
            'allocations'   => array_map(fn (array $row) => ($row[2] ?? []) + ['bill_id' => $row[0]->id, 'amount' => $row[1]], $rows),
            'items'         => $money > 0 ? [['payment_type' => 'Cash', 'amount' => $money]] : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function advanceForm(float $amount, array $overrides = []): array
    {
        return $overrides + [
            'receipt_date'  => '2026-12-09',
            'receipt_type'  => 'Advance',
            'party_type'    => 'Customer',
            'party_id'      => $this->customer->id,
            'currency'      => 'BDT',
            'exchange_rate' => 1,
            'items'         => [['payment_type' => 'Cash', 'amount' => $amount]],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): Receipt
    {
        $this->post(route(self::ROUTE.'store'), $data)->assertSessionHasNoErrors();

        return Receipt::latest('id')->firstOrFail();
    }

    private function advanceBalance(string $currency = 'BDT'): float
    {
        return (float) $this->getJson(route(self::ROUTE.'party-advance', [
            'party_type' => 'Customer', 'party_id' => $this->customer->id, 'currency' => $currency,
        ]))->assertOk()->json('balance');
    }

    private function refused(array $data, string $error): TestResponse
    {
        $count = Receipt::count();
        $response = $this->post(route(self::ROUTE.'store'), $data)->assertSessionHasErrors($error);
        $this->assertSame($count, Receipt::count(), 'A refused receipt must not be saved.');

        return $response;
    }

    public function test_a_partial_collection_leaves_a_balance(): void
    {
        $bill = $this->bill(1000, ['vat_amount' => 100]);

        $receipt = $this->save($this->form([[$bill, 400]]));

        $this->assertSame('FEMR-'.'000001', $receipt->receipt_no);
        $this->assertSame(['400.00', self::BRANCH], [$receipt->total_amount, (int) $receipt->branch_id]);
        $bill->refresh();
        $this->assertSame([400.0, 700.0, 'Partial'], [$bill->coveredAmount(), $bill->balance, $bill->collectionState()]);
        $this->assertSame(1, Activity::where('log_name', ActivityLogNameEnum::NAS_FREIGHTS_EXPORT_MONEY_RECEIPT->value)->where('event', 'CREATE')->count());

        $second = $this->save($this->form([[$bill, 700]]));

        $this->assertSame('FEMR-'.'000002', $second->receipt_no);
        $this->assertSame([0.0, 'Paid'], [$bill->fresh()->balance, $bill->fresh()->collectionState()]);
    }

    public function test_bill_rows_ask_for_ait_and_vat_before_the_amount(): void
    {
        $html = $this->get(route(self::ROUTE.'create'))->assertOk()->getContent();
        preg_match_all('/<th[^>]*>([^<]+)<\/th>/', Str::betweenFirst($html, 'id="billsTable"', '</thead>'), $headings);

        $this->assertSame(
            ['Bill No / Date', 'Booking/Job No', 'Bill Amount', 'Collected', 'Balance', 'AIT', 'VAT', 'Payable', 'Amount', 'Settle', 'Remaining'],
            $headings[1],
        );
    }

    public function test_a_fully_paid_row_is_settled_without_the_tick(): void
    {
        $full = $this->bill(1000);
        $part = $this->bill(500);

        $this->save($this->form([[$full, 900, ['ait' => 60, 'vat' => 40]], [$part, 200]]));

        $this->assertTrue(NasFreightsExportMoneyReceiptAllocation::where('bill_id', $full->id)->value('is_settled'));
        $this->assertFalse(NasFreightsExportMoneyReceiptAllocation::where('bill_id', $part->id)->value('is_settled'));
        $this->assertEquals(0, $full->fresh()->settled_amount);
    }

    public function test_the_list_has_a_search_box_per_column(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 400]]));
        $this->save($this->advanceForm(50));

        $head = Str::betweenFirst($this->get(route(self::ROUTE.'index'))->getContent(), 'id="mrTable"', '</thead>');
        $this->assertSame(7, substr_count($head, '<input'));

        $found = function (string $column, string $term): int {
            $this->app->forgetInstance('datatables.request');

            return count($this->getJson(route(self::ROUTE.'index', [
                'draw'    => 1,
                'columns' => [['data' => $column, 'name' => $column, 'searchable' => 'true', 'search' => ['value' => $term]]],
            ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'));
        };

        $this->assertSame(
            [2, 0, 1, 1],
            [$found('pay_types', 'Cash'), $found('pay_types', 'Cheque'), $found('receipt_date', '2026-12-10'), $found('reference', $bill->bill_no)],
        );
    }

    public function test_the_print_page_has_the_receipt_sheet_parts(): void
    {
        $receipt = $this->save($this->form([[$this->bill(1000), 400, ['ait' => 50, 'vat' => 100]]]));
        $advance = $this->save($this->advanceForm(50));

        $this->get(route(self::ROUTE.'print', $receipt))->assertOk()->assertSeeInOrder([
            'Received with thanks from', 'Acme Traders', 'In payment of bills', 'Bill No', 'Collected Amount', '400.00', 'Total', '400.00', 'Payment details', 'Authorized Signature', 'Printed on',
        ])->assertDontSee('>AIT<', false)->assertDontSee('>VAT<', false)->assertDontSee('>Balance<', false)
            ->assertDontSee('>Bill Date<', false)->assertDontSee('>Bill Amount<', false)->assertDontSee('1,000.00');
        $this->get(route(self::ROUTE.'print', $advance))->assertOk()->assertSeeInOrder([
            'Advance received against', 'General advance (no job)', 'Total advance', '50.00', 'Payment details',
        ]);
    }

    public function test_ait_vat_and_settle_close_a_bill_without_counting_as_money(): void
    {
        $bill = $this->bill(1000);

        $receipt = $this->save($this->form([[$bill, 800, ['ait' => 50, 'vat' => 100, 'settle' => 1]]]));

        $bill->refresh();
        $this->assertSame(['800.00', '50.00', '100.00', '50.00', '0.00'], array_map(
            fn (string $column) => number_format((float) $bill->{$column}, 2, '.', ''),
            ['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount']
        ));
        $this->assertSame([0.0, 'Settled', '800.00'], [$bill->balance, $bill->collectionState(), $receipt->total_amount]);
    }

    public function test_tax_only_collection_needs_no_payment_row(): void
    {
        $bill = $this->bill(1000);

        $receipt = $this->save($this->form([[$bill, 0, ['ait' => 30]]]));

        $this->assertSame('0.00', $receipt->total_amount);
        $this->assertSame(0, $receipt->items()->count());
        $this->assertSame(970.0, $bill->fresh()->balance);
    }

    public function test_rows_that_cannot_be_collected_are_refused(): void
    {
        $bill = $this->bill(100);
        $other = NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH]);

        $this->refused($this->form([[$bill, 0]]), 'allocations.0.amount');
        $this->refused($this->form([[$bill, 0, ['ait' => 60, 'vat' => 50]]]), 'allocations.0.ait');
        $this->refused($this->form([[$bill, 50]], ['items' => [['payment_type' => 'Cash', 'amount' => 40]]]), 'allocations');
        $this->refused($this->form([[$this->bill(100, ['currency' => 'USD']), 50]]), 'allocations.0.bill_id');
        $this->refused($this->form([[$this->bill(100, [], $this->booking(['customer_id' => $other->id])), 50]]), 'allocations.0.bill_id');
        $this->refused($this->form([[$this->bill(100, ['branch_id' => 2]), 50]]), 'allocations.0.bill_id');
        $this->refused($this->form([[$bill, 50]], ['allocations' => []]), 'allocations');
        $this->refused($this->form([[$bill, 50]], ['items' => [['payment_type' => 'Cheque', 'amount' => 50]]]), 'items.0.fund_id');

        $this->save($this->form([[$bill, 100]]));
        $this->refused($this->form([[$bill, 1]]), 'allocations.0.amount');
    }

    public function test_money_above_the_bill_becomes_an_advance_that_can_be_adjusted(): void
    {
        $first = $this->bill(1000);
        $second = $this->bill(500);

        $excessReceipt = $this->save($this->form([[$first, 1300]]));

        $first->refresh();
        $this->assertSame([0.0, 'Excess', '300.00'], [$first->balance, $first->collectionState(), number_format((float) $first->excess_amount, 2)]);
        $this->assertSame(300.0, $this->advanceBalance());

        $adjustment = fn (float $amount) => ['items' => [['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => $amount]]];
        $this->refused($this->form([[$second, 400]], $adjustment(400)), 'items');
        $this->save($this->form([[$second, 300]], $adjustment(300)));

        $this->assertSame([200.0, 0.0], [$second->fresh()->balance, $this->advanceBalance()]);

        // The excess is already used, so its receipt cannot go.
        $this->deleteJson(route(self::ROUTE.'destroy', $excessReceipt))->assertStatus(422);
        $this->assertSame(1300.0, $first->fresh()->coveredAmount() + (float) $first->fresh()->excess_amount);
        $this->assertModelExists($excessReceipt);
    }

    public function test_an_advance_cannot_be_adjusted_into_a_new_advance(): void
    {
        $this->save($this->advanceForm(500));
        $bill = $this->bill(100);

        $this->refused($this->form([[$bill, 200]], ['items' => [['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => 200]]]), 'items');
    }

    public function test_an_advance_can_be_split_by_job(): void
    {
        $job = $this->booking();
        $other = NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH]);
        $foreign = $this->booking(['customer_id' => $other->id]);
        $row = fn (Model $booking, float $amount) => ['advance_mode' => 'job', 'booking_allocations' => [['booking_id' => $booking->id, 'amount' => $amount]]];

        $this->refused($this->advanceForm(100, $row($foreign, 50)), 'booking_allocations.0.booking_id');
        $this->refused($this->advanceForm(100, $row($job, 150)), 'booking_allocations');

        $receipt = $this->save($this->advanceForm(100, $row($job, 60)));

        $this->assertSame(['60.00', '40.00'], $receipt->allocations()->orderBy('id')->pluck('amount')->all());
        $this->assertSame($job->id, (int) $receipt->allocations()->orderBy('id')->first()->booking_id);
        $this->assertSame(100.0, $this->advanceBalance());
        $this->assertSame(0.0, $this->advanceBalance('USD'));
    }

    public function test_update_and_delete_recalculate_the_bill(): void
    {
        $bill = $this->bill(1000);
        $receipt = $this->save($this->form([[$bill, 900]]));

        $this->put(route(self::ROUTE.'update', $receipt), $this->form([[$bill, 1000]]))->assertSessionHasNoErrors();

        $this->assertSame([1000.0, 0.0], [$bill->fresh()->coveredAmount(), $bill->fresh()->balance]);
        $this->assertSame(['1000.00', 1, 1], [$receipt->fresh()->total_amount, $receipt->items()->count(), $receipt->allocations()->count()]);

        $this->deleteJson(route(self::ROUTE.'destroy', $receipt))->assertOk();

        $this->assertModelMissing($receipt);
        $this->assertSame([0.0, 1000.0], [$bill->fresh()->coveredAmount(), $bill->fresh()->balance]);
    }

    public function test_a_collected_bill_and_its_job_are_protected(): void
    {
        $booking = $this->booking();
        $bill = $this->bill(1000, [], $booking);
        $this->save($this->form([[$bill, 600]]));

        [$billRoute, $bookingRoute, $data] = ['freight-export-booking-bills', 'freight-export-bookings', ['export_booking_id' => $booking->id, 'bill_type' => 'Customer']];
        $update = fn (float $amount, string $currency = 'BDT') => $this->put(route("nas-freights.{$billRoute}.update", $bill), $data + [
            'bill_date' => '2026-12-05', 'currency' => $currency, 'exchange_rate' => $currency === 'BDT' ? 1 : 120,
            'items'     => [['name' => 'Ocean freight', 'amount' => $amount]],
        ]);

        $update(500)->assertSessionHasErrors('items');
        $update(1000, 'USD')->assertSessionHasErrors('currency');
        $update(600)->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame([600.0, 0.0], [$bill->coveredAmount(), $bill->balance]);

        $this->deleteJson(route("nas-freights.{$billRoute}.destroy", $bill))->assertStatus(422);
        $this->deleteJson(route("nas-freights.{$bookingRoute}.destroy", $booking))->assertStatus(422);
        $this->assertModelExists($bill);
        $this->assertModelExists($booking);
    }

    public function test_an_export_bill_of_an_overseas_agent_is_collected_from_the_agent(): void
    {
        $agent = NasFreightsOverseasAgent::create(['name' => 'Global Agent']);
        $booking = $this->booking(['overseas_agent_id' => $agent->id]);
        $bill = $this->bill(200, ['bill_type' => 'Overseas Agent'], $booking);
        $party = ['party_type' => 'Overseas Agent', 'party_id' => $agent->id];

        $this->refused($this->form([[$bill, 50]]), 'allocations.0.bill_id');
        $receipt = $this->save($this->form([[$bill, 250]], $party));

        $this->assertSame([$agent->id, null, 'Global Agent'], [(int) $receipt->overseas_agent_id, $receipt->customer_id, $receipt->party_name]);
        $this->getJson(route('nas-freights.export-money-receipts.party-advance', $party + ['currency' => 'BDT']))->assertJson(['balance' => 50]);
        $this->assertSame(0.0, $this->advanceBalance());
    }

    public function test_export_receipts_stay_apart_from_import_and_other_branches(): void
    {
        $receipt = $this->save($this->advanceForm(100));

        $this->assertSame(0, NasFreightsImportMoneyReceipt::count());
        $this->get(route('nas-freights.import-money-receipts.show', $receipt->id))->assertNotFound();
        $this->getJson(route('nas-freights.import-money-receipts.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertJsonPath('recordsTotal', 0);

        $receipt->forceFill(['branch_id' => 2])->save();
        $this->get(route(self::ROUTE.'show', $receipt->id))->assertNotFound();
        $this->deleteJson(route(self::ROUTE.'destroy', $receipt->id))->assertNotFound();
    }

    public function test_every_screen_opens_with_its_data(): void
    {
        $bank = AccFund::factory()->create(['account_name' => 'NAS Current', 'account_no' => '001', 'account_category' => 'Current', 'bank_name' => 'City Bank']);
        $paid = $this->bill(1000);
        $open = $this->bill(500, ['bill_prefix_ref' => '_PB']);
        $receipt = $this->save($this->form([[$paid, 900, ['ait' => 100]]], [
            'currency' => 'BDT', 'items' => [['payment_type' => 'Cheque', 'fund_id' => $bank->id, 'cheque_card_no' => 'CHQ-77', 'amount' => 900]],
        ]));
        $advance = $this->save($this->advanceForm(50));

        $this->get(route(self::ROUTE.'index'))->assertOk()->assertSee('Export Money Receipt');
        $this->get(route(self::ROUTE.'create'))->assertOk()->assertSee('City Bank');
        $this->get(route(self::ROUTE.'edit', $receipt))->assertOk()->assertSee('CHQ-77');
        $this->get(route(self::ROUTE.'show', $receipt))->assertOk()->assertSee($paid->bill_no)->assertSee('AIT')->assertDontSee('Settled');
        $this->get(route(self::ROUTE.'print', $receipt))->assertOk()->assertSee($receipt->receipt_no)->assertSee('CHQ-77');
        $this->get(route(self::ROUTE.'show', $advance))->assertOk()->assertSee('General advance (no job)');
        $this->get(route(self::ROUTE.'print', $advance))->assertOk();

        $rows = $this->getJson(route(self::ROUTE.'index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $this->assertSame(['General advance', $paid->bill_no.' ('.$paid->jobRefNo().')'], array_column($rows, 'reference'));
        $this->assertStringContainsString('btn-delete', $rows[0]['action']);

        $bills = fn (array $extra = []) => $this->getJson(route(self::ROUTE.'party-bills', $extra + [
            'party_type' => 'Customer', 'party_id' => $this->customer->id, 'currency' => 'BDT',
        ]))->assertOk()->json('bills');
        $this->assertSame([[$open->id, $open->bill_no.'_PB']], array_map(fn (array $row) => [$row['id'], $row['bill_no']], $bills()));
        $this->assertSame([$paid->id, $open->id], array_column($bills(['receipt_id' => $receipt->id]), 'id'));

        $this->getJson(route(self::ROUTE.'party-bookings', ['party_type' => 'Customer', 'party_id' => $this->customer->id]))
            ->assertOk()->assertJsonCount(2, 'results');
        $this->getJson(route(self::ROUTE.'search-parties', ['party_type' => 'Customer', 'q' => 'Acme']))->assertOk();
    }

    public function test_the_bill_list_shows_what_was_collected(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 250, ['ait' => 20]]]));
        $route = 'nas-freights.freight-export-booking-bills.index';

        $row = $this->getJson(route($route), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');

        $this->assertStringContainsString('250.00', $row['received_html']);
        $this->assertStringContainsString('AIT', $row['received_html']);
        $this->assertStringContainsString('730.00', $row['balance_html']);
        $this->assertStringContainsString('Partial', $row['balance_html']);
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        $receipt = $this->save($this->advanceForm(10));
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($this->makeUser('clerk', false));

        foreach (['index', 'create', 'search-parties', 'party-bills', 'party-bookings', 'party-advance'] as $page) {
            $this->get(route(self::ROUTE.$page))->assertForbidden();
        }

        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route(self::ROUTE.$page, $receipt))->assertForbidden();
        }

        $this->post(route(self::ROUTE.'store'), $this->advanceForm(10))->assertForbidden();
        $this->put(route(self::ROUTE.'update', $receipt), $this->advanceForm(20))->assertForbidden();
        $this->delete(route(self::ROUTE.'destroy', $receipt))->assertForbidden();
        $this->assertSame(1, Receipt::count());
    }

    public function test_the_create_page_fills_the_payment_amount(): void
    {
        $this->get(route(self::ROUTE.'create'))->assertOk()
            ->assertSee('function splitPayment(target, rows, available)', false)
            ->assertSee('function spreadPayment()', false);
    }

    public function test_a_bill_receipt_from_two_accounts_saves_both_rows(): void
    {
        [$first, $second] = AccFund::factory()->count(2)
            ->sequence(['account_name' => 'NAS Current', 'account_no' => '001'], ['account_name' => 'NAS Savings', 'account_no' => '002'])
            ->create(['account_category' => 'Current', 'bank_name' => 'City Bank']);
        $bill = $this->bill(1000);

        $receipt = $this->save($this->form([[$bill, 1000]], ['items' => [
            ['payment_type' => 'Cheque', 'fund_id' => $first->id, 'cheque_card_no' => 'CHQ-1', 'amount' => 600],
            ['payment_type' => 'Cheque', 'fund_id' => $second->id, 'cheque_card_no' => 'CHQ-2', 'amount' => 400],
        ]]));

        $this->assertSame([[$first->id, 600.0], [$second->id, 400.0]], $receipt->items->map(fn ($item) => [$item->fund_id, (float) $item->amount])->all());
        $this->assertSame(0.0, (float) $bill->fresh()->balance);
    }
}

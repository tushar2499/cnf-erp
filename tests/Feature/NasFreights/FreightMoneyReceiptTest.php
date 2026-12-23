<?php

namespace Tests\Feature\NasFreights;

use App\Enums\NasFreights\FreightReceiptDirectionEnum as Direction;
use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\NasFreights\NasFreightsBank;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingBillItem;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Models\NasFreights\NasFreightsFreightReceipt as Receipt;
use App\Models\NasFreights\NasFreightsFreightReceiptAllocation;
use App\Models\NasFreights\NasFreightsFreightReceiptItem;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class FreightMoneyReceiptTest extends TestCase
{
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
    ];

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
            NasFreightsFreightImportBookingBill::class, Receipt::class, NasFreightsFreightReceiptItem::class,
            NasFreightsFreightReceiptAllocation::class,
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
    }

    private function makeUser(string $username, bool $isSuper): User
    {
        $user = User::create(['name' => $username, 'username' => $username, 'email' => "{$username}@example.com", 'password' => 'secret']);
        $user->forceFill(['is_super' => $isSuper])->save();

        return $user;
    }

    /**
     * @return array<string, array{0: Direction}>
     */
    public static function directions(): array
    {
        return ['export' => [Direction::EXPORT], 'import' => [Direction::IMPORT]];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function booking(Direction $direction, array $attributes = []): Model
    {
        $number = sprintf('%s-%04d', $direction === Direction::EXPORT ? 'FEB' : 'FIB', ++$this->sequence);

        return $direction->bookingModel()::create($attributes + [
            $direction->bookingNoColumn() => $number, 'branch_id' => self::BRANCH, 'customer_id' => $this->customer->id,
            'booking_date'                => '2026-12-01', 'service_type' => 'Sea', 'currency' => 'BDT', 'status' => 'Draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(Direction $direction, float $total, array $attributes = [], ?Model $booking = null): Model
    {
        $booking ??= $this->booking($direction);

        $bill = $direction->billModel()::create($attributes + [
            'bill_no'                    => sprintf('BILL-%04d', ++$this->sequence),
            $direction->billBookingKey() => $booking->id,
            'branch_id'                  => self::BRANCH,
            'bill_date'                  => '2026-12-05',
            'currency'                   => 'BDT',
            'exchange_rate'              => 1,
            'total_amount'               => $total,
            'total_bdt_amount'           => $total,
            'status'                     => 'Draft',
        ] + ($direction === Direction::EXPORT ? ['bill_type' => 'Customer'] : []));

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
    private function save(Direction $direction, array $data): Receipt
    {
        $this->post(route($direction->routeName('store')), $data)->assertSessionHasNoErrors();

        return Receipt::latest('id')->firstOrFail();
    }

    private function advanceBalance(Direction $direction, string $currency = 'BDT'): float
    {
        return (float) $this->getJson(route($direction->routeName('party-advance'), [
            'party_type' => 'Customer', 'party_id' => $this->customer->id, 'currency' => $currency,
        ]))->assertOk()->json('balance');
    }

    private function refused(Direction $direction, array $data, string $error): TestResponse
    {
        $count = Receipt::count();
        $response = $this->post(route($direction->routeName('store')), $data)->assertSessionHasErrors($error);
        $this->assertSame($count, Receipt::count(), 'A refused receipt must not be saved.');

        return $response;
    }

    #[DataProvider('directions')]
    public function test_a_partial_collection_leaves_a_balance(Direction $direction): void
    {
        $bill = $this->bill($direction, 1000, ['vat_amount' => 100]);

        $receipt = $this->save($direction, $this->form([[$bill, 400]]));

        $this->assertSame($direction->numberPrefix().'000001', $receipt->receipt_no);
        $this->assertSame([$direction, '400.00', self::BRANCH], [$receipt->direction, $receipt->total_amount, (int) $receipt->branch_id]);
        $bill->refresh();
        $this->assertSame([400.0, 700.0, 'Partial'], [$bill->coveredAmount(), $bill->balance, $bill->collectionState()]);
        $this->assertSame(1, Activity::where('log_name', $direction->logName()->value)->where('event', 'CREATE')->count());

        $second = $this->save($direction, $this->form([[$bill, 700]]));

        $this->assertSame($direction->numberPrefix().'000002', $second->receipt_no);
        $this->assertSame([0.0, 'Paid'], [$bill->fresh()->balance, $bill->fresh()->collectionState()]);
    }

    #[DataProvider('directions')]
    public function test_ait_vat_and_settle_close_a_bill_without_counting_as_money(Direction $direction): void
    {
        $bill = $this->bill($direction, 1000);

        $receipt = $this->save($direction, $this->form([[$bill, 800, ['ait' => 50, 'vat' => 100, 'settle' => 1]]]));

        $bill->refresh();
        $this->assertSame(['800.00', '50.00', '100.00', '50.00', '0.00'], array_map(
            fn (string $column) => number_format((float) $bill->{$column}, 2, '.', ''),
            ['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount']
        ));
        $this->assertSame([0.0, 'Settled', '800.00'], [$bill->balance, $bill->collectionState(), $receipt->total_amount]);
    }

    #[DataProvider('directions')]
    public function test_tax_only_collection_needs_no_payment_row(Direction $direction): void
    {
        $bill = $this->bill($direction, 1000);

        $receipt = $this->save($direction, $this->form([[$bill, 0, ['ait' => 30]]]));

        $this->assertSame('0.00', $receipt->total_amount);
        $this->assertSame(0, $receipt->items()->count());
        $this->assertSame(970.0, $bill->fresh()->balance);
    }

    #[DataProvider('directions')]
    public function test_rows_that_cannot_be_collected_are_refused(Direction $direction): void
    {
        $bill = $this->bill($direction, 100);
        $other = NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH]);

        $this->refused($direction, $this->form([[$bill, 0]]), 'allocations.0.amount');
        $this->refused($direction, $this->form([[$bill, 0, ['ait' => 60, 'vat' => 50]]]), 'allocations.0.ait');
        $this->refused($direction, $this->form([[$bill, 50]], ['items' => [['payment_type' => 'Cash', 'amount' => 40]]]), 'allocations');
        $this->refused($direction, $this->form([[$this->bill($direction, 100, ['currency' => 'USD']), 50]]), 'allocations.0.bill_id');
        $this->refused($direction, $this->form([[$this->bill($direction, 100, [], $this->booking($direction, ['customer_id' => $other->id])), 50]]), 'allocations.0.bill_id');
        $this->refused($direction, $this->form([[$this->bill($direction, 100, ['branch_id' => 2]), 50]]), 'allocations.0.bill_id');
        $this->refused($direction, $this->form([[$bill, 50]], ['allocations' => []]), 'allocations');
        $this->refused($direction, $this->form([[$bill, 50]], ['items' => [['payment_type' => 'Cheque', 'amount' => 50]]]), 'items.0.bank_id');

        $this->save($direction, $this->form([[$bill, 100]]));
        $this->refused($direction, $this->form([[$bill, 1]]), 'allocations.0.amount');
    }

    #[DataProvider('directions')]
    public function test_money_above_the_bill_becomes_an_advance_that_can_be_adjusted(Direction $direction): void
    {
        $first = $this->bill($direction, 1000);
        $second = $this->bill($direction, 500);

        $excessReceipt = $this->save($direction, $this->form([[$first, 1300]]));

        $first->refresh();
        $this->assertSame([0.0, 'Excess', '300.00'], [$first->balance, $first->collectionState(), number_format((float) $first->excess_amount, 2)]);
        $this->assertSame(300.0, $this->advanceBalance($direction));

        $adjustment = fn (float $amount) => ['items' => [['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => $amount]]];
        $this->refused($direction, $this->form([[$second, 400]], $adjustment(400)), 'items');
        $this->save($direction, $this->form([[$second, 300]], $adjustment(300)));

        $this->assertSame([200.0, 0.0], [$second->fresh()->balance, $this->advanceBalance($direction)]);

        // The excess is already used, so its receipt cannot go.
        $this->deleteJson(route($direction->routeName('destroy'), $excessReceipt))->assertStatus(422);
        $this->assertSame(1300.0, $first->fresh()->coveredAmount() + (float) $first->fresh()->excess_amount);
        $this->assertModelExists($excessReceipt);
    }

    #[DataProvider('directions')]
    public function test_an_advance_cannot_be_adjusted_into_a_new_advance(Direction $direction): void
    {
        $this->save($direction, $this->advanceForm(500));
        $bill = $this->bill($direction, 100);

        $this->refused($direction, $this->form([[$bill, 200]], ['items' => [['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => 200]]]), 'items');
    }

    #[DataProvider('directions')]
    public function test_an_advance_can_be_split_by_job(Direction $direction): void
    {
        $job = $this->booking($direction);
        $other = NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH]);
        $foreign = $this->booking($direction, ['customer_id' => $other->id]);
        $row = fn (Model $booking, float $amount) => ['advance_mode' => 'job', 'booking_allocations' => [['booking_id' => $booking->id, 'amount' => $amount]]];

        $this->refused($direction, $this->advanceForm(100, $row($foreign, 50)), 'booking_allocations.0.booking_id');
        $this->refused($direction, $this->advanceForm(100, $row($job, 150)), 'booking_allocations');

        $receipt = $this->save($direction, $this->advanceForm(100, $row($job, 60)));

        $this->assertSame(['60.00', '40.00'], $receipt->allocations()->orderBy('id')->pluck('amount')->all());
        $this->assertSame($job->id, (int) $receipt->allocations()->orderBy('id')->first()->{$direction->bookingColumn()});
        $this->assertSame(100.0, $this->advanceBalance($direction));
        $this->assertSame(0.0, $this->advanceBalance($direction, 'USD'));
    }

    #[DataProvider('directions')]
    public function test_update_and_delete_recalculate_the_bill(Direction $direction): void
    {
        $bill = $this->bill($direction, 1000);
        $receipt = $this->save($direction, $this->form([[$bill, 900]]));

        $this->put(route($direction->routeName('update'), $receipt), $this->form([[$bill, 1000]]))->assertSessionHasNoErrors();

        $this->assertSame([1000.0, 0.0], [$bill->fresh()->coveredAmount(), $bill->fresh()->balance]);
        $this->assertSame(['1000.00', 1, 1], [$receipt->fresh()->total_amount, $receipt->items()->count(), $receipt->allocations()->count()]);

        $this->deleteJson(route($direction->routeName('destroy'), $receipt))->assertOk();

        $this->assertModelMissing($receipt);
        $this->assertSame([0.0, 1000.0], [$bill->fresh()->coveredAmount(), $bill->fresh()->balance]);
    }

    #[DataProvider('directions')]
    public function test_a_collected_bill_and_its_job_are_protected(Direction $direction): void
    {
        $booking = $this->booking($direction);
        $bill = $this->bill($direction, 1000, [], $booking);
        $this->save($direction, $this->form([[$bill, 600]]));

        [$billRoute, $bookingRoute, $data] = $direction === Direction::EXPORT
            ? ['freight-export-booking-bills', 'freight-export-bookings', ['export_booking_id' => $booking->id, 'bill_type' => 'Customer']]
            : ['freight-import-booking-bills', 'freight-import-bookings', ['freight_booking_id' => $booking->id]];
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
        $booking = $this->booking(Direction::EXPORT, ['overseas_agent_id' => $agent->id]);
        $bill = $this->bill(Direction::EXPORT, 200, ['bill_type' => 'Overseas Agent'], $booking);
        $party = ['party_type' => 'Overseas Agent', 'party_id' => $agent->id];

        $this->refused(Direction::EXPORT, $this->form([[$bill, 50]]), 'allocations.0.bill_id');
        $receipt = $this->save(Direction::EXPORT, $this->form([[$bill, 250]], $party));

        $this->assertSame([$agent->id, null, 'Global Agent'], [(int) $receipt->overseas_agent_id, $receipt->customer_id, $receipt->party_name]);
        $this->getJson(route('nas-freights.export-money-receipts.party-advance', $party + ['currency' => 'BDT']))->assertJson(['balance' => 50]);
        $this->assertSame(0.0, $this->advanceBalance(Direction::EXPORT));
    }

    public function test_an_import_receipt_has_no_overseas_agent_party(): void
    {
        $agent = NasFreightsOverseasAgent::create(['name' => 'Global Agent']);

        $this->refused(Direction::IMPORT, $this->advanceForm(100, ['party_type' => 'Overseas Agent', 'party_id' => $agent->id]), 'party_id');
    }

    public function test_export_and_import_receipts_stay_apart(): void
    {
        $export = $this->save(Direction::EXPORT, $this->advanceForm(100));

        $this->assertSame(0.0, $this->advanceBalance(Direction::IMPORT));
        $this->get(route('nas-freights.import-money-receipts.show', $export->id))->assertNotFound();
        $this->deleteJson(route('nas-freights.import-money-receipts.destroy', $export->id))->assertNotFound();
        $this->getJson(route('nas-freights.import-money-receipts.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertJsonPath('recordsTotal', 0);

        $export->forceFill(['branch_id' => 2])->save();
        $this->get(route('nas-freights.export-money-receipts.show', $export->id))->assertNotFound();
    }

    #[DataProvider('directions')]
    public function test_every_screen_opens_with_its_data(Direction $direction): void
    {
        $bank = NasFreightsBank::create(['account_name' => 'NAS Current', 'account_number' => '001', 'account_type' => 'Current', 'bank_name' => 'City Bank']);
        $paid = $this->bill($direction, 1000);
        $open = $this->bill($direction, 500, ['bill_prefix_ref' => '_PB']);
        $receipt = $this->save($direction, $this->form([[$paid, 900, ['ait' => 100]]], [
            'currency' => 'BDT', 'items' => [['payment_type' => 'Cheque', 'bank_id' => $bank->id, 'cheque_card_no' => 'CHQ-77', 'amount' => 900]],
        ]));
        $advance = $this->save($direction, $this->advanceForm(50));

        $this->get(route($direction->routeName('index')))->assertOk()->assertSee($direction->title());
        $this->get(route($direction->routeName('create')))->assertOk()->assertSee('City Bank');
        $this->get(route($direction->routeName('edit'), $receipt))->assertOk()->assertSee('CHQ-77');
        $this->get(route($direction->routeName('show'), $receipt))->assertOk()->assertSee($paid->bill_no)->assertSee('AIT')->assertDontSee('Settled');
        $this->get(route($direction->routeName('print'), $receipt))->assertOk()->assertSee($receipt->receipt_no)->assertSee('CHQ-77');
        $this->get(route($direction->routeName('show'), $advance))->assertOk()->assertSee('General advance (no job)');
        $this->get(route($direction->routeName('print'), $advance))->assertOk();

        $rows = $this->getJson(route($direction->routeName('index')), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $this->assertSame(['General advance', $paid->bill_no.' ('.$paid->jobRefNo().')'], array_column($rows, 'reference'));
        $this->assertStringContainsString('btn-delete', $rows[0]['action']);

        $bills = fn (array $extra = []) => $this->getJson(route($direction->routeName('party-bills'), $extra + [
            'party_type' => 'Customer', 'party_id' => $this->customer->id, 'currency' => 'BDT',
        ]))->assertOk()->json('bills');
        $this->assertSame([[$open->id, $open->bill_no.'_PB']], array_map(fn (array $row) => [$row['id'], $row['bill_no']], $bills()));
        $this->assertSame([$paid->id, $open->id], array_column($bills(['receipt_id' => $receipt->id]), 'id'));

        $this->getJson(route($direction->routeName('party-bookings'), ['party_type' => 'Customer', 'party_id' => $this->customer->id]))
            ->assertOk()->assertJsonCount(2, 'results');
        $this->getJson(route($direction->routeName('search-parties'), ['party_type' => 'Customer', 'q' => 'Acme']))->assertOk();
    }

    #[DataProvider('directions')]
    public function test_the_bill_list_shows_what_was_collected(Direction $direction): void
    {
        $bill = $this->bill($direction, 1000);
        $this->save($direction, $this->form([[$bill, 250, ['ait' => 20]]]));
        $route = $direction === Direction::EXPORT ? 'nas-freights.freight-export-booking-bills.index' : 'nas-freights.freight-import-booking-bills.index';

        $row = $this->getJson(route($route), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');

        $this->assertStringContainsString('250.00', $row['received_html']);
        $this->assertStringContainsString('AIT', $row['received_html']);
        $this->assertStringContainsString('730.00', $row['balance_html']);
        $this->assertStringContainsString('Partial', $row['balance_html']);
    }

    #[DataProvider('directions')]
    public function test_a_user_without_the_permission_is_refused(Direction $direction): void
    {
        $receipt = $this->save($direction, $this->advanceForm(10));
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($this->makeUser('clerk', false));

        foreach (['index', 'create', 'search-parties', 'party-bills', 'party-bookings', 'party-advance'] as $page) {
            $this->get(route($direction->routeName($page)))->assertForbidden();
        }

        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route($direction->routeName($page), $receipt))->assertForbidden();
        }

        $this->post(route($direction->routeName('store')), $this->advanceForm(10))->assertForbidden();
        $this->put(route($direction->routeName('update'), $receipt), $this->advanceForm(20))->assertForbidden();
        $this->delete(route($direction->routeName('destroy'), $receipt))->assertForbidden();
        $this->assertSame(1, Receipt::count());
    }
}

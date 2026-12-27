<?php

namespace Tests\Feature\NasFreights;

use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBank;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt as Receipt;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptItem;
use App\Models\User;
use App\Services\Accounting\Sources\NasFreights\MoneyReceiptSource;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class TransportMoneyReceiptTest extends TestCase
{
    use CreatesFundsTable;

    private const BRANCH = 1;

    private const ROUTE = 'nas-freights.transport-money-receipts.';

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
     * Receipt tables and the bill's collection columns come from their migration; every other NAS Freights
     * table gets the columns its model may fill (the full migration chain is MySQL-only).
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
            NasFreightsBank::class, Receipt::class, NasFreightsTransportMoneyReceiptItem::class, NasFreightsTransportMoneyReceiptAllocation::class,
        ]);
        $columns = [
            'employees'    => ['name'],
            'companies'    => ['name', 'slug', 'address', 'phone'],
            'acc_vouchers' => ['source_ref', 'status', 'voucher_no'],
        ];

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

        foreach (['2026_11_12_111641_create_nas_freights_banks_table', '2026_12_24_100006_create_nas_freights_transport_money_receipt_tables', '2026_12_27_200001_add_nas_freights_supplier_payment_row_tables'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->createFundsTable();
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
    private function booking(array $attributes = []): NasFreightsBooking
    {
        return NasFreightsBooking::create($attributes + [
            'job_no'      => sprintf('JOB-%04d', ++$this->sequence), 'branch_id' => self::BRANCH,
            'customer_id' => $this->customer->id, 'job_date' => '2026-12-01', 'status' => 'Approved',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<NasFreightsBooking>  $bookings
     */
    private function bill(float $total, array $attributes = [], array $bookings = []): NasFreightsCustomerBill
    {
        $bill = NasFreightsCustomerBill::create($attributes + [
            'bill_no'       => sprintf('NAS-L-%04d', ++$this->sequence), 'branch_id' => self::BRANCH,
            'customer_id'   => $this->customer->id, 'customer_name' => $this->customer->name,
            'bill_date'     => '2026-12-05', 'from_date' => '2026-12-01', 'to_date' => '2026-12-05',
            'delivery_type' => 'LOCAL', 'sub_total' => $total, 'total_amount' => $total, 'status' => 'Approved',
        ]);

        foreach ($bookings as $booking) {
            $bill->items()->create(['booking_id' => $booking->id, 'delivery_date' => '2026-12-02']);
        }

        return $bill->fresh();
    }

    /**
     * A Bill receipt form: each row is [bill, amount, extra inputs]. Money rows default to one Cash row.
     *
     * @param  list<array{0: NasFreightsCustomerBill, 1: float, 2?: array<string, mixed>}>  $rows
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $rows, array $overrides = []): array
    {
        $money = array_sum(array_column($rows, 1));

        return $overrides + [
            'receipt_date' => '2026-12-10',
            'receipt_type' => 'Bill',
            'party_id'     => $this->customer->id,
            'allocations'  => array_map(fn (array $row) => ($row[2] ?? []) + ['bill_id' => $row[0]->id, 'amount' => $row[1]], $rows),
            'items'        => $money > 0 ? [['payment_type' => 'Cash', 'amount' => $money]] : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function advanceForm(float $amount, array $overrides = []): array
    {
        return $overrides + [
            'receipt_date' => '2026-12-09',
            'receipt_type' => 'Advance',
            'party_id'     => $this->customer->id,
            'items'        => [['payment_type' => 'Cash', 'amount' => $amount]],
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

    private function refused(array $data, string $error): TestResponse
    {
        $count = Receipt::count();
        $response = $this->post(route(self::ROUTE.'store'), $data)->assertSessionHasErrors($error);
        $this->assertSame($count, Receipt::count(), 'A refused receipt must not be saved.');

        return $response;
    }

    private function advanceBalance(): float
    {
        return (float) $this->getJson(route(self::ROUTE.'party-advance', ['party_id' => $this->customer->id]))->assertOk()->json('balance');
    }

    /**
     * @return list<int>
     */
    private function partyBillIds(array $extra = []): array
    {
        return array_column($this->getJson(route(self::ROUTE.'party-bills', $extra + ['party_id' => $this->customer->id]))->assertOk()->json('bills'), 'id');
    }

    public function test_a_partial_collection_keeps_the_bill_confirmed_until_it_is_paid(): void
    {
        $bill = $this->bill(1000);

        $receipt = $this->save($this->form([[$bill, 400]], ['hard_copy_no' => 'HC-7']));

        $this->assertSame(['FTMR-000001', '400.00', 'HC-7'], [$receipt->receipt_no, $receipt->total_amount, $receipt->hard_copy_no]);
        $bill->refresh();
        $this->assertSame([400.0, 600.0, 'Partial', 'Approved'], [$bill->coveredAmount(), $bill->balance, $bill->collectionState(), $bill->status]);
        $this->assertSame('nas_freights_money_receipt', DB::table('activity_log')->latest('id')->value('log_name'));

        $this->assertSame('FTMR-000002', $this->save($this->form([[$bill, 600]]))->receipt_no);
        $this->assertSame([0.0, 'Paid'], [$bill->fresh()->balance, $bill->fresh()->status]);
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

        $this->assertTrue(NasFreightsTransportMoneyReceiptAllocation::where('bill_id', $full->id)->value('is_settled'));
        $this->assertFalse(NasFreightsTransportMoneyReceiptAllocation::where('bill_id', $part->id)->value('is_settled'));
        $this->assertEquals(0, $full->fresh()->settled_amount);
    }

    public function test_the_list_has_a_search_box_per_column(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 400]]));
        $this->save($this->advanceForm(50));

        $head = Str::betweenFirst($this->get(route(self::ROUTE.'index'))->getContent(), 'id="mrTable"', '</thead>');
        $this->assertSame(6, substr_count($head, '<input'));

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
        $this->assertSame([0.0, 'Settled', 'Paid', '800.00'], [$bill->balance, $bill->collectionState(), $bill->status, $receipt->total_amount]);
    }

    public function test_only_confirmed_bills_of_the_branch_and_customer_are_collected(): void
    {
        $other = NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH]);
        $confirmed = $this->bill(100);

        foreach ([['status' => 'Draft'], ['status' => 'Submitted'], ['status' => 'Paid'], ['branch_id' => 2], ['customer_id' => $other->id]] as $attributes) {
            $this->refused($this->form([[$this->bill(100, $attributes), 50]]), 'allocations.0.bill_id');
        }

        $this->assertSame([$confirmed->id], $this->partyBillIds());
        $this->refused($this->form([[$confirmed, 0]]), 'allocations.0.amount');
        $this->refused($this->form([[$confirmed, 50]], ['items' => [['payment_type' => 'Cheque', 'amount' => 50]]]), 'items.0.fund_id');
        $this->refused($this->form([[$confirmed, 50]], ['items' => [['payment_type' => 'Online', 'amount' => 50]]]), 'items.0.payment_type');
    }

    public function test_money_above_the_bill_becomes_an_advance_that_can_be_adjusted(): void
    {
        $first = $this->bill(1000);
        $second = $this->bill(500);
        $excessReceipt = $this->save($this->form([[$first, 1300]]));
        $adjustment = fn (float $amount) => ['items' => [['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => $amount]]];

        $this->assertSame(300.0, $this->advanceBalance());
        $this->refused($this->form([[$second, 400]], $adjustment(400)), 'items');
        $this->save($this->form([[$second, 300]], $adjustment(300)));

        $this->assertSame([200.0, 0.0], [$second->fresh()->balance, $this->advanceBalance()]);
        $this->deleteJson(route(self::ROUTE.'destroy', $excessReceipt))->assertStatus(422);
        $this->assertModelExists($excessReceipt);
    }

    public function test_an_advance_can_be_split_by_job_and_protects_the_booking(): void
    {
        $job = $this->booking();
        $foreign = $this->booking(['customer_id' => NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH])->id]);
        $row = fn (NasFreightsBooking $booking) => ['advance_mode' => 'job', 'booking_allocations' => [['booking_id' => $booking->id, 'amount' => 60]]];

        $this->refused($this->advanceForm(100, $row($foreign)), 'booking_allocations.0.booking_id');
        $receipt = $this->save($this->advanceForm(100, $row($job)));

        $this->assertSame(['60.00', '40.00'], $receipt->allocations()->orderBy('id')->pluck('amount')->all());
        $this->getJson(route(self::ROUTE.'party-bookings', ['party_id' => $this->customer->id]))->assertOk()->assertJsonPath('results.0.text', $job->job_no);
        $this->deleteJson(route('nas-freights.bookings.destroy', $job))->assertStatus(422);
        $this->assertModelExists($job);
    }

    public function test_edit_and_delete_recalculate_the_bill_and_its_status(): void
    {
        $bill = $this->bill(1000);
        $receipt = $this->save($this->form([[$bill, 1000]]));

        // The paid bill is offered again to its own receipt only.
        $this->assertSame([], $this->partyBillIds());
        $this->assertSame([$bill->id], $this->partyBillIds(['receipt_id' => $receipt->id]));

        $this->put(route(self::ROUTE.'update', $receipt), $this->form([[$bill, 250]]))->assertSessionHasNoErrors();
        $this->assertSame([750.0, 'Approved'], [$bill->fresh()->balance, $bill->fresh()->status]);

        $this->deleteJson(route(self::ROUTE.'destroy', $receipt))->assertOk();
        $this->assertModelMissing($receipt);
        $this->assertSame([1000.0, 'Approved'], [$bill->fresh()->balance, $bill->fresh()->status]);
    }

    public function test_a_collected_bill_cannot_be_deleted_reconfirmed_or_lowered(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 1000]]));
        $update = fn (float $price, ?int $customerId = null) => $this->putJson(route('nas-freights.customer-bills.update', $bill), [
            'from_date'     => '2026-12-01', 'to_date' => '2026-12-05', 'bill_date' => '2026-12-05',
            'delivery_type' => 'LOCAL', 'bill_type' => 'TRUCK', 'customer_id' => $customerId ?? $this->customer->id,
            'items'         => json_encode([['booking_id' => null, 'booking_item_id' => null, 'booking_date' => null, 'delivery_date' => null, 'd_qty' => 1, 'price' => $price]]),
        ]);

        $update(500)->assertStatus(422)->assertJsonValidationErrors('items');
        $update(1000, NasFreightsCustomer::create(['name' => 'Other Co', 'branch_id' => self::BRANCH])->id)->assertJsonValidationErrors('customer_id');
        $this->patchJson(route('nas-freights.customer-bills.confirm', $bill))->assertStatus(422);
        $this->deleteJson(route('nas-freights.customer-bills.destroy', $bill))->assertStatus(422);
        $this->assertModelExists($bill);

        $update(1500)->assertOk();
        $this->assertSame([500.0, 'Approved'], [$bill->fresh()->balance, $bill->fresh()->status]);
    }

    public function test_the_bill_list_due_list_and_dashboard_show_the_balance(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 250, ['ait' => 20]]]));
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        foreach (['nas-freights.customer-bills.index', 'nas-freights.due-lists.customer'] as $list) {
            $row = $this->getJson(route($list), $ajax)->assertOk()->json('data.0');
            $this->assertStringContainsString('250.00', $row['received_html']);
            $this->assertStringContainsString('730.00', $row['balance_html']);
            $this->assertStringContainsString('Partial', $row['balance_html']);
        }

        $this->get(route('nas-freights.customer-bills.index'))->assertOk()->assertSee('Balance');
        $this->get(route('nas-freights.due-lists.customer'))->assertOk()->assertSee('Balance');
        $this->get(route('nas-freights.dashboard'))->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['cust_due_amount'] === 730.0 && (float) $stats['receipts_total'] === 250.0);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function billList(array $params = []): TestResponse
    {
        $this->app->forgetInstance('datatables.request');

        return $this->getJson(route('nas-freights.customer-bills.index', $params), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    public function test_each_bill_list_tab_shows_only_its_statuses(): void
    {
        foreach (['Draft', 'Submitted', 'Approved', 'Paid'] as $status) {
            $this->bill(1000, ['bill_no' => $status, 'status' => $status]);
        }

        $all = ['Draft', 'Submitted', 'Approved', 'Paid'];
        $tabs = ['all' => $all, 'pending' => ['Draft', 'Submitted'], 'confirmed' => ['Approved'], 'collected' => ['Paid'], 'bogus' => $all];

        foreach ($tabs as $tab => $expected) {
            $this->assertEqualsCanonicalizing($expected, $this->billList(['tab' => $tab])->json('data.*.bill_no'), $tab);
        }

        $this->assertEqualsCanonicalizing($all, $this->billList()->json('data.*.bill_no'));
    }

    public function test_bill_list_tab_counts_follow_the_branch_and_dates_and_not_the_tab(): void
    {
        $this->bill(1000, ['status' => 'Draft']);
        $this->bill(1000, ['status' => 'Submitted']);
        $this->bill(1000);
        $this->bill(1000, ['status' => 'Paid', 'bill_date' => '2026-11-01']);
        $this->bill(1000, ['branch_id' => self::BRANCH + 1]);

        $counts = ['all' => 4, 'pending' => 2, 'confirmed' => 1, 'collected' => 1];
        $this->assertSame($counts, $this->billList()->json('tabCounts'));
        $this->assertSame($counts, $this->billList(['tab' => 'confirmed'])->json('tabCounts'));
        $this->assertSame(
            ['all' => 3, 'pending' => 2, 'confirmed' => 1, 'collected' => 0],
            $this->billList(['from_date' => '2026-12-01'])->json('tabCounts'),
        );
    }

    public function test_the_bill_list_page_marks_the_requested_tab(): void
    {
        foreach (['pending' => 'pending', 'bogus' => 'all'] as $requested => $active) {
            $page = $this->get(route('nas-freights.customer-bills.index', ['tab' => $requested]))->assertOk()->assertViewHas('tab', $active);

            $this->assertMatchesRegularExpression('/aria-current="page"\s+data-tab="'.$active.'"/', $page->getContent());
        }
    }

    public function test_the_bill_list_totals_every_amount_of_the_filtered_bills(): void
    {
        $settled = $this->bill(1000, ['tds_amount' => 20]);
        $this->bill(500, ['status' => 'Draft', 'tds_amount' => 5]);
        $this->save($this->form([[$settled, 800, ['ait' => 50, 'vat' => 100, 'settle' => 1]]]));

        $response = $this->billList(['draw' => 1, 'start' => 0, 'length' => 1]);
        $this->assertSame(
            ['sub_total' => '1,500.00', 'tds_amount' => '25.00', 'total_amount' => '1,500.00', 'received_amount' => '800.00', 'settled_amount' => '50.00', 'balance' => '500.00'],
            $response->json('totals'),
        );

        $row = $this->billList(['tab' => 'collected'])->json('data.0');
        $this->assertSame('50.00', $row['settled_amount']);
        $this->assertStringNotContainsString('Settled', $row['received_html']);
        $this->assertSame('500.00', $this->billList(['tab' => 'pending'])->json('totals.total_amount'));
    }

    public function test_the_bill_list_search_row_has_a_cell_for_every_column(): void
    {
        $head = Str::betweenFirst($this->get(route('nas-freights.customer-bills.index'))->getContent(), 'id="billsTable"', '</thead>');
        [$titles, $searches] = array_slice(explode('<tr>', $head), 1);

        $this->assertSame(preg_match_all('/<th[\s>]/', $titles), preg_match_all('/<th[\s>]/', $searches));
        $this->assertSame(6, substr_count($titles, 'class="head-total"'));
    }

    public function test_a_column_sort_leads_over_newest_first_on_the_bill_list(): void
    {
        foreach ([100, 300, 200] as $total) {
            $this->travel(1)->minutes();
            $this->bill($total, ['bill_no' => "B{$total}"]);
        }

        $this->assertSame(['B200', 'B300', 'B100'], $this->billList()->json('data.*.bill_no'));
        $this->assertSame(['B100', 'B200', 'B300'], $this->billList([
            'draw'    => 1,
            'columns' => [['data' => 'total_amount', 'name' => 'total_amount', 'orderable' => 'true']],
            'order'   => [['column' => 0, 'dir' => 'asc']],
        ])->json('data.*.bill_no'));
    }

    public function test_bill_list_dates_are_found_as_shown_and_as_stored(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn (?string $value, string $format) => $value === null
            ? null
            : Carbon::parse($value)->format(str_replace(['%d', '%b', '%Y'], ['d', 'M', 'Y'], $format)), 2);

        $this->bill(1000, ['bill_date' => '2026-12-05', 'from_date' => '2026-12-01', 'to_date' => '2026-12-04']);

        $found = fn (string $column, string $term): int => count($this->billList([
            'draw'    => 1,
            'columns' => [['data' => $column, 'name' => $column, 'searchable' => 'true', 'search' => ['value' => $term]]],
        ])->json('data'));

        $this->assertSame(
            [1, 1, 1, 1, 0],
            [$found('bill_date', '05 Dec'), $found('from_date', '01 Dec 2026'), $found('to_date', '04 Dec'), $found('bill_date', '2026-12-05'), $found('bill_date', '06 Dec')],
        );
    }

    public function test_collected_bills_show_their_money_receipt_numbers(): void
    {
        $paid = $this->bill(1000);
        $open = $this->bill(500);
        $paidWithoutReceipt = $this->bill(300, ['status' => 'Paid']);
        $first = $this->save($this->form([[$paid, 400]]));
        $second = $this->save($this->form([[$paid, 600]]));

        $cells = $this->billList()->collect('data')->pluck('receipt_html', 'bill_no');

        foreach ([$first, $second] as $receipt) {
            $this->assertStringContainsString($receipt->receipt_no, $cells[$paid->bill_no]);
        }
        $this->assertStringNotContainsString('<a ', $cells[$paid->bill_no]);
        $this->assertSame('—', trim($cells[$paidWithoutReceipt->bill_no]));
        $this->assertSame('—', trim($cells[$open->bill_no]));

        $column = fn (string $search) => ['data' => 'receipt_html', 'name' => 'receipt_html', 'searchable' => 'true', 'search' => ['value' => $search]];
        $byColumn = $this->billList(['draw' => 1, 'columns' => [$column($second->receipt_no)]]);
        $byAnyBox = $this->billList(['draw' => 1, 'columns' => [$column('')], 'search' => ['value' => $first->receipt_no]]);
        $this->assertSame([$paid->bill_no], $byColumn->json('data.*.bill_no'));
        $this->assertSame([$paid->bill_no], $byAnyBox->json('data.*.bill_no'));

        $this->get(route('nas-freights.customer-bills.show', $paid))->assertOk()
            ->assertSee('PAID')->assertSee($first->receipt_no)->assertSee($second->receipt_no)->assertDontSee('DRAFT');
    }

    public function test_the_due_list_link_opens_the_form_with_the_bill_picked(): void
    {
        $bill = $this->bill(1000);

        $this->get(route(self::ROUTE.'create', ['bill_id' => $bill->id]))->assertOk()
            ->assertViewHas('partyId', $this->customer->id)
            ->assertViewHas('existingBillRows', fn (array $rows) => $rows[0]['bill_id'] === $bill->id && $rows[0]['amount'] === 1000.0);

        $this->get(route(self::ROUTE.'create', ['bill_id' => $this->bill(10, ['status' => 'Draft'])->id]))->assertOk()->assertViewHas('partyId', null);
    }

    public function test_every_screen_opens_with_its_data(): void
    {
        $bank = AccFund::factory()->create(['account_name' => 'NAS Current', 'account_no' => '001', 'account_category' => 'Current', 'bank_name' => 'City Bank']);
        $bill = $this->bill(1000, [], [$this->booking(), $this->booking()]);
        $receipt = $this->save($this->form([[$bill, 900]], [
            'hard_copy_no' => 'HC-9', 'items' => [['payment_type' => 'Cheque', 'fund_id' => $bank->id, 'cheque_card_no' => 'CHQ-77', 'amount' => 900]],
        ]));
        $advance = $this->save($this->advanceForm(50));

        $this->get(route(self::ROUTE.'index'))->assertOk()->assertSee('Transport Money Receipt')->assertDontSee('<th>Currency</th>', false);
        $this->get(route(self::ROUTE.'create'))->assertOk()->assertSee('City Bank')->assertSee('hard_copy_no')->assertDontSee('name="currency"', false);
        $this->get(route(self::ROUTE.'edit', $receipt))->assertOk()->assertSee('CHQ-77')->assertSee('HC-9');
        $this->get(route(self::ROUTE.'show', $receipt))->assertOk()->assertSee($bill->bill_no)->assertSee('HC-9');
        $this->get(route(self::ROUTE.'print', $receipt))->assertOk()->assertSee($receipt->receipt_no)->assertSee('HC-9')->assertSee('CHQ-77');
        $this->get(route(self::ROUTE.'show', $advance))->assertOk()->assertSee('General advance (no job)');
        $this->get(route(self::ROUTE.'print', $advance))->assertOk();

        $rows = $this->getJson(route(self::ROUTE.'index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $this->assertSame(['General advance', $bill->bill_no.' (JOB-0001 +1)'], array_column($rows, 'reference'));
        $this->getJson(route(self::ROUTE.'search-parties', ['q' => 'Acme']))->assertOk()->assertJsonPath('results.0.text', 'Acme Traders');

        $receipt->forceFill(['branch_id' => 2])->save();
        $this->get(route(self::ROUTE.'show', $receipt))->assertNotFound();
    }

    public function test_the_menu_links_to_the_transport_receipts_under_local_logistics(): void
    {
        $this->assertLinkInLocalLogistics(self::ROUTE.'index');
    }

    public function test_the_menu_links_to_the_supplier_payments_under_local_logistics(): void
    {
        $this->assertLinkInLocalLogistics('nas-freights.supplier-payments.index');
    }

    #[TestWith(['freight.money-receipt.list', 'nas-freights.transport-money-receipts.index'])]
    #[TestWith(['freight.supplier-payment.list', 'nas-freights.supplier-payments.index'])]
    public function test_one_permission_alone_shows_the_local_logistics_menu(string $permission, string $route): void
    {
        $clerk = $this->makeUser('clerk', false);
        (new ReflectionProperty(User::class, 'resolvedPermissionsCache'))->setValue($clerk, [$permission]);
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($clerk);

        $this->assertLinkInLocalLogistics($route);
    }

    private function assertLinkInLocalLogistics(string $route): void
    {
        $page = new DOMDocument;
        @$page->loadHTML($this->get(route($route))->assertOk()->getContent());
        $links = (new DOMXPath($page))->query('//a[@href="'.route($route).'" and contains(@class, "nav-link")]');

        $this->assertSame(1, $links->length);
        $this->assertStringContainsString('active', $links->item(0)->getAttribute('class'));
        $this->assertSame('freightOperationsMenu', $links->item(0)->parentNode->getAttribute('id'));
        $this->assertSame('collapse show', $links->item(0)->parentNode->getAttribute('class'));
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

    public function test_a_receipt_posted_to_accounting_is_locked(): void
    {
        $receipt = $this->save($this->advanceForm(100));
        DB::table('acc_vouchers')->insert(['source_ref' => 'freights.money_receipt:'.$receipt->id, 'status' => 'posted', 'voucher_no' => 'RV-1']);

        $this->put(route(self::ROUTE.'update', $receipt), $this->advanceForm(200))->assertSessionHasErrors('items');
        $this->deleteJson(route(self::ROUTE.'destroy', $receipt))->assertStatus(422)->assertJsonPath('message', 'Voucher RV-1 is posted. Cancel it in Accounting to change this receipt.');
        $this->assertSame('100.00', $receipt->fresh()->total_amount);
    }

    public function test_accounting_reads_the_money_rows_of_the_new_tables(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->advanceForm(300));
        $this->save($this->form([[$bill, 500]], ['items' => [
            ['payment_type' => Receipt::ADVANCE_ADJUSTMENT, 'amount' => 300],
            ['payment_type' => 'Cash', 'amount' => 200],
        ]]));

        $entries = app(MoneyReceiptSource::class)->entries(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertSame([[300.0], [200.0]], $entries->map(fn ($entry) => array_column($entry->parts, 'amount'))->values()->all());
        $this->assertStringContainsString("against bill {$bill->bill_no} (Cash)", $entries->last()->narration);
    }

    public function test_an_import_leaves_a_bill_with_receipts_alone(): void
    {
        Storage::fake('local');
        $bill = $this->bill(1000);
        $this->save($this->form([[$bill, 400]]));

        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([
            ['SL', 'x', 'Date', 'Bill No', 'Customer', 'F', 'G', 'H', 'Amount', 'J', 'Status'],
            [1, '', '2026-12-05', $bill->bill_no, 'Acme Traders', '', '', '', 9999, '', 'SUBMITTED'],
            [2, '', '2026-12-05', 'NEW-1', 'Acme Traders', '', '', '', 50, '', 'SUBMITTED'],
        ]);
        Storage::makeDirectory('imports');
        (new Xlsx($sheet))->save(Storage::path('imports/bills.xlsx'));

        $this->post(route('nas-freights.import.customer-bills.import'), ['file_path' => 'imports/bills.xlsx'])
            ->assertSessionHas('success', 'Imported 1 customer bill(s) successfully. Skipped 1 bill(s) with money receipts.');

        $this->assertSame([1000.0, 'Approved'], [(float) $bill->fresh()->total_amount, $bill->fresh()->status]);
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

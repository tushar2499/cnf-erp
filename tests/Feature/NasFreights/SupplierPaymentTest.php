<?php

namespace Tests\Feature\NasFreights;

use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsSupplier;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierPayment as Payment;
use App\Models\NasFreights\NasFreightsSupplierPaymentAllocation;
use App\Models\NasFreights\NasFreightsSupplierPaymentItem;
use App\Models\User;
use App\Services\Accounting\Sources\NasFreights\SupplierPaymentSource;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class SupplierPaymentTest extends TestCase
{
    use CreatesFundsTable;

    private const BRANCH = 1;

    private const ROUTE = 'nas-freights.supplier-payments.';

    private const BILL_ROUTE = 'nas-freights.supplier-bills.';

    private NasFreightsSupplier $supplier;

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

        $this->supplier = NasFreightsSupplier::create(['company_name' => 'Carrier Ltd', 'code' => 'SUP-000001', 'branch_id' => self::BRANCH]);
    }

    /**
     * The payment row tables and the bill's paid columns come from their migration; every other NAS Freights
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

        $fromMigration = [(new NasFreightsSupplierPaymentItem)->getTable(), (new NasFreightsSupplierPaymentAllocation)->getTable()];
        $columns = [
            'employees'    => ['name'],
            'companies'    => ['name', 'slug', 'address', 'phone'],
            'acc_vouchers' => ['source_ref', 'status', 'voucher_no'],
        ];

        foreach (glob(app_path('Models/NasFreights/*.php')) as $file) {
            $class = 'App\\Models\\NasFreights\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;

            if (! in_array($model->getTable(), $fromMigration, true)) {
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

        $this->createFundsTable();
        $this->migration('200001_add_nas_freights_supplier_payment_row_tables')->up();
        // The dashboard also totals customer dues: this adds the customer bill's collected columns.
        (require database_path('migrations/2026_12_24_100006_create_nas_freights_transport_money_receipt_tables.php'))->up();
    }

    private function migration(string $name): object
    {
        return require database_path("migrations/2026_12_27_{$name}.php");
    }

    private function makeUser(string $username, bool $isSuper): User
    {
        $user = User::create(['name' => $username, 'username' => $username, 'email' => "{$username}@example.com", 'password' => 'secret']);
        $user->forceFill(['is_super' => $isSuper])->save();

        return $user;
    }

    private function booking(?int $supplierId = null): NasFreightsBooking
    {
        $booking = NasFreightsBooking::create([
            'job_no' => sprintf('JOB-%04d', ++$this->sequence), 'branch_id' => self::BRANCH, 'job_date' => '2026-12-01', 'status' => 'Approved',
        ]);
        $booking->items()->create(['supplier_id' => $supplierId ?? $this->supplier->id, 'cover_van_no' => 'DM-1']);

        return $booking;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(float $total, array $attributes = []): NasFreightsSupplierBill
    {
        $bill = NasFreightsSupplierBill::create($attributes + [
            'pay_order_no' => sprintf('SPO-%06d', ++$this->sequence), 'branch_id' => self::BRANCH,
            'supplier_id'  => $this->supplier->id, 'supplier_name' => $this->supplier->company_name,
            'bill_date'    => '2026-12-05', 'from_date' => '2026-12-01', 'to_date' => '2026-12-05',
            'total_amount' => $total, 'status' => 'Approved',
        ]);

        return $bill->fresh();
    }

    /**
     * A Bill payment form: each row is [bill, amount, extra inputs]. Money rows default to one Cash row.
     *
     * @param  list<array{0: NasFreightsSupplierBill, 1: float, 2?: array<string, mixed>}>  $rows
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $rows, array $overrides = []): array
    {
        $money = array_sum(array_column($rows, 1));

        return $overrides + [
            'payment_date' => '2026-12-10',
            'payment_for'  => 'Bill',
            'party_id'     => $this->supplier->id,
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
            'payment_date' => '2026-12-09',
            'payment_for'  => 'Advance',
            'party_id'     => $this->supplier->id,
            'items'        => [['payment_type' => 'Cash', 'amount' => $amount]],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): Payment
    {
        $this->post(route(self::ROUTE.'store'), $data)->assertSessionHasNoErrors();

        return Payment::latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function refused(array $data, string $error): TestResponse
    {
        $count = Payment::count();
        $response = $this->post(route(self::ROUTE.'store'), $data)->assertSessionHasErrors($error);
        $this->assertSame($count, Payment::count(), 'A refused payment must not be saved.');

        return $response;
    }

    private function advanceBalance(): float
    {
        return (float) $this->getJson(route(self::ROUTE.'party-advance', ['party_id' => $this->supplier->id]))->json('balance');
    }

    /**
     * @return array{0: string, 1: float}
     */
    private function state(NasFreightsSupplierBill $bill): array
    {
        $bill = $bill->fresh();

        return [$bill->status, $bill->balance];
    }

    public function test_a_part_payment_keeps_the_bill_confirmed_until_it_is_paid(): void
    {
        $bill = $this->bill(1000);

        $first = $this->save($this->form([[$bill, 400]]));

        $this->assertSame(['Approved', 600.0], $this->state($bill));
        $this->assertSame(['SP-000001', 'Carrier Ltd', 400.0, 'boss'], [$first->payment_no, $first->supplier_name, (float) $first->amount_paid, $first->entry_by]);

        $this->save($this->form([[$bill, 600]]));

        $this->assertSame(['Paid', 0.0], $this->state($bill));
        $this->refused($this->form([[$bill, 10]]), 'allocations.0.bill_id');
    }

    public function test_one_payment_covers_many_bills_with_ait_vat_and_settle(): void
    {
        $first = $this->bill(1000);
        $second = $this->bill(500);

        $payment = $this->save($this->form([[$first, 900, ['ait' => 60, 'vat' => 40]], [$second, 480, ['settle' => 1]]]));

        $this->assertSame(['Paid', 0.0], $this->state($first));
        $this->assertSame(['Paid', 0.0], $this->state($second));
        $this->assertSame(1380.0, (float) $payment->amount_paid);
        $this->assertSame(2, $payment->allocations()->count());
    }

    public function test_the_supplier_money_receipt_number_and_date_are_optional(): void
    {
        $without = $this->save($this->advanceForm(10));
        $with = $this->save($this->advanceForm(20, ['supplier_mr_no' => 'MR-2041', 'supplier_mr_date' => '2026-12-08']));

        $this->assertSame([null, null], [$without->supplier_mr_no, $without->supplier_mr_date]);
        $this->assertSame(['MR-2041', '2026-12-08'], [$with->supplier_mr_no, $with->supplier_mr_date->format('Y-m-d')]);
        $this->refused($this->advanceForm(10, ['supplier_mr_date' => 'soon']), 'supplier_mr_date');
    }

    public function test_only_confirmed_bills_of_the_branch_and_supplier_are_paid(): void
    {
        $other = NasFreightsSupplier::create(['company_name' => 'Other Carrier', 'code' => 'SUP-000002', 'branch_id' => self::BRANCH]);
        $mine = $this->bill(100);

        foreach ([['status' => 'Draft'], ['status' => 'Submitted'], ['status' => 'Paid'], ['branch_id' => 2], ['supplier_id' => $other->id]] as $attributes) {
            $this->refused($this->form([[$this->bill(100, $attributes), 100]]), 'allocations.0.bill_id');
        }

        $listed = $this->getJson(route(self::ROUTE.'party-bills', ['party_id' => $this->supplier->id]))->json('bills');

        $this->assertSame([$mine->id], array_column($listed, 'id'));
    }

    public function test_money_above_the_bill_becomes_an_advance_that_can_be_adjusted(): void
    {
        $over = $this->save($this->form([[$this->bill(1000), 1200]]));

        $this->assertSame(200.0, $this->advanceBalance());

        $next = $this->bill(500);
        $this->save($this->form([[$next, 500]], ['items' => [
            ['payment_type' => Payment::ADVANCE_ADJUSTMENT, 'amount' => 200],
            ['payment_type' => 'Cash', 'amount' => 300],
        ]]));

        $this->assertSame(0.0, $this->advanceBalance());
        $this->assertSame(['Paid', 0.0], $this->state($next));
        $this->deleteJson(route(self::ROUTE.'destroy', $over))->assertStatus(422);
        $this->assertNotNull($over->fresh());
    }

    public function test_an_advance_can_be_split_by_job_of_the_supplier(): void
    {
        $mine = $this->booking();
        $foreign = $this->booking(999);

        $payment = $this->save($this->advanceForm(100, ['advance_mode' => 'job', 'booking_allocations' => [['booking_id' => $mine->id, 'amount' => 60]]]));

        $this->assertSame([[$mine->id, 60.0], [null, 40.0]], $payment->allocations()->orderBy('id')->get()
            ->map(fn ($row) => [$row->booking_id, (float) $row->amount])->all());
        $this->refused($this->advanceForm(100, ['advance_mode' => 'job', 'booking_allocations' => [['booking_id' => $foreign->id, 'amount' => 60]]]), 'booking_allocations.0.booking_id');
        $this->assertSame([$mine->id], array_column($this->getJson(route(self::ROUTE.'party-bookings', ['party_id' => $this->supplier->id]))->json('results'), 'id'));
    }

    public function test_a_bank_row_asks_for_the_bank(): void
    {
        $bank = AccFund::factory()->create(['account_name' => 'NAS Current', 'account_no' => '001', 'account_category' => 'Current', 'bank_name' => 'City Bank']);

        $this->refused($this->advanceForm(10, ['items' => [['payment_type' => 'Cheque', 'amount' => 10]]]), 'items.0.fund_id');

        $payment = $this->save($this->advanceForm(10, ['items' => [['payment_type' => 'Cheque', 'fund_id' => $bank->id, 'cheque_card_no' => 'CHQ-77', 'amount' => 10]]]));

        $this->assertSame([$bank->id, 'CHQ-77'], [$payment->items[0]->fund_id, $payment->items[0]->cheque_card_no]);
    }

    public function test_edit_and_delete_recalculate_the_bill_and_its_status(): void
    {
        $bill = $this->bill(1000);
        $payment = $this->save($this->form([[$bill, 1000]]));

        $this->assertSame(['Paid', 0.0], $this->state($bill));

        $this->put(route(self::ROUTE.'update', $payment), $this->form([[$bill, 700]]))->assertSessionHasNoErrors();

        $this->assertSame(['Approved', 300.0], $this->state($bill));
        $this->assertSame(700.0, (float) $payment->fresh()->amount_paid);
        $this->assertSame([1, 1], [$payment->items()->count(), $payment->allocations()->count()]);

        $this->deleteJson(route(self::ROUTE.'destroy', $payment))->assertOk();

        $this->assertSame(['Approved', 1000.0], $this->state($bill));
        $this->assertSame([0, 0, 0], [Payment::count(), NasFreightsSupplierPaymentItem::count(), NasFreightsSupplierPaymentAllocation::count()]);
    }

    public function test_a_payment_posted_to_accounting_is_locked(): void
    {
        $payment = $this->save($this->advanceForm(100));
        DB::table('acc_vouchers')->insert(['source_ref' => 'freights.supplier_payment:'.$payment->id, 'status' => 'posted', 'voucher_no' => 'PV-1']);

        $this->put(route(self::ROUTE.'update', $payment), $this->advanceForm(200))->assertSessionHasErrors('items');
        $this->deleteJson(route(self::ROUTE.'destroy', $payment))->assertStatus(422)
            ->assertJsonPath('message', 'Voucher PV-1 is posted. Cancel it in Accounting to change this payment.');
        $this->assertSame(100.0, (float) $payment->fresh()->amount_paid);
    }

    public function test_a_payment_of_another_branch_is_not_shown(): void
    {
        $payment = $this->save($this->advanceForm(10));
        $payment->forceFill(['branch_id' => 2])->save();

        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route(self::ROUTE.$page, $payment))->assertNotFound();
        }
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        $payment = $this->save($this->advanceForm(10));
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($this->makeUser('clerk', false));

        foreach (['index', 'create', 'search-parties', 'party-bills', 'party-bookings', 'party-advance'] as $page) {
            $this->get(route(self::ROUTE.$page))->assertForbidden();
        }

        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route(self::ROUTE.$page, $payment))->assertForbidden();
        }

        $this->post(route(self::ROUTE.'store'), $this->advanceForm(10))->assertForbidden();
        $this->put(route(self::ROUTE.'update', $payment), $this->advanceForm(20))->assertForbidden();
        $this->delete(route(self::ROUTE.'destroy', $payment))->assertForbidden();
        $this->assertSame(1, Payment::count());
    }

    public function test_every_screen_opens_with_its_data(): void
    {
        $bill = $this->bill(1000);
        $payment = $this->save($this->form([[$bill, 900]], ['hard_copy_no' => 'HC-9', 'supplier_mr_no' => 'MR-2041']));
        $next = $this->bill(250);

        $this->get(route(self::ROUTE.'index'))->assertOk()->assertSee('New Payment')->assertSee('Supplier MR No');
        $row = $this->getJson(route(self::ROUTE.'index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');
        $this->assertSame([$bill->pay_order_no, 'MR-2041', '900.00', 'Cash'], [$row['reference'], $row['supplier_mr_no'], $row['amount_paid'], $row['pay_types']]);

        $this->get(route(self::ROUTE.'create', ['bill_id' => $next->id]))->assertOk()
            ->assertSee('Supplier Money Receipt No')->assertSee('"bill_id":'.$next->id, false);
        $this->get(route(self::ROUTE.'edit', $payment))->assertOk()->assertSee('value="MR-2041"', false);
        $this->get(route(self::ROUTE.'show', $payment))->assertOk()->assertSee('MR-2041')->assertSee($bill->pay_order_no);
        $this->get(route(self::ROUTE.'print', $payment))->assertOk()->assertSee('Paid to')->assertSee('MR-2041')->assertSee($bill->pay_order_no)
            ->assertSee('>NAS</div>', false)->assertSeeInOrder(['Received By', 'Prepared By', 'Authorized Signature'])->assertDontSee('Printed on');
    }

    public function test_confirmed_and_paid_bills_are_guarded(): void
    {
        $paid = $this->bill(100);
        $part = $this->bill(100);
        $this->save($this->form([[$paid, 100], [$part, 40]]));
        $edit = ['from_date' => '2026-12-01', 'to_date' => '2026-12-05', 'bill_date' => '2026-12-05', 'items' => [['line_amount' => 1]]];

        $this->patchJson(route(self::BILL_ROUTE.'confirm', $paid))->assertStatus(422);
        $this->putJson(route(self::BILL_ROUTE.'update', $part), $edit)->assertStatus(422);
        $this->deleteJson(route(self::BILL_ROUTE.'destroy', $paid))->assertStatus(422);
        $this->deleteJson(route(self::BILL_ROUTE.'destroy', $part))->assertStatus(422);

        $this->assertSame(['Paid', 0.0], $this->state($paid));
        $this->assertSame(['Approved', 60.0], $this->state($part));
    }

    public function test_the_bill_pages_due_list_and_dashboard_show_what_is_still_to_pay(): void
    {
        $bill = $this->bill(1000);
        $payment = $this->save($this->form([[$bill, 400]], ['supplier_mr_no' => 'MR-9']));
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $row = $this->getJson(route(self::BILL_ROUTE.'index'), $ajax)->assertOk()->json('data.0');
        $this->assertStringContainsString($payment->payment_no, $row['payments_html']);
        $this->assertStringContainsString('Partial', $row['status_badge']);
        $this->assertStringContainsString('bill_id='.$bill->id, $row['action']);
        $this->assertStringNotContainsString('btn-delete', $row['action']);

        $this->get(route(self::BILL_ROUTE.'index'))->assertOk()->assertSee('Payment No');
        // The bill page also reads a database view of its rows; an empty one is enough here.
        Schema::create('nas_freights_transport_supplier_payment_order_view', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id')->nullable();
        });
        $this->get(route(self::BILL_ROUTE.'show', $bill))->assertOk()->assertSee('Balance 600.00')->assertSee('MR-9');
        $this->assertSame('600.00', $this->getJson(route('nas-freights.due-lists.supplier'), $ajax)->assertOk()->json('data.0.balance'));
        $this->assertSame(600.0, $this->get(route('nas-freights.dashboard'))->assertOk()->viewData('stats')['sup_due_amount']);
    }

    public function test_accounting_reads_the_money_rows_of_the_payments(): void
    {
        $bill = $this->bill(1000);
        $this->save($this->advanceForm(300));
        $this->save($this->form([[$bill, 500]], ['items' => [
            ['payment_type' => Payment::ADVANCE_ADJUSTMENT, 'amount' => 300],
            ['payment_type' => 'Cash', 'amount' => 200],
        ]]));

        $entries = app(SupplierPaymentSource::class)->entries(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertSame([[300.0], [200.0]], $entries->map(fn ($entry) => array_column($entry->parts, 'amount'))->values()->all());
        $this->assertStringContainsString("against bill {$bill->pay_order_no} (Cash)", $entries->last()->narration);
    }

    public function test_old_payments_are_copied_into_rows_once(): void
    {
        // The old screen marked a bill Paid on any amount.
        $short = $this->bill(1000, ['status' => 'Paid']);
        $full = $this->bill(500, ['status' => 'Paid']);
        $old = fn (string $no, NasFreightsSupplierBill $bill, float $amount) => Payment::create([
            'payment_no'  => $no, 'branch_id' => self::BRANCH, 'payment_date' => '2026-12-01', 'supplier_id' => $this->supplier->id,
            'bill_id'     => $bill->id, 'bill_no' => $bill->pay_order_no, 'bill_amount' => $bill->total_amount,
            'amount_paid' => $amount, 'payment_mode' => 'Cheque', 'reference_no' => 'CHQ-1',
        ]);
        $first = $old('SP-000001', $short, 700);
        $old('SP-000002', $full, 500);

        $migration = $this->migration('200002_backfill_nas_freights_supplier_payment_rows');
        $migration->up();
        $migration->up();

        $this->assertSame(['Paid', 0.0], $this->state($short));
        $this->assertSame(['Paid', 0.0], $this->state($full));
        $this->assertSame([2, 2], [NasFreightsSupplierPaymentItem::count(), NasFreightsSupplierPaymentAllocation::count()]);
        $this->assertSame(['Cheque', 'CHQ-1', 700.0], [$first->items[0]->payment_type, $first->items[0]->cheque_card_no, (float) $first->items[0]->amount]);
        $this->assertSame(300.0, (float) $first->allocations[0]->settled_amount);
    }

    public function test_an_import_writes_the_payment_row_and_leaves_system_payments_alone(): void
    {
        Storage::fake('local');
        $mine = $this->save($this->advanceForm(100));

        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([
            ['Sl', 'Date', 'Payment No', 'Supplier', 'Branch', 'Amount'],
            [1, '2026-11-01', $mine->payment_no, 'Carrier Ltd', '', 9999],
            [2, '2026-11-01', 'PAY-1', 'Carrier Ltd', '', 50],
        ]);
        Storage::makeDirectory('imports');
        (new Xlsx($sheet))->save(Storage::path('imports/payments.xlsx'));

        $this->post(route('nas-freights.import.supplier-payments.import'), ['file_path' => 'imports/payments.xlsx'])
            ->assertSessionHas('success', 'Imported 1 supplier payment(s) successfully. 1 skipped: already entered in the system.');

        $imported = Payment::where('payment_no', 'PAY-1')->firstOrFail();

        $this->assertSame(100.0, (float) $mine->fresh()->amount_paid);
        $this->assertSame([['Cash', 50.0]], $imported->items->map(fn ($item) => [$item->payment_type, (float) $item->amount])->all());
    }

    public function test_the_create_page_fills_the_payment_amount(): void
    {
        $this->get(route(self::ROUTE.'create'))->assertOk()
            ->assertSee('function splitPayment(target, rows, available)', false)
            ->assertSee('function spreadPayment()', false);
    }

    public function test_a_bill_payment_from_two_accounts_saves_both_rows(): void
    {
        [$first, $second] = AccFund::factory()->count(2)
            ->sequence(['account_name' => 'NAS Current', 'account_no' => '001'], ['account_name' => 'NAS Savings', 'account_no' => '002'])
            ->create(['account_category' => 'Current', 'bank_name' => 'City Bank']);
        $bill = $this->bill(1000);

        $payment = $this->save($this->form([[$bill, 1000]], ['items' => [
            ['payment_type' => 'Cheque', 'fund_id' => $first->id, 'cheque_card_no' => 'CHQ-1', 'amount' => 600],
            ['payment_type' => 'Cheque', 'fund_id' => $second->id, 'cheque_card_no' => 'CHQ-2', 'amount' => 400],
        ]]));

        $this->assertSame([[$first->id, 600.0], [$second->id, 400.0]], $payment->items->map(fn ($item) => [$item->fund_id, (float) $item->amount])->all());
        $this->assertSame(0.0, (float) $bill->fresh()->balance);
    }
}

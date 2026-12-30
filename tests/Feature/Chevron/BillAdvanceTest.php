<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\AdvanceBalanceController;
use App\Http\Controllers\Chevron\BillController;
use App\Http\Controllers\Chevron\MoneyReceiptController;
use App\Http\Requests\Chevron\Bill\DestroyBillRequest;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Http\Requests\Chevron\Bill\PrintBillRequest;
use App\Http\Requests\Chevron\Bill\ShowBillRequest;
use App\Http\Requests\Chevron\Bill\StoreBillRequest;
use App\Http\Requests\Chevron\Bill\UpdateBillRequest;
use App\Http\Requests\Chevron\MoneyReceipt\DestroyMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\IndexMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\StoreMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\UpdateMoneyReceiptRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyRefund;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class BillAdvanceTest extends TestCase
{
    use CreatesFundsTable;

    private const BRANCH = 5;

    private const TABLES = [
        'chevron_money_receipt_allocations', 'chevron_money_receipt_items', 'chevron_money_receipts',
        'chevron_bill_items', 'chevron_bills', 'chevron_jobs', 'chevron_customers',
        'chevron_expense_heads', 'chevron_expense_categories', 'chevron_branches', 'acc_vouchers', 'chevron_customer_commission_rules',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();

        $this->createSchema();
        session(['active_branch_id' => self::BRANCH]);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_bill_draws_its_advance_from_the_customers_balance(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);

        $this->storeBill($this->billPayload($job, 1200, 500));

        $bill = ChevronBill::firstOrFail();
        $this->assertSame(7, (int) $bill->customer_id);
        $this->assertEquals(500, $bill->advance_amount);
        $this->assertEquals(700, $bill->due_amount);
        $this->assertSame('Active', $bill->status);
        $this->assertEquals(500, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(500, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    public function test_advance_covering_the_whole_bill_keeps_it_active(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(2000, 7);

        $this->storeBill($this->billPayload($job, 1200, 1200));

        $this->assertEquals(0, ChevronBill::firstOrFail()->due_amount);
        $this->assertSame('Active', ChevronBill::firstOrFail()->status);
        $this->assertEquals(800, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
    }

    public function test_a_bill_with_receipts_cannot_move_to_another_job(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $other = $this->makeJobFor($this->makeCustomer(8, 'Other'), jobNo: 'JOB-002');
        $this->storeBill($this->billPayload($job, 1200, 0));
        $bill = ChevronBill::firstOrFail();
        $this->collectOnBill($bill, 300);

        $errors = $this->updateBillExpectingErrors($bill->fresh(), $this->billPayload($other, 1200, 0));

        $this->assertArrayHasKey('job_id', $errors);
        $this->assertSame($job->id, (int) $bill->fresh()->job_id);

        // The same job can still be saved.
        $this->updateBill($bill->fresh(), $this->billPayload($job, 1300, 0));
        $this->assertEquals(1300, $bill->fresh()->net_payable);
    }

    public function test_the_migration_sets_old_bill_statuses_to_active(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->storeBill($this->billPayload($job, 1200, 500));
        ChevronBill::query()->update(['status' => 'Submitted']);
        $migration = require database_path('migrations/2026_12_30_145534_set_chevron_bill_statuses_to_active.php');

        $migration->up();
        $migration->up();
        $this->assertSame('Active', ChevronBill::firstOrFail()->status);

        $migration->down();
        $this->assertSame('Submitted', ChevronBill::firstOrFail()->status);
    }

    public function test_money_refunded_to_the_customer_is_not_counted_as_recorded_advance(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        Schema::withoutForeignKeyConstraints(fn () => ChevronMoneyRefund::factory()->create([
            'branch_id' => self::BRANCH, 'customer_id' => 7, 'amount' => 600,
        ]));
        $this->assertEquals(400, $this->advanceInfo(['job_id' => $job->id])['available']);

        $this->storeBill($this->billPayload($job, 1200, 500));

        $this->assertEquals(-100, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
    }

    public function test_advance_above_the_net_payable_leaves_the_due_below_zero(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));

        $this->storeBill($this->billPayload($job, 1200, 1500));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(1500, $bill->advance_amount);
        $this->assertEquals(-300, $bill->due_amount);
        $this->assertSame('Active', $bill->status);
        $this->assertEquals(-1500, ChevronCustomer::findOrFail(7)->advance_balance);

        // Nothing was collected on it, so it stays editable and is not offered to a money receipt.
        $this->updateBill($bill, $this->billPayload($job, 1200, 1600));
        $this->assertEquals(-400, $bill->fresh()->due_amount);

        $request = IndexMoneyReceiptRequest::create('/', 'GET', ['party_id' => 7, 'party_name' => 'Acme']);
        $this->assertSame([], app(MoneyReceiptController::class)->partyBills($request)->getData(true)['bills']);

        $html = $this->printBill($bill->fresh());
        $this->assertStringContainsString('-400.00', $html);
        $this->assertStringContainsString('MINUS FOUR HUNDRED', $html);
    }

    public function test_advance_may_exceed_the_recorded_balance_until_the_receipt_is_entered(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(400, 7);

        $this->storeBill($this->billPayload($job, 1200, 500));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(500, $bill->advance_amount);
        $this->assertEquals(700, $bill->due_amount);
        $this->assertEquals(-100, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(-100, ChevronCustomer::findOrFail(7)->advance_balance);
        $this->assertEquals(0, $this->advanceInfo(['job_id' => $job->id])['available']);
    }

    public function test_advance_of_another_branch_is_not_recorded_for_the_bill(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        session(['active_branch_id' => 99]);
        $this->receiveAdvance(1000, 7);
        session(['active_branch_id' => self::BRANCH]);
        $this->assertEquals(0, $this->advanceInfo(['job_id' => $job->id])['available']);

        $this->storeBill($this->billPayload($job, 1200, 100));

        $this->assertEquals(-100, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(1000, ChevronMoneyReceipt::advanceBalance(99, 7));
    }

    public function test_a_late_advance_receipt_saves_while_the_balance_is_still_below_zero(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->storeBill($this->billPayload($job, 1200, 800));

        $this->receiveAdvance(500, 7);

        $this->assertEquals(-300, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(-300, ChevronCustomer::findOrFail(7)->advance_balance);

        // The bill already uses this money, so it cannot be taken away again.
        $response = app(MoneyReceiptController::class)->destroy(DestroyMoneyReceiptRequest::create('/', 'DELETE'), ChevronMoneyReceipt::firstOrFail());

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(1, ChevronMoneyReceipt::count());
    }

    public function test_a_bill_receipt_saves_and_deletes_while_the_advance_balance_is_below_zero(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->storeBill($this->billPayload($job, 1200, 800));

        $this->collectOnBill(ChevronBill::firstOrFail(), 100);
        $this->assertSame(1, ChevronMoneyReceipt::count());

        $response = app(MoneyReceiptController::class)->destroy(DestroyMoneyReceiptRequest::create('/', 'DELETE'), ChevronMoneyReceipt::firstOrFail());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, ChevronMoneyReceipt::count());
        $this->assertEquals(-800, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    public function test_negative_advance_is_rejected(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));

        $errors = $this->storeBillExpectingErrors($this->billPayload($job, 1200, -5));

        $this->assertSame('Advance amount cannot be negative.', $errors['advance_amount'][0]);
    }

    public function test_a_job_without_a_customer_cannot_use_advance_but_can_still_be_billed(): void
    {
        $job = $this->makeJobFor(null, 'Unknown Party');

        $errors = $this->storeBillExpectingErrors($this->billPayload($job, 1200, 100));
        $this->assertStringContainsString('no linked customer', $errors['advance_amount'][0]);

        $this->storeBill($this->billPayload($job, 1200, 0));
        $this->assertNull(ChevronBill::firstOrFail()->customer_id);
    }

    public function test_customer_is_found_by_party_name_when_the_job_has_no_customer_link(): void
    {
        $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor(null, 'Acme');
        $this->receiveAdvance(1000, 7);

        $this->storeBill($this->billPayload($job, 1200, 300));

        $this->assertSame(7, (int) ChevronBill::firstOrFail()->customer_id);
        $this->assertEquals(700, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
    }

    public function test_an_ambiguous_party_name_does_not_link_a_customer(): void
    {
        $this->makeCustomer(7, 'Acme');
        $this->makeCustomer(8, 'Acme');
        $job = $this->makeJobFor(null, 'Acme');

        $errors = $this->storeBillExpectingErrors($this->billPayload($job, 1200, 100));

        $this->assertStringContainsString('no linked customer', $errors['advance_amount'][0]);
    }

    public function test_editing_a_bill_gets_its_own_advance_back(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 800));
        $bill = ChevronBill::firstOrFail();

        $this->updateBill($bill, $this->billPayload($job, 1200, 1000));
        $this->assertEquals(1000, $bill->fresh()->advance_amount);
        $this->assertEquals(0, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));

        $this->updateBill($bill->fresh(), $this->billPayload($job, 1200, 1100));
        $this->assertEquals(1100, $bill->fresh()->advance_amount);
        $this->assertEquals(-100, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));

        $this->updateBill($bill->fresh(), $this->billPayload($job, 1200, 100));
        $this->assertEquals(900, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(900, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    public function test_moving_a_bill_to_another_customers_job_moves_the_advance(): void
    {
        $acmeJob = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $betaJob = $this->makeJobFor($this->makeCustomer(8, 'Beta'), 'Beta', 'JOB-002');
        $this->receiveAdvance(1000, 7);
        $this->receiveAdvance(1000, 8, 'Beta');
        $this->storeBill($this->billPayload($acmeJob, 1200, 600));
        $bill = ChevronBill::firstOrFail();

        $this->updateBill($bill, $this->billPayload($betaJob, 1200, 300));

        $this->assertSame(8, (int) $bill->fresh()->customer_id);
        $this->assertEquals(1000, ChevronCustomer::findOrFail(7)->advance_balance);
        $this->assertEquals(700, ChevronCustomer::findOrFail(8)->advance_balance);
    }

    public function test_an_edit_that_keeps_its_job_keeps_the_customer_saved_on_the_bill(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->makeCustomer(8, 'Beta');
        $this->receiveAdvance(1000, 8, 'Beta');
        $this->storeBill($this->billPayload($job, 1200, 0));
        $bill = ChevronBill::firstOrFail();
        // An imported bill carries the customer it was billed to.
        $bill->update(['customer_id' => 8]);

        $info = app(BillController::class)
            ->advanceInfo(IndexBillRequest::create('/', 'GET', ['job_id' => $job->id, 'bill_id' => $bill->id]))
            ->getData(true);
        $this->assertSame(8, $info['customer_id']);

        $this->updateBill($bill->fresh(), $this->billPayload($job, 1200, 300));

        $this->assertSame(8, (int) $bill->fresh()->customer_id);
        $this->assertEquals(700, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 8));
    }

    public function test_deleting_a_bill_returns_its_advance_to_the_customer(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 600));
        $this->assertEquals(400, ChevronCustomer::findOrFail(7)->advance_balance);

        $response = app(BillController::class)->destroy(DestroyBillRequest::create('/', 'DELETE'), ChevronBill::firstOrFail());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(1000, ChevronMoneyReceipt::advanceBalance(self::BRANCH, 7));
        $this->assertEquals(1000, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    public function test_advance_used_on_a_bill_is_not_available_to_money_receipt_adjustments(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 800));
        $other = ChevronBill::create(['bill_no' => 'BIL000900', 'branch_id' => self::BRANCH, 'party_name' => 'Acme', 'net_payable' => 500, 'due_amount' => 500]);

        try {
            $this->storeReceipt([
                'receipt_date' => '2026-11-18',
                'receipt_type' => 'Bill',
                'party_id'     => 7,
                'party_name'   => 'Acme',
                'pay_type'     => 'Mixed',
                'allocations'  => [$other->id => ['bill_id' => $other->id, 'amount' => 300]],
                'items'        => [['payment_type' => ChevronMoneyReceipt::ADVANCE_ADJUSTMENT, 'amount' => 300]],
            ]);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('available advance balance (200.00)', $e->errors()['items'][0]);
        }
    }

    public function test_an_advance_receipt_already_consumed_by_a_bill_cannot_be_deleted(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 800));

        $response = app(MoneyReceiptController::class)->destroy(DestroyMoneyReceiptRequest::create('/', 'DELETE'), ChevronMoneyReceipt::firstOrFail());

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(1, ChevronMoneyReceipt::count());
    }

    public function test_advance_info_reports_the_job_collection_total_balance_and_limit(): void
    {
        $acme = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($acme);
        $other = $this->makeJobFor($acme, 'Acme', 'JOB-002');
        $this->receiveAdvance(1000, 7, 'Acme', [[$job->id, 300], [$other->id, 100]]);
        $this->storeBill($this->billPayload($job, 1200, 250));
        $bill = ChevronBill::firstOrFail();

        $new = $this->advanceInfo(['job_id' => $job->id]);
        $editing = $this->advanceInfo(['job_id' => $job->id, 'bill_id' => $bill->id]);

        $this->assertSame(7, $new['customer_id']);
        $this->assertSame('Acme', $new['customer_name']);
        $this->assertEquals(300, $new['job_advance']);
        $this->assertEquals(750, $new['total_advance']);
        $this->assertEquals(750, $new['available']);
        $this->assertEquals(1000, $editing['total_advance']);
        $this->assertEquals(1000, $editing['available']);
        $this->assertSame(route('chevron.cnf.advance-balances.show', 7), $new['statement_url']);
    }

    public function test_advance_info_lists_the_job_collections_date_wise_oldest_first(): void
    {
        $acme = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($acme);
        $other = $this->makeJobFor($acme, 'Acme', 'JOB-002');
        $this->receiveAdvance(500, 7, 'Acme', [[$job->id, 200], [$other->id, 100]], '2026-11-18');
        $this->receiveAdvance(400, 7, 'Acme', [[$job->id, 400]], '2026-11-10');
        $this->receiveAdvance(900, 7);

        $info = $this->advanceInfo(['job_id' => $job->id]);

        $this->assertSame(['10-Nov-2026', '18-Nov-2026'], array_column($info['job_collections'], 'date'));
        $this->assertSame(['MR000002', 'MR000001'], array_column($info['job_collections'], 'receipt_no'));
        $this->assertEquals([400, 200], array_column($info['job_collections'], 'amount'));
        $this->assertSame(
            route('chevron.cnf.money-receipts.show', ChevronMoneyReceipt::where('receipt_no', 'MR000002')->firstOrFail()->id),
            $info['job_collections'][0]['receipt_url']
        );
        $this->assertEquals(600, $info['job_advance']);
        $this->assertEquals(1800, $info['total_advance']);
    }

    public function test_advance_info_gives_no_receipt_links_without_receipt_permission(): void
    {
        $acme = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($acme);
        $this->receiveAdvance(500, 7, 'Acme', [[$job->id, 500]]);

        $info = $this->advanceInfo(['job_id' => $job->id], false);

        $this->assertCount(1, $info['job_collections']);
        $this->assertSame('MR000001', $info['job_collections'][0]['receipt_no']);
        $this->assertNull($info['job_collections'][0]['receipt_url']);
    }

    public function test_advance_info_has_no_job_collections_when_the_job_received_no_advance(): void
    {
        $acme = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($acme);
        $other = $this->makeJobFor($acme, 'Acme', 'JOB-002');
        $this->receiveAdvance(500, 7, 'Acme', [[$other->id, 500]]);
        $this->receiveAdvance(300, 7);

        $info = $this->advanceInfo(['job_id' => $job->id]);

        $this->assertSame([], $info['job_collections']);
        $this->assertEquals(0, $info['job_advance']);
        $this->assertEquals(800, $info['total_advance']);
    }

    public function test_advance_info_for_a_job_without_a_customer_has_nothing_to_apply(): void
    {
        $job = $this->makeJobFor(null, 'Unknown Party');

        $info = $this->advanceInfo(['job_id' => $job->id]);

        $this->assertNull($info['customer_id']);
        $this->assertSame([], $info['job_collections']);
        $this->assertEquals(0, $info['available']);
        $this->assertNull($info['statement_url']);
        $this->assertEquals(0, $this->advanceInfo([])['available']);
    }

    public function test_a_hand_entered_advance_on_an_old_unlinked_bill_stays_valid(): void
    {
        $job = $this->makeJobFor(null, 'Unknown Party');
        $legacy = ChevronBill::create([
            'bill_no'     => 'BIL000100', 'branch_id' => self::BRANCH, 'job_id' => $job->id,
            'net_payable' => 1200, 'advance_amount' => 400, 'due_amount' => 800, 'received_amount' => 0,
        ]);

        $this->updateBill($legacy, $this->billPayload($job, 1200, 400));
        $this->assertEquals(400, $legacy->fresh()->advance_amount);

        $errors = $this->updateBillExpectingErrors($legacy->fresh(), $this->billPayload($job, 1200, 401));
        $this->assertArrayHasKey('advance_amount', $errors);
        $this->assertEquals(400, $this->advanceInfo(['job_id' => $job->id, 'bill_id' => $legacy->id])['available']);
    }

    public function test_a_collected_bill_cannot_drop_below_money_ait_and_vat_together(): void
    {
        $job = $this->makeJobFor(null, 'Unknown Party');
        $bill = ChevronBill::create([
            'bill_no'         => 'BIL000100', 'branch_id' => self::BRANCH, 'job_id' => $job->id,
            'net_payable'     => 1200, 'advance_amount' => 0, 'due_amount' => 1200,
            'received_amount' => 300, 'received_ait' => 60, 'received_vat' => 40,
        ]);

        $errors = $this->updateBillExpectingErrors($bill, $this->billPayload($job, 399, 0));
        $this->assertArrayHasKey('advance_amount', $errors);

        $this->updateBill($bill->fresh(), $this->billPayload($job, 400, 0));
        $this->assertEquals(0, $bill->fresh()->balance);
    }

    public function test_advance_statement_lists_the_advance_used_on_a_bill(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($customer);
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 600));
        $request = IndexMoneyReceiptRequest::create('/', 'GET');
        $user = $this->userWithAllPermissions();
        $request->setUserResolver(fn () => $user);
        $this->actingAs($user);

        $view = (new AdvanceBalanceController)->show($request, $customer);
        $html = $view->render();

        $this->assertEquals(600, $view->getData()['adjusted']);
        $this->assertEquals(400, $view->getData()['balance']);
        $this->assertSame([1000.0, 400.0], $view->getData()['entries']->pluck('balance')->all());
        $billNo = (string) ChevronBill::value('bill_no');
        $this->assertStringStartsWith('000001/', $billNo);
        $this->assertStringContainsString($billNo, $html);
        $this->assertStringContainsString('JOB-001', $html);
        $this->assertStringContainsString('Adjusted to bill', $html);
    }

    public function test_advance_statement_lists_the_receipt_before_the_bill_that_uses_it_on_the_same_day(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $this->makeCustomer(8, 'Beta');
        $job = $this->makeJobFor($customer);
        // Beta's receipt takes id 1, so Acme's receipt has a higher id than the bill that uses it.
        $this->receiveAdvance(50, 8, 'Beta');
        $this->receiveAdvance(600, 7);
        $this->receiveAdvance(100, 7, date: '2026-11-19');
        $this->storeBill($this->billPayload($job, 1200, 600));
        $this->assertLessThan(ChevronMoneyReceipt::where('party_id', 7)->min('id'), ChevronBill::value('id'));
        $request = IndexMoneyReceiptRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWithAllPermissions());

        $entries = (new AdvanceBalanceController)->show($request, $customer)->getData()['entries'];

        $this->assertSame(['Received', 'Adjusted', 'Received'], $entries->pluck('kind')->all());
        $this->assertSame([600.0, 0.0, 100.0], $entries->pluck('balance')->all());
    }

    public function test_advance_balance_list_counts_advance_used_on_bills(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 600));

        $request = IndexMoneyReceiptRequest::create('/', 'GET', ['draw' => 1, 'start' => 0, 'length' => 50, 'search' => ['value' => '', 'regex' => 'false']]);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $this->app->instance('request', $request);
        $this->app->forgetInstance('datatables.request');
        $row = json_decode((new AdvanceBalanceController)->index($request)->getContent(), true)['data'][0];

        $this->assertSame(['1,000.00', '600.00', '400.00'], [$row['advance_received'], $row['advance_adjusted'], $row['balance']]);
    }

    public function test_request_rules_reject_a_negative_or_non_numeric_advance(): void
    {
        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            $rules = (new $class)->rules();

            $this->assertTrue(validator(['advance_amount' => '-1'], ['advance_amount' => $rules['advance_amount']])->fails());
            $this->assertTrue(validator(['advance_amount' => 'abc'], ['advance_amount' => $rules['advance_amount']])->fails());
            $this->assertFalse(validator(['advance_amount' => '250.50'], ['advance_amount' => $rules['advance_amount']])->fails());
            $this->assertFalse(validator(['advance_amount' => null], ['advance_amount' => $rules['advance_amount']])->fails());
        }
    }

    public function test_print_shows_the_advance_payment_with_the_receipts_collected_for_the_job(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7, 'Acme', [[$job->id, 1000]], '2026-11-10');
        $this->storeBill($this->billPayload($job, 1200, 500));

        $html = $this->printBill(ChevronBill::firstOrFail());

        $this->assertStringContainsString('LESS ADVANCE PAYMENT', $html);
        $this->assertStringContainsString('Received 10 Nov 2026', $html);
        $this->assertStringContainsString('MR000001: 1,000.00', $html);
        $this->assertStringContainsString('500.00', $html);
        $this->assertStringContainsString('700.00', $html);
        $this->assertStringContainsString('TOTAL', $html);
    }

    public function test_print_shows_the_advance_payment_line_without_receipts_when_it_came_from_the_general_balance(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 400));

        $html = $this->printBill(ChevronBill::firstOrFail());

        $this->assertStringContainsString('LESS ADVANCE PAYMENT', $html);
        $this->assertStringContainsString('400.00', $html);
        $this->assertStringNotContainsString('Received ', $html);
    }

    public function test_print_without_advance_keeps_the_original_layout(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7, 'Acme', [[$job->id, 1000]]);
        $this->storeBill($this->billPayload($job, 1200, 0));

        $html = $this->printBill(ChevronBill::firstOrFail());

        $this->assertStringNotContainsString('ADVANCE', $html);
        $this->assertStringNotContainsString('MR000001', $html);
        $this->assertStringContainsString('BALANCE', $html);
    }

    public function test_print_opens_as_a_preview_with_a_print_button_and_does_not_print_on_load(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->storeBill($this->billPayload($job, 1200, 0));

        $html = $this->printBill(ChevronBill::firstOrFail());

        $this->assertStringContainsString('<button type="button" class="btn-print" onclick="window.print()">', $html);
        $this->assertStringContainsString('onclick="window.close()"', $html);
        $this->assertStringContainsString('.no-print { display: none !important; }', $html);
        $this->assertStringNotContainsString('window.onload', $html);
        $this->assertStringNotContainsString('afterprint', $html);
    }

    public function test_print_shows_the_advance_after_the_tax_deductions(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1000, 300, ['sub_total' => 1200, 'less_customs_duty_tax' => 200]));

        $html = $this->printBill(ChevronBill::firstOrFail());

        $this->assertLessThan(strpos($html, 'LESS ADVANCE PAYMENT'), strpos($html, 'LESS CUSTOMS DUTY'));
        $this->assertLessThan(strpos($html, 'BALANCE'), strpos($html, 'LESS ADVANCE PAYMENT'));
    }

    public function test_show_lists_payments_received_and_the_outstanding_balance(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->storeBill($this->billPayload($job, 1000, 0));
        $bill = ChevronBill::firstOrFail();
        $this->collectOnBill($bill, 300);

        $data = $this->showData($bill->fresh());

        $this->assertCount(1, $data['receiptCollections']);
        $this->assertEquals(300, $data['receiptCollections']->first()['amount']);
        $this->assertSame('Cash', $data['receiptCollections']->first()['pay_type']);
    }

    public function test_show_hands_the_view_the_job_advance_collections_and_permission_flags(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7, 'Acme', [[$job->id, 600]]);
        $this->storeBill($this->billPayload($job, 1200, 500));

        $view = $this->showView(ChevronBill::firstOrFail(), true);
        $denied = $this->showView(ChevronBill::firstOrFail(), false);

        $this->assertEquals(600, $view->getData()['advanceCollections']->sum('amount'));
        $this->assertTrue($view->getData()['canEdit']);
        $this->assertTrue($view->getData()['canPrint']);
        $this->assertTrue($view->getData()['canOpenReceipts']);
        $this->assertFalse($denied->getData()['canEdit']);
        $this->assertFalse($denied->getData()['canPrint']);
        $this->assertFalse($denied->getData()['canOpenReceipts']);
    }

    public function test_show_renders_the_advance_collection_and_links_the_receipts(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7, 'Acme', [[$job->id, 600]]);
        $this->storeBill($this->billPayload($job, 1200, 500));
        $bill = ChevronBill::firstOrFail();
        $this->collectOnBill($bill, 200);

        $this->actingAs($this->userWithAllPermissions());
        $html = $this->showView($bill->fresh(), true)->render();

        $this->assertStringContainsString('Advance Payment Collection', $html);
        $this->assertStringContainsString('Payments Received Against This Bill', $html);
        $this->assertStringContainsString('Less advance payment adjusted', $html);
        $this->assertStringContainsString(route('chevron.cnf.money-receipts.show', ChevronMoneyReceipt::where('receipt_type', 'Advance')->value('id')), $html);
        $this->assertStringContainsString(route('chevron.cnf.bills.print', $bill->id), $html);
        $this->assertStringContainsString('Partially paid', $html);
    }

    public function test_show_refuses_a_bill_of_another_branch(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000777', 'branch_id' => self::BRANCH + 1]);

        $this->expectException(NotFoundHttpException::class);

        $this->showView($bill, true);
    }

    public function test_show_needs_the_bill_list_permission(): void
    {
        $request = ShowBillRequest::create('/', 'GET');

        $request->setUserResolver(fn () => $this->userWithPermissions(false));
        $this->assertFalse($request->authorize());

        $request->setUserResolver(fn () => $this->userWithPermissions(true));
        $this->assertTrue($request->authorize());
    }

    public function test_the_bill_list_action_column_links_to_the_view_page(): void
    {
        ChevronBill::create(['bill_no' => 'BIL000001', 'branch_id' => self::BRANCH]);
        $request = IndexBillRequest::create('/', 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $user = $this->userWithAllPermissions();
        $request->setUserResolver(fn () => $user);

        $rows = app(BillController::class)->index($request)->getData(true)['data'];

        $this->assertStringContainsString(route('chevron.cnf.bills.show', $rows[0]['id']), $rows[0]['action']);
        $this->assertStringContainsString(route('chevron.cnf.bills.print', $rows[0]['id']), $rows[0]['action']);
    }

    public function test_bill_create_update_and_delete_are_written_to_the_activity_log(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));

        $this->storeBill($this->billPayload($job, 1000, 0));
        $bill = ChevronBill::firstOrFail();
        $activity = $this->assertLastActivity('chevron_bill', 'CREATE', "Created bill: {$bill->bill_no}");
        $this->assertSame('Row: 1,000.00', $activity->properties['attributes']['rows']);

        $this->updateBill($bill, $this->billPayload($job, 1500, 0));
        $activity = $this->assertLastActivity('chevron_bill', 'UPDATE', "Updated bill: {$bill->bill_no}");
        $this->assertSame('Row: 1,000.00', $activity->properties['old']['rows']);
        $this->assertSame('Row: 1,500.00', $activity->properties['attributes']['rows']);
        $this->assertArrayNotHasKey('party_name', $activity->properties['attributes'], 'Only what changed.');

        app(BillController::class)->destroy(DestroyBillRequest::create('/', 'DELETE'), $bill->fresh());
        $this->assertSame('Row: 1,500.00', $this->assertLastActivity('chevron_bill', 'DELETE', "Deleted bill: {$bill->bill_no}")->properties['old']['rows']);
    }

    #[DataProvider('roundingCases')]
    public function test_a_rounding_customers_bill_is_rounded_half_up(float $exact, float $payable, float $roundOff): void
    {
        $job = $this->makeJobFor($this->makeRoundingCustomer(7, 'Acme'));

        $this->storeBill($this->billPayload($job, $exact, 0));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals($payable, $bill->net_payable);
        $this->assertEquals($payable, $bill->due_amount);
        $this->assertEquals($roundOff, $bill->round_off);
        // Only what is paid is rounded.
        $this->assertEquals($exact, $bill->sub_total);
        $this->assertEquals($exact, $bill->total_payable);
        $this->assertEquals($exact, $bill->items()->sum('amount'));
    }

    /**
     * @return array<string, array{float, float, float}>
     */
    public static function roundingCases(): array
    {
        return [
            'down'          => [123.12, 123.0, -0.12],
            'up'            => [321.67, 322.0, 0.33],
            'half goes up'  => [500.50, 501.0, 0.50],
            'already whole' => [700.0, 700.0, 0.0],
        ];
    }

    public function test_a_customer_without_the_setting_keeps_the_paisa(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));

        $this->storeBill($this->billPayload($job, 123.12, 0));

        $bill = ChevronBill::firstOrFail();
        $this->assertNull($bill->round_off);
        $this->assertEquals(123.12, $bill->net_payable);
        $this->assertEquals(123.12, $bill->due_amount);
    }

    public function test_rounding_comes_after_commission_vat_and_both_deductions(): void
    {
        $job = $this->makeJobFor($this->makeRoundingCustomer(7, 'Acme'));
        $job->update(['assessable_value' => 12345]);

        $this->storeBill($this->billPayload($job, 1000.10, 0, [
            'commission_rate'       => 0.35,
            'vat_rate'              => 15,
            'less_customs_duty_tax' => 10.05,
            'income_tax_cnf_com'    => 1.01,
            'rows'                  => [['expense_category_id' => null, 'expense_head_id' => null, 'amount' => 1000.10, 'apply_vat' => 1]],
        ]));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(43.21, $bill->commission_amount);
        $this->assertEquals(150.02, $bill->vat_amount);
        $this->assertEquals(1193.33, $bill->total_payable);
        $this->assertEquals(1182, $bill->net_payable);
        $this->assertEquals(-0.27, $bill->round_off);
    }

    public function test_the_advance_is_taken_from_the_rounded_net_payable(): void
    {
        $job = $this->makeJobFor($this->makeRoundingCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);

        $this->storeBill($this->billPayload($job, 321.67, 322));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(0, $bill->due_amount);
        $this->assertSame('Active', $bill->status);
    }

    public function test_an_edit_follows_the_customers_setting_of_that_day(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($customer);
        $this->storeBill($this->billPayload($job, 123.12, 0));
        $bill = ChevronBill::firstOrFail();

        $customer->update(['round_bill_types' => ChevronBill::billTypes()]);
        $this->updateBill($bill, $this->billPayload($job, 123.12, 0));

        $this->assertEquals(123, $bill->fresh()->net_payable);
        $this->assertEquals(-0.12, $bill->fresh()->round_off);

        $customer->update(['round_bill_types' => null]);
        $this->updateBill($bill->fresh(), $this->billPayload($job, 123.12, 0));

        $this->assertEquals(123.12, $bill->fresh()->net_payable);
        $this->assertNull($bill->fresh()->round_off);
    }

    public function test_a_bill_with_money_receipts_keeps_the_rounding_it_was_saved_with(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $job = $this->makeJobFor($customer);
        $this->storeBill($this->billPayload($job, 123.12, 0));
        $paisa = ChevronBill::firstOrFail();
        $this->collectOnBill($paisa, 123.12);

        $customer->update(['round_bill_types' => ChevronBill::billTypes()]);
        $this->updateBill($paisa->fresh(), $this->billPayload($job, 123.12, 0));

        $this->assertNull($paisa->fresh()->round_off);
        $this->assertEquals(123.12, $paisa->fresh()->due_amount);

        $other = $this->makeJobFor($customer, jobNo: 'JOB-002');
        $this->storeBill($this->billPayload($other, 321.67, 0));
        $whole = ChevronBill::where('job_id', $other->id)->firstOrFail();
        $this->collectOnBill($whole, 100);

        $customer->update(['round_bill_types' => null]);
        $this->updateBill($whole->fresh(), $this->billPayload($other, 321.67, 0));

        $this->assertEquals(0.33, $whole->fresh()->round_off);
        $this->assertEquals(322, $whole->fresh()->due_amount);
    }

    public function test_advance_info_says_whether_the_bill_is_rounded(): void
    {
        $plain = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $whole = $this->makeJobFor($this->makeRoundingCustomer(8, 'Beta'), jobNo: 'JOB-002');

        $this->assertSame([], $this->advanceInfo(['job_id' => $plain->id])['round_bill_types']);
        $this->assertSame(ChevronBill::billTypes(), $this->advanceInfo(['job_id' => $whole->id])['round_bill_types']);
    }

    public function test_only_the_ticked_bill_types_of_a_customer_are_rounded(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $customer->update(['round_bill_types' => ['Transport']]);
        $job = $this->makeJobFor($customer);
        $this->storeBill($this->billPayload($job, 321.67, 0, ['bill_type' => 'Transport']));
        $this->storeBill($this->billPayload($job, 321.67, 0, ['bill_type' => 'C&F']));

        $transport = ChevronBill::where('bill_type', 'Transport')->firstOrFail();
        $this->assertEquals([322, 0.33], [$transport->net_payable, $transport->round_off]);

        $cnf = ChevronBill::where('bill_type', 'C&F')->firstOrFail();
        $this->assertEquals(321.67, $cnf->net_payable);
        $this->assertNull($cnf->round_off);
        $this->assertSame(['Transport'], $this->advanceInfo(['job_id' => $job->id, 'bill_id' => $cnf->id])['round_bill_types']);
    }

    public function test_an_edit_that_changes_the_bill_type_follows_the_new_type(): void
    {
        $customer = $this->makeCustomer(7, 'Acme');
        $customer->update(['round_bill_types' => ['Transport']]);
        $job = $this->makeJobFor($customer);
        $this->storeBill($this->billPayload($job, 321.67, 0, ['bill_type' => 'C&F']));
        $bill = ChevronBill::firstOrFail();

        $this->updateBill($bill, $this->billPayload($job, 321.67, 0, ['bill_type' => 'Transport']));
        $this->assertEquals(322, $bill->fresh()->net_payable);

        $this->updateBill($bill->fresh(), $this->billPayload($job, 321.67, 0, ['bill_type' => 'C&F']));
        $this->assertEquals(321.67, $bill->fresh()->net_payable);
        $this->assertNull($bill->fresh()->round_off);

        // With a money receipt the bill keeps paisa, also as a Transport bill
        $this->collectOnBill($bill->fresh(), 100);
        $this->updateBill($bill->fresh(), $this->billPayload($job, 321.67, 0, ['bill_type' => 'Transport']));
        $this->assertEquals(321.67, $bill->fresh()->net_payable);
        $this->assertSame([], $this->advanceInfo(['job_id' => $job->id, 'bill_id' => $bill->id])['round_bill_types']);
    }

    public function test_the_view_shows_the_round_off_of_a_rounded_bill_and_the_print_never_does(): void
    {
        $paisaJob = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $wholeJob = $this->makeJobFor($this->makeRoundingCustomer(8, 'Beta'), jobNo: 'JOB-002');
        $this->storeBill($this->billPayload($paisaJob, 123.12, 0));
        $this->storeBill($this->billPayload($wholeJob, 321.67, 0));
        $paisa = ChevronBill::where('job_id', $paisaJob->id)->firstOrFail();
        $whole = ChevronBill::where('job_id', $wholeJob->id)->firstOrFail();

        $this->assertStringNotContainsStringIgnoringCase('round off', $this->printBill($paisa->fresh()));
        $this->assertStringNotContainsStringIgnoringCase('round off', $this->printBill($whole->fresh()));
        $this->assertStringContainsString('322.00', $this->printBill($whole->fresh()));
        $this->assertStringNotContainsString('PAISA', $this->printBill($whole->fresh()));

        $this->actingAs($this->userWithAllPermissions());
        $this->assertStringNotContainsStringIgnoringCase('round off', $this->showView($paisa, true)->render());
        $this->assertStringContainsStringIgnoringCase('round off', $this->showView($whole, true)->render());
    }

    private function makeRoundingCustomer(int $id, string $name): ChevronCustomer
    {
        $customer = $this->makeCustomer($id, $name);
        $customer->update(['round_bill_types' => ChevronBill::billTypes()]);

        return $customer;
    }

    private function assertLastActivity(string $module, string $event, string $description): Activity
    {
        $activity = Activity::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);

        return $activity;
    }

    private function printBill(ChevronBill $bill): string
    {
        return app(BillController::class)->print(PrintBillRequest::create('/', 'GET'), $bill)->render();
    }

    /**
     * @return array<string, mixed>
     */
    private function showData(ChevronBill $bill): array
    {
        return $this->showView($bill, true)->getData();
    }

    private function showView(ChevronBill $bill, bool $permissions): View
    {
        $request = ShowBillRequest::create('/', 'GET');
        $user = $this->userWithPermissions($permissions);
        $request->setUserResolver(fn () => $user);

        return app(BillController::class)->show($request, $bill);
    }

    private function collectOnBill(ChevronBill $bill, float|int $amount): void
    {
        $this->storeReceipt([
            'receipt_date' => '2026-11-18',
            'receipt_type' => 'Bill',
            'party_id'     => $bill->customer_id,
            'party_name'   => $bill->party_name,
            'pay_type'     => 'Cash',
            'allocations'  => [$bill->id => ['bill_id' => $bill->id, 'amount' => $amount]],
            'items'        => [['payment_type' => 'Cash', 'amount' => $amount]],
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function advanceInfo(array $query, bool $permissions = true): array
    {
        $request = IndexBillRequest::create('/', 'GET', $query);
        $user = $this->userWithPermissions($permissions);
        $request->setUserResolver(fn () => $user);

        return app(BillController::class)->advanceInfo($request)->getData(true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function test_a_missing_advance_receipt_can_be_entered_after_a_larger_refund(): void
    {
        $this->makeCustomer(7, 'Acme');
        $this->refund(500, 7);

        $this->receiveAdvance(200, 7);
        $this->assertEquals(-300, ChevronCustomer::findOrFail(7)->advance_balance);

        $this->receiveAdvance(800, 7);
        $this->assertEquals(500, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    public function test_a_receipt_keeps_its_advance_adjustment_after_a_larger_refund(): void
    {
        $this->makeCustomer(7, 'Acme');
        $this->receiveAdvance(1000, 7);
        $target = ChevronBill::create(['bill_no' => 'BIL000900', 'branch_id' => self::BRANCH, 'customer_id' => 7, 'party_name' => 'Acme', 'net_payable' => 500, 'due_amount' => 500]);
        $payload = fn (int $amount) => [
            'receipt_date' => '2026-11-18',
            'receipt_type' => 'Bill',
            'party_id'     => 7,
            'party_name'   => 'Acme',
            'pay_type'     => 'Mixed',
            'allocations'  => [$target->id => ['bill_id' => $target->id, 'amount' => $amount]],
            'items'        => [['payment_type' => ChevronMoneyReceipt::ADVANCE_ADJUSTMENT, 'amount' => $amount]],
        ];
        $this->storeReceipt($payload(300));
        $this->refund(2000, 7);
        $receipt = ChevronMoneyReceipt::where('receipt_type', ChevronMoneyReceipt::TYPE_BILL)->firstOrFail();
        $shown = fn (array $query) => app(MoneyReceiptController::class)
            ->partyAdvance(IndexMoneyReceiptRequest::create('/', 'GET', ['party_id' => 7] + $query))->getData(true)['balance'];

        $this->assertEquals(-1300, $shown([]));
        $this->assertEquals(300, $shown(['receipt_id' => $receipt->id]));

        $this->updateReceipt($receipt, $payload(300));
        $this->assertEquals(-1300, ChevronCustomer::findOrFail(7)->advance_balance);

        try {
            $this->updateReceipt($receipt->fresh(), $payload(301));
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('available advance balance (300.00)', $e->errors()['items'][0]);
        }
    }

    public function test_a_bill_keeps_its_advance_after_a_larger_refund(): void
    {
        $job = $this->makeJobFor($this->makeCustomer(7, 'Acme'));
        $this->receiveAdvance(1000, 7);
        $this->storeBill($this->billPayload($job, 1200, 800));
        $this->refund(900, 7);

        $this->updateBill(ChevronBill::firstOrFail(), $this->billPayload($job, 1200, 800));

        $this->assertEquals(800, ChevronBill::firstOrFail()->advance_amount);
        $this->assertEquals(-700, ChevronCustomer::findOrFail(7)->advance_balance);
    }

    private function refund(float|int $amount, int $partyId): void
    {
        Schema::withoutForeignKeyConstraints(fn () => ChevronMoneyRefund::factory()->create([
            'branch_id' => self::BRANCH, 'customer_id' => $partyId, 'amount' => $amount,
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function updateReceipt(ChevronMoneyReceipt $receipt, array $payload): void
    {
        app(MoneyReceiptController::class)->update(UpdateMoneyReceiptRequest::create('/', 'PUT', $payload), $receipt);
    }

    private function storeBill(array $payload): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function updateBill(ChevronBill $bill, array $payload): void
    {
        app(BillController::class)->update(UpdateBillRequest::create('/', 'PUT', $payload), $bill);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<int, string>>
     */
    private function storeBillExpectingErrors(array $payload): array
    {
        try {
            $this->storeBill($payload);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a validation error.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<int, string>>
     */
    private function updateBillExpectingErrors(ChevronBill $bill, array $payload): array
    {
        try {
            $this->updateBill($bill, $payload);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a validation error.');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeReceipt(array $payload): void
    {
        app(MoneyReceiptController::class)->store(StoreMoneyReceiptRequest::create('/', 'POST', $payload));
    }

    /**
     * @param  array<int, array{0: int, 1: float|int}>  $jobs
     */
    private function receiveAdvance(float|int $amount, int $partyId, string $partyName = 'Acme', array $jobs = [], string $date = '2026-11-18'): void
    {
        $this->storeReceipt([
            'receipt_date'    => $date,
            'receipt_type'    => 'Advance',
            'party_id'        => $partyId,
            'party_name'      => $partyName,
            'pay_type'        => 'Cash',
            'items'           => [['payment_type' => 'Cash', 'amount' => $amount]],
            'job_allocations' => collect($jobs)->mapWithKeys(fn ($j) => [$j[0] => ['job_id' => $j[0], 'amount' => $j[1]]])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function billPayload(ChevronJob $job, float|int $netPayable, float|int $advance, array $overrides = []): array
    {
        return array_merge([
            'bill_date'       => '2026-11-18',
            'job_id'          => $job->id,
            'bill_type'       => 'C&F',
            'job_no'          => $job->job_no,
            'party_name'      => $job->party_name,
            'sub_total'       => $netPayable,
            'commission_on'   => 'ASSESSABLE',
            'commission_rate' => 0,
            'advance_amount'  => $advance,
            'rows'            => [['expense_category_id' => null, 'expense_head_id' => null, 'amount' => $netPayable]],
        ], $overrides);
    }

    private function makeCustomer(int $id, string $name): ChevronCustomer
    {
        $customer = new ChevronCustomer(['name' => $name, 'customer_id' => 'C'.$id]);
        $customer->forceFill(['id' => $id])->save();

        return $customer;
    }

    private function makeJobFor(?ChevronCustomer $customer, string $partyName = 'Acme', string $jobNo = 'JOB-001'): ChevronJob
    {
        return ChevronJob::create([
            'job_no'      => $jobNo,
            'party_name'  => $customer?->name ?? $partyName,
            'customer_id' => $customer?->id,
            'branch_id'   => self::BRANCH,
        ]);
    }

    private function userWithAllPermissions(): User
    {
        return $this->userWithPermissions(true);
    }

    private function userWithPermissions(bool $granted): User
    {
        $user = new class extends User
        {
            public bool $granted = true;

            public function hasPermission(string $permission): bool
            {
                return $this->granted;
            }
        };
        $user->granted = $granted;

        return $user;
    }

    private function createSchema(): void
    {
        // Read by the receipt lock: a posted voucher blocks edit and delete.
        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status')->default('posted');
        });

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_bill')->default(true);
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->string('type')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('customer_id')->nullable();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('advance_balance', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('assessable_value', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->id();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->unsignedBigInteger('serial_branch_id')->nullable();
            $table->unsignedInteger('bill_year')->nullable();
            $table->string('bill_suffix', 8)->default('');
            $table->string('statement_bill_no')->nullable();

            foreach ([
                'bill_no', 'bill_type', 'bill_date', 'quantity_remark', 'opc_iv_bc_ic', 'hs_code', 'remarks',
                'commission_on', 'billing_case', 'status',
            ] as $column) {
                $table->string($column)->nullable();
            }

            foreach ([
                'sub_total', 'commission_rate', 'commission_amount', 'total_payable', 'less_customs_duty_tax',
                'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount', 'received_amount',
            ] as $column) {
                $table->decimal($column, 15, 2)->nullable()->default(0);
            }

            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->boolean('apply_vat')->default(false);
            $table->string('receiptable', 3)->nullable();
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('qty', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 20)->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('receipt_date');
            $table->string('receipt_type', 10)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name');
            $table->string('pay_type', 50);
            $table->decimal('payable_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('chevron_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type', 50);
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('account_no', 100)->nullable();
            $table->string('cheque_card_holder')->nullable();
            $table->string('cheque_card_no', 100)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('cheque_date')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_24_000001_add_collection_columns_to_chevron_money_receipts_and_bills.php'))->up();
        (require database_path('migrations/2026_12_29_192931_add_round_off_to_chevron_bills_and_customers.php'))->up();
        (require database_path('migrations/2026_12_30_132037_replace_round_bill_amount_with_bill_types_on_chevron_customers.php'))->up();
        // Read by the print for the commission base.
        Schema::create('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        $this->createFundsTable(null);
    }
}

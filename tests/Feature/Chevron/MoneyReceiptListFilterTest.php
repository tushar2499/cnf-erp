<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronMoneyReceipt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The C&F money receipt list and pages by branch and receipt type (plans 055 and 100): the main branch sees every
 * branch's receipts and collects every branch's bills, and no branch can change the receipt of another.
 */
class MoneyReceiptListFilterTest extends AuditTestCase
{
    private const MAIN = 1;

    private const CTG = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');

        // Columns the app sets itself, so no model lists them as fillable.
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedInteger('partial_seq')->nullable();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'is_active' => 1]);
        DB::table('chevron_branches')->insert([
            ['id' => self::MAIN, 'name' => 'Head Office', 'code' => 'DK', 'is_main' => 1],
            ['id' => self::CTG, 'name' => 'Chittagong', 'code' => 'CTG', 'is_main' => 0],
        ]);
    }

    #[Test]
    public function a_normal_branch_lists_only_its_own_receipts_even_when_it_asks_for_another(): void
    {
        $this->receipt('MR-DK', self::MAIN);
        $this->receipt('MR-CTG', self::CTG);

        $this->onBranch(self::CTG);

        $this->assertSame(['MR-CTG'], $this->numbers());
        $this->assertSame(['MR-CTG'], $this->numbers(['branch_id' => self::MAIN]));
        $this->assertSame(['MR-CTG'], $this->numbers(['branch_id' => '']));
    }

    #[Test]
    public function the_main_branch_lists_every_branchs_receipts_first_and_one_branch_when_picked(): void
    {
        $this->receipt('MR-1', self::MAIN, ChevronMoneyReceipt::TYPE_BILL, '2026-12-01');
        $this->receipt('MR-2', self::CTG, ChevronMoneyReceipt::TYPE_ADVANCE, '2026-12-01');
        $this->receipt('MR-3', self::CTG, ChevronMoneyReceipt::TYPE_BILL, '2026-12-15');

        $this->onBranch(self::MAIN);

        // First load, with no branch picked: every branch.
        $this->assertSame(['MR-1', 'MR-2', 'MR-3'], $this->numbers());
        $this->assertSame(['MR-1'], $this->numbers(['branch_id' => self::MAIN]));

        $this->assertSame(['MR-1', 'MR-2', 'MR-3'], $this->numbers(['branch_id' => '']));
        $this->assertEqualsCanonicalizing(
            ['Head Office', 'Chittagong', 'Chittagong'],
            array_column($this->rows(['branch_id' => ''])->json('data'), 'branch_name'),
        );
        $this->assertSame(['MR-2', 'MR-3'], $this->numbers(['branch_id' => self::CTG]));
        $this->assertSame(['MR-1', 'MR-3'], $this->numbers(['branch_id' => '', 'receipt_type' => ChevronMoneyReceipt::TYPE_BILL]));
        $this->assertSame(['MR-2'], $this->numbers(['branch_id' => '', 'receipt_type' => ChevronMoneyReceipt::TYPE_ADVANCE]));
        $this->assertSame(['MR-3'], $this->numbers(['branch_id' => '', 'from_date' => '2026-12-15']));
        $this->assertSame(['MR-1', 'MR-2'], $this->numbers(['branch_id' => '', 'to_date' => '2026-12-01']));
        $this->assertSame(['MR-3'], $this->numbers(['branch_id' => self::CTG, 'receipt_type' => ChevronMoneyReceipt::TYPE_BILL]));
        $this->assertSame([], $this->numbers(['branch_id' => '', 'receipt_type' => ChevronMoneyReceipt::TYPE_ADVANCE, 'from_date' => '2026-12-15']));
    }

    #[Test]
    public function all_types_also_lists_an_old_receipt_that_has_no_type(): void
    {
        $this->receipt('MR-1', self::CTG, ChevronMoneyReceipt::TYPE_BILL);
        $this->receipt('MR-2', self::CTG, null);

        $this->onBranch(self::CTG);

        $this->assertSame(['MR-1', 'MR-2'], $this->numbers(['receipt_type' => '']));
        $this->assertSame(['MR-1', 'MR-2'], $this->numbers(['receipt_type' => 'Nonsense']));
        $this->assertSame(['MR-1'], $this->numbers(['receipt_type' => ChevronMoneyReceipt::TYPE_BILL]));
    }

    #[Test]
    public function every_branch_gets_the_type_filter_and_only_the_main_branch_gets_the_branch_one(): void
    {
        $this->onBranch(self::MAIN);
        $this->get(route('chevron.cnf.money-receipts.index'))
            ->assertOk()
            ->assertSee('id="typeFilter"', false)
            ->assertSee('Bill Payment')
            ->assertSee('id="branchFilter"', false)
            ->assertSee('<option value="" selected>All Branches</option>', false)
            ->assertSee('<option value="1">Head Office</option>', false)
            ->assertSee('id="fromDate"', false)
            ->assertSee('id="btnReset"', false)
            ->assertSee('<th>Branch</th>', false)
            ->assertSee("data: 'branch_name'", false);

        $this->onBranch(self::CTG);
        $this->get(route('chevron.cnf.money-receipts.index'))
            ->assertOk()
            ->assertSee('id="typeFilter"', false)
            ->assertSee('id="fromDate"', false)
            ->assertDontSee('id="branchFilter"', false)
            ->assertDontSee('<th>Branch</th>', false)
            ->assertDontSee("data: 'branch_name'", false);

        // The other lists have no receipt type to filter by.
        $this->get(route('chevron.cnf.bills.index'))->assertOk()->assertDontSee('id="typeFilter"', false);
    }

    #[Test]
    public function the_list_offers_only_view_and_print_on_another_branchs_receipt(): void
    {
        $this->receipt('MR-DK', self::MAIN, ChevronMoneyReceipt::TYPE_ADVANCE);
        $this->receipt('MR-CTG', self::CTG, ChevronMoneyReceipt::TYPE_ADVANCE);

        $this->onBranch(self::MAIN);
        $actions = array_column($this->rows(['branch_id' => ''])->json('data'), 'action', 'receipt_no');

        foreach (['View', 'Print', 'Post voucher', 'Edit', 'Delete'] as $button) {
            $this->assertStringContainsString('title="'.$button.'"', $actions['MR-DK']);
        }

        $this->assertStringContainsString('title="View"', $actions['MR-CTG']);
        $this->assertStringContainsString('title="Print"', $actions['MR-CTG']);

        foreach (['Post voucher', 'Edit', 'Delete'] as $button) {
            $this->assertStringNotContainsString('title="'.$button.'"', $actions['MR-CTG']);
        }
    }

    #[Test]
    public function the_main_branch_reads_another_branchs_receipt_but_cannot_change_it(): void
    {
        $receipt = $this->receipt('MR-CTG', self::CTG, ChevronMoneyReceipt::TYPE_ADVANCE);

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.cnf.money-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('View only: this receipt belongs to the Chittagong branch.')
            ->assertSee(route('chevron.cnf.money-receipts.print', $receipt), false)
            ->assertDontSee(route('chevron.cnf.money-receipts.edit', $receipt), false)
            ->assertDontSee(route('chevron.cnf.money-receipts.voucher.preview', $receipt), false);
        $this->get(route('chevron.cnf.money-receipts.print', $receipt))->assertOk();

        $this->get(route('chevron.cnf.money-receipts.edit', $receipt))->assertNotFound();
        $this->put(route('chevron.cnf.money-receipts.update', $receipt), $this->payload())->assertNotFound();
        $this->delete(route('chevron.cnf.money-receipts.destroy', $receipt))->assertNotFound();
        $this->getJson(route('chevron.cnf.money-receipts.voucher.preview', $receipt))->assertNotFound();
        $this->postJson(route('chevron.cnf.money-receipts.voucher.store', $receipt))->assertNotFound();
        $this->assertDatabaseHas('chevron_money_receipts', ['id' => $receipt->id, 'branch_id' => self::CTG]);
    }

    #[Test]
    public function a_branch_keeps_its_buttons_on_its_own_receipt(): void
    {
        $receipt = $this->receipt('MR-CTG', self::CTG, ChevronMoneyReceipt::TYPE_ADVANCE);

        $this->onBranch(self::CTG);

        $this->get(route('chevron.cnf.money-receipts.show', $receipt))
            ->assertOk()
            ->assertDontSee('View only')
            ->assertSee(route('chevron.cnf.money-receipts.edit', $receipt), false)
            ->assertSee(route('chevron.cnf.money-receipts.voucher.preview', $receipt), false);
    }

    #[Test]
    public function the_main_branch_reads_another_branchs_posted_voucher(): void
    {
        $receipt = $this->receipt('MR-CTG', self::CTG, ChevronMoneyReceipt::TYPE_ADVANCE);
        $this->voucher('JV-1', $receipt->id);

        $this->onBranch(self::MAIN);

        $this->getJson(route('chevron.cnf.money-receipts.voucher.view', $receipt))->assertOk()->assertJsonPath('voucher_no', 'JV-1');
    }

    #[Test]
    public function a_normal_branch_cannot_open_another_branchs_receipt(): void
    {
        $receipt = $this->receipt('MR-DK', self::MAIN, ChevronMoneyReceipt::TYPE_ADVANCE);
        $this->voucher('JV-1', $receipt->id);

        $this->onBranch(self::CTG);

        $this->get(route('chevron.cnf.money-receipts.show', $receipt))->assertNotFound();
        $this->get(route('chevron.cnf.money-receipts.print', $receipt))->assertNotFound();
        $this->getJson(route('chevron.cnf.money-receipts.voucher.view', $receipt))->assertNotFound();
    }

    #[Test]
    public function the_main_branch_opens_the_receipts_listed_on_another_branchs_bill(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-1', 'branch_id' => self::CTG, 'party_name' => 'Acme', 'status' => 'Active']);
        $bill = ChevronBill::create([
            'bill_no'   => 'CTG-1', 'branch_id' => self::CTG, 'job_id' => $job->id, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-10', 'sub_total' => 500, 'total_payable' => 500, 'status' => 'Active',
        ]);
        $receipt = $this->receipt('MR-CTG', self::CTG, ChevronMoneyReceipt::TYPE_BILL);
        $receipt->allocations()->create(['bill_id' => $bill->id, 'job_id' => $job->id, 'amount' => 500]);

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.cnf.bills.show', $bill))
            ->assertOk()
            ->assertSee(route('chevron.cnf.money-receipts.show', $receipt->id), false);
    }

    #[Test]
    public function the_main_branch_collects_another_branchs_bill_and_keeps_the_receipt(): void
    {
        $bill = $this->dueBill('CTG-1', self::CTG);

        $this->onBranch(self::MAIN);

        $this->assertSame([['CTG-1', 'Chittagong']], $this->partyBills());

        $this->post(route('chevron.cnf.money-receipts.store'), $this->collection($bill))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('chevron.cnf.money-receipts.index'));

        $this->assertDatabaseHas('chevron_money_receipts', ['branch_id' => self::MAIN, 'total_amount' => 500]);
        $this->assertDatabaseHas('chevron_bills', ['id' => $bill->id, 'branch_id' => self::CTG, 'received_amount' => 500]);

        // The bill's branch sees the receipt on its bill, with no link it could not open.
        $receipt = ChevronMoneyReceipt::firstOrFail();
        $this->onBranch(self::CTG);
        $this->get(route('chevron.cnf.bills.show', $bill))
            ->assertOk()
            ->assertSee($receipt->receipt_no)
            ->assertDontSee(route('chevron.cnf.money-receipts.show', $receipt->id), false);
    }

    #[Test]
    public function a_normal_branch_collects_only_its_own_bills(): void
    {
        $own = $this->dueBill('CTG-1', self::CTG);
        $other = $this->dueBill('DK-1', self::MAIN);

        $this->onBranch(self::CTG);

        $this->assertSame([['CTG-1', null]], $this->partyBills());

        $this->post(route('chevron.cnf.money-receipts.store'), $this->collection($other))
            ->assertSessionHasErrors('allocations.0.bill_id');
        $this->assertDatabaseCount('chevron_money_receipts', 0);

        $this->post(route('chevron.cnf.money-receipts.store'), $this->collection($own))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('chevron_money_receipts', ['branch_id' => self::CTG]);
    }

    #[Test]
    public function only_the_main_branch_takes_an_advance_on_another_branchs_job(): void
    {
        $this->dueBill('CTG-1', self::CTG);
        $this->dueBill('DK-1', self::MAIN);

        $jobs = fn (): array => array_column(
            $this->getJson(route('chevron.cnf.money-receipts.party-jobs', ['party_name' => 'Acme']))->assertOk()->json('results'),
            'text',
        );

        $this->onBranch(self::MAIN);
        $this->assertEqualsCanonicalizing(['JOB-CTG-1 — Chittagong', 'JOB-DK-1'], $jobs());

        $this->onBranch(self::CTG);
        $this->assertSame(['JOB-CTG-1'], $jobs());
    }

    /**
     * An unpaid bill of 500 for the party "Acme", on a job of its own branch.
     */
    private function dueBill(string $billNo, int $branchId): ChevronBill
    {
        $job = ChevronJob::create(['job_no' => 'JOB-'.$billNo, 'branch_id' => $branchId, 'party_name' => 'Acme', 'status' => 'Active']);

        return ChevronBill::create([
            'bill_no'   => $billNo, 'branch_id' => $branchId, 'job_id' => $job->id, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-10', 'sub_total' => 500, 'total_payable' => 500, 'due_amount' => 500, 'status' => 'Active',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function collection(ChevronBill $bill): array
    {
        return ['allocations' => [['bill_id' => $bill->id, 'amount' => 500]]] + $this->payload();
    }

    /**
     * @return list<array{string, ?string}>
     */
    private function partyBills(): array
    {
        $bills = $this->getJson(route('chevron.cnf.money-receipts.party-bills', ['party_name' => 'Acme']))->assertOk()->json('bills');

        return array_map(fn (array $bill) => [$bill['bill_no'], $bill['branch']], $bills);
    }

    private function onBranch(int $branchId): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', $branchId);
    }

    private function receipt(string $receiptNo, int $branchId, ?string $type = ChevronMoneyReceipt::TYPE_BILL, string $date = '2026-12-10'): ChevronMoneyReceipt
    {
        return ChevronMoneyReceipt::create([
            'receipt_no'     => $receiptNo,
            'branch_id'      => $branchId,
            'receipt_date'   => $date,
            'receipt_type'   => $type,
            'party_name'     => 'Acme',
            'pay_type'       => 'Cash',
            'payable_amount' => 0,
            'total_amount'   => 500,
            'status'         => 'Active',
        ]);
    }

    private function voucher(string $voucherNo, int $receiptId): void
    {
        DB::table('acc_vouchers')->insert([
            'voucher_no'  => $voucherNo,
            'source_type' => ChevronMoneyReceipt::ACCOUNTING_SOURCE,
            'source_id'   => $receiptId,
            'status'      => 'posted',
        ]);
    }

    /**
     * A receipt form that passes validation, so a refusal is the branch rule and nothing else.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'receipt_date' => '2026-12-10', 'receipt_type' => ChevronMoneyReceipt::TYPE_BILL,
            'party_name'   => 'Acme', 'pay_type' => 'Cash',
            'allocations'  => [['bill_id' => 1, 'amount' => 500]],
            'items'        => [['payment_type' => 'Cash', 'amount' => 500]],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function rows(array $filters = []): TestResponse
    {
        return $this->get(
            route('chevron.cnf.money-receipts.index', $filters + ['draw' => 1, 'start' => 0, 'length' => 100]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function numbers(array $filters = []): array
    {
        return collect($this->rows($filters)->json('data'))->pluck('receipt_no')->sort()->values()->all();
    }
}

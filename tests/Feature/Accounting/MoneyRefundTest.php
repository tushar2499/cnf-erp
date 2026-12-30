<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyRefund;
use App\Models\Chevron\ChevronMoneyRefundItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

/**
 * Money refunds pay a customer's unused advance back: the reverse of an advance receipt (context/plans/133).
 */
class MoneyRefundTest extends AccountingTestCase
{
    private const BRANCH = 1;

    private const OTHER_BRANCH = 2;

    private const MAIN_BRANCH = 3;

    private const PERMISSIONS = [
        'cnf.money-refund.list', 'cnf.money-refund.create', 'cnf.money-refund.edit',
        'cnf.money-refund.delete', 'cnf.money-refund.post-voucher',
        'cnf.money-receipt.list', 'cnf.money-receipt.delete',
    ];

    private ChevronCustomer $customer;

    private AccFund $bank;

    private AccFund $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->documentTables();

        DB::table('chevron_branches')->insert([
            ['id' => self::BRANCH, 'name' => 'Dhaka', 'code' => 'DHK', 'is_main' => false],
            ['id' => self::OTHER_BRANCH, 'name' => 'Chattogram', 'code' => 'CTG', 'is_main' => false],
            ['id' => self::MAIN_BRANCH, 'name' => 'Head Office', 'code' => 'HO', 'is_main' => true],
        ]);

        $this->partyHeads();
        $this->fundHeads();
        $this->customer = $this->chevronCustomer('ABC Traders');
        $this->bank = $this->chevronFund('Bank', 'Main Bank');
        $this->cash = $this->chevronFund('Cash', 'Petty Cash');
        $this->advance(1000);
    }

    public function test_a_refund_is_saved_and_lowers_the_advance_balance(): void
    {
        $this->storeRefund(['amount' => 400, 'note' => 'Cheque no. 001234'])
            ->assertRedirect(route('chevron.cnf.money-refunds.index'))
            ->assertSessionHasNoErrors();

        $refund = ChevronMoneyRefund::sole();
        $this->assertSame('RF000001', $refund->refund_no);
        $this->assertSame(self::BRANCH, (int) $refund->branch_id);
        $this->assertSame('ABC Traders', $refund->customer_name);
        $this->assertSame('Cash', $refund->pay_type);
        $line = $refund->items->sole();
        $this->assertSame([$this->cash->id, 'Cash', '400.00'], [(int) $line->fund_id, $line->payment_type, $line->amount]);
        $this->assertSame('400.00', $refund->amount);
        $this->assertSame('Cheque no. 001234', $refund->note);
        $this->assertEquals(600, $this->balance());
        $this->assertEquals(600, $this->customer->fresh()->advance_balance);
        $this->assertSame(1, Activity::query()->where('log_name', 'chevron_money_refund')->where('event', 'CREATE')->count());
    }

    public function test_a_refund_has_no_limit_and_the_balance_may_go_below_zero(): void
    {
        $this->storeRefund(['amount' => 1500])->assertSessionHasNoErrors();

        $this->assertEquals(-500, $this->balance());
        $this->assertEquals(-500, $this->customer->fresh()->advance_balance);

        $other = $this->chevronCustomer('XYZ Mills');
        $this->storeRefund(['amount' => 200, 'customer_id' => $other->id])->assertSessionHasNoErrors();

        $this->assertEquals(-200, $other->fresh()->advance_balance);
        $this->assertSame(2, ChevronMoneyRefund::count());
    }

    public function test_a_refund_lowers_only_the_advance_of_its_own_branch(): void
    {
        $this->storeRefund(['amount' => 100], self::OTHER_BRANCH)->assertSessionHasNoErrors();

        $this->assertEquals(1000, $this->balance());
        $this->assertEquals(-100, ChevronMoneyReceipt::advanceBalance(self::OTHER_BRANCH, $this->customer->id));
        $this->assertEquals(900, $this->customer->fresh()->advance_balance);
    }

    public function test_customer_account_amount_and_date_are_required_and_the_account_must_be_active(): void
    {
        $this->asChevron()->post(route('chevron.cnf.money-refunds.store'), [])
            ->assertSessionHasErrors(['refund_date', 'customer_id', 'pay_type', 'items']);

        $this->cash->forceFill(['is_active' => false])->save();

        $this->storeRefund(['amount' => 100])->assertSessionHasErrors('items.0.fund_id');
        $this->storeRefund(['amount' => 0, 'fund_id' => $this->bank->id])->assertSessionHasErrors('items.0.amount');
        $this->assertSame(0, ChevronMoneyRefund::count());
    }

    public function test_editing_a_refund_leaves_its_own_amount_out_of_the_balance_shown(): void
    {
        $this->storeRefund(['amount' => 700]);
        $refund = ChevronMoneyRefund::sole();

        $this->asChevron()->getJson(route('chevron.cnf.money-refunds.party-advance', ['customer_id' => $this->customer->id]))
            ->assertJsonPath('balance', 300);
        $this->asChevron()->getJson(route('chevron.cnf.money-refunds.party-advance', ['customer_id' => $this->customer->id, 'refund_id' => $refund->id]))
            ->assertJsonPath('balance', 1000);

        $this->updateRefund($refund, ['amount' => 900, 'fund_id' => $this->bank->id])->assertSessionHasNoErrors();

        $this->assertSame('900.00', $refund->fresh()->amount);
        $this->assertSame('RF000001', $refund->fresh()->refund_no);
        $this->assertEquals(100, $this->balance());
        $this->assertEquals(100, $this->customer->fresh()->advance_balance);
        $this->assertSame(1, Activity::query()->where('log_name', 'chevron_money_refund')->where('event', 'UPDATE')->count());

        $this->updateRefund($refund, ['amount' => 2500])->assertSessionHasNoErrors();
        $this->assertEquals(-1500, $this->balance());
    }

    public function test_a_refund_can_be_edited_after_a_bill_used_more_than_was_received(): void
    {
        $this->storeRefund(['amount' => 100]);
        DB::table('chevron_bills')->insert(['customer_id' => $this->customer->id, 'branch_id' => self::BRANCH, 'advance_amount' => 5000]);

        $this->updateRefund(ChevronMoneyRefund::sole(), ['amount' => 150])->assertSessionHasNoErrors();

        $this->assertEquals(-4150, $this->balance());
    }

    public function test_moving_a_refund_to_another_customer_gives_the_first_one_the_advance_back(): void
    {
        $other = $this->chevronCustomer('XYZ Mills');
        $this->advance(500, $other);
        $this->storeRefund(['amount' => 400]);

        $this->updateRefund(ChevronMoneyRefund::sole(), ['customer_id' => $other->id, 'amount' => 500])->assertSessionHasNoErrors();

        $this->assertSame('XYZ Mills', ChevronMoneyRefund::sole()->customer_name);
        $this->assertEquals(1000, $this->customer->fresh()->advance_balance);
        $this->assertEquals(0, $other->fresh()->advance_balance);
    }

    public function test_deleting_a_refund_gives_the_advance_back(): void
    {
        $this->storeRefund(['amount' => 400]);

        $this->asChevron()->deleteJson(route('chevron.cnf.money-refunds.destroy', ChevronMoneyRefund::sole()))
            ->assertOk()->assertJsonPath('message', 'Money refund deleted.');

        $this->assertSame(0, ChevronMoneyRefund::count());
        $this->assertSame(0, ChevronMoneyRefundItem::count());
        $this->assertEquals(1000, $this->balance());
        $this->assertEquals(1000, $this->customer->fresh()->advance_balance);
        $this->assertSame(1, Activity::query()->where('log_name', 'chevron_money_refund')->where('event', 'DELETE')->count());
    }

    public function test_every_action_needs_its_permission(): void
    {
        $this->storeRefund(['amount' => 100]);
        $refund = ChevronMoneyRefund::sole();
        $none = $this->asChevron([]);

        $none->get(route('chevron.cnf.money-refunds.index'))->assertForbidden();
        $none->get(route('chevron.cnf.money-refunds.create'))->assertForbidden();
        $none->post(route('chevron.cnf.money-refunds.store'), $this->payload())->assertForbidden();
        $none->get(route('chevron.cnf.money-refunds.edit', $refund))->assertForbidden();
        $none->put(route('chevron.cnf.money-refunds.update', $refund), $this->payload())->assertForbidden();
        $none->delete(route('chevron.cnf.money-refunds.destroy', $refund))->assertForbidden();
        $none->get(route('chevron.cnf.money-refunds.print', $refund))->assertForbidden();
        $none->getJson(route('chevron.cnf.money-refunds.voucher.preview', $refund))->assertForbidden();
        $none->postJson(route('chevron.cnf.money-refunds.voucher.store', $refund))->assertForbidden();
    }

    public function test_the_main_branch_sees_other_branches_refunds_but_cannot_change_them(): void
    {
        $this->storeRefund(['amount' => 100]);
        $refund = ChevronMoneyRefund::sole();

        $this->assertCount(0, $this->listRows(self::OTHER_BRANCH));
        $rows = $this->listRows(self::MAIN_BRANCH);
        $this->assertCount(1, $rows);
        $this->assertSame('Dhaka', $rows[0]['branch_name']);
        $this->assertStringNotContainsString('btn-delete', $rows[0]['action']);
        $this->assertStringNotContainsString('btn-post-voucher', $rows[0]['action']);

        $this->asChevron(branch: self::MAIN_BRANCH)->get(route('chevron.cnf.money-refunds.print', $refund))->assertOk();
        $this->asChevron(branch: self::OTHER_BRANCH)->get(route('chevron.cnf.money-refunds.print', $refund))->assertNotFound();

        foreach ([self::MAIN_BRANCH, self::OTHER_BRANCH] as $branch) {
            $this->asChevron(branch: $branch)->get(route('chevron.cnf.money-refunds.edit', $refund))->assertNotFound();
            $this->updateRefund($refund, ['amount' => 50], $branch)->assertNotFound();
            $this->asChevron(branch: $branch)->deleteJson(route('chevron.cnf.money-refunds.destroy', $refund))->assertNotFound();
        }

        $this->assertSame('100.00', $refund->fresh()->amount);
    }

    public function test_the_list_shows_the_account_amount_and_actions(): void
    {
        $this->storeRefund(['amount' => 1000]);

        $row = $this->listRows()[0];

        $this->assertSame('RF000001', $row['refund_no']);
        $this->assertSame('20-Nov-2026', $row['refund_date']);
        $this->assertSame('1,000.00', $row['amount']);
        $this->assertSame($this->cash->account_no.' — Petty Cash', $row['account_label']);
        $this->assertStringContainsString('Not posted', $row['voucher']);
        foreach (['fa-print', 'btn-post-voucher', 'fa-edit', 'btn-delete'] as $action) {
            $this->assertStringContainsString($action, $row['action']);
        }
    }

    public function test_the_list_form_and_print_pages_render(): void
    {
        $this->asChevron()->get(route('chevron.cnf.money-refunds.index'))->assertOk()->assertSee('New Refund');
        $this->asChevron()->get(route('chevron.cnf.money-refunds.create'))->assertOk()
            ->assertSee('Enter minimum 2 characters')->assertSee($this->cash->account_no);

        $this->storeRefund(['amount' => 250, 'note' => 'Cheque no. 001234']);
        $refund = ChevronMoneyRefund::sole();

        $this->asChevron()->get(route('chevron.cnf.money-refunds.edit', $refund))->assertOk()
            ->assertSee('ABC Traders')->assertViewHas('existingItems', fn (array $lines) => count($lines) === 1 && $lines[0]['amount'] === '250.00');
        $this->asChevron()->get(route('chevron.cnf.money-refunds.print', $refund))->assertOk()
            ->assertSeeInOrder(['Money Refund', 'ABC Traders', 'RF000001', 'BDT 250.00', 'TAKA', 'Cheque no. 001234', 'Prepared By', 'Approved By', 'Received By']);
    }

    public function test_the_advance_screens_show_the_refund(): void
    {
        $this->storeRefund(['amount' => 400, 'note' => 'Returned']);

        $this->asChevron()->getJson(route('chevron.cnf.money-receipts.party-advance', ['party_id' => $this->customer->id]))
            ->assertJson(['received' => 1000, 'adjusted' => 0, 'refunded' => 400, 'balance' => 600]);

        $row = $this->asChevron()
            ->get(route('chevron.cnf.advance-balances.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data.0');
        $this->assertSame(['1,000.00', '0.00', '400.00', '600.00'], [$row['advance_received'], $row['advance_adjusted'], $row['advance_refunded'], $row['balance']]);

        $this->asChevron()->get(route('chevron.cnf.advance-balances.show', $this->customer->id))->assertOk()
            ->assertViewHas('adjusted', 0.0)->assertViewHas('refunded', 400.0)->assertViewHas('balance', 600.0)
            ->assertSee('RF000001')->assertSee('Returned');
    }

    public function test_a_refunded_advance_receipt_can_still_be_deleted(): void
    {
        $this->storeRefund(['amount' => 1]);

        $this->asChevron()->deleteJson(route('chevron.cnf.money-receipts.destroy', ChevronMoneyReceipt::sole()))->assertOk();

        $this->assertSame(0, ChevronMoneyReceipt::count());
        $this->assertEquals(-1, $this->customer->fresh()->advance_balance);
    }

    public function test_a_customer_with_only_a_refund_is_listed_with_a_balance_below_zero(): void
    {
        $other = $this->chevronCustomer('XYZ Mills');
        $this->storeRefund(['amount' => 200, 'customer_id' => $other->id]);

        $rows = collect($this->asChevron()
            ->get(route('chevron.cnf.advance-balances.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data'))->keyBy('name');

        $this->assertSame('<span class="text-danger">-200.00</span>', $rows['XYZ Mills']['balance']);
        $this->assertSame('1,000.00', $rows['ABC Traders']['balance']);
        $this->asChevron()->get(route('chevron.cnf.advance-balances.show', $other->id))->assertOk()->assertViewHas('balance', -200.0);
        $this->asChevron()->getJson(route('chevron.cnf.money-refunds.party-advance', ['customer_id' => $other->id]))
            ->assertJsonPath('balance', -200);
    }

    public function test_the_voucher_debits_the_customer_advance_and_credits_the_fund(): void
    {
        $this->storeRefund(['amount' => 400, 'fund_id' => $this->bank->id]);
        $refund = ChevronMoneyRefund::sole();

        $response = $this->asChevron()->getJson(route('chevron.cnf.money-refunds.voucher.preview', $refund))
            ->assertOk()->assertJson(['problems' => [], 'doc_no' => 'RF000001']);
        $this->assertSame([$this->ledgerCode('customer', $this->customer->id, 'advance'), $this->ledgerCode('fund', $this->bank->id)], array_column($response->json('lines'), 'account_code'));
        $this->assertEquals([400, 0], array_column($response->json('lines'), 'debit'));
        $this->assertEquals([0, 400], array_column($response->json('lines'), 'credit'));
        $this->assertSame(0, AccVoucher::count());

        $this->asChevron()->postJson(route('chevron.cnf.money-refunds.voucher.store', $refund))
            ->assertOk()->assertJsonPath('message', 'Voucher PV-2026-00001 posted for RF000001.');

        $voucher = AccVoucher::with('lines')->sole();
        $this->assertSame('payment', $voucher->voucher_type);
        $this->assertSame('2026-11-20', $voucher->voucher_date->toDateString());
        $this->assertSame(ChevronMoneyRefund::ACCOUNTING_SOURCE, $voucher->source_type);
        $this->assertSame($refund->id, (int) $voucher->source_id);
        $this->assertSame('Refunded to ABC Traders — RF RF000001', $voucher->narration);
        $this->assertSame($this->customer->id, (int) $voucher->lines->firstWhere('debit', '>', 0)->party_id);
        $this->assertNull($voucher->lines->firstWhere('credit', '>', 0)->party_id);

        $this->asChevron()->getJson(route('chevron.cnf.money-refunds.voucher.view', $refund))->assertOk();
        $this->asChevron()->postJson(route('chevron.cnf.money-refunds.voucher.store', $refund))->assertStatus(422);
        $this->assertSame(1, AccVoucher::count());
    }

    public function test_a_posted_refund_is_locked(): void
    {
        $this->storeRefund(['amount' => 400]);
        $refund = ChevronMoneyRefund::sole();
        $this->asChevron()->postJson(route('chevron.cnf.money-refunds.voucher.store', $refund))->assertOk();

        $row = $this->listRows()[0];
        $this->assertStringContainsString('fa-lock', $row['action']);
        $this->assertStringNotContainsString('btn-delete', $row['action']);
        $this->assertStringContainsString('PV-2026-00001', $row['voucher']);

        $this->asChevron()->get(route('chevron.cnf.money-refunds.edit', $refund))->assertForbidden();
        $this->updateRefund($refund, ['amount' => 50])->assertForbidden();
        $this->asChevron()->deleteJson(route('chevron.cnf.money-refunds.destroy', $refund))->assertStatus(422);
        $this->assertSame('400.00', $refund->fresh()->amount);
    }

    public function test_a_missing_ledger_or_an_account_without_one_refuses_the_voucher(): void
    {
        $customer = $this->chevronCustomerWithoutLedger('New Buyer');
        $this->advance(100, $customer);
        $wallet = $this->chevronFundWithoutLedger('Mobile Banking', 'Wallet');
        $this->storeRefund(['amount' => 100, 'customer_id' => $customer->id, 'fund_id' => $wallet->id]);
        $refund = ChevronMoneyRefund::sole();

        $problems = $this->asChevron()->getJson(route('chevron.cnf.money-refunds.voucher.preview', $refund))->assertOk()->json('problems');
        $this->assertCount(2, $problems);
        $this->assertStringContainsString('New Buyer has no', $problems[0]);
        $this->assertStringContainsString('Only Cash and Bank accounts can be posted.', $problems[1]);

        $this->asChevron()->postJson(route('chevron.cnf.money-refunds.voucher.store', $refund))->assertStatus(422);
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_refund_can_be_paid_by_several_lines(): void
    {
        $this->storeRefund(['pay_type' => 'Mixed', 'items' => $this->threeLines()])->assertSessionHasNoErrors();

        $refund = ChevronMoneyRefund::sole();
        $this->assertSame('350.00', $refund->amount);
        $this->assertSame('Mixed', $refund->pay_type);
        $this->assertCount(3, $refund->items);
        $this->assertEquals(650, $this->balance());
        $this->assertSame($this->cash->account_no.' — Petty Cash, '.$this->bank->account_no.' — Main Bank', $this->listRows()[0]['account_label']);
        $this->asChevron()->get(route('chevron.cnf.money-refunds.print', $refund))->assertOk()
            ->assertSeeInOrder(['Payment details', 'Rahim', 'CHQ-77', '05 Dec 2026', 'Total', '350.00']);

        $lines = $this->asChevron()->getJson(route('chevron.cnf.money-refunds.voucher.preview', $refund))->assertOk()->json('lines');
        $this->assertEquals([350, 0, 0], array_column($lines, 'debit'));
        $this->assertEquals([0, 100, 250], array_column($lines, 'credit'));
    }

    public function test_editing_replaces_the_payment_lines(): void
    {
        $this->storeRefund(['pay_type' => 'Mixed', 'items' => $this->threeLines()]);
        $refund = ChevronMoneyRefund::sole();

        $this->updateRefund($refund, ['amount' => 75])->assertSessionHasNoErrors();

        $this->assertSame('75.00', $refund->fresh()->amount);
        $this->assertSame('75.00', ChevronMoneyRefundItem::sole()->amount);
    }

    public function test_the_account_of_a_line_must_fit_its_payment_type(): void
    {
        $this->storeRefund(['items' => [['payment_type' => 'Cash', 'fund_id' => $this->bank->id, 'amount' => 10]]])
            ->assertSessionHasErrors(['items.0.fund_id' => "Payment row 1: a Cash payment cannot be paid from Bank account {$this->bank->account_no}."]);

        $this->storeRefund(['items' => [['payment_type' => 'Advance Adjustment', 'fund_id' => $this->cash->id, 'amount' => 10]]])
            ->assertSessionHasErrors('items.0.payment_type');
        $this->assertSame(0, ChevronMoneyRefund::count());
    }

    public function test_the_migrations_move_the_account_of_an_old_refund_to_a_payment_line(): void
    {
        Schema::dropIfExists('chevron_money_refund_items');
        Schema::dropIfExists('chevron_money_refunds');
        (require database_path('migrations/2026_12_30_122744_create_chevron_money_refunds_table.php'))->up();
        DB::table('chevron_money_refunds')->insert([
            'refund_no'   => 'RF000001', 'branch_id' => self::BRANCH, 'refund_date' => '2026-11-20',
            'customer_id' => $this->customer->id, 'customer_name' => 'ABC Traders', 'fund_id' => $this->bank->id, 'amount' => 400,
        ]);

        foreach (['145550_create_chevron_money_refund_items_table', '145551_move_chevron_money_refund_accounts_to_items', '145553_drop_fund_id_from_chevron_money_refunds'] as $migration) {
            (require database_path("migrations/2026_12_30_{$migration}.php"))->up();
        }

        $refund = ChevronMoneyRefund::sole();
        $this->assertFalse(Schema::hasColumn('chevron_money_refunds', 'fund_id'));
        $this->assertSame('Bank Transfer', $refund->pay_type);
        $line = $refund->items->sole();
        $this->assertSame([$this->bank->id, 'Bank Transfer', '400.00'], [(int) $line->fund_id, $line->payment_type, $line->amount]);
    }

    /**
     * 100 cash, then 200 by cheque and 50 by transfer from the same bank account.
     *
     * @return list<array<string, mixed>>
     */
    private function threeLines(): array
    {
        return [
            ['payment_type' => 'Cash', 'fund_id' => $this->cash->id, 'amount' => 100],
            ['payment_type' => 'Cheque', 'fund_id' => $this->bank->id, 'amount' => 200, 'cheque_card_holder' => 'Rahim', 'cheque_card_no' => 'CHQ-77', 'cheque_date' => '2026-12-05'],
            ['payment_type' => 'Bank Transfer', 'fund_id' => $this->bank->id, 'amount' => 50],
        ];
    }

    /**
     * An advance received from a customer in the branch.
     */
    private function advance(int $amount, ?ChevronCustomer $customer = null): void
    {
        $customer ??= $this->customer;

        DB::table('chevron_money_receipts')->insert([
            'branch_id'    => self::BRANCH, 'receipt_no' => sprintf('MR%06d', DB::table('chevron_money_receipts')->count() + 1),
            'receipt_date' => '2026-11-19', 'receipt_type' => 'Advance', 'party_id' => $customer->id, 'party_name' => $customer->name,
            'pay_type'     => 'Cash', 'total_amount' => $amount,
        ]);
    }

    /**
     * A refund with one payment line, built from the `amount` and `fund_id` named; `items` replaces the line.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $fundId = $overrides['fund_id'] ?? $this->cash->id;
        $type = ['Bank' => 'Cheque', 'Mobile Banking' => 'Mobile Banking'][AccFund::findOrFail($fundId)->fund_type] ?? 'Cash';
        $line = ['payment_type' => $type, 'fund_id' => $fundId, 'amount' => $overrides['amount'] ?? 100];
        unset($overrides['fund_id'], $overrides['amount']);

        return $overrides + [
            'refund_date' => '2026-11-20', 'customer_id' => $this->customer->id, 'pay_type' => $type, 'items' => [$line],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeRefund(array $overrides, int $branch = self::BRANCH): TestResponse
    {
        return $this->asChevron(branch: $branch)->post(route('chevron.cnf.money-refunds.store'), $this->payload($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function updateRefund(ChevronMoneyRefund $refund, array $overrides, int $branch = self::BRANCH): TestResponse
    {
        return $this->asChevron(branch: $branch)->put(route('chevron.cnf.money-refunds.update', $refund), $this->payload($overrides));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listRows(int $branch = self::BRANCH): array
    {
        return $this->asChevron(branch: $branch)
            ->get(route('chevron.cnf.money-refunds.index', ['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asChevron(array $permissions = self::PERMISSIONS, int $branch = self::BRANCH): static
    {
        return $this->actingAs($this->userWith($permissions))->withSession([
            'active_company_id'   => $this->chevron()->id,
            'active_company_slug' => 'chevron-lines',
            'active_company_name' => 'Chevron Lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => $branch,
        ]);
    }

    private function balance(): float
    {
        return ChevronMoneyReceipt::advanceBalance(self::BRANCH, $this->customer->id);
    }

    private function ledgerCode(string $partyType, int $partyId, ?string $role = null): string
    {
        return AccPartyLedger::with('account')
            ->where(['party_type' => $partyType, 'party_id' => $partyId])
            ->when($role, fn ($q) => $q->where('role', $role))
            ->firstOrFail()->account->code;
    }

    private function documentTables(): void
    {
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
            $table->unsignedBigInteger('fund_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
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

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('advance_amount', 15, 2)->default(0);
            $table->decimal('received_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_24_000001_add_collection_columns_to_chevron_money_receipts_and_bills.php'))->up();
    }
}

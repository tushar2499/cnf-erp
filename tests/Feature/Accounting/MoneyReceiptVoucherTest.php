<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use App\Services\Accounting\VoucherService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

class MoneyReceiptVoucherTest extends AccountingTestCase
{
    private const BRANCH = 1;

    private const PERMISSIONS = [
        'cnf.money-receipt.list', 'cnf.money-receipt.create', 'cnf.money-receipt.edit',
        'cnf.money-receipt.delete', 'cnf.money-receipt.post-voucher',
    ];

    private ChevronCustomer $customer;

    private AccFund $bank;

    private AccFund $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        $this->receiptTables();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));

        $this->partyHeads();
        $this->fundHeads();
        $this->customer = $this->chevronCustomer('ABC Traders');
        $this->bank = $this->chevronFund('Bank', 'Main Bank');
        $this->cash = $this->chevronFund('Cash', 'Petty Cash');
    }

    public function test_preview_shows_the_fund_debit_and_the_customer_advance_credit_without_creating_anything(): void
    {
        $receipt = $this->receipt([['Bank Transfer', $this->bank->id, 13000]]);
        $ledgers = AccAccount::count();

        $response = $this->previewVoucher($receipt)->assertOk()->assertJson(['problems' => [], 'doc_no' => 'MR000001', 'notes' => []])
            ->assertJsonPath('details.1', ['label' => 'Customer', 'value' => 'ABC Traders']);

        $this->assertSame([$this->fundLedgerCode($this->bank), $this->advanceLedgerCode()], array_column($response->json('lines'), 'account_code'));
        $this->assertEquals([13000, 0], array_column($response->json('lines'), 'debit'));
        $this->assertEquals([0, 13000], array_column($response->json('lines'), 'credit'));
        $this->assertSame(0, AccVoucher::count());
        $this->assertSame($ledgers, AccAccount::count());
    }

    public function test_posting_from_the_screen_is_written_to_the_activity_log(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        $this->postVoucher($receipt)->assertOk();

        $activity = Activity::query()->where('log_name', 'voucher')->orderByDesc('id')->firstOrFail();
        $voucher = AccVoucher::findOrFail($activity->subject_id);
        $this->assertSame('POST', $activity->event);
        $this->assertSame("Posted voucher: {$voucher->voucher_no}", $activity->description);
        $this->assertSame('MR000001', $activity->properties['attributes']['source_document']);
        $this->assertSame((int) $voucher->company_id, (int) $activity->company_id);
        $this->assertSame(auth()->id(), (int) $activity->causer_id);
    }

    public function test_posting_creates_a_receipt_voucher_from_the_receipt(): void
    {
        $receipt = $this->receipt([['Bank Transfer', $this->bank->id, 13000]]);

        $this->postVoucher($receipt)->assertOk()->assertJsonPath('message', 'Voucher RV-2026-00001 posted for MR000001.');

        $voucher = AccVoucher::with('lines.account')->firstOrFail();
        $this->assertSame('receipt', $voucher->voucher_type);
        $this->assertSame('2026-11-19', $voucher->voucher_date->toDateString());
        $this->assertSame(self::BRANCH, (int) $voucher->branch_id);
        $this->assertSame('chevron.money_receipt', $voucher->source_type);
        $this->assertSame($receipt->id, (int) $voucher->source_id);
        $this->assertSame('MR000001', $voucher->source_doc_no);
        $this->assertEquals(13000, $voucher->total_amount);
        $credit = $voucher->lines->firstWhere('credit', '>', 0);
        $this->assertSame($this->advanceLedgerCode(), $credit->account->code);
        $this->assertStringStartsWith('020106', $credit->account->code);
        $this->assertSame($this->customer->id, (int) $credit->party_id);
        $this->assertNull($voucher->lines->firstWhere('debit', '>', 0)->party_id);
        $this->assertSame('Received from ABC Traders — MR MR000001', $voucher->narration);
        $this->assertFalse($receipt->fresh()->isEditable());
    }

    public function test_payments_into_several_funds_give_one_voucher_with_a_debit_per_fund(): void
    {
        $receipt = $this->receipt([['Bank Transfer', $this->bank->id, 6000], ['Cash', $this->cash->id, 4000]]);

        $this->postVoucher($receipt)->assertOk();

        $lines = AccVoucher::firstOrFail()->lines()->with('account')->get();
        $this->assertEquals(
            [$this->fundLedgerCode($this->bank) => 6000, $this->fundLedgerCode($this->cash) => 4000],
            $lines->where('debit', '>', 0)->pluck('debit', 'account.code')->map(fn ($amount) => (float) $amount)->all(),
        );
        $this->assertEquals(10000, $lines->where('account.code', $this->advanceLedgerCode())->sum('credit'));
    }

    public function test_a_receipt_cannot_be_posted_twice(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $this->postVoucher($receipt)->assertOk();

        $this->postVoucher($receipt)->assertUnprocessable()->assertJsonPath('message', 'This receipt is already posted as RV-2026-00001.');

        $this->assertSame(1, AccVoucher::count());
    }

    public function test_bill_and_legacy_receipts_cannot_be_posted_from_the_list(): void
    {

        foreach (['Bill', null] as $index => $type) {
            $receipt = $this->receipt([['Cash', $this->cash->id, 500]], ['receipt_type' => $type, 'receipt_no' => 'MR00000'.($index + 1)]);

            $this->postVoucher($receipt)->assertUnprocessable()->assertJsonPath('message', 'Only Advance receipts can be posted from the receipt list.');
        }

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_posting_needs_no_posting_rule(): void
    {
        $this->assertSame(0, AccTransactionMapping::count());
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        $this->postVoucher($receipt)->assertOk();

        $this->assertSame(
            [$this->fundLedgerCode($this->cash) => [500.0, 0.0], $this->advanceLedgerCode() => [0.0, 500.0]],
            $this->postedAmounts(),
        );
    }

    public function test_an_existing_posting_rule_is_ignored(): void
    {
        AccTransactionMapping::create([
            'source_type'      => 'chevron.money_receipt', 'component' => 'received_advance', 'match_key' => '',
            'debit_account_id' => $this->acc['bank']->id, 'credit_account_id' => $this->acc['ar']->id,
        ]);
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        $this->postVoucher($receipt)->assertOk();

        $this->assertSame([$this->fundLedgerCode($this->cash), $this->advanceLedgerCode()], array_keys($this->postedAmounts()));
    }

    public function test_a_fund_without_a_ledger_blocks_posting_and_no_ledger_is_created(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'New Bank');
        $receipt = $this->receipt([['Bank Transfer', $fund->id, 500]]);
        $ledgers = AccAccount::count();

        $this->postVoucher($receipt)->assertUnprocessable()
            ->assertJsonPath('message', "Account {$fund->account_no} has no ledger. Set it up under Transaction Mapping → Fund ledger heads.");

        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_customer_without_a_ledger_blocks_posting_and_no_ledger_is_created(): void
    {
        $customer = $this->chevronCustomerWithoutLedger('No Ledger Ltd');
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]], ['party_id' => $customer->id, 'party_name' => 'No Ledger Ltd']);
        $ledgers = AccAccount::count();

        $this->postVoucher($receipt)->assertUnprocessable()->assertJsonPath(
            'message',
            'No Ledger Ltd has no Advance Receipts Against Sales ledger. Set it up under Transaction Mapping → Customer ledger heads.',
        );

        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_mobile_banking_account_cannot_be_posted(): void
    {
        $wallet = $this->chevronFund('Mobile Banking', 'bKash');
        $receipt = $this->receipt([['Mobile Banking', $wallet->id, 500]]);

        $this->assertSame(
            ["Payment row 1: Mobile Banking account {$wallet->account_no} has no ledger. Only Cash and Bank accounts can be posted."],
            $this->previewVoucher($receipt)->json('problems'),
        );
    }

    public function test_an_inactive_ledger_blocks_posting(): void
    {
        AccAccount::where('code', $this->advanceLedgerCode())->update(['is_active' => false]);
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        $this->postVoucher($receipt)->assertUnprocessable();

        $this->assertStringContainsString('is inactive', $this->previewVoucher($receipt)->json('problems.0'));
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_voucher_follows_a_changed_ledger_head_group(): void
    {
        $group = fn (string $code) => ['group_account_id' => AccAccount::where('code', $code)->firstOrFail()->id];
        app(PartyLedgerService::class)->saveHeads($this->chevron(), 'customer', ['receivable' => $group('010204'), 'advance' => $group('020107')], null);
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        $this->postVoucher($receipt)->assertOk();

        $this->assertStringStartsWith('020107', $this->advanceLedgerCode());
        $this->assertArrayHasKey($this->advanceLedgerCode(), $this->postedAmounts());
    }

    public function test_receipt_data_that_would_post_wrongly_is_reported_before_posting(): void
    {
        $receipt = $this->receipt([['Cash', $this->bank->id, 500], ['Cash', null, 100]], ['party_id' => null]);

        $problems = $this->previewVoucher($receipt)->json('problems');

        $this->assertSame([
            'No customer is selected on this receipt. Edit it and pick the party from the list.',
            "Payment row 1: a Cash payment cannot be received in Bank account {$this->bank->account_no}.",
            'Payment row 2: select the account the money was received in.',
        ], $problems);
        $this->postVoucher($receipt)->assertUnprocessable();
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_an_opening_advance_is_posted_once_it_is_held_against_the_cash_account_of_its_branch(): void
    {
        DB::table('chevron_branches')->updateOrInsert(['id' => self::BRANCH], ['name' => 'Head Office', 'code' => 'DHK']);
        $cash = $this->chevronFund('Cash', 'Cash In Hand', ['account_no' => 'CASH-DHK']);
        $opening = $this->receipt([['Opening Advance', null, 500]], ['pay_type' => 'Opening Advance']);
        $received = $this->receipt([['Cash', $this->cash->id, 100]], ['receipt_no' => 'MR000002']);
        $this->postVoucher($opening)->assertUnprocessable();

        $migration = require database_path('migrations/2026_12_26_131030_set_cash_fund_on_chevron_opening_advances.php');
        $migration->up();
        $migration->up();

        $this->assertSame($cash->id, (int) $opening->items()->value('fund_id'));
        $this->assertSame($this->cash->id, (int) $received->items()->value('fund_id'), 'A saved account is not changed.');
        $this->assertSame($cash->id, ChevronMoneyReceipt::openingAdvanceFundId(self::BRANCH), 'A new upload uses the same account.');
        $this->postVoucher($opening->fresh())->assertOk();
        $this->assertDatabaseHas('acc_voucher_lines', [
            'account_id' => AccPartyLedger::where('party_type', 'fund')->where('party_id', $cash->id)->value('account_id'), 'debit' => 500,
        ]);
    }

    public function test_the_receipt_migration_turns_cash_saved_against_a_bank_account_into_a_bank_transfer(): void
    {
        $inBank = $this->receipt([['Cash', $this->bank->id, 500]]);
        $mixed = $this->receipt([['Cash', $this->bank->id, 200], ['Cash', $this->cash->id, 300]], ['receipt_no' => 'MR000002']);
        $inCash = $this->receipt([['Cash', $this->cash->id, 100]], ['receipt_no' => 'MR000003']);
        $cheque = $this->receipt([['Cheque', $this->bank->id, 50, '2026-11-19']], ['receipt_no' => 'MR000004', 'pay_type' => 'Cheque']);
        $posted = $this->receipt([['Cash', $this->bank->id, 400]], ['receipt_no' => 'MR000005']);
        DB::table('acc_vouchers')->insert([
            'company_id'   => $this->chevron()->id, 'voucher_no' => 'JV-OLD', 'voucher_type' => 'journal', 'voucher_date' => '2026-11-19',
            'source_type'  => ChevronMoneyReceipt::ACCOUNTING_SOURCE, 'source_id' => $posted->id, 'status' => 'posted',
            'created_at'   => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);
        $this->postVoucher($inBank)->assertUnprocessable();

        // The migration reads the columns of its time: the old accounts table and account_id.
        Schema::table('chevron_accounts', fn (Blueprint $table) => $table->string('account_type')->nullable());
        Schema::table('chevron_money_receipt_items', fn (Blueprint $table) => $table->unsignedBigInteger('account_id')->nullable());
        DB::table('chevron_accounts')->insert([
            ['id' => $this->bank->id, 'account_type' => 'Bank'], ['id' => $this->cash->id, 'account_type' => 'Cash'],
        ]);
        DB::table('chevron_money_receipt_items')->update(['account_id' => DB::raw('fund_id')]);

        $migration = require database_path('migrations/2026_12_02_120428_fix_cash_receipts_saved_against_bank_accounts.php');
        $migration->up();
        $migration->up();

        $types = fn (ChevronMoneyReceipt $receipt) => [
            $receipt->fresh()->pay_type,
            DB::table('chevron_money_receipt_items')->where('receipt_id', $receipt->id)->orderBy('id')->pluck('payment_type')->all(),
        ];
        $this->assertSame(['Bank Transfer', ['Bank Transfer']], $types($inBank));
        $this->assertSame(['Cash', ['Bank Transfer', 'Cash']], $types($mixed), 'A receipt that still has a Cash payment keeps its type.');
        $this->assertSame(['Cash', ['Cash']], $types($inCash));
        $this->assertSame(['Cheque', ['Cheque']], $types($cheque));
        $this->assertSame(['Cash', ['Cash']], $types($posted), 'A receipt with a posted voucher is not changed.');

        $this->postVoucher($inBank->fresh())->assertOk();
        $this->postVoucher($mixed->fresh())->assertOk();
    }

    public function test_a_post_dated_cheque_can_only_be_posted_from_its_date(): void
    {
        $receipt = $this->receipt([['Cheque', $this->bank->id, 500, '2026-11-25']]);

        $this->travelTo(Carbon::parse('2026-11-24'));
        $this->postVoucher($receipt)->assertUnprocessable()
            ->assertJsonPath('message', 'Payment row 1: the cheque is dated 25-Nov-2026. Post on or after that date.');

        $this->travelTo(Carbon::parse('2026-11-25'));
        $this->postVoucher($receipt)->assertOk();
    }

    public function test_a_receipt_of_another_branch_is_not_found(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]], ['branch_id' => 2]);

        $this->previewVoucher($receipt)->assertNotFound();
        $this->postVoucher($receipt)->assertNotFound();

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_posting_needs_its_own_permission(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $others = array_values(array_diff(self::PERMISSIONS, ['cnf.money-receipt.post-voucher']));

        $this->previewVoucher($receipt, $others)->assertForbidden();
        $this->postVoucher($receipt, $others)->assertForbidden();

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_posted_receipt_cannot_be_edited_updated_or_deleted(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $this->postVoucher($receipt)->assertOk();

        $this->asChevron()->get(route('chevron.cnf.money-receipts.edit', $receipt->id))->assertForbidden();
        $this->asChevron()->putJson(route('chevron.cnf.money-receipts.update', $receipt->id), $this->advancePayload($this->cash->id, 999))->assertForbidden();
        $this->asChevron()->deleteJson(route('chevron.cnf.money-receipts.destroy', $receipt->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Voucher RV-2026-00001 is posted. Cancel it in Accounting to change this receipt.');

        $this->assertEquals(500, $receipt->fresh()->total_amount);
    }

    public function test_a_voucher_posted_from_the_posting_screen_locks_the_receipt_too(): void
    {
        $this->advanceRule();
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);

        app(PostingService::class)->post($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), 'chevron.money_receipt', "chevron.money_receipt:{$receipt->id}", null, null, null);

        $this->assertFalse($receipt->fresh()->isEditable());
    }

    public function test_the_posting_screen_shows_a_receipt_posted_from_the_list_as_posted(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $this->postVoucher($receipt)->assertOk();

        $entry = app(PostingService::class)->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))[0];

        $this->assertSame('posted', $entry['status']);
        $this->assertSame('RV-2026-00001', $entry['voucher_no']);
    }

    public function test_cancelling_the_voucher_unlocks_the_receipt_and_it_can_be_posted_again(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $this->postVoucher($receipt)->assertOk();

        app(VoucherService::class)->cancel(AccVoucher::firstOrFail(), 'Wrong amount', null);

        $this->assertTrue($receipt->fresh()->isEditable());
        $this->postVoucher($receipt)->assertOk();
        $this->assertSame(1, AccVoucher::posted()->count());
        $this->assertSame(2, AccVoucher::count());
    }

    public function test_the_list_offers_posting_only_for_unposted_advance_receipts(): void
    {
        $posted = $this->receipt([['Cash', $this->cash->id, 500]]);
        $open = $this->receipt([['Cash', $this->cash->id, 500]], ['receipt_no' => 'MR000002']);
        $bill = $this->receipt([['Cash', $this->cash->id, 500]], ['receipt_no' => 'MR000003', 'receipt_type' => 'Bill']);
        $this->postVoucher($posted)->assertOk();

        $rows = collect($this->listRows())->keyBy('receipt_no');

        $this->assertStringContainsString('btn-post-voucher', $rows[$open->receipt_no]['action']);
        $this->assertStringContainsString('Not posted', $rows[$open->receipt_no]['voucher']);
        $this->assertStringContainsString('/edit', $rows[$open->receipt_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$posted->receipt_no]['action']);
        $this->assertStringContainsString('RV-2026-00001', $rows[$posted->receipt_no]['voucher']);
        $this->assertStringContainsString('fa-lock', $rows[$posted->receipt_no]['action']);
        $this->assertStringNotContainsString('/edit', $rows[$posted->receipt_no]['action']);
        $this->assertStringNotContainsString('btn-delete', $rows[$posted->receipt_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$bill->receipt_no]['action']);
        $this->assertStringNotContainsString('Not posted', $rows[$bill->receipt_no]['voucher']);

        $without = collect($this->listRows(['cnf.money-receipt.list']))->keyBy('receipt_no');
        $this->assertStringNotContainsString('btn-post-voucher', $without[$open->receipt_no]['action']);
    }

    public function test_the_show_page_offers_posting_and_then_shows_the_voucher(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 500]]);
        $url = route('chevron.cnf.money-receipts.show', $receipt->id);

        $this->asChevron()->get($url)->assertOk()->assertSee('btn-post-voucher', false)->assertDontSee('Accounting Voucher');

        $this->postVoucher($receipt)->assertOk();

        $this->asChevron()->get($url)->assertOk()
            ->assertSee('Accounting Voucher')
            ->assertSee('RV-2026-00001')
            ->assertSee($this->advanceLedgerCode())
            ->assertDontSee('btn-post-voucher', false);
    }

    public function test_an_advance_needs_a_listed_customer_and_a_fitting_account_when_saved(): void
    {
        $inactive = $this->chevronFund('Cash', 'Closed Cash', ['is_active' => false]);
        $store = fn (array $payload) => $this->asChevron()->post(route('chevron.cnf.money-receipts.store'), $payload);

        $store(['party_id' => null] + $this->advancePayload($this->cash->id))->assertSessionHasErrors('party_name');
        $store($this->advancePayload(null))->assertSessionHasErrors('items.0.fund_id');
        $store($this->advancePayload($this->bank->id))->assertSessionHasErrors('items.0.fund_id');
        $store($this->advancePayload($inactive->id))->assertSessionHasErrors('items.0.fund_id');
        $this->assertSame(0, ChevronMoneyReceipt::count());

        $store($this->advancePayload($this->cash->id))->assertSessionHasNoErrors();
        $this->assertSame(1, ChevronMoneyReceipt::count());
    }

    public function test_bill_receipts_get_no_new_form_rules(): void
    {
        $this->asChevron()
            ->post(route('chevron.cnf.money-receipts.store'), ['receipt_type' => 'Bill', 'party_id' => null] + $this->advancePayload(null))
            ->assertSessionDoesntHaveErrors(['party_name', 'items.0.fund_id']);
    }

    /** A posting rule, used only by the Posting screen. */
    private function advanceRule(): void
    {
        $group = fn (string $code) => AccAccount::where('code', $code)->firstOrFail()->id;

        AccTransactionMapping::create([
            'source_type'      => 'chevron.money_receipt', 'component' => 'received_advance', 'match_key' => '',
            'debit_account_id' => $group('010202'), 'credit_account_id' => $group('020106'),
        ]);
    }

    /**
     * A saved Advance receipt of the test customer.
     *
     * @param  list<array{0: string, 1: ?int, 2: float|int, 3?: string}>  $items  payment type, fund id, amount, cheque date
     * @param  array<string, mixed>  $overrides
     */
    private function receipt(array $items, array $overrides = []): ChevronMoneyReceipt
    {
        $id = DB::table('chevron_money_receipts')->insertGetId($overrides + [
            'branch_id'    => self::BRANCH, 'receipt_no' => 'MR000001', 'receipt_date' => '2026-11-19', 'receipt_type' => 'Advance',
            'party_id'     => $this->customer->id, 'party_name' => 'ABC Traders', 'pay_type' => 'Cash',
            'total_amount' => array_sum(array_column($items, 2)), 'created_at' => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);

        foreach ($items as $item) {
            DB::table('chevron_money_receipt_items')->insert([
                'receipt_id'  => $id, 'payment_type' => $item[0], 'fund_id' => $item[1], 'amount' => $item[2],
                'cheque_date' => $item[3] ?? null,
            ]);
        }

        return ChevronMoneyReceipt::findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function advancePayload(?int $accountId, int $amount = 500): array
    {
        return [
            'receipt_date' => '2026-11-19', 'receipt_type' => 'Advance', 'party_id' => $this->customer->id,
            'party_name'   => 'ABC Traders', 'pay_type' => 'Cash',
            'items'        => [['payment_type' => 'Cash', 'fund_id' => $accountId, 'amount' => $amount]],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asChevron(array $permissions = self::PERMISSIONS): static
    {
        return $this->actingAs($this->userWith($permissions))->withSession([
            'active_company_id'   => $this->chevron()->id,
            'active_company_slug' => 'chevron-lines',
            'active_company_name' => 'Chevron Lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => self::BRANCH,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function previewVoucher(ChevronMoneyReceipt $receipt, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->getJson(route('chevron.cnf.money-receipts.voucher.preview', $receipt->id));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function postVoucher(ChevronMoneyReceipt $receipt, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->postJson(route('chevron.cnf.money-receipts.voucher.store', $receipt->id));
    }

    /**
     * @param  list<string>  $permissions
     * @return list<array<string, mixed>>
     */
    private function listRows(array $permissions = self::PERMISSIONS): array
    {
        return $this->asChevron($permissions)
            ->get(route('chevron.cnf.money-receipts.index', ['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }

    /**
     * @return array<string, array{0: float, 1: float}> account code => debit, credit of the posted voucher
     */
    private function postedAmounts(): array
    {
        return AccVoucher::posted()->firstOrFail()->lines()->with('account')->get()
            ->mapWithKeys(fn ($line) => [$line->account->code => [(float) $line->debit, (float) $line->credit]])
            ->all();
    }

    private function fundLedgerCode(AccFund $fund): string
    {
        return AccPartyLedger::with('account')->where('party_type', 'fund')->where('party_id', $fund->id)->firstOrFail()->account->code;
    }

    private function advanceLedgerCode(): string
    {
        return AccPartyLedger::with('account')->where('party_type', 'customer')->where('role', 'advance')->where('party_id', $this->customer->id)->firstOrFail()->account->code;
    }

    private function receiptTables(): void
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

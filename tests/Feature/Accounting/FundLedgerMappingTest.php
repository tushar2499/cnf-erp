<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronAccount;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FundLedgerMappingTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->chevronAccountsTable();
        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('receipt_no');
            $table->date('receipt_date');
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name')->nullable();
            $table->string('receipt_type', 10)->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type', 50);
            $table->unsignedBigInteger('account_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
        });

        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function rule(string $component, int $debit, int $credit, string $matchKey = ''): void
    {
        AccTransactionMapping::create([
            'source_type'      => 'chevron.money_receipt', 'component' => $component, 'match_key' => $matchKey,
            'debit_account_id' => $debit, 'credit_account_id' => $credit,
        ]);
    }

    /** The two default rules the admin creates once: any fund, any customer. */
    private function defaultRules(): void
    {
        $this->rule('received_bill', $this->group('010202'), $this->group('010204'));
        $this->rule('received_advance', $this->group('010202'), $this->group('020106'));
    }

    /**
     * @param  list<array{0: string, 1: ?int, 2: float|int}>  $items  payment type, fund id, amount
     */
    private function receipt(string $type, array $items, int $partyId): int
    {
        $id = DB::table('chevron_money_receipts')->insertGetId([
            'branch_id'    => 1, 'receipt_no' => 'MR000001', 'receipt_date' => '2026-11-19', 'party_id' => $partyId, 'party_name' => 'ABC Traders',
            'receipt_type' => $type, 'created_at' => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);
        foreach ($items as [$paymentType, $accountId, $amount]) {
            DB::table('chevron_money_receipt_items')->insert(['receipt_id' => $id, 'payment_type' => $paymentType, 'account_id' => $accountId, 'amount' => $amount]);
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $receiptId): array
    {
        return collect(app(PostingService::class)->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')))
            ->keyBy('ref')->all()["chevron.money_receipt:{$receiptId}"];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, array<string, float>>
     */
    private function amounts(array $entry): array
    {
        return collect($entry['lines'])->groupBy('account_code')
            ->map(fn ($rows) => ['debit' => $rows->sum('debit'), 'credit' => $rows->sum('credit')])->all();
    }

    private function setUpFundsAndCustomer(): array
    {
        $this->partyHeads();
        $this->fundHeads();
        $this->chevronCustomer('ABC Traders');

        return [$this->chevronFund('Bank', 'Main Bank'), $this->chevronFund('Cash', 'Petty Cash')];
    }

    public function test_a_bill_receipt_debits_the_funds_own_ledger_and_credits_the_customers_receivable(): void
    {
        [$bank] = $this->setUpFundsAndCustomer();
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 6000]], 1);

        $entry = $this->entry($id);

        $this->assertSame('ready', $entry['status']);
        $this->assertSame(['0102020002' => ['debit' => 6000.0, 'credit' => 0.0], '0102040001' => ['debit' => 0.0, 'credit' => 6000.0]], $this->amounts($entry));
    }

    public function test_an_advance_receipt_debits_the_funds_own_ledger_and_credits_the_customers_advance(): void
    {
        [$bank] = $this->setUpFundsAndCustomer();
        $this->defaultRules();
        $id = $this->receipt('Advance', [['Bank Transfer', $bank->id, 10000]], 1);

        $this->assertSame(['0102020002' => ['debit' => 10000.0, 'credit' => 0.0], '0201060001' => ['debit' => 0.0, 'credit' => 10000.0]], $this->amounts($this->entry($id)));
    }

    public function test_one_rule_serves_a_cash_fund_and_a_bank_fund(): void
    {
        [$bank, $cash] = $this->setUpFundsAndCustomer();
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 4000], ['Cash', $cash->id, 1500]], 1);

        $this->assertEquals([
            '0102020002' => ['debit' => 4000.0, 'credit' => 0.0],
            '0102010002' => ['debit' => 1500.0, 'credit' => 0.0],
            '0102040001' => ['debit' => 0.0, 'credit' => 5500.0],
        ], $this->amounts($this->entry($id)));
    }

    public function test_the_cash_group_works_as_the_fund_head_too(): void
    {
        [$bank] = $this->setUpFundsAndCustomer();
        $this->rule('received_bill', $this->group('010201'), $this->group('010204'));
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 900]], 1);

        $this->assertArrayHasKey('0102020002', $this->amounts($this->entry($id)));
    }

    public function test_a_rule_for_one_fund_overrides_the_any_rule(): void
    {
        [$bank, $cash] = $this->setUpFundsAndCustomer();
        $this->defaultRules();
        $this->rule('received_bill', $this->acc['cash']->id, $this->group('010204'), (string) $cash->id);
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 4000], ['Cash', $cash->id, 1000]], 1);

        $this->assertEquals([
            '0102020002' => ['debit' => 4000.0, 'credit' => 0.0],
            '0102010001' => ['debit' => 1000.0, 'credit' => 0.0],
            '0102040001' => ['debit' => 0.0, 'credit' => 5000.0],
        ], $this->amounts($this->entry($id)));
    }

    public function test_a_fund_without_a_ledger_is_unmapped_with_a_reason(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('ABC Traders');
        $bank = $this->chevronFundWithoutLedger('Bank', 'Main Bank');
        $this->fundHeads();
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 6000]], 1);

        $entry = $this->entry($id);

        $this->assertSame('unmapped', $entry['status']);
        $this->assertStringContainsString('has no ledger yet', $entry['unmapped'][0]['label']);
        $this->assertStringContainsString('Main Bank', $entry['unmapped'][0]['label']);
    }

    public function test_a_mobile_banking_account_has_no_ledger_so_the_receipt_is_unmapped(): void
    {
        $this->partyHeads();
        $this->fundHeads();
        $this->chevronCustomer('ABC Traders');
        $wallet = $this->chevronFund('Mobile Banking', 'bKash');
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Online', $wallet->id, 500]], 1);

        $this->assertSame('unmapped', $this->entry($id)['status']);
    }

    public function test_posting_creates_the_missing_fund_ledger_first(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('ABC Traders');
        $bank = $this->chevronFundWithoutLedger('Bank', 'Main Bank');
        $this->fundHeads();
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Bank Transfer', $bank->id, 6000]], 1);
        $this->assertSame(0, AccPartyLedger::where('party_type', 'fund')->count());

        $voucher = app(PostingService::class)->post($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), 'chevron.money_receipt', "chevron.money_receipt:{$id}", null, null, null);

        $this->assertInstanceOf(AccVoucher::class, $voucher);
        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund')->count());
        $this->assertSame(['0102020002', '0102040001'], $voucher->lines()->with('account')->get()->pluck('account.code')->sort()->values()->all());
    }

    public function test_a_fund_head_is_accepted_for_a_fund_amount_part(): void
    {
        $this->fundHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '',
                'debit_account_id' => $this->group('010202'), 'credit_account_id' => $this->acc['ar']->id,
            ])
            ->assertOk();

        $this->assertSame(1, AccTransactionMapping::count());
    }

    public function test_a_fund_head_is_rejected_for_a_part_without_a_fund(): void
    {
        $this->fundHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.money_receipt', 'component' => 'advance_adjust', 'match_key' => '',
                'debit_account_id' => $this->group('010202'), 'credit_account_id' => $this->acc['ar']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);

        $this->assertSame(0, AccTransactionMapping::count());
    }

    public function test_a_group_that_is_not_a_head_is_still_rejected(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '',
                'debit_account_id' => $this->group('010202'), 'credit_account_id' => $this->acc['ar']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);
    }

    public function test_the_picker_offers_per_fund_only_for_fund_amount_parts(): void
    {
        $this->partyHeads();
        $this->fundHeads();
        $this->actingAs($this->superUser());
        $query = ['company' => 'chevron-lines', 'with_party_heads' => 1];

        $withFund = collect($this->getJson(route('admin.accounting.accounts.ledgers', $query + ['match' => 'chevron_account']))->assertOk()->json('results'));
        $without = collect($this->getJson(route('admin.accounting.accounts.ledgers', $query))->assertOk()->json('results'));

        $fundOption = $withFund->firstWhere('text', 'Per fund (auto) – Cash / Bank funds (010201)');
        $this->assertNotNull($fundOption);
        $this->assertSame($this->group('010201').':fund', $fundOption['id']);
        $this->assertTrue($fundOption['per_party']);
        $this->assertSame(['Per customer (auto) – Accounts Receivable (010204)', 'Per customer (auto) – Advance Receipts Against Sales (020106)'],
            $withFund->where('per_party', true)->pluck('text')->take(2)->values()->all());
        $this->assertNull($without->firstWhere('text', 'Per fund (auto) – Cash / Bank funds (010201)'));
    }

    public function test_the_mapping_page_labels_a_per_fund_rule(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Main Bank');
        $this->rule('received_bill', $this->group('010202'), $this->acc['ar']->id);

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Per fund')
            ->assertSee('Cash / Bank funds');
    }

    public function test_a_fund_ledger_not_belonging_to_chevron_accounts_never_resolves(): void
    {
        $this->partyHeads();
        $this->fundHeads();
        $this->chevronCustomer('ABC Traders');
        $this->defaultRules();
        $id = $this->receipt('Bill', [['Bank Transfer', 999, 100]], 1);

        $this->assertSame('unmapped', $this->entry($id)['status']);
        $this->assertSame(0, ChevronAccount::count());
    }
}

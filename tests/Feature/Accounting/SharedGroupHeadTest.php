<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One group can hold several kinds of control head, so each rule records which one it means.
 * Here group 010204 holds both the customers' receivable ledgers and the Bank funds' ledgers.
 */
class SharedGroupHeadTest extends AccountingTestCase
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

    private function group(string $code = '010204'): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function fundHead(string $role, string $code): void
    {
        AccPartyControlHead::create([
            'company_id'       => $this->chevron()->id, 'party_type' => AccPartyControlHead::TYPE_FUND, 'role' => $role,
            'group_account_id' => $this->group($code), 'next_serial' => 1,
        ]);
    }

    /**
     * @return array{customer: int, fund: int} party ids
     */
    private function sharedGroup(): array
    {
        $this->partyHeads();
        $this->fundHead(AccPartyControlHead::ROLE_CASH, '010201');
        $this->fundHead(AccPartyControlHead::ROLE_BANK, '010204');

        return ['customer' => $this->chevronCustomer('ABC Traders')->id, 'fund' => $this->chevronFund('Bank', 'Main Bank')->id];
    }

    private function ledgerCode(string $partyType, int $partyId, string $role): string
    {
        return AccPartyLedger::with('account')->where(['party_type' => $partyType, 'party_id' => $partyId, 'role' => $role])->sole()->account->code;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return $overrides + [
            'source_type'       => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '',
            'debit_account_id'  => $this->group(), 'debit_head_type' => 'fund',
            'credit_account_id' => $this->group(), 'credit_head_type' => 'customer',
        ];
    }

    private function receipt(int $customerId, int $fundId): int
    {
        $id = DB::table('chevron_money_receipts')->insertGetId([
            'branch_id'    => 1, 'receipt_no' => 'MR000001', 'receipt_date' => '2026-11-19', 'party_id' => $customerId, 'party_name' => 'ABC Traders',
            'receipt_type' => 'Bill', 'created_at' => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);
        DB::table('chevron_money_receipt_items')->insert(['receipt_id' => $id, 'payment_type' => 'Bank Transfer', 'account_id' => $fundId, 'amount' => 6000]);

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

    public function test_one_group_can_be_the_fund_on_one_side_and_the_customer_on_the_other(): void
    {
        $parties = $this->sharedGroup();

        $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.store'), $this->rule())->assertOk();

        $this->assertDatabaseHas('acc_transaction_mappings', ['debit_head_type' => 'fund', 'credit_head_type' => 'customer']);
        $entry = $this->entry($this->receipt($parties['customer'], $parties['fund']));
        $lines = collect($entry['lines']);
        $this->assertSame('ready', $entry['status']);
        $this->assertSame($this->ledgerCode('fund', $parties['fund'], 'bank'), $lines->firstWhere('debit', '>', 0)['account_code']);
        $this->assertSame($this->ledgerCode('customer', $parties['customer'], 'receivable'), $lines->firstWhere('credit', '>', 0)['account_code']);
    }

    public function test_a_rule_on_a_shared_group_must_say_which_head_it_means(): void
    {
        $this->sharedGroup();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), $this->rule(['debit_head_type' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id' => 'More than one kind of head uses this group.']);

        $this->assertSame(0, AccTransactionMapping::count());
    }

    public function test_the_same_head_on_both_sides_is_rejected(): void
    {
        $this->sharedGroup();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), $this->rule(['debit_head_type' => 'customer']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['credit_account_id' => 'The debit and credit heads must be different.']);
    }

    public function test_a_head_the_group_does_not_have_is_rejected(): void
    {
        $this->sharedGroup();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), $this->rule(['debit_head_type' => 'branch']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);
    }

    public function test_a_rule_without_a_head_type_works_while_the_group_has_one_head(): void
    {
        $this->partyHeads();
        $this->fundHeads();
        $customer = $this->chevronCustomer('ABC Traders')->id;
        $fund = $this->chevronFund('Bank', 'Main Bank')->id;
        AccTransactionMapping::create($this->rule(['debit_account_id' => $this->group('010202'), 'debit_head_type' => null, 'credit_head_type' => null]));

        $this->assertSame('ready', $this->entry($this->receipt($customer, $fund))['status']);
    }

    public function test_a_rule_without_a_head_type_on_a_shared_group_is_unmapped_with_a_reason(): void
    {
        $parties = $this->sharedGroup();
        AccTransactionMapping::create($this->rule(['debit_head_type' => null]));

        $entry = $this->entry($this->receipt($parties['customer'], $parties['fund']));

        $this->assertSame('unmapped', $entry['status']);
        $this->assertStringContainsString('More than one kind of head uses 010204', $entry['unmapped'][0]['label']);
    }

    public function test_the_backfill_writes_the_head_type_on_existing_rules_with_one_head(): void
    {
        $this->partyHeads();
        $this->fundHeads();
        $clear = AccTransactionMapping::create($this->rule(['debit_account_id' => $this->group('010202'), 'debit_head_type' => null, 'credit_head_type' => null]));

        (require database_path('migrations/2026_11_25_125251_backfill_head_types_on_acc_transaction_mappings.php'))->up();

        $this->assertSame('fund', $clear->refresh()->debit_head_type);
        $this->assertSame('customer', $clear->credit_head_type);
    }

    public function test_the_mapping_page_labels_each_side_by_its_own_head_and_notes_the_shared_group(): void
    {
        $this->sharedGroup();
        AccTransactionMapping::create($this->rule());

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('data-debit-id="'.$this->group().':fund"', false)
            ->assertSee('data-credit-id="'.$this->group().':customer"', false)
            ->assertSee('This group also holds:')
            ->assertSee('Cash / Bank fund ledgers');
    }

    public function test_the_picker_gives_heads_sharing_a_group_their_own_ids(): void
    {
        $this->sharedGroup();

        $results = collect($this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.accounts.ledgers', ['company' => 'chevron-lines', 'with_party_heads' => 1, 'match' => 'chevron_account']))
            ->assertOk()
            ->json('results'));
        $ids = $results->where('per_party', true)->pluck('id');

        $this->assertContains($this->group().':customer', $ids);
        $this->assertSame($ids->count(), $ids->unique()->count());
    }
}

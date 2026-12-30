<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\NasFreights\CustomerBillSource;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

class JobCostLedgerHeadTest extends AccountingTestCase
{
    private const WIP = 'Job In Work in Process';

    private const COSS = 'Cost of Service Receiptable (COSS)';

    private const COSS_NON = 'Cost of Service Non_Receiptable (COSS)';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        $this->account('010210', self::WIP, '0102', 3, 'asset');
        $this->account('0501', 'Direct Expenses', '05', 2, 'expense');
        $this->account('050101', 'Cost Of Service', '0501', 3, 'expense');
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\JobCostTransferSource::class]));
    }

    private function account(string $code, string $name, string $parent, int $level, string $type, bool $active = true): AccAccount
    {
        return AccAccount::create([
            'parent_id' => AccAccount::where('code', $parent)->value('id'), 'code' => $code, 'name' => $name, 'level' => $level,
            'type'      => $type, 'nature' => 'dr', 'is_group' => $level < AccAccount::LEVEL_LEDGER, 'is_active' => $active,
        ]);
    }

    /**
     * The three ledgers as the real chart has them.
     *
     * @return array{wip: AccAccount, coss_receiptable: AccAccount, coss_non_receiptable: AccAccount}
     */
    private function chartLedgers(): array
    {
        return [
            'wip'                  => $this->account('0102100010', self::WIP, '010210', 4, 'asset'),
            'coss_receiptable'     => $this->account('0501010007', self::COSS, '050101', 4, 'expense'),
            'coss_non_receiptable' => $this->account('0501010008', self::COSS_NON, '050101', 4, 'expense'),
        ];
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    /**
     * @param  array<string, int>  $picked  role => ledger id
     * @param  array<string, ?int>  $groups  role => group id, replacing the suggested group
     */
    private function save(array $picked = [], array $groups = []): TestResponse
    {
        $groups += [
            'wip'                  => $this->group('010210'), 'coss_receiptable' => $this->group('050101'),
            'coss_non_receiptable' => $this->group('050101'), 'sales' => $this->group('040101'),
            'vat_payable'          => $this->group('020107'),
        ];

        $heads = [];
        foreach ($groups as $role => $groupId) {
            $heads[$role] = ['account_id' => $picked[$role] ?? '', 'group_account_id' => $groupId];
        }

        return $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.party-heads.save'),
            ['company' => 'chevron-lines', 'party_type' => 'job_cost', 'heads' => $heads]);
    }

    private function ledgerOf(string $role): ?AccAccount
    {
        return AccPartyLedger::with('account')->where('party_type', 'job_cost')->where('role', $role)->first()?->account;
    }

    private function rule(int $debit, int $credit): AccTransactionMapping
    {
        return AccTransactionMapping::create([
            'source_type'      => 'chevron.job_cost_transfer', 'component' => 'receiptable', 'match_key' => '',
            'debit_account_id' => $debit, 'credit_account_id' => $credit,
        ]);
    }

    /** The company ledger card of the Chevron tab. */
    private function chevronCard(): string
    {
        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        // Cut before the dialog: the page script under it names the same classes and values.
        $tab = explode('id="tab-', explode('id="mappingModal"', explode('id="tab-chevron-lines"', $html)[1])[0])[0];

        return explode('class="card job-cost-card', $tab)[1];
    }

    public function test_a_card_with_every_ledger_in_the_chart_offers_no_new_one(): void
    {
        $ledgers = [...array_values($this->chartLedgers()), $this->acc['sales'], $this->acc['vat']];

        $card = $this->chevronCard();

        foreach ($ledgers as $ledger) {
            $this->assertStringContainsString('<option value="'.$ledger->id.'" selected>'.$ledger->code.' – '.$ledger->name.'</option>', $card);
        }
        $this->assertStringNotContainsString('value="new"', $card);
        $this->assertStringNotContainsString('job-cost-group', $card);
    }

    public function test_without_its_standard_group_a_head_asks_for_one(): void
    {
        AccAccount::where('code', '050101')->update(['code' => '050199']);

        $card = $this->chevronCard();

        // Both Cost of Service heads; Work in Process still has its group, so its new ledger is offered.
        $this->assertSame(2, substr_count($card, 'form-select form-select-sm job-cost-group'));
        $this->assertSame(1, substr_count($card, '<option value="new" selected>'));
        $this->assertStringContainsString('<option value="new" selected>0102100001 – '.self::WIP.'</option>', $card);
    }

    public function test_saving_attaches_the_ledgers_the_chart_already_has_and_creates_none(): void
    {
        $ledgers = $this->chartLedgers();
        $this->account('0501010018', self::COSS.'_Import', '050101', 4, 'expense');
        $before = AccAccount::count();

        $this->save()->assertOk()->assertJsonPath('message', 'Company ledger heads saved.');

        foreach ($ledgers as $role => $ledger) {
            $this->assertSame($ledger->id, $this->ledgerOf($role)->id);
        }
        $this->assertSame($before, AccAccount::count());
        $this->assertSame('0201070001', $this->ledgerOf('vat_payable')->code);
        $this->assertSame($this->chevron()->id, (int) AccPartyLedger::where('party_type', 'job_cost')->value('party_id'));
        $this->assertSame(5, AccPartyControlHead::where('party_type', 'job_cost')->count());
    }

    public function test_the_name_match_ignores_case_and_outer_spaces(): void
    {
        $this->chartLedgers();
        AccAccount::where('code', '0102100010')->update(['name' => '  job in WORK in process ']);
        $before = AccAccount::count();

        $this->save()->assertOk();

        $this->assertSame('0102100010', $this->ledgerOf('wip')->code);
        $this->assertSame($before, AccAccount::count());
    }

    public function test_missing_ledgers_are_created_under_the_group_with_the_next_codes(): void
    {
        $this->account('0102100011', 'Without Job No. Work in Process', '010210', 4, 'asset');
        $this->account('0501010018', self::COSS.'_Import', '050101', 4, 'expense');

        // The card shows the codes before saving.
        $card = $this->chevronCard();
        foreach (['0102100012 – '.self::WIP, '0501010019 – '.self::COSS, '0501010020 – '.self::COSS_NON] as $text) {
            $this->assertStringContainsString('<option value="new" selected>'.$text.'</option>', $card);
        }

        $this->save()->assertOk()->assertJsonPath('message', 'Company ledger heads saved. 3 new ledgers created.');

        $this->assertSame(['0102100012', self::WIP, 'asset'], [$this->ledgerOf('wip')->code, $this->ledgerOf('wip')->name, $this->ledgerOf('wip')->type]);
        $this->assertSame(['0501010019', self::COSS], [$this->ledgerOf('coss_receiptable')->code, $this->ledgerOf('coss_receiptable')->name]);
        $this->assertSame(['0501010020', self::COSS_NON], [$this->ledgerOf('coss_non_receiptable')->code, $this->ledgerOf('coss_non_receiptable')->name]);
        $this->assertNull($this->ledgerOf('wip')->party_type);
        $this->assertFalse($this->ledgerOf('wip')->is_cash_bank);
        $this->assertFalse($this->ledgerOf('wip')->is_group);
    }

    public function test_saving_twice_creates_nothing_new(): void
    {
        $this->save()->assertOk();
        $before = AccAccount::count();

        $this->save()->assertOk()->assertJsonPath('message', 'Company ledger heads saved.');

        $this->assertSame($before, AccAccount::count());
        $this->assertSame(5, AccPartyLedger::where('party_type', 'job_cost')->count());
    }

    public function test_an_inactive_ledger_is_not_duplicated_and_nothing_is_saved(): void
    {
        $this->account('0102100010', self::WIP, '010210', 4, 'asset', active: false);
        $before = AccAccount::count();

        $this->save()->assertStatus(422)->assertJsonValidationErrors(['heads.wip.account_id']);

        // The two roles that could have been created are not, because one role failed.
        $this->assertSame($before, AccAccount::count());
        $this->assertSame(0, AccPartyLedger::count());
        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_several_ledgers_of_the_same_name_need_a_pick(): void
    {
        $this->chartLedgers();
        $second = $this->account('0102100014', self::WIP, '010210', 4, 'asset');

        $this->save()->assertStatus(422)->assertJsonValidationErrors(['heads.wip.account_id']);
        $this->save(['wip' => $second->id])->assertOk();

        $this->assertSame($second->id, $this->ledgerOf('wip')->id);
    }

    public function test_a_new_ledger_needs_a_group_of_the_right_type(): void
    {
        $this->save(groups: ['wip' => null])->assertStatus(422)->assertJsonValidationErrors(['heads.wip.group_account_id']);
        $this->save(groups: ['wip' => $this->group('050101')])->assertStatus(422)->assertJsonValidationErrors(['heads.wip.group_account_id']);

        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_a_picked_ledger_must_have_the_right_type_and_serve_one_role(): void
    {
        $ledgers = $this->chartLedgers();

        $this->save(['wip' => $ledgers['coss_receiptable']->id])
            ->assertStatus(422)->assertJsonValidationErrors(['heads.wip.account_id']);
        $this->save(['coss_non_receiptable' => $ledgers['coss_receiptable']->id])
            ->assertStatus(422)->assertJsonValidationErrors(['heads.coss_non_receiptable.account_id']);

        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_a_ledger_owned_by_another_setup_is_rejected(): void
    {
        $ledgers = $this->chartLedgers();
        AccPartyLedger::create([
            'company_id' => $this->chevron()->id, 'party_type' => 'fund', 'party_id' => 1, 'role' => 'cash', 'account_id' => $ledgers['wip']->id,
        ]);

        $this->save()->assertStatus(422)->assertJsonValidationErrors(['heads.wip.account_id']);
    }

    public function test_changing_a_saved_ledger_deletes_no_account(): void
    {
        $ledgers = $this->chartLedgers();
        $other = $this->account('0102100014', 'Pay Order for Work in Process', '010210', 4, 'asset');
        $this->save()->assertOk();

        $this->save(['wip' => $other->id])->assertOk();

        $this->assertSame($other->id, $this->ledgerOf('wip')->id);
        $this->assertNotNull(AccAccount::find($ledgers['wip']->id));
        $this->assertSame(5, AccPartyLedger::where('party_type', 'job_cost')->count());
    }

    public function test_the_two_cost_of_service_ledgers_can_be_swapped(): void
    {
        $ledgers = $this->chartLedgers();
        $this->save()->assertOk();

        $this->save(['coss_receiptable' => $ledgers['coss_non_receiptable']->id, 'coss_non_receiptable' => $ledgers['coss_receiptable']->id])
            ->assertOk();

        $this->assertSame($ledgers['coss_non_receiptable']->id, $this->ledgerOf('coss_receiptable')->id);
        $this->assertSame($ledgers['coss_receiptable']->id, $this->ledgerOf('coss_non_receiptable')->id);
    }

    public function test_a_ledger_used_by_a_rule_cannot_be_changed(): void
    {
        $ledgers = $this->chartLedgers();
        $other = $this->account('0501010018', self::COSS.'_Import', '050101', 4, 'expense');
        $this->save()->assertOk();
        $this->rule($ledgers['coss_receiptable']->id, $ledgers['wip']->id);

        $this->save(['coss_receiptable' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors(['heads.coss_receiptable.account_id']);
        $this->save()->assertOk();

        $this->assertSame($ledgers['coss_receiptable']->id, $this->ledgerOf('coss_receiptable')->id);
        $this->get(route('admin.accounting.mappings.index'))->assertOk()->assertSee('Locked');
    }

    public function test_posted_documents_lock_a_ledger_but_a_manual_voucher_does_not(): void
    {
        $ledgers = $this->chartLedgers();
        $other = $this->account('0102100014', 'Pay Order for Work in Process', '010210', 4, 'asset');
        $this->save()->assertOk();
        $this->voucherEntryOn($ledgers['wip']->id);

        $this->save(['wip' => $other->id])->assertOk();
        $this->save(['wip' => $ledgers['wip']->id])->assertOk();

        DB::table('acc_vouchers')->update(['is_auto' => true]);

        $this->save(['wip' => $other->id])->assertStatus(422)
            ->assertJsonValidationErrors(['heads.wip.account_id' => 'Documents are posted to the saved ledger.']);
        $this->assertSame($ledgers['wip']->id, $this->ledgerOf('wip')->id);
    }

    public function test_sales_attaches_the_plain_sales_ledger_and_never_a_similar_one(): void
    {
        $this->chartLedgers();
        $import = $this->account('0401010006', 'Sales A/c_Import', '040101', 4, 'income');
        $this->account('0401010005', 'Opening Sales A/c', '040101', 4, 'income');

        $this->save()->assertOk();

        $this->assertSame($this->acc['sales']->id, $this->ledgerOf('sales')->id);

        $this->save(['sales' => $import->id])->assertOk();

        $this->assertSame($import->id, $this->ledgerOf('sales')->id);
    }

    public function test_a_missing_sales_ledger_is_created_under_the_sales_group(): void
    {
        $this->chartLedgers();
        $this->acc['sales']->delete();

        $this->save(groups: ['sales' => $this->group('040101')])->assertOk()
            ->assertJsonPath('message', 'Company ledger heads saved. 1 new ledger created.');

        $ledger = $this->ledgerOf('sales');
        $this->assertSame(['Sales A/c', 'income', '040101'], [$ledger->name, $ledger->type, substr($ledger->code, 0, 6)]);
        $this->assertNull($ledger->party_type);
    }

    public function test_sales_must_be_an_income_ledger(): void
    {
        $ledgers = $this->chartLedgers();

        $this->save(['sales' => $ledgers['wip']->id])->assertStatus(422)
            ->assertJsonValidationErrors(['heads.sales.account_id' => 'Sales Accounts must be an income ledger.']);

        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_another_companys_rules_and_documents_do_not_lock_the_shared_sales_ledger(): void
    {
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class, CustomerBillSource::class]));
        $this->chartLedgers();
        $other = $this->account('0401010006', 'Sales A/c_Import', '040101', 4, 'income');
        $this->save()->assertOk();
        $this->map('freights.customer_bill', 'bill', 'ar', 'sales');
        $this->voucherEntryOn($this->acc['sales']->id);
        DB::table('acc_vouchers')->update(['is_auto' => true, 'company_id' => $this->freights->id]);

        $this->save(['sales' => $other->id])->assertOk();
        $this->save(['sales' => $this->acc['sales']->id])->assertOk();

        DB::table('acc_vouchers')->update(['company_id' => $this->chevron()->id]);

        $this->save(['sales' => $other->id])->assertStatus(422)->assertJsonValidationErrors(['heads.sales.account_id']);
    }

    public function test_the_advance_head_is_on_the_customer_card_and_not_on_the_company_card(): void
    {
        $this->actingAs($this->superUser());

        $html = $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Customer ledger heads', 'A new customer gets both ledgers automatically.', 'Advance Receipts Against Sales',
                'Debited when a posted bill uses the advance.', 'Company ledger heads', 'Job cost', 'Billing', 'Sales Accounts',
            ])
            ->getContent();

        $companyCard = substr($html, strpos($html, 'class="card job-cost-card'));
        $companyCard = substr($companyCard, 0, strpos($companyCard, 'id="mappingModal"'));

        $this->assertStringContainsString('Sales Accounts', $companyCard);
        $this->assertStringNotContainsString('Advance Receipts Against Sales', $companyCard);
    }

    public function test_a_read_only_user_cannot_save(): void
    {
        $this->actingAs($this->userWith(['admin.accounting.mapping.list']))
            ->postJson(route('admin.accounting.mappings.party-heads.save'), ['company' => 'chevron-lines', 'party_type' => 'job_cost', 'heads' => ['wip' => []]])
            ->assertForbidden();

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_other_companies_have_no_job_cost_ledgers(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), [
                'company' => 'nas-trading', 'party_type' => 'job_cost', 'heads' => ['wip' => ['group_account_id' => $this->group('010210')]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company']);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_the_card_shows_what_saving_will_do(): void
    {
        $this->account('0102100010', self::WIP, '010210', 4, 'asset');
        $this->actingAs($this->superUser());

        $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Company ledger heads')
            ->assertSee('Suggested, not saved yet')
            ->assertSee('data-role="wip" data-state="match"', false)
            ->assertSee('data-role="coss_receiptable" data-state="missing"', false)
            ->assertSee('data-prefix="050101" data-serial="1"', false);

        $this->save()->assertOk();

        $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('data-role="wip" data-state="saved"', false)
            ->assertSee('data-role="coss_receiptable" data-state="saved"', false)
            ->assertDontSee('data-state="match"', false);
    }

    public function test_saved_ledgers_are_pinned_once_in_the_rule_picker(): void
    {
        $ledgers = $this->chartLedgers();
        $this->save()->assertOk();
        $results = fn (array $query) => collect($this->getJson(route('admin.accounting.accounts.ledgers', $query))->assertOk()->json('results'));

        $found = $results(['company' => 'chevron-lines', 'with_party_heads' => 1, 'q' => '0501010007']);

        $this->assertCount(1, $found);
        $this->assertSame($ledgers['coss_receiptable']->id, $found->first()['id']);
        $this->assertSame('Company – 0501010007 – '.self::COSS, $found->first()['text']);
        $this->assertSame('0501010007 – '.self::COSS, $results(['company' => 'nas-freights', 'with_party_heads' => 1, 'q' => '0501010007'])->first()['text']);
    }

    public function test_the_ledger_search_can_be_limited_to_one_account_type(): void
    {
        $this->chartLedgers();

        $codes = collect($this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.accounts.ledgers', ['type' => 'expense']))->assertOk()->json('results'))
            ->pluck('text')->implode('|');

        $this->assertStringContainsString('0501010007', $codes);
        $this->assertStringNotContainsString('0102100010', $codes);
    }

    public function test_the_sync_command_refuses_job_cost(): void
    {
        $this->save()->assertOk();

        $this->artisan('accounting:sync-party-ledgers', ['--party-type' => 'job_cost'])->assertFailed();
    }
}

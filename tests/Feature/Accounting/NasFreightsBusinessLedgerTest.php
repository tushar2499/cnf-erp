<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\PostingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;

/**
 * NAS Freights keeps its ledger heads and ledgers once per business: Transport, Import and Export (context/plans/128).
 */
class NasFreightsBusinessLedgerTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([['010210', 'Job In Work in Process', '0102', 3], ['0501', 'Direct Expenses', '05', 2], ['050101', 'Cost Of Service', '0501', 3]] as [$code, $name, $parent, $level]) {
            $group = AccAccount::where('code', $parent)->firstOrFail();
            AccAccount::create(['parent_id' => $group->id, 'code' => $code, 'name' => $name, 'level' => $level, 'type' => $group->type, 'nature' => 'dr', 'is_group' => true]);
        }
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->where('is_group', true)->firstOrFail()->id;
    }

    private function service(string $business): PartyLedgerService
    {
        return app(PartyLedgerService::class)->forBusiness($business);
    }

    /**
     * Save one card the way the page does.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function save(string $business, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.party-heads.save'), array_replace([
            'company' => 'nas-freights', 'business' => $business, 'party_type' => 'customer',
            'heads'   => ['receivable' => ['group_account_id' => $this->group('010204')], 'advance' => ['group_account_id' => $this->group('020106')]],
        ], $overrides));
    }

    private function apply(string $business): TestResponse
    {
        return $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'nas-freights', 'business' => $business]);
    }

    /**
     * @param  array<string, int>  $picked  role => ledger id
     */
    private function saveCompanyLedgers(string $business, array $picked = []): TestResponse
    {
        $groups = ['wip' => '010210', 'coss_receiptable' => '050101', 'coss_non_receiptable' => '050101', 'sales' => '040101', 'vat_payable' => '020107'];

        return $this->save($business, [
            'party_type' => 'job_cost',
            'heads'      => collect($groups)->map(fn (string $code, string $role) => ['group_account_id' => $this->group($code), 'account_id' => $picked[$role] ?? null])->all(),
        ]);
    }

    /**
     * @return array<string, string> role => ledger name, in one business
     */
    private function ledgersOf(NasFreightsCustomer $customer, string $business): array
    {
        return AccPartyLedger::with('account')
            ->where(['company_id' => $this->freights->id, 'party_type' => 'customer', 'party_id' => $customer->id, 'business_type' => $business])
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (AccPartyLedger $link) => [$link->role => $link->account->name])
            ->all();
    }

    public function test_customer_heads_are_saved_for_one_business_and_no_other(): void
    {
        $this->save('import')->assertOk()->assertJsonPath('message', 'Customer ledger heads saved.');

        $this->assertSame(
            [['import', 'receivable', $this->freights->id], ['import', 'advance', $this->freights->id]],
            AccPartyControlHead::orderBy('id')->get()->map(fn (AccPartyControlHead $head) => [$head->business_type, $head->role, $head->company_id])->all(),
        );
        $this->assertCount(2, $this->service('import')->heads($this->freights, 'customer'));
        $this->assertCount(0, $this->service('export')->heads($this->freights, 'customer'));
        $this->assertCount(0, app(PartyLedgerService::class)->heads($this->chevron(), 'customer'));
    }

    public function test_nas_freights_needs_a_business_and_other_companies_refuse_one(): void
    {
        $this->save('')->assertStatus(422)->assertJsonValidationErrors(['business']);
        $this->save('air')->assertStatus(422)->assertJsonValidationErrors(['business']);
        $this->save('import', ['company' => 'chevron-lines'])->assertStatus(422)->assertJsonValidationErrors(['business']);
        $this->apply('')->assertStatus(422)->assertJsonValidationErrors(['business']);
        $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines', 'business' => 'import'])
            ->assertStatus(422)->assertJsonValidationErrors(['business']);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    /** Without a business nothing may land in the wrong one. */
    public function test_the_service_without_a_business_finds_and_makes_nothing_for_nas_freights(): void
    {
        $this->freightsHeads('import');
        $customer = $this->freightsCustomerWithoutLedger();

        $this->assertCount(0, app(PartyLedgerService::class)->heads($this->freights, 'customer'));
        $this->assertSame([], app(PartyLedgerService::class)->ensureAll($this->freights, 'customer', $customer->id, $customer->name));
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_apply_gives_only_the_customers_of_the_business_their_ledgers(): void
    {
        $import = $this->freightsCustomerWithoutLedger('ABC Garments', 'import');
        $export = $this->freightsCustomerWithoutLedger('Delta Foods', 'export');
        $this->freightsHeads('import');
        $this->freightsHeads('export');

        $this->apply('import')->assertOk()
            ->assertJsonPath('processed', 1)->assertJsonPath('created', 2)->assertJsonPath('attached', 0)->assertJsonPath('errors', [])->assertJsonPath('done', true);

        $this->assertSame(['receivable' => 'ABC Garments_Import', 'advance' => 'ABC Garments_Import'], $this->ledgersOf($import, 'import'));
        $this->assertSame([], $this->ledgersOf($export, 'export'));

        $this->apply('import')->assertOk()->assertJsonPath('created', 0)->assertJsonPath('attached', 0);
        $this->assertSame(2, AccPartyLedger::count());
    }

    /**
     * One customer can work in two businesses. Its two sets of ledgers share the groups and their numbering.
     */
    public function test_a_customer_of_two_businesses_has_its_own_ledgers_in_each(): void
    {
        $customer = $this->freightsCustomerWithoutLedger('Renata PLC (Mirpur)', null);
        DB::table('nas_freights_bookings')->insert(['customer_id' => $customer->id]);
        DB::table('nas_freights_freight_export_bookings')->insert(['customer_id' => $customer->id]);
        foreach (['transport', 'import', 'export'] as $business) {
            $this->freightsHeads($business);
            $this->apply($business)->assertOk();
        }

        $this->assertSame('Renata PLC (Mirpur)_Transport', $this->ledgersOf($customer, 'transport')['receivable']);
        $this->assertSame('Renata PLC (Mirpur)_Export', $this->ledgersOf($customer, 'export')['receivable']);
        $this->assertSame([], $this->ledgersOf($customer, 'import'));
        $this->assertSame(
            ['0102040001' => 'Renata PLC (Mirpur)_Transport', '0102040002' => 'Renata PLC (Mirpur)_Export'],
            AccAccount::where('parent_id', $this->group('010204'))->where('code', '!=', '0102040000')->orderBy('code')->pluck('name', 'code')->all(),
        );
    }

    public function test_a_business_counts_its_own_customers_and_the_old_ones_with_records_there(): void
    {
        $this->freightsCustomerWithoutLedger('Typed import', 'import');
        $this->freightsCustomerWithoutLedger('No type, no records', null);
        $bill = $this->freightsCustomerWithoutLedger('No type, transport bill', null);
        $rfq = $this->freightsCustomerWithoutLedger('No type, import RFQ and export job', null);
        $this->customerBill(['customer_id' => $bill->id]);
        DB::table('nas_freights_rfqs')->insert(['customer_id' => $rfq->id, 'type' => 'import']);
        DB::table('nas_freights_freight_export_bookings')->insert(['customer_id' => $rfq->id]);

        $totals = collect(['transport', 'import', 'export'])
            ->mapWithKeys(fn (string $business) => [$business => $this->service($business)->overview($this->freights, 'customer')['total']]);

        $this->assertSame(['transport' => 1, 'import' => 2, 'export' => 1], $totals->all());
    }

    public function test_apply_uses_the_ledgers_the_chart_already_has(): void
    {
        $receivable = $this->oldChartLedger('0102040383', 'ABC_ABC Garments Ltd._House 5, Dhaka-1340._Import');
        $advance = $this->oldChartLedger('0201060382', 'abc garments LTD_import');
        $customer = $this->freightsCustomerWithoutLedger('ABC  GARMENTS LIMITED', 'import');
        $other = $this->freightsCustomerWithoutLedger('Delta Foods', 'import');
        $this->freightsHeads('import');

        $this->apply('import')->assertOk()->assertJsonPath('created', 2)->assertJsonPath('attached', 2);

        $this->assertSame(
            [$receivable->id, $advance->id],
            AccPartyLedger::where('party_id', $customer->id)->orderBy('id')->pluck('account_id')->all(),
        );
        $this->assertSame('ABC_ABC Garments Ltd._House 5, Dhaka-1340._Import', $receivable->fresh()->name);
        $this->assertSame('customer', $receivable->fresh()->party_type);
        $this->assertSame('0102040384', AccAccount::where('name', 'Delta Foods_Import')->orderBy('code')->value('code'));
        $this->assertSame('Delta Foods_Import', $this->ledgersOf($other, 'import')['receivable']);

        $activity = Activity::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('Created customer ledgers: NAS Freights – Import', $activity->description);
        $this->assertEquals(['ledgers_created' => 2, 'ledgers_attached' => 2], $activity->properties['attributes']);
    }

    /**
     * @return array<string, array{0: list<string>, 1: string}>
     */
    public static function ledgersThatAreNotTaken(): array
    {
        return [
            'two ledgers with the name'  => [['ABC Garments_Import', 'ABC_ABC Garments_Dhaka_Import'], 'active'],
            'a ledger of another tab'    => [['ABC Garments_Export'], 'active'],
            'a ledger without an ending' => [['ABC Garments'], 'active'],
            'a longer name'              => [['ABC Garments (Unit 2)_Import'], 'active'],
            'an inactive ledger'         => [['ABC Garments_Import'], 'inactive'],
            'a ledger with an owner'     => [['ABC Garments_Import'], 'owned'],
        ];
    }

    /**
     * @param  list<string>  $names
     */
    #[DataProvider('ledgersThatAreNotTaken')]
    public function test_a_chart_ledger_is_only_taken_when_it_is_clear_whose_it_is(array $names, string $state): void
    {
        $ledgers = [];
        foreach ($names as $i => $name) {
            $ledgers[] = $this->oldChartLedger('010204030'.$i, $name, active: $state !== 'inactive');
        }
        if ($state === 'owned') {
            AccPartyLedger::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'party_id' => 99, 'role' => 'receivable', 'account_id' => $ledgers[0]->id]);
        }
        $customer = $this->freightsCustomerWithoutLedger('ABC Garments', 'import');
        $this->freightsHeads('import');

        $this->apply('import')->assertOk()->assertJsonPath('created', 2)->assertJsonPath('attached', 0);

        $taken = AccPartyLedger::where(['company_id' => $this->freights->id, 'party_id' => $customer->id])->pluck('account_id');
        $this->assertCount(2, $taken);
        $this->assertEmpty($taken->intersect(array_map(fn (AccAccount $ledger) => $ledger->id, $ledgers)));
    }

    public function test_a_chevron_customer_never_takes_a_ledger_by_name(): void
    {
        $free = $this->oldChartLedger('0102040300', 'ABC Traders');
        $this->partyHeads();

        $this->chevronCustomer('ABC Traders');

        $this->assertSame(['0102040301', '0201060001'], AccPartyLedger::with('account')->orderBy('id')->get()->map(fn (AccPartyLedger $link) => $link->account->code)->all());
        $this->assertFalse(AccPartyLedger::where('account_id', $free->id)->exists());
    }

    public function test_every_business_has_its_own_parking_ledger_for_each_branch(): void
    {
        NasFreightsBranch::withoutEvents(function () {
            NasFreightsBranch::create(['name' => 'Head Office']);
            NasFreightsBranch::create(['name' => 'Chittagong']);
        });
        DB::table('chevron_branches')->insert(['name' => 'A Chevron branch']);
        $heads = ['party_type' => 'branch', 'heads' => ['parking' => ['group_account_id' => $this->group('010210')]]];

        $this->save('import', $heads)->assertOk()->assertJsonPath('message', 'Branch parking ledger head saved. 2 ledgers created for existing branches.');
        $this->save('export', $heads)->assertOk();

        $this->assertSame([
            '0102100001' => 'Job In Work in Process Parking_Head Office_Import',
            '0102100002' => 'Job In Work in Process Parking_Chittagong_Import',
            '0102100003' => 'Job In Work in Process Parking_Head Office_Export',
            '0102100004' => 'Job In Work in Process Parking_Chittagong_Export',
        ], AccAccount::where('parent_id', $this->group('010210'))->orderBy('code')->pluck('name', 'code')->all());
        $this->assertSame(0, AccPartyLedger::where('business_type', 'transport')->count());
    }

    public function test_company_ledgers_are_taken_by_name_and_business_or_created(): void
    {
        $sales = $this->oldChartLedger('0401010009', 'Sales A/c_Import');

        $this->saveCompanyLedgers('import')->assertOk()->assertJsonPath('message', 'Company ledger heads saved. 4 new ledgers created.');

        $names = fn (string $business) => AccPartyLedger::with('account')->where(['party_type' => 'job_cost', 'business_type' => $business])->get()
            ->mapWithKeys(fn (AccPartyLedger $link) => [$link->role => $link->account->name])->sortKeys()->all();
        $this->assertSame($sales->id, AccPartyLedger::where('role', 'sales')->value('account_id'));
        $this->assertSame([
            'coss_non_receiptable' => 'Cost of Service Non_Receiptable (COSS)_Import',
            'coss_receiptable'     => 'Cost of Service Receiptable (COSS)_Import',
            'sales'                => 'Sales A/c_Import',
            'vat_payable'          => 'Vat Payable Acc_Import',
            'wip'                  => 'Job In Work in Process_Import',
        ], $names('import'));
        $this->assertSame([], $names('export'));

        $this->saveCompanyLedgers('export')->assertOk()->assertJsonPath('message', 'Company ledger heads saved. 5 new ledgers created.');

        $this->assertSame('Sales A/c_Export', $names('export')['sales']);
        $this->assertSame('Sales A/c_Import', $names('import')['sales']);
    }

    public function test_a_company_ledger_of_another_business_is_refused(): void
    {
        $this->saveCompanyLedgers('export')->assertOk();
        $exportSales = AccPartyLedger::where('role', 'sales')->value('account_id');

        $this->saveCompanyLedgers('import', ['sales' => $exportSales])
            ->assertStatus(422)
            ->assertJsonPath('errors', ['heads.sales.account_id' => ['Ledger 0401010002 already belongs to another setup.']]);

        $this->assertSame(0, AccPartyLedger::where('business_type', 'import')->count());
    }

    public function test_a_changed_group_moves_only_the_ledgers_of_that_business(): void
    {
        $this->freightsHeads('import');
        $this->freightsHeads('export');
        $import = $this->freightsCustomer('ABC Garments', 'import');
        $export = $this->freightsCustomer('Delta Foods', 'export');
        $groupOf = fn (NasFreightsCustomer $customer) => AccPartyLedger::with('account')->where(['party_id' => $customer->id, 'role' => 'receivable'])->first()->account->parent_id;

        $this->save('import', ['heads' => ['receivable' => ['group_account_id' => $this->group('010201')], 'advance' => ['group_account_id' => $this->group('020106')]]])
            ->assertOk()->assertJsonPath('message', 'Customer ledger heads saved. 1 ledger moved to the new group.');

        $this->assertSame($this->group('010201'), $groupOf($import));
        $this->assertSame($this->group('010204'), $groupOf($export));
    }

    /** A rule on the shared group belongs to the companies whose heads a rule can use. */
    public function test_a_changed_group_of_a_business_moves_no_posting_rule(): void
    {
        $this->partyHeads();
        $this->freightsHeads('import');
        $rule = AccTransactionMapping::create([
            'source_type'      => 'chevron.bill', 'component' => 'line', 'match_key' => '',
            'debit_account_id' => $this->group('010204'), 'debit_head_type' => 'customer', 'credit_account_id' => $this->acc['sales']->id,
        ]);

        $this->save('import', ['heads' => ['receivable' => ['group_account_id' => $this->group('010201')], 'advance' => ['group_account_id' => $this->group('020106')]]])->assertOk();

        $this->assertSame($this->group('010204'), (int) $rule->fresh()->debit_account_id);
    }

    public function test_the_activity_log_names_the_business(): void
    {
        $this->save('export')->assertOk();

        $activity = Activity::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('Saved ledger heads: NAS Freights – Export (customer)', $activity->description);
        $this->assertSame('010204 Accounts Receivable', $activity->properties['attributes']['receivable']);
        $this->assertSame($this->freights->id, (int) $activity->company_id);
    }

    public function test_a_posting_rule_cannot_be_saved_on_a_business_head(): void
    {
        $this->freightsHeads('import');

        $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.store'), [
            'source_type'       => 'freights.customer_bill', 'component' => 'revenue', 'match_key' => '',
            'debit_account_id'  => $this->group('010204'), 'debit_head_type' => 'customer',
            'credit_account_id' => $this->acc['sales']->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['debit_account_id']);

        $this->assertSame(0, AccTransactionMapping::count());
    }

    public function test_the_rule_picker_does_not_offer_the_heads_of_a_business(): void
    {
        $this->freightsHeads('import');
        $this->saveCompanyLedgers('import')->assertOk();

        $texts = collect($this->getJson(route('admin.accounting.accounts.ledgers', ['company' => 'nas-freights', 'with_party_heads' => 1]))->assertOk()->json('results'))->pluck('text');

        $this->assertNotEmpty($texts);
        $this->assertSame([], $texts->filter(fn (string $text) => str_starts_with($text, 'Per ') || str_starts_with($text, 'Company – '))->all());
    }

    /** A rule from before the businesses, on a group that only a business holds now. */
    public function test_posting_never_uses_the_ledger_of_a_business(): void
    {
        $this->freightsHeads('transport');
        $customer = $this->freightsCustomer('ABC Garments', 'transport');
        AccTransactionMapping::create([
            'source_type'      => 'freights.customer_bill', 'component' => 'revenue', 'match_key' => '',
            'debit_account_id' => $this->group('010204'), 'debit_head_type' => 'customer', 'credit_account_id' => $this->acc['sales']->id,
        ]);
        $billId = $this->customerBill(['customer_id' => $customer->id, 'vat_amount' => 0]);

        $entry = collect(app(PostingService::class)->entries($this->freights, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')))
            ->keyBy('ref')->all()["freights.customer_bill:{$billId}"];

        $this->assertSame('unmapped', $entry['status']);
        $this->assertSame([], $entry['lines']);
        $this->assertStringContainsString('ABC Garments has no ledger yet', $entry['unmapped'][0]['label']);
    }
}

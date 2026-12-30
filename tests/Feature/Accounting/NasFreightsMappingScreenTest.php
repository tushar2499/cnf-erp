<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\User;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\NasFreights;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The NAS Freights tab of the Transaction Mapping page has a tab per business, and so has the ledger list
 * (context/plans/128).
 */
class NasFreightsMappingScreenTest extends AccountingTestCase
{
    private const SECRET = '$2y$10$thisIsTheHashedPortalPasswordAndMustNeverLeave';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class, NasFreights\CustomerBillSource::class]));
        NasFreightsBranch::withoutEvents(fn () => NasFreightsBranch::create(['name' => 'Head Office']));
    }

    private function page(?User $user = null): string
    {
        return $this->actingAs($user ?? $this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();
    }

    /** The HTML of one company's tab. */
    private function companyTab(string $html, string $slug): string
    {
        return explode('id="tab-', explode('id="mappingModal"', explode('id="tab-'.$slug.'"', $html)[1])[0])[0];
    }

    /** The HTML of one business inside the NAS Freights tab. */
    private function businessTab(string $html, string $business): string
    {
        return explode('id="business-nas-freights-', explode('id="business-nas-freights-'.$business.'"', $this->companyTab($html, 'nas-freights'))[1])[0];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function ledgerRows(array $query, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.index', $query + ['company' => 'nas-freights', 'role' => 'receivable', 'draw' => 1, 'start' => 0, 'length' => 25]));
    }

    private function fullCustomer(): NasFreightsCustomer
    {
        return $this->freightsCustomer('ABC Garments', 'import', [
            'customer_id'   => 'CUS-000001', 'id_prefix' => 'CUS-', 'branch_id' => 1, 'owner_name' => 'A. Karim', 'phone' => '029999999',
            'address'       => 'House 5, <b>Road</b> 3', 'city' => 'Dhaka', 'identity_type' => 'BIN', 'tin_bin_nid' => '1234567890',
            'pay_type'      => 'Credit', 'credit_limit' => 250000, 'limit_days' => 30, 'portal_password' => self::SECRET,
        ]);
    }

    public function test_every_business_has_a_tab_with_the_same_three_cards(): void
    {
        $html = $this->page();
        $tab = $this->companyTab($html, 'nas-freights');

        foreach (['transport' => 'Transport', 'import' => 'Import', 'export' => 'Export'] as $business => $label) {
            $this->assertMatchesRegularExpression('/<button[^>]*data-tab-key="nas-freights-'.$business.'"[^>]*role="tab"[^>]*>\s*<i[^>]*><\/i>'.$label.'\s*<\/button>/', $tab);

            $pane = $this->businessTab($html, $business);
            foreach (['Customer ledger heads', 'Branch parking ledger head', 'Company ledger heads'] as $card) {
                $this->assertSame(1, substr_count($pane, $card), "{$label}: {$card}");
            }
            $this->assertSame(3, substr_count($pane, 'data-company="nas-freights" data-business="'.$business.'"'));
            $this->assertStringContainsString("One of each for the {$label} business", $pane);
        }

        $this->assertSame(1, substr_count($tab, 'aria-selected="true"'));
    }

    /** A label points at its field by id, so an id used in two tabs would open the wrong one. */
    public function test_no_element_id_is_used_twice_on_the_page(): void
    {
        preg_match_all('/\sid="([^"]+)"/', $this->page(), $matches);

        $this->assertSame([], array_values(array_diff_assoc($matches[1], array_unique($matches[1]))));
    }

    public function test_each_tab_shows_its_own_heads_and_counts(): void
    {
        $this->freightsCustomerWithoutLedger('One', 'import');
        $this->freightsCustomerWithoutLedger('Two', 'import');
        $three = $this->freightsCustomerWithoutLedger('Three', 'export');
        $this->freightsHeads('import');
        $this->freightsCustomer('Four', 'import');
        // Linked by the migration before the Export group was saved, so the ledger list has nothing to show yet.
        AccPartyLedger::create([
            'company_id' => $this->freights->id, 'party_type' => 'customer', 'business_type' => 'export', 'party_id' => $three->id,
            'role'       => 'receivable', 'account_id' => $this->oldChartLedger('0102040090', 'Three_Export')->id,
        ]);

        $html = $this->page();
        $import = $this->businessTab($html, 'import');
        $export = $this->businessTab($html, 'export');

        $this->assertStringContainsString('3 customers', $import);
        $this->assertStringContainsString('4 ledgers missing', $import);
        $this->assertStringContainsString('data-missing="4"', $import);
        $this->assertStringContainsString('/admin/accounting/party-ledgers?company=nas-freights&amp;business=import&amp;role=receivable', $import);

        $this->assertMatchesRegularExpression('/\b1 customer\s/', $export);
        $this->assertStringNotContainsString('Apply to customers', $export);
        $this->assertStringNotContainsString('View ledgers', $export);
        $this->assertStringContainsString('0 customers', $this->businessTab($html, 'transport'));
    }

    /** Only Chevron posts from its bill, receipt and expense lists, so only its cards may say so. */
    public function test_the_chevron_tab_is_unchanged_and_the_nas_freights_cards_do_not_speak_of_list_posting(): void
    {
        $html = $this->page();
        $chevron = $this->companyTab($html, 'chevron-lines');
        $freights = $this->companyTab($html, 'nas-freights');

        foreach (['posted from the expense list', 'posted from the receipt list', 'bill list debits', 'Credited by an Advance money receipt'] as $text) {
            $this->assertStringContainsString($text, preg_replace('/\s+/', ' ', $chevron));
            $this->assertStringNotContainsString($text, preg_replace('/\s+/', ' ', $freights));
        }
        $this->assertStringContainsString('One of each for the whole company', $chevron);
        $this->assertStringContainsString('id="party-group-customer-chevron-lines-receivable"', $chevron);
        $this->assertStringNotContainsString('business-tabs', $chevron);
        $this->assertSame(3, substr_count($chevron, 'data-company="chevron-lines" data-business=""'));
    }

    /** The groups the company ledgers of a business are created under, as the real chart has them. */
    private function jobCostGroups(): void
    {
        foreach ([['010210', 'Job In Work in Process', '0102', 3], ['0501', 'Direct Expenses', '05', 2], ['050101', 'Cost Of Service', '0501', 3]] as [$code, $name, $parent, $level]) {
            $group = AccAccount::where('code', $parent)->firstOrFail();
            AccAccount::create(['parent_id' => $group->id, 'code' => $code, 'name' => $name, 'level' => $level, 'type' => $group->type, 'nature' => 'dr', 'is_group' => true]);
        }
    }

    /**
     * What each head of a company ledger card has in its Ledger field.
     *
     * @return array<string, array{group: string, value: string, text: string}> keyed by role
     */
    private function ledgerFields(string $pane): array
    {
        $fields = [];
        foreach (array_slice(explode('h-100 job-cost-role"', $pane), 1) as $block) {
            preg_match('/data-role="(\w+)"/', $block, $role);
            preg_match('/data-group="(\d*)"/', $block, $group);
            preg_match('/<option value="(new|\d+)" selected>([^<]*)<\/option>/', $block, $option);
            $fields[$role[1]] = ['group' => $group[1], 'value' => $option[1] ?? '', 'text' => html_entity_decode($option[2] ?? '')];
        }

        return $fields;
    }

    /** As on the Chevron card: one filled Ledger field per head, whether the chart has the ledger or not. */
    public function test_every_head_of_a_company_ledger_card_has_its_ledger_field_filled(): void
    {
        $this->jobCostGroups();
        $coss = $this->oldChartLedger('0501010018', 'Cost of Service Receiptable (COSS)_Import');
        $this->oldChartLedger('0501010019', 'Cost of Service Non_Receiptable (COSS)_Import');
        $this->oldChartLedger('0401010006', 'Sales A/c_Import');

        $html = $this->page();
        $transport = $this->ledgerFields($this->businessTab($html, 'transport'));
        $import = $this->ledgerFields($this->businessTab($html, 'import'));

        $this->assertSame([
            'wip'                  => '0102100001 – Job In Work in Process_Transport',
            'coss_receiptable'     => '0501010020 – Cost of Service Receiptable (COSS)_Transport',
            'coss_non_receiptable' => '0501010021 – Cost of Service Non_Receiptable (COSS)_Transport',
            'sales'                => '0401010007 – Sales A/c_Transport',
            'vat_payable'          => '0201070002 – Vat Payable Acc_Transport',
        ], array_map(fn (array $field) => $field['text'], $transport));
        $this->assertSame(array_fill(0, 5, 'new'), array_values(array_map(fn (array $field) => $field['value'], $transport)));

        $this->assertSame([(string) $coss->id, '0501010018 – Cost of Service Receiptable (COSS)_Import'], [$import['coss_receiptable']['value'], $import['coss_receiptable']['text']]);
        $this->assertSame(['new', '0102100001 – Job In Work in Process_Import'], [$import['wip']['value'], $import['wip']['text']]);
        $this->assertSame(['new', '0201070002 – Vat Payable Acc_Import'], [$import['vat_payable']['value'], $import['vat_payable']['text']]);

        $this->assertStringNotContainsString('job-cost-group', $this->companyTab($html, 'nas-freights'));
    }

    public function test_saving_creates_exactly_the_ledgers_the_card_showed(): void
    {
        $this->jobCostGroups();
        $shown = $this->ledgerFields($this->businessTab($this->page(), 'transport'));

        // What the page posts: no ledger for the suggested one, and the head's standard group.
        $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.party-heads.save'), [
            'company' => 'nas-freights', 'business' => 'transport', 'party_type' => 'job_cost',
            'heads'   => array_map(fn (array $field) => ['account_id' => '', 'group_account_id' => $field['group']], $shown),
        ])->assertOk()->assertJsonPath('message', 'Company ledger heads saved. 5 new ledgers created.');

        $this->assertEquals(
            array_map(fn (array $field) => $field['text'], $shown),
            AccPartyLedger::with('account')->where(['party_type' => 'job_cost', 'business_type' => 'transport'])->get()
                ->mapWithKeys(fn (AccPartyLedger $link) => [$link->role => "{$link->account->code} – {$link->account->name}"])->all(),
        );

        $html = $this->page();
        $this->assertNotContains('new', array_column($this->ledgerFields($this->businessTab($html, 'transport')), 'value'));
        // The next business is offered the codes that are free now.
        $this->assertSame('0102100002 – Job In Work in Process_Import', $this->ledgerFields($this->businessTab($html, 'import'))['wip']['text']);
    }

    public function test_a_read_only_user_sees_the_tabs_without_a_save_button(): void
    {
        $tab = $this->companyTab($this->page($this->userWith(['admin.accounting.mapping.list'])), 'nas-freights');

        $this->assertStringContainsString('data-tab-key="nas-freights-export"', $tab);
        $this->assertStringNotContainsString('Save heads', $tab);
    }

    public function test_the_ledger_list_shows_one_business_at_a_time(): void
    {
        $this->freightsCustomer('ABC Garments', 'import', ['customer_id' => 'CUS-000001']);
        $this->freightsCustomer('Delta Foods', 'export', ['customer_id' => 'CUS-000002']);

        $import = $this->ledgerRows(['business' => 'import'])->assertOk()->assertJsonPath('recordsTotal', 1)->json('data');
        $export = $this->ledgerRows(['business' => 'export', 'role' => 'advance'])->assertOk()->assertJsonPath('recordsTotal', 1)->json('data');

        $this->assertSame(['ABC Garments_Import', 'CUS-000001'], [$import[0]['name'], $import[0]['customer_ref']]);
        $this->assertSame(['Delta Foods_Export', 'CUS-000002'], [$export[0]['name'], $export[0]['customer_ref']]);
        $this->ledgerRows(['business' => 'transport'])->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->ledgerRows(['business' => 'air'])->assertStatus(422)->assertJsonValidationErrors(['business']);
        $this->ledgerRows(['company' => 'chevron-lines', 'business' => 'import'])->assertStatus(422)->assertJsonValidationErrors(['business']);
    }

    public function test_the_ledger_page_switches_business_and_leads_back_to_its_tab(): void
    {
        $this->freightsCustomer('ABC Garments', 'import');
        $url = fn (array $query) => e(route('admin.accounting.party-ledgers.index', ['company' => 'nas-freights'] + $query));

        $html = $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['company' => 'nas-freights', 'business' => 'import', 'role' => 'advance']))
            ->assertOk()
            ->assertSee('NAS Freights – Import')
            ->assertSee(route('admin.accounting.mappings.index').'#nas-freights-import', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/aria-current="page"\s+href="'.preg_quote($url(['business' => 'import', 'role' => 'advance']), '/').'">Import<\/a>/', $html);
        $this->assertStringContainsString('href="'.$url(['business' => 'export', 'role' => 'advance']).'">Export</a>', $html);
        $this->assertStringContainsString('href="'.$url(['business' => 'import', 'role' => 'receivable']).'"', $html);
        $this->assertStringContainsString("d.business = 'import'", $html);
    }

    public function test_the_ledger_page_opens_on_the_first_business(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['company' => 'nas-freights']))
            ->assertOk()
            ->assertSee('NAS Freights – Transport')
            ->assertSee('is not set yet')
            ->assertSee(route('admin.accounting.mappings.index').'#nas-freights-transport', false);
    }

    public function test_the_chevron_ledger_page_has_no_business_pills(): void
    {
        $this->partyHeads();

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines']))
            ->assertOk()
            ->assertDontSee('Chevron Lines business')
            ->assertDontSee('business=', false)
            ->assertSee(route('admin.accounting.mappings.index').'#chevron-lines', false);
    }

    public function test_the_customer_panel_shows_the_profile_and_the_ledgers_of_every_business(): void
    {
        $customer = $this->fullCustomer();
        $this->freightsHeads('export');
        DB::table('acc_party_ledgers')->insert([
            'company_id'    => $this->freights->id, 'party_type' => 'customer', 'party_id' => $customer->id, 'role' => 'receivable',
            'business_type' => 'export', 'account_id' => $this->oldChartLedger('0102040900', 'ABC Garments_Export')->id,
        ]);

        $response = $this->actingAs($this->userWith(['admin.accounting.mapping.list', 'freight.customer.list']))
            ->getJson(route('admin.accounting.party-ledgers.customer', AccPartyLedger::where('party_id', $customer->id)->firstOrFail()))
            ->assertOk()
            ->assertJsonPath('missing', false)
            ->assertJsonPath('customer.name', 'ABC Garments')
            ->assertJsonPath('customer.reference', 'CUS-000001');

        $sections = collect($response->json('customer.sections'))->mapWithKeys(
            fn ($section) => [$section['title'] => collect($section['rows'])->pluck('value', 'label')->all()]
        );
        $this->assertSame(['Contact', 'Address', 'Tax and identity', 'Credit and payment'], $sections->keys()->all());
        $this->assertSame('A. Karim', $sections['Contact']['Owner']);
        $this->assertSame('1234567890', $sections['Tax and identity']['BIN']);
        $this->assertSame(['Import', 'Head Office', '250,000.00'], [
            $sections['Credit and payment']['Business type'], $sections['Credit and payment']['Branch'], $sections['Credit and payment']['Credit limit'],
        ]);
        $this->assertSame(
            ['Accounts Receivable – Import', 'Advance Receipts Against Sales – Import', 'Accounts Receivable – Export'],
            array_column($response->json('ledgers'), 'role'),
        );
        foreach ([self::SECRET, 'portal_password', 'id_prefix'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $response->getContent());
        }
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function permissionsThatAreNotEnough(): array
    {
        return [
            'mapping only'                      => [['admin.accounting.mapping.list']],
            'the customers of another company'  => [['admin.accounting.mapping.list', 'cnf.customer.list']],
            'the customers without the mapping' => [['freight.customer.list']],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    #[DataProvider('permissionsThatAreNotEnough')]
    public function test_the_customer_panel_needs_the_nas_freights_customers_permission(array $permissions): void
    {
        $customer = $this->fullCustomer();

        $this->actingAs($this->userWith($permissions))
            ->getJson(route('admin.accounting.party-ledgers.customer', AccPartyLedger::where('party_id', $customer->id)->firstOrFail()))
            ->assertForbidden();
    }

    public function test_the_view_button_follows_the_permission_of_the_company_on_the_list(): void
    {
        $this->fullCustomer();
        $freight = $this->userWith(['admin.accounting.mapping.list', 'freight.customer.list']);
        $chevron = $this->userWith(['admin.accounting.mapping.list', 'cnf.customer.list']);

        $this->assertStringContainsString('btn-customer-view', $this->ledgerRows(['business' => 'import'], $freight)->assertOk()->json('data.0.action'));
        $this->assertSame('', $this->ledgerRows(['business' => 'import'], $chevron)->assertOk()->json('data.0.action'));
    }
}

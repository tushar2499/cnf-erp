<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Company;

/**
 * The Common Setup tab: the fund ledger groups are saved once for all three companies (context/plans/071).
 */
class CommonFundSetupTest extends AccountingTestCase
{
    /** @var array<string, AccFund> company slug => its bank fund, saved without a ledger */
    private array $funds = [];

    protected function setUp(): void
    {
        parent::setUp();

        Company::create(['name' => 'NAS Trading', 'slug' => 'nas-trading', 'type' => 'trading']);
        foreach (['chevron-lines', 'nas-freights', 'nas-trading'] as $slug) {
            $this->funds[$slug] = AccFund::withoutEvents(fn () => AccFund::factory()->forSlug($slug)->create());
        }
        $this->actingAs($this->superUser());
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function save(string $cash = '010201', string $bank = '010202')
    {
        return $this->postJson(route('admin.accounting.mappings.party-heads.save'), [
            'party_type' => 'fund',
            'heads'      => ['cash' => ['group_account_id' => $this->groupId($cash)], 'bank' => ['group_account_id' => $this->groupId($bank)]],
        ]);
    }

    /**
     * @return array<int, string> fund id => ledger code
     */
    private function ledgerCodes(): array
    {
        return AccPartyLedger::with('account')->where('party_type', 'fund')->orderBy('party_id')->get()
            ->mapWithKeys(fn (AccPartyLedger $link) => [$link->party_id => $link->account->code])->all();
    }

    public function test_one_save_sets_the_same_groups_for_all_companies_and_gives_every_fund_its_ledger(): void
    {
        $this->save()->assertOk()->assertJsonPath('message', 'Fund ledger heads saved. 3 ledgers created for existing accounts.');

        foreach ($this->funds as $slug => $fund) {
            $heads = AccPartyControlHead::where('company_id', $fund->company_id)->where('party_type', 'fund')->pluck('group_account_id', 'role')->all();
            $this->assertEquals(['cash' => $this->groupId('010201'), 'bank' => $this->groupId('010202')], $heads, $slug);

            $link = AccPartyLedger::with('account')->where(['party_type' => 'fund', 'party_id' => $fund->id])->sole();
            $this->assertSame($fund->company_id, $link->company_id, $slug);
            $this->assertSame($this->groupId('010202'), $link->account->parent_id, $slug);
        }
    }

    public function test_saving_the_same_groups_again_keeps_every_ledger_code(): void
    {
        $this->save()->assertOk();
        $codes = $this->ledgerCodes();

        $this->save()->assertOk();

        $this->assertSame($codes, $this->ledgerCodes());
    }

    public function test_entries_of_one_company_lock_the_group_for_all_and_nothing_is_changed(): void
    {
        $this->save()->assertOk();
        $codes = $this->ledgerCodes();
        $this->voucherEntryOn(AccPartyLedger::where(['party_type' => 'fund', 'party_id' => $this->funds['nas-trading']->id])->sole()->account_id);

        $this->save(bank: '010204')->assertStatus(422)->assertJsonValidationErrors(['heads.bank.group_account_id']);

        $this->assertSame(0, AccPartyControlHead::where('group_account_id', $this->groupId('010204'))->count());
        $this->assertSame($codes, $this->ledgerCodes());
    }

    public function test_the_fund_cards_are_on_the_common_setup_tab_only(): void
    {
        $html = $this->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();
        $tabs = preg_split('/id="tab-/', explode('id="mappingModal"', $html)[0]);

        $common = collect($tabs)->first(fn (string $tab) => str_starts_with($tab, 'common"'));
        $this->assertStringContainsString('data-party-type="fund"', $common);
        $this->assertStringContainsString('data-party-type="fund_contra"', $common);

        foreach (array_keys($this->funds) as $slug) {
            $tab = collect($tabs)->first(fn (string $tab) => str_starts_with($tab, $slug.'"'));
            $this->assertStringNotContainsString('data-party-type="fund', (string) $tab, $slug);
        }
    }

    public function test_the_fund_ledger_list_shows_all_companies_or_one(): void
    {
        $this->save()->assertOk();
        $list = fn (array $query = []) => $this->getJson(
            route('admin.accounting.fund-ledgers.index', $query + ['role' => 'bank']),
            ['X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk()->json('data');

        $this->assertEqualsCanonicalizing(['Chevron Lines', 'NAS Freights', 'NAS Trading'], array_column($list(), 'company'));
        $this->assertSame(['NAS Trading'], array_column($list(['company' => 'nas-trading']), 'company'));
    }
}

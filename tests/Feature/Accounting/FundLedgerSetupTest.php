<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\User;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;

class FundLedgerSetupTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'company'    => 'chevron-lines',
            'party_type' => 'fund',
            'heads'      => [
                'cash' => ['group_account_id' => $this->groupId('010201')],
                'bank' => ['group_account_id' => $this->groupId('010202')],
            ],
        ], $overrides);
    }

    private function readOnlyUser(): User
    {
        return $this->userWith(['admin.accounting.mapping.list']);
    }

    private function noPermissionUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();

        return $user;
    }

    public function test_fund_heads_are_saved_and_new_accounts_then_get_their_ledgers(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk()
            ->assertJsonPath('message', 'Fund ledger heads saved.');

        $heads = AccPartyControlHead::where('party_type', 'fund')->orderBy('id')->get();
        foreach ([$this->chevron(), $this->freights] as $company) {
            $own = $heads->where('company_id', $company->id)->values();
            $this->assertSame(['cash', 'bank'], $own->pluck('role')->all());
            $this->assertSame([$this->groupId('010201'), $this->groupId('010202')], $own->pluck('group_account_id')->all());
            $this->assertSame([1, 1], $own->pluck('next_serial')->all());
        }

        $this->chevronFund('Cash', 'Petty Cash');
        $this->chevronFund('Bank', 'Main');

        $this->assertSame(['0102010002', '0102020002'], AccAccount::whereIn('code', ['0102010002', '0102020002'])->orderBy('code')->pluck('code')->all());
    }

    public function test_saving_the_groups_creates_the_ledgers_of_existing_accounts(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Cash', 'Petty Cash');
        $this->chevronFundWithoutLedger('Others', 'Misc');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk()
            ->assertJsonPath('message', 'Fund ledger heads saved. 2 ledgers created for existing accounts.');

        $this->assertSame(2, AccPartyLedger::where('party_type', 'fund')->count());

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk()
            ->assertJsonPath('message', 'Fund ledger heads saved.');
        $this->assertSame(2, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_saving_the_groups_says_one_ledger_in_the_singular(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk()
            ->assertJsonPath('message', 'Fund ledger heads saved. 1 ledger created for existing accounts.');
    }

    public function test_saving_fund_heads_leaves_customer_heads_alone(): void
    {
        $this->partyHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk();

        $this->assertSame(2, AccPartyControlHead::where('party_type', 'customer')->count());
        $this->assertSame(4, AccPartyControlHead::where('party_type', 'fund')->count(), 'Cash and Bank, for both companies.');
    }

    public function test_fund_groups_of_the_wrong_type_or_level_are_rejected(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['cash' => ['group_account_id' => $this->groupId('020106')], 'bank' => ['group_account_id' => $this->groupId('0102')]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.cash.group_account_id', 'heads.bank.group_account_id']);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_cash_and_bank_cannot_share_one_group(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['bank' => ['group_account_id' => $this->groupId('010201')]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.bank.group_account_id']);
    }

    public function test_a_customer_group_can_also_be_used_for_funds(): void
    {
        $this->partyHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['cash' => ['group_account_id' => $this->groupId('010204')]],
            ]))
            ->assertOk();

        $this->assertSame(3, AccPartyControlHead::where('group_account_id', $this->groupId('010204'))->count(), 'The customer head and one Cash head per company.');
    }

    public function test_the_serial_cannot_be_set_from_the_request(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['cash' => ['next_serial' => 500], 'bank' => ['next_serial' => 25]],
            ]))
            ->assertOk();

        $this->assertSame([1, 1, 1, 1], AccPartyControlHead::orderBy('id')->pluck('next_serial')->all());
    }

    public function test_a_group_is_locked_once_a_fund_ledger_has_entries(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Main');

        $this->voucherEntryOn($this->ledgerIdOf('fund', 'bank'));

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['bank' => ['group_account_id' => $this->groupId('010204')]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.bank.group_account_id']);

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk();
    }

    public function test_a_saved_group_can_be_changed_before_any_entry_exists(): void
    {
        $this->fundHeads();
        $this->chevronFund('Cash', 'Petty Cash');
        $ledger = $this->ledgerIdOf('fund', 'cash');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['cash' => ['group_account_id' => $this->groupId('010204')]],
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Fund ledger heads saved. 1 ledger moved to the new group.');

        $this->assertSame($this->groupId('010204'), AccPartyControlHead::where('role', 'cash')->value('group_account_id'));
        $this->assertSame($this->groupId('010204'), (int) AccAccount::findOrFail($ledger)->parent_id);
    }

    public function test_the_page_locks_used_groups_and_hides_the_save_button(): void
    {
        $this->partyHeads();
        $this->fundHeads();

        $this->chevronFund('Cash', 'Petty Cash');
        $this->chevronFund('Bank', 'Main');
        $this->voucherEntryOn($this->ledgerIdOf('fund', 'cash'));
        $this->voucherEntryOn($this->ledgerIdOf('fund', 'bank'));

        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select id="party-group-fund-common-cash"[^>]*\sdisabled/', $html);
        $this->assertMatchesRegularExpression('/<select id="party-group-fund-common-bank"[^>]*\sdisabled/', $html);
        $this->assertSame(2, substr_count($html, 'data-party-lock'));
        $this->assertSame(4, substr_count($html, 'Save heads'), 'the customer card (locks once ledgers exist), the unsaved contra and branch cards and the job cost card keep their button');
    }

    public function test_a_group_that_is_not_saved_yet_stays_editable_and_keeps_the_button(): void
    {
        $this->actingAs($this->superUser());
        $this->chevronFund('Cash', 'Petty Cash');

        $this->voucherEntryOn($this->ledgerIdOf('fund', 'cash'));

        $html = $this->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select id="party-group-fund-common-cash"[^>]*\sdisabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/<select id="party-group-fund-common-bank"[^>]*\sdisabled/', $html);
        $this->assertSame(1, substr_count($html, 'data-party-lock'));
        $this->assertStringContainsString('Suggested, not saved yet', $html);
    }

    public function test_a_read_only_user_never_sees_the_save_button(): void
    {
        $this->actingAs($this->readOnlyUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertDontSee('Save heads');
    }

    public function test_an_unknown_party_type_or_company_is_rejected_and_edit_permission_is_needed(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload(['party_type' => 'supplier']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['party_type']);

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload(['company' => 'nas-freights', 'party_type' => 'customer']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company']);

        $this->actingAs($this->noPermissionUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertForbidden();
    }

    public function test_the_page_shows_the_fund_card_with_suggested_groups_before_anything_is_saved(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Fund ledger heads')
            ->assertSee('Customer ledger heads')
            ->assertSee('Suggested, not saved yet')
            ->assertSee('010201 – Cash at Office', false)
            ->assertSee('010202 – Cash At Bank', false)
            ->assertSee('Mobile Banking and Others are not posted')
            ->assertSee('data-party-type="fund"', false)
            ->assertDontSee('Accounts and their ledgers')
            ->assertDontSee('Start serial')
            ->assertDontSee('party-serial"', false);
    }

    public function test_the_page_counts_the_accounts_but_does_not_list_them(): void
    {
        $this->partyHeads();
        $this->chevronFundWithoutLedger('Bank', 'Without Ledger');
        $this->fundHeads();
        $this->chevronFund('Cash', 'Petty Cash');
        $this->chevronFund('Mobile Banking', 'bKash Wallet');
        // The company card suggests the chart's Sales and VAT ledgers until saved; this test is about the fund card.
        $this->acc['sales']->delete();
        $this->acc['vat']->delete();

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertDontSee('Suggested, not saved yet')
            ->assertSee('2 cash and bank accounts')
            ->assertSee('1 ledger missing')
            ->assertDontSee('Accounts and their ledgers')
            ->assertDontSee('Set the group first')
            ->assertDontSee('Ledger ready')
            ->assertDontSee('Use a ledger');
    }

    public function test_the_page_says_when_every_account_has_its_ledger(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Main');
        $this->chevronFund('Cash', 'Petty Cash');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('0 ledgers missing');
    }

    public function test_a_user_who_cannot_edit_sees_the_card_but_no_save_button(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Main');

        $this->actingAs($this->readOnlyUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Fund ledger heads')
            ->assertDontSee('Save heads');
    }

    public function test_the_ledger_options_list_only_free_ledgers_under_the_accounts_group(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $second = $this->chevronFundWithoutLedger('Bank', 'Second');
        $this->fundHeads();

        $results = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.mappings.fund-ledgers.options', ['fund_id' => $second->id]))
            ->assertOk()
            ->json('results');

        $this->assertSame([['id' => $this->acc['bank']->id, 'text' => '0102020001 – MBL Tejgaon']], $results);

        $this->getJson(route('admin.accounting.mappings.fund-ledgers.options', ['fund_id' => $second->id, 'q' => 'zzz']))
            ->assertOk()->assertJsonPath('results', []);
    }

    public function test_an_existing_ledger_can_be_used_for_an_account(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->fundHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->acc['bank']->id])
            ->assertOk()
            ->assertJsonPath('message', 'Ledger 0102020001 is now the ledger of Main.');

        $this->assertSame($this->acc['bank']->id, AccPartyLedger::where(['party_type' => 'fund', 'party_id' => $fund->id])->value('account_id'));
    }

    public function test_without_a_chosen_ledger_a_new_one_is_created(): void
    {
        $fund = $this->chevronFundWithoutLedger('Cash', 'Petty Cash');
        $this->fundHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => null])
            ->assertOk()
            ->assertJsonPath('message', 'Ledger 0102010002 is now the ledger of Petty Cash.');
    }

    public function test_a_ledger_of_another_group_or_a_group_account_is_refused(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->fundHeads();
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->acc['cash']->id])
            ->assertStatus(422)->assertJsonValidationErrors(['account_id']);
        $this->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->groupId('010202')])
            ->assertStatus(422)->assertJsonValidationErrors(['account_id']);

        $this->assertSame(0, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_an_account_without_a_ledger_type_or_group_is_refused(): void
    {
        $other = $this->chevronFundWithoutLedger('Others', 'Misc');
        $bank = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.fund-ledgers.save', $bank), [])
            ->assertStatus(422)->assertJsonValidationErrors(['account_id']);

        $this->fundHeads();
        $this->postJson(route('admin.accounting.mappings.fund-ledgers.save', $other), [])
            ->assertStatus(422)->assertJsonValidationErrors(['account_id']);
    }

    public function test_linking_and_listing_need_the_edit_permission(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->fundHeads();

        $this->actingAs($this->noPermissionUser())
            ->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->acc['bank']->id])
            ->assertForbidden();
        $this->getJson(route('admin.accounting.mappings.fund-ledgers.options', ['fund_id' => $fund->id]))->assertForbidden();

        $this->actingAs($this->readOnlyUser())
            ->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->acc['bank']->id])
            ->assertForbidden();
    }
}

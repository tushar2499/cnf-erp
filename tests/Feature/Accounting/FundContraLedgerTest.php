<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronAccount;
use App\Services\Accounting\MappingResolver;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceEntry;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every Cash and Bank account also gets a ledger under Contra Assets (06 > 0601 > 060101).
 */
class FundContraLedgerTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->chevronAccountsTable();
        $this->contraMigration()->up();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
    }

    private function contraMigration(): Migration
    {
        return require database_path('migrations/2026_11_25_120629_add_contra_asset_groups_to_acc_accounts.php');
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function ledgerOf(ChevronAccount $fund, string $partyType = 'fund_contra'): ?AccAccount
    {
        return AccPartyLedger::with('account')->where(['party_type' => $partyType, 'party_id' => $fund->id])->first()?->account;
    }

    private function postTo(AccAccount $ledger): void
    {
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
    }

    private function service(): PartyLedgerService
    {
        return app(PartyLedgerService::class);
    }

    private function contraHeadPayload(string $code = '060101'): array
    {
        return ['company' => 'chevron-lines', 'party_type' => 'fund_contra', 'heads' => ['contra' => ['group_account_id' => $this->groupId($code)]]];
    }

    /** Delete an account behind the database's back, which leaves its party ledger link pointing at nothing. */
    private function breakLedger(AccAccount $ledger): void
    {
        Schema::withoutForeignKeyConstraints(fn () => DB::table('acc_accounts')->where('id', $ledger->id)->delete());
    }

    private function brokenLinkMigration(): Migration
    {
        return require database_path('migrations/2026_11_30_141637_remove_broken_acc_party_ledger_links.php');
    }

    public function test_the_mapping_page_opens_when_a_ledger_link_has_no_account(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        $this->breakLedger($this->ledgerOf($fund));

        $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk();
    }

    public function test_a_removed_broken_link_lets_the_ledger_be_created_again(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        $kept = $this->ledgerOf($fund, 'fund');
        $this->breakLedger($this->ledgerOf($fund));

        $this->brokenLinkMigration()->up();
        $this->brokenLinkMigration()->up();

        $this->assertNull(AccPartyLedger::where(['party_type' => 'fund_contra', 'party_id' => $fund->id])->first());
        $this->assertSame($kept->id, $this->ledgerOf($fund, 'fund')->id);
        $this->assertSame(1, $this->service()->createMissingFundLedgers($this->chevron(), 'fund_contra'));
        $this->assertNotNull($this->ledgerOf($fund));
    }

    public function test_a_broken_link_with_voucher_entries_is_kept(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        $ledger = $this->ledgerOf($fund);
        $this->postTo($ledger);
        $this->breakLedger($ledger);

        $this->brokenLinkMigration()->up();

        $this->assertSame($ledger->id, AccPartyLedger::where(['party_type' => 'fund_contra', 'party_id' => $fund->id])->value('account_id'));
    }

    public function test_the_migration_adds_the_three_contra_groups_once(): void
    {
        $this->contraMigration()->up();

        $groups = AccAccount::where('code', 'like', '06%')->orderBy('code')->get();

        $this->assertSame(['06', '0601', '060101'], $groups->pluck('code')->all());
        $this->assertSame(['Asset', 'Contra Assets', 'Contra Assets'], $groups->pluck('name')->all());
        $this->assertSame([1, 2, 3], $groups->pluck('level')->all());
        $this->assertSame(['asset', 'asset', 'asset'], $groups->pluck('type')->all());
        $this->assertSame([true, true, true], $groups->pluck('is_group')->all());
        $this->assertSame([null, $groups[0]->id, $groups[1]->id], $groups->pluck('parent_id')->all());
    }

    public function test_the_migration_rolls_back_only_empty_groups(): void
    {
        $this->chevronFund('Bank', 'Main');
        $this->contraMigration()->down();
        $this->assertSame(3, AccAccount::where('code', 'like', '06%')->where('is_group', true)->count());

        AccPartyLedger::where('party_type', 'fund_contra')->delete();
        AccPartyControlHead::where('party_type', 'fund_contra')->delete();
        AccAccount::where('code', '0601010001')->delete();
        $this->contraMigration()->down();

        $this->assertSame(0, AccAccount::where('code', 'like', '06%')->count());
    }

    public function test_a_new_bank_account_gets_its_own_ledger_and_a_contra_ledger(): void
    {
        $fund = $this->chevronFund('Bank', 'Main', ['account_no' => 'A-1', 'bank_name' => 'MBL']);

        $own = $this->ledgerOf($fund, 'fund');
        $contra = $this->ledgerOf($fund);

        $this->assertSame('0102020002', $own->code);
        $this->assertSame('0601010001', $contra->code);
        $this->assertSame($this->groupId('060101'), $contra->parent_id);
        $this->assertSame($own->name, $contra->name);
        $this->assertSame(['asset', 'dr'], [$contra->type, $contra->nature]);
        $this->assertNull($contra->party_type);
        $this->assertFalse($contra->is_cash_bank, 'a contra ledger must not appear twice in the cash and bank books');
        $this->assertTrue($own->is_cash_bank);
        $this->assertSame($this->groupId('060101'), AccPartyControlHead::where(['party_type' => 'fund_contra', 'role' => 'contra'])->value('group_account_id'));
    }

    public function test_cash_and_bank_accounts_share_the_contra_group_and_its_serial(): void
    {
        $bank = $this->chevronFund('Bank', 'Main');
        $cash = $this->chevronFund('Cash', 'Petty');

        $this->assertSame(['0601010001', '0601010002'], [$this->ledgerOf($bank)->code, $this->ledgerOf($cash)->code]);
        $this->assertSame(1, AccPartyControlHead::where('party_type', 'fund_contra')->count());
    }

    public function test_mobile_banking_and_other_accounts_get_no_contra_ledger(): void
    {
        $this->chevronFund('Mobile Banking', 'bKash');
        $this->chevronFund('Others', 'Misc');

        $this->assertSame(0, AccPartyLedger::count());
        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_without_the_contra_groups_the_account_still_gets_its_own_ledger(): void
    {
        $this->contraMigration()->down();

        $fund = $this->chevronFund('Bank', 'Main');

        $this->assertNotNull($this->ledgerOf($fund, 'fund'));
        $this->assertNull($this->ledgerOf($fund));
    }

    public function test_a_rename_follows_both_ledgers(): void
    {
        $fund = $this->chevronFund('Cash', 'Petty');

        $fund->update(['account_name' => 'Petty Cash CTG']);

        $this->assertSame(['Petty Cash CTG', 'Petty Cash CTG'], [$this->ledgerOf($fund, 'fund')->name, $this->ledgerOf($fund)->name]);
    }

    public function test_changing_between_bank_and_cash_keeps_the_contra_ledger(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        $contraId = $this->ledgerOf($fund)->id;

        $fund->update(['account_type' => 'Cash']);

        $this->assertSame('0102010002', $this->ledgerOf($fund, 'fund')->code);
        $this->assertSame($contraId, $this->ledgerOf($fund)->id);
    }

    public function test_changing_to_a_type_without_a_ledger_removes_both_unused_ledgers(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');

        $fund->update(['account_type' => 'Mobile Banking']);

        $this->assertSame(0, AccPartyLedger::count());
        $this->assertNull(AccAccount::where('code', '0601010001')->first());
    }

    public function test_entries_on_the_contra_ledger_block_only_a_change_that_removes_it(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        $this->postTo($this->ledgerOf($fund));

        $this->assertNotNull($this->service()->fundTypeChangeBlocker($this->chevron(), $fund, 'Others'));
        $this->assertNull($this->service()->fundTypeChangeBlocker($this->chevron(), $fund, 'Cash'));
    }

    public function test_deleting_an_account_removes_or_deactivates_both_ledgers(): void
    {
        $unused = $this->chevronFund('Cash', 'Petty');
        $used = $this->chevronFund('Bank', 'Main');
        $usedContra = $this->ledgerOf($used);
        $this->postTo($usedContra);

        $unused->delete();
        $used->delete();

        $this->assertNull(AccAccount::where('code', '0601010001')->first());
        $this->assertFalse($usedContra->fresh()->is_active);
    }

    public function test_per_fund_auto_posts_to_the_accounts_own_ledger_not_the_contra_one(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');
        AccTransactionMapping::create(['source_type' => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '',
            'debit_account_id'                       => $this->groupId('010202'), 'credit_account_id' => $this->acc['ar']->id]);
        $entry = new SourceEntry('chevron.money_receipt', 1, 'chevron.money_receipt:1', '2026-11-19', 'MR1', 1, 'customer', 1, 'ABC', 'n', null, 'chevron-lines');

        $lines = app(MappingResolver::class)->resolve($entry->addPart('received_bill', 500, $fund->id))['lines'];

        $this->assertSame('0102020002', $lines[0]['account_code']);
    }

    public function test_the_contra_group_is_not_accepted_as_a_rule_head(): void
    {
        $this->chevronFund('Bank', 'Main');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '',
                'debit_account_id' => $this->groupId('060101'), 'credit_account_id' => $this->acc['ar']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);
    }

    public function test_saving_the_contra_head_creates_the_ledgers_of_existing_accounts_and_locks_it(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Cash', 'Petty');
        $this->chevronFundWithoutLedger('Others', 'Misc');
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->contraHeadPayload())
            ->assertOk()
            ->assertJsonPath('message', 'Contra Assets ledger head saved. 2 ledgers created for existing accounts.');

        $this->assertSame(2, AccPartyLedger::where('party_type', 'fund_contra')->count());
        $this->assertSame(0, AccPartyLedger::where('party_type', 'fund')->count());

        $this->voucherEntryOn($this->ledgerIdOf('fund_contra', 'contra'));

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->contraHeadPayload('010204'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.contra.group_account_id']);
    }

    public function test_a_contra_head_must_be_a_level_three_asset_group_but_may_share_it(): void
    {
        $this->fundHeads();
        $this->actingAs($this->superUser());

        foreach (['020106', '0601'] as $code) {
            $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->contraHeadPayload($code))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['heads.contra.group_account_id']);
        }

        $this->assertSame(0, AccPartyControlHead::where('party_type', 'fund_contra')->count());

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->contraHeadPayload('010202'))->assertOk();

        $this->assertSame(1, AccPartyControlHead::where('party_type', 'fund_contra')->count());
    }

    public function test_the_sync_command_creates_contra_ledgers_for_cash_and_bank_only(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Mobile Banking', 'bKash');
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'fund_contra', 'role' => 'contra', 'group_account_id' => $this->groupId('060101')]);

        $this->artisan('accounting:sync-party-ledgers', ['--party-type' => 'fund_contra'])->assertSuccessful();

        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund_contra')->count());
    }

    public function test_the_page_shows_the_contra_card_suggested_then_locked_with_a_ledger_link(): void
    {
        $this->actingAs($this->superUser());

        $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Contra asset ledger head')
            ->assertSee('060101 – Contra Assets', false)
            ->assertSee('Suggested, not saved yet')
            ->assertSee('data-party-type="fund_contra"', false);

        $this->chevronFund('Bank', 'Main');
        $this->chevronFundWithoutLedger('Cash', 'Petty');

        $this->voucherEntryOn($this->ledgerIdOf('fund_contra', 'contra'));

        $html = $this->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select id="party-group-fund_contra-chevron-lines-contra"[^>]*\sdisabled/', $html);
        $this->assertStringContainsString('/admin/accounting/fund-ledgers?company=chevron-lines&amp;role=contra', $html);
        $this->assertStringContainsString('2 cash and bank accounts', $html);
    }

    public function test_fund_and_contra_heads_share_one_section(): void
    {
        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'map-section map-section--fund'));
        $section = explode('map-section map-section--', explode('map-section map-section--fund', $html)[1])[0];
        $this->assertSame(2, substr_count($section, 'data-party-type="fund"'));
        $this->assertSame(1, substr_count($section, 'data-party-type="fund_contra"'));
        $this->assertSame(1, substr_count($section, 'btn-party-save'));
    }

    public function test_the_ledger_page_has_a_contra_tab_listing_the_contra_ledgers(): void
    {
        $this->chevronFund('Bank', 'Main');
        $this->chevronFund('Cash', 'Petty');
        $this->actingAs($this->superUser());

        $this->get(route('admin.accounting.fund-ledgers.index', ['role' => 'contra']))
            ->assertOk()
            ->assertSee('060101 – Contra Assets', false)
            ->assertSee('role=cash', false)
            ->assertSee('role=bank', false)
            ->assertSee('0601010003');

        $rows = $this->getJson(route('admin.accounting.fund-ledgers.index', [
            'role'    => 'contra', 'draw' => 1, 'start' => 0, 'length' => 25, 'order' => [['column' => 1, 'dir' => 'asc']],
            'columns' => [['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'orderable' => 'false', 'searchable' => 'false'], ['data' => 'code', 'name' => 'code']],
        ]))->assertOk()->json('data');

        $this->assertSame(['0601010001', '0601010002'], array_column($rows, 'code'));
    }
}

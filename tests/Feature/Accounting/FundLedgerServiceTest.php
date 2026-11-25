<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronAccount;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Validation\ValidationException;

class FundLedgerServiceTest extends AccountingTestCase
{
    private PartyLedgerService $ledgers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chevronAccountsTable();
        $this->ledgers = app(PartyLedgerService::class);
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function ledgerOf(ChevronAccount $fund): ?AccAccount
    {
        return AccPartyLedger::with('account')->where(['party_type' => 'fund', 'party_id' => $fund->id])->first()?->account;
    }

    private function postTo(AccAccount $ledger): void
    {
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-'.random_int(10000, 99999), 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
    }

    public function test_a_cash_fund_gets_its_own_ledger_under_cash_at_office(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Cash', 'Cash In Hand at Office CTG');

        $ledger = $this->ledgers->ensureFund($this->chevron(), $fund);

        $this->assertSame('0102010002', $ledger->code);
        $this->assertSame($this->groupId('010201'), $ledger->parent_id);
        $this->assertSame('Cash In Hand at Office CTG', $ledger->name);
        $this->assertSame(4, $ledger->level);
        $this->assertFalse($ledger->is_group);
        $this->assertSame(['asset', 'dr'], [$ledger->type, $ledger->nature]);
        $this->assertSame($ledger->id, $this->ledgerOf($fund)->id);
        $this->assertSame('cash', AccPartyLedger::where('party_id', $fund->id)->value('role'));
    }

    public function test_a_bank_fund_gets_its_own_ledger_under_cash_at_bank_named_like_the_chart(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Chevron Lines (C&F) Ltd.', ['account_no' => '1111-001336-301', 'bank_name' => 'Mercantile Bank PLC', 'branch_name' => 'Dhaka']);

        $ledger = $this->ledgers->ensureFund($this->chevron(), $fund);

        $this->assertSame('0102020002', $ledger->code);
        $this->assertSame($this->groupId('010202'), $ledger->parent_id);
        $this->assertSame('1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka', $ledger->name);
        $this->assertSame('bank', AccPartyLedger::where('party_id', $fund->id)->value('role'));
    }

    public function test_a_fund_ledger_is_a_cash_bank_ledger_and_not_a_party(): void
    {
        $this->fundHeads();
        $ledger = $this->ledgers->ensureFund($this->chevron(), $this->chevronFund('Cash', 'Petty'));

        $this->assertTrue($ledger->is_cash_bank);
        $this->assertNull($ledger->party_type);
        $this->assertContains($ledger->id, AccAccount::where('is_cash_bank', true)->where('is_group', false)->pluck('id')->all());
    }

    public function test_mobile_banking_and_other_funds_get_no_ledger(): void
    {
        $this->fundHeads();

        foreach (['Mobile Banking', 'Others'] as $type) {
            $fund = $this->chevronFund($type, "{$type} wallet");

            $this->assertNull($this->ledgers->ensureFund($this->chevron(), $fund));
            $this->assertNull($this->ledgerOf($fund));
        }

        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_nothing_is_created_while_the_heads_are_not_set(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');

        $this->assertNull($this->ledgers->ensureFund($this->chevron(), $fund));
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_ensure_fund_is_safe_to_repeat(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');

        $first = $this->ledgers->ensureFund($this->chevron(), $fund);
        $second = $this->ledgers->ensureFund($this->chevron(), $fund);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_numbering_continues_after_hand_made_ledgers_and_never_reuses_a_deleted_number(): void
    {
        $this->fundHeads();
        $one = $this->chevronFund('Bank', 'One');
        $two = $this->chevronFund('Bank', 'Two');

        $this->assertSame('0102020002', $this->ledgers->ensureFund($this->chevron(), $one)->code);
        $this->assertSame('0102020003', $this->ledgers->ensureFund($this->chevron(), $two)->code);

        $this->ledgers->retire($this->chevron(), 'fund', $two->id);
        $three = $this->chevronFund('Bank', 'Three');

        $this->assertNull($this->ledgerOf($two));
        $this->assertSame('0102020004', $this->ledgers->ensureFund($this->chevron(), $three)->code);
    }

    public function test_cash_and_bank_funds_count_their_own_serials(): void
    {
        $this->fundHeads();

        $cash = $this->ledgers->ensureFund($this->chevron(), $this->chevronFund('Cash', 'Petty'));
        $bank = $this->ledgers->ensureFund($this->chevron(), $this->chevronFund('Bank', 'Main'));

        $this->assertSame(['0102010002', '0102020002'], [$cash->code, $bank->code]);
    }

    public function test_missing_count_only_counts_cash_and_bank_funds(): void
    {
        $this->chevronFundWithoutLedger('Cash', 'Petty');
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Mobile Banking', 'bKash');
        $this->chevronFundWithoutLedger('Others', 'Misc');
        $this->fundHeads();

        $overview = $this->ledgers->overview($this->chevron(), 'fund');

        $this->assertSame(2, $overview['total']);
        $this->assertSame(1, $overview['roles']['cash']['missing']);
        $this->assertSame(1, $overview['roles']['bank']['missing']);

        $this->ledgers->sync($this->chevron(), 'fund');
        $after = $this->ledgers->overview($this->chevron(), 'fund');

        $this->assertSame([0, 0], [$after['roles']['cash']['missing'], $after['roles']['bank']['missing']]);
        $this->assertSame([1, 1], [$after['roles']['cash']['linked'], $after['roles']['bank']['linked']]);
        $this->assertTrue($after['roles']['bank']['locked']);
    }

    public function test_missing_count_without_heads_still_ignores_other_types(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Others', 'Misc');

        $overview = $this->ledgers->overview($this->chevron(), 'fund');

        $this->assertSame(0, $overview['roles']['cash']['missing']);
        $this->assertSame(1, $overview['roles']['bank']['missing']);
    }

    public function test_heads_can_be_saved_for_funds_and_start_at_serial_one(): void
    {
        $heads = $this->ledgers->saveHeads($this->chevron(), 'fund', [
            'cash' => ['group_account_id' => $this->groupId('010201')],
            'bank' => ['group_account_id' => $this->groupId('010202')],
        ], null);

        $this->assertSame(['cash', 'bank'], $heads->keys()->all());
        $this->assertSame([1, 1], $heads->pluck('next_serial')->values()->all());
        $this->assertSame(['fund', 'fund'], $heads->pluck('party_type')->values()->all());
    }

    public function test_fund_groups_must_be_asset_groups_of_level_three(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->ledgers->saveHeads($this->chevron(), 'fund', [
                'cash' => ['group_account_id' => $this->groupId('020106')],
                'bank' => ['group_account_id' => $this->groupId('0102')],
            ], null);
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['heads.cash.group_account_id', 'heads.bank.group_account_id'], array_keys($e->errors()));
            $this->assertSame(0, AccPartyControlHead::count());

            throw $e;
        }
    }

    public function test_cash_and_bank_cannot_share_one_group(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->ledgers->saveHeads($this->chevron(), 'fund', [
                'cash' => ['group_account_id' => $this->groupId('010201')],
                'bank' => ['group_account_id' => $this->groupId('010201')],
            ], null);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('heads.bank.group_account_id', $e->errors());
            $this->assertSame(0, AccPartyControlHead::count());

            throw $e;
        }
    }

    public function test_a_group_that_customers_use_cannot_become_a_fund_group(): void
    {
        $this->partyHeads();

        $this->expectException(ValidationException::class);

        $this->ledgers->saveHeads($this->chevron(), 'fund', [
            'cash' => ['group_account_id' => $this->groupId('010204')],
            'bank' => ['group_account_id' => $this->groupId('010202')],
        ], null);
    }

    public function test_the_group_is_locked_once_a_fund_ledger_exists(): void
    {
        $this->fundHeads();
        $this->ledgers->ensureFund($this->chevron(), $this->chevronFund('Bank', 'Main'));

        $this->expectException(ValidationException::class);

        $this->ledgers->saveHeads($this->chevron(), 'fund', [
            'cash' => ['group_account_id' => $this->groupId('010201')],
            'bank' => ['group_account_id' => $this->groupId('010204')],
        ], null);
    }

    public function test_a_saved_fund_group_is_locked_without_any_ledger_but_can_be_saved_again_unchanged(): void
    {
        $this->fundHeads();

        $overview = $this->ledgers->overview($this->chevron(), 'fund');
        $this->assertSame([true, true], [$overview['roles']['cash']['locked'], $overview['roles']['bank']['locked']]);
        $this->assertSame(0, AccPartyLedger::count());

        $same = $this->ledgers->saveHeads($this->chevron(), 'fund', [
            'cash' => ['group_account_id' => $this->groupId('010201')],
            'bank' => ['group_account_id' => $this->groupId('010202')],
        ], null);
        $this->assertSame([1, 1], $same->pluck('next_serial')->values()->all());

        try {
            $this->ledgers->saveHeads($this->chevron(), 'fund', [
                'cash' => ['group_account_id' => $this->groupId('010201')],
                'bank' => ['group_account_id' => $this->groupId('010204')],
            ], null);
            $this->fail('A saved fund group must not change.');
        } catch (ValidationException $e) {
            $this->assertSame('The group is already saved and cannot be changed.', $e->errors()['heads.bank.group_account_id'][0]);
        }
    }

    public function test_a_role_without_a_saved_group_is_not_locked(): void
    {
        $overview = $this->ledgers->overview($this->chevron(), 'fund');

        $this->assertSame([false, false], [$overview['roles']['cash']['locked'], $overview['roles']['bank']['locked']]);
    }

    public function test_customer_heads_are_not_touched_by_fund_heads(): void
    {
        $this->partyHeads();
        $this->fundHeads();

        $this->assertSame(['receivable', 'advance'], $this->ledgers->heads($this->chevron(), 'customer')->keys()->all());
        $this->assertSame(['cash', 'bank'], $this->ledgers->heads($this->chevron(), 'fund')->keys()->all());
    }

    public function test_the_sync_command_creates_the_missing_fund_ledgers(): void
    {
        $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->chevronFundWithoutLedger('Cash', 'Petty');
        $this->chevronFundWithoutLedger('Others', 'Misc');
        $this->fundHeads();

        $this->artisan('accounting:sync-party-ledgers', ['--party-type' => 'fund'])->assertSuccessful();

        $this->assertSame(2, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_changing_the_type_moves_the_ledger_to_the_other_group(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $old = $this->ledgers->ensureFund($this->chevron(), $fund);

        $fund->account_type = 'Cash';
        $this->assertNull($this->ledgers->fundTypeChangeBlocker($this->chevron(), $fund, 'Cash'));
        $this->ledgers->refreshFund($this->chevron(), $fund);

        $new = $this->ledgerOf($fund);
        $this->assertSame('0102010002', $new->code);
        $this->assertSame('cash', AccPartyLedger::where('party_id', $fund->id)->value('role'));
        $this->assertNull(AccAccount::find($old->id));
        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_a_type_change_is_blocked_once_the_ledger_has_entries(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $this->postTo($this->ledgers->ensureFund($this->chevron(), $fund));

        $this->assertNotNull($this->ledgers->fundTypeChangeBlocker($this->chevron(), $fund, 'Cash'));
        $this->assertNotNull($this->ledgers->fundTypeChangeBlocker($this->chevron(), $fund, 'Others'));
        $this->assertNull($this->ledgers->fundTypeChangeBlocker($this->chevron(), $fund, 'Bank'));
    }

    public function test_changing_to_a_type_without_a_ledger_removes_an_unused_ledger(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $ledger = $this->ledgers->ensureFund($this->chevron(), $fund);

        $fund->account_type = 'Mobile Banking';
        $this->ledgers->refreshFund($this->chevron(), $fund);

        $this->assertNull($this->ledgerOf($fund));
        $this->assertNull(AccAccount::find($ledger->id));
    }

    public function test_a_ledger_used_by_a_rule_is_kept_but_deactivated_when_the_fund_goes(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $ledger = $this->ledgers->ensureFund($this->chevron(), $fund);
        $this->map('chevron.money_receipt', 'received_bill', 'bank', 'ar');
        AccTransactionMapping::query()->update(['debit_account_id' => $ledger->id]);

        $this->ledgers->retire($this->chevron(), 'fund', $fund->id);

        $this->assertFalse(AccAccount::find($ledger->id)->is_active);
    }

    public function test_rename_follows_the_fund(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main', ['account_no' => 'A-1', 'bank_name' => 'MBL']);
        $ledger = $this->ledgers->ensureFund($this->chevron(), $fund);

        $fund->update(['account_name' => 'Operating', 'branch_name' => 'Gulshan']);
        $this->ledgers->refreshFund($this->chevron(), $fund);

        $this->assertSame('A-1_Operating_MBL_Gulshan', $ledger->fresh()->name);
    }

    public function test_link_existing_uses_a_hand_made_ledger_instead_of_creating_one(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');

        $linked = $this->ledgers->linkExisting($this->chevron(), $fund, $this->acc['bank']);

        $this->assertSame('0102020001', $linked->code);
        $this->assertSame('MBL Tejgaon', $linked->name);
        $this->assertSame($linked->id, $this->ledgerOf($fund)->id);
        $this->assertSame($linked->id, $this->ledgers->ensureFund($this->chevron(), $fund)->id);
        $this->assertSame(['bank', 'fund'], AccPartyLedger::where('party_id', $fund->id)->get()->map(fn ($l) => [$l->role, $l->party_type])->first());
    }

    public function test_link_existing_rejects_a_ledger_of_another_group(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');

        $this->expectException(ValidationException::class);

        $this->ledgers->linkExisting($this->chevron(), $fund, $this->acc['cash']);
    }

    public function test_link_existing_rejects_a_ledger_that_belongs_to_another_fund(): void
    {
        $this->fundHeads();
        $this->ledgers->linkExisting($this->chevron(), $this->chevronFund('Bank', 'First'), $this->acc['bank']);

        $this->expectException(ValidationException::class);

        $this->ledgers->linkExisting($this->chevron(), $this->chevronFund('Bank', 'Second'), $this->acc['bank']);
    }

    public function test_link_existing_replaces_an_unused_auto_created_ledger(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $auto = $this->ledgers->ensureFund($this->chevron(), $fund);

        $this->ledgers->linkExisting($this->chevron(), $fund, $this->acc['bank']);

        $this->assertNull(AccAccount::find($auto->id));
        $this->assertSame($this->acc['bank']->id, $this->ledgerOf($fund)->id);
        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_link_existing_refuses_to_replace_a_ledger_with_entries(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $auto = $this->ledgers->ensureFund($this->chevron(), $fund);
        $this->postTo($auto);

        try {
            $this->ledgers->linkExisting($this->chevron(), $fund, $this->acc['bank']);
            $this->fail('The ledger with entries must not be replaced.');
        } catch (ValidationException) {
            $this->assertSame($auto->id, $this->ledgerOf($fund)->id);
            $this->assertNotNull(AccAccount::find($auto->id));
        }
    }

    public function test_link_existing_needs_a_cash_or_bank_fund_and_a_saved_group(): void
    {
        $other = $this->chevronFundWithoutLedger('Others', 'Misc');
        $bank = $this->chevronFundWithoutLedger('Bank', 'Main');

        foreach ([$other, $bank] as $fund) {
            try {
                $this->ledgers->linkExisting($this->chevron(), $fund, $this->acc['bank']);
                $this->fail('A fund without a role or group cannot be linked.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('account_id', $e->errors());
            }
        }
    }

    public function test_unlinked_ledgers_lists_only_free_ledgers_of_the_group(): void
    {
        $this->fundHeads();
        $first = $this->chevronFund('Bank', 'First');
        $this->ledgers->linkExisting($this->chevron(), $first, $this->acc['bank']);
        $second = $this->chevronFund('Bank', 'Second');
        $auto = $this->ledgers->ensureFund($this->chevron(), $this->chevronFund('Bank', 'Third'));

        $codes = $this->ledgers->unlinkedLedgers($this->chevron(), $second)->pluck('code')->all();

        $this->assertNotContains('0102020001', $codes);
        $this->assertNotContains($auto->code, $codes);
        $this->assertNotContains('0102010001', $codes);
    }
}

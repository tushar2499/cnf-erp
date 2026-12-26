<?php

namespace Tests\Feature\Accounting;

use App\Http\Controllers\Chevron\AccountController;
use App\Http\Requests\Shared\Fund\SaveFundRequest;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ChevronAccountObserverTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function ledgerOf(AccFund $fund): ?AccAccount
    {
        return AccPartyLedger::with('account')->where(['party_type' => 'fund', 'party_id' => $fund->id])->first()?->account;
    }

    private function postTo(AccAccount $ledger): void
    {
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
    }

    /**
     * Run the real Chevron update request for a fund the way the route does.
     *
     * @param  array<string, mixed>  $data
     */
    private function validateUpdate(AccFund $fund, array $data): void
    {
        $data += ['account_no' => $fund->account_no, 'account_name' => $fund->account_name, 'account_type' => $fund->fund_type];

        $request = SaveFundRequest::create('/chevron/settings/accounts/'.$fund->id, 'PUT', $data);
        $route = (new Route('PUT', '/chevron/settings/accounts/{fund}', ['uses' => AccountController::class.'@update']))->bind($request);
        $route->setParameter('fund', $fund);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $this->userWith(['cnf.account.edit']));
        $request->setContainer(app())->setRedirector(app('redirect'));

        $request->validateResolved();
    }

    public function test_a_new_cash_or_bank_account_gets_its_ledger_automatically(): void
    {
        $this->fundHeads();

        $cash = $this->chevronFund('Cash', 'Petty Cash');
        $bank = $this->chevronFund('Bank', 'Main');

        $this->assertSame('0102010002', $this->ledgerOf($cash)->code);
        $this->assertSame('0102020002', $this->ledgerOf($bank)->code);
    }

    public function test_mobile_banking_and_other_accounts_get_no_ledger(): void
    {
        $this->fundHeads();

        $mobile = $this->chevronFund('Mobile Banking', 'bKash');
        $other = $this->chevronFund('Others', 'Misc');

        $this->assertNull($this->ledgerOf($mobile));
        $this->assertNull($this->ledgerOf($other));
    }

    public function test_an_account_added_before_the_heads_get_its_ledger_when_saved_again(): void
    {
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->assertNull($this->ledgerOf($fund));

        $this->fundHeads();
        $fund->update(['is_active' => false]);

        $this->assertSame('0102020002', $this->ledgerOf($fund)->code);
    }

    public function test_a_new_bank_account_sets_up_the_bank_group_and_gets_its_ledger_when_no_group_is_saved(): void
    {
        $fund = $this->chevronFund('Bank', 'Main');

        $head = AccPartyControlHead::where('party_type', 'fund')->firstOrFail();
        $this->assertSame(['bank', $this->groupId('010202'), 3, true], [$head->role, $head->group_account_id, $head->next_serial, $head->is_active]);
        $this->assertSame(1, AccPartyControlHead::where('party_type', 'fund')->count());
        $this->assertSame('0102020002', $this->ledgerOf($fund)->code);
    }

    public function test_a_new_cash_account_sets_up_only_the_cash_group(): void
    {
        $fund = $this->chevronFund('Cash', 'Petty Cash');

        $this->assertSame(['cash'], AccPartyControlHead::where('party_type', 'fund')->pluck('role')->all());
        $this->assertSame($this->groupId('010201'), AccPartyControlHead::where('role', 'cash')->value('group_account_id'));
        $this->assertSame('0102010002', $this->ledgerOf($fund)->code);
    }

    public function test_the_groups_set_up_by_a_new_account_are_reused_by_the_next_ones(): void
    {
        $first = $this->chevronFund('Bank', 'First');
        $second = $this->chevronFund('Bank', 'Second');

        $this->assertSame(1, AccPartyControlHead::where('party_type', 'fund')->count());
        $this->assertSame(['0102020002', '0102020003'], [$this->ledgerOf($first)->code, $this->ledgerOf($second)->code]);
    }

    public function test_mobile_banking_and_other_accounts_set_up_no_group(): void
    {
        $this->chevronFund('Mobile Banking', 'bKash');
        $this->chevronFund('Others', 'Misc');

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_a_saved_group_is_never_replaced_by_the_suggested_one(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'fund', 'role' => 'bank', 'group_account_id' => $this->groupId('010201')]);

        $fund = $this->chevronFund('Bank', 'Main');

        $this->assertSame($this->groupId('010201'), AccPartyControlHead::where('role', 'bank')->value('group_account_id'));
        $this->assertSame('0102010002', $this->ledgerOf($fund)->code);
    }

    public function test_a_deactivated_group_is_not_switched_back_on(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'fund', 'role' => 'bank', 'group_account_id' => $this->groupId('010202'), 'is_active' => false]);

        $fund = $this->chevronFund('Bank', 'Main');

        $this->assertNull($this->ledgerOf($fund));
        $this->assertFalse(AccPartyControlHead::where('role', 'bank')->firstOrFail()->is_active);
        $this->assertSame(1, AccPartyControlHead::count());
    }

    public function test_a_suggested_group_that_another_head_uses_is_shared(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'role' => 'receivable', 'group_account_id' => $this->groupId('010202')]);

        $fund = $this->chevronFund('Bank', 'Main');

        $this->assertNotNull($this->ledgerOf($fund));
        $this->assertSame(1, AccPartyControlHead::where('party_type', 'fund')->where('group_account_id', $this->groupId('010202'))->count());
    }

    public function test_no_group_is_set_up_when_the_suggested_group_is_missing(): void
    {
        AccAccount::where('code', '010201')->update(['code' => '019999']);

        $fund = $this->chevronFund('Cash', 'Petty Cash');

        $this->assertNull($this->ledgerOf($fund));
        $this->assertSame(0, AccPartyControlHead::where('party_type', 'fund')->count());
    }

    public function test_the_account_is_saved_even_when_setting_up_the_group_fails(): void
    {
        Schema::drop('acc_party_control_heads');

        $fund = $this->chevronFund('Bank', 'Main');

        $this->assertNotNull(AccFund::find($fund->id));
    }

    public function test_renaming_the_account_renames_the_ledger(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Cash', 'Petty Cash');

        $fund->update(['account_name' => 'Cash In Hand at Office CTG']);

        $this->assertSame('Cash In Hand at Office CTG', $this->ledgerOf($fund)->name);
    }

    public function test_saving_other_fields_keeps_a_hand_named_linked_ledger(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        app(PartyLedgerService::class)->linkExisting($this->chevron(), $fund, $this->acc['bank']);

        $fund->update(['is_active' => false]);

        $this->assertSame('MBL Tejgaon', $this->ledgerOf($fund)->name);
    }

    public function test_changing_the_type_moves_the_ledger_to_the_other_group(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');

        $fund->update(['fund_type' => 'Cash']);

        $this->assertSame('0102010002', $this->ledgerOf($fund)->code);
        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_deleting_an_unused_account_removes_its_ledger(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $ledgerId = $this->ledgerOf($fund)->id;

        $fund->delete();

        $this->assertNull(AccAccount::find($ledgerId));
        $this->assertSame(0, AccPartyLedger::where('party_type', 'fund')->count());
    }

    public function test_deleting_an_account_with_entries_keeps_its_ledger_deactivated(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $ledger = $this->ledgerOf($fund);
        $this->postTo($ledger);

        $fund->delete();

        $this->assertFalse($ledger->fresh()->is_active);
    }

    public function test_a_ledger_failure_never_blocks_saving_the_account(): void
    {
        $this->fundHeads();
        Schema::drop('acc_party_ledgers');

        $fund = $this->chevronFund('Bank', 'Main');
        $fund->update(['account_name' => 'Renamed']);

        $this->assertSame('Renamed', AccFund::findOrFail($fund->id)->account_name);
    }

    public function test_the_type_cannot_change_once_the_ledger_has_entries(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $this->postTo($this->ledgerOf($fund));

        try {
            $this->validateUpdate($fund, ['fund_type' => 'Cash']);
            $this->fail('The type change must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fund_type', $e->errors());
        }
    }

    public function test_the_type_can_change_while_the_ledger_is_unused_or_the_type_stays(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');

        $this->validateUpdate($fund, ['fund_type' => 'Cash']);
        $this->validateUpdate($fund, ['account_name' => 'Renamed']);

        $this->postTo($this->ledgerOf($fund));
        $this->validateUpdate($fund, ['account_name' => 'Renamed again']);

        $this->assertTrue(true);
    }
}

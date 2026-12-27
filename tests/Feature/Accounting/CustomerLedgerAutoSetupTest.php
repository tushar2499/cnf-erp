<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Chevron\ChevronCustomer;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Support\Facades\Schema;

/**
 * A new Chevron customer always gets their two ledgers: when no group is saved yet,
 * the suggested groups (Accounts Receivable 010204, Advance Receipts 020106) are set up first.
 */
class CustomerLedgerAutoSetupTest extends AccountingTestCase
{
    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function savedHead(string $role): ?AccPartyControlHead
    {
        return AccPartyControlHead::where(['party_type' => 'customer', 'role' => $role])->first();
    }

    private function ledgerCode(ChevronCustomer $customer, string $role): ?string
    {
        return AccPartyLedger::with('account')->where(['party_type' => 'customer', 'party_id' => $customer->id, 'role' => $role])->first()?->account->code;
    }

    public function test_a_new_customer_gets_both_groups_and_both_ledgers_when_nothing_is_saved(): void
    {
        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertSame([$this->groupId('010204'), $this->groupId('020106')], [$this->savedHead('receivable')->group_account_id, $this->savedHead('advance')->group_account_id]);
        $this->assertSame([true, true], [$this->savedHead('receivable')->is_active, $this->savedHead('advance')->is_active]);
        $this->assertSame(['0102040001', '0201060001'], [$this->ledgerCode($customer, 'receivable'), $this->ledgerCode($customer, 'advance')]);
        $this->assertSame('ABC Traders', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('customer', AccAccount::where('code', '0201060001')->value('party_type'));
    }

    public function test_the_groups_set_up_by_the_first_customer_are_reused(): void
    {
        $first = $this->chevronCustomer('First');
        $second = $this->chevronCustomer('Second');

        $this->assertSame(2, AccPartyControlHead::where('party_type', 'customer')->count());
        $this->assertSame(['0102040001', '0102040002'], [$this->ledgerCode($first, 'receivable'), $this->ledgerCode($second, 'receivable')]);
        $this->assertSame(['0201060001', '0201060002'], [$this->ledgerCode($first, 'advance'), $this->ledgerCode($second, 'advance')]);
    }

    public function test_a_customer_with_one_saved_group_gets_the_missing_group_set_up(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'role' => 'receivable', 'group_account_id' => $this->groupId('010204')]);

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertSame($this->groupId('020106'), $this->savedHead('advance')->group_account_id);
        $this->assertSame(['0102040001', '0201060001'], [$this->ledgerCode($customer, 'receivable'), $this->ledgerCode($customer, 'advance')]);
    }

    public function test_a_saved_group_is_never_replaced_by_the_suggested_one(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'role' => 'receivable', 'group_account_id' => $this->groupId('010201')]);

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertSame($this->groupId('010201'), $this->savedHead('receivable')->group_account_id);
        $this->assertSame('0102010002', $this->ledgerCode($customer, 'receivable'));
    }

    public function test_a_deactivated_group_is_not_switched_back_on(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'role' => 'advance', 'group_account_id' => $this->groupId('020106'), 'is_active' => false]);

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertFalse($this->savedHead('advance')->is_active);
        $this->assertNull($this->ledgerCode($customer, 'advance'));
        $this->assertSame('0102040001', $this->ledgerCode($customer, 'receivable'));
        $this->assertSame(1, AccPartyControlHead::where('role', 'advance')->count());
    }

    public function test_a_suggested_group_that_another_head_uses_is_shared(): void
    {
        AccPartyControlHead::create(['company_id' => $this->chevron()->id, 'party_type' => 'fund', 'role' => 'bank', 'group_account_id' => $this->groupId('010204')]);

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertSame($this->groupId('010204'), $this->savedHead('receivable')->group_account_id);
        $this->assertSame('0102040001', $this->ledgerCode($customer, 'receivable'));
        $this->assertSame('0201060001', $this->ledgerCode($customer, 'advance'));
    }

    public function test_a_missing_suggested_group_sets_up_nothing_and_the_customer_is_still_saved(): void
    {
        AccAccount::where('code', '010204')->update(['code' => '019999']);
        AccAccount::where('code', '020106')->update(['code' => '029999']);

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertNotNull(ChevronCustomer::find($customer->id));
        $this->assertSame(0, AccPartyControlHead::count());
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_the_customer_is_saved_even_when_setting_up_the_groups_fails(): void
    {
        Schema::drop('acc_party_control_heads');

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertNotNull(ChevronCustomer::find($customer->id));
    }

    public function test_saving_an_existing_customer_never_sets_up_groups(): void
    {
        $customer = $this->chevronCustomerWithoutLedger('Old customer');

        $customer->update(['name' => 'Renamed']);

        $this->assertSame(0, AccPartyControlHead::count());
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_a_customer_created_inside_a_transaction_gets_their_ledgers(): void
    {
        $customer = \DB::transaction(fn () => $this->chevronCustomer('In a batch'));

        $this->assertSame(['0102040001', '0201060001'], [$this->ledgerCode($customer, 'receivable'), $this->ledgerCode($customer, 'advance')]);
    }

    public function test_the_card_preselects_the_suggested_groups_until_they_are_saved(): void
    {
        $this->fundsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));

        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertStringContainsString('010204 – Accounts Receivable', $html);
        $this->assertStringContainsString('020106 – Advance Receipts Against Sales', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'Suggested, not saved yet'));
        $this->assertMatchesRegularExpression('/<select id="party-group-customer-chevron-lines-receivable"(?![^>]*\sdisabled)/', $html);
    }

    public function test_the_card_shows_no_suggestion_badge_once_the_groups_are_saved(): void
    {
        $this->fundsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
        $this->partyHeads();
        $this->fundHeads();
        // The company card suggests the chart's Sales and VAT ledgers until saved; this test is about the group cards.
        $this->acc['sales']->delete();
        $this->acc['vat']->delete();

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertDontSee('Suggested, not saved yet');
    }
}

<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronCustomer;
use Illuminate\Support\Facades\DB;

class PartyLedgerCustomerPreviewTest extends AccountingTestCase
{
    private const SECRET = '$2y$10$thisIsTheHashedPortalPasswordAndMustNeverLeave';

    private function ledgerOf(ChevronCustomer $customer, string $role = 'receivable'): AccPartyLedger
    {
        return AccPartyLedger::where('party_id', $customer->id)->where('role', $role)->firstOrFail();
    }

    private function fullCustomer(): ChevronCustomer
    {
        DB::table('chevron_branches')->insert(['id' => 1, 'name' => 'Dhaka Head Office']);

        return ChevronCustomer::create([
            'name'          => 'ABC Traders', 'customer_id' => 'CUS-000001', 'id_prefix' => 'CUS-', 'branch_id' => 1,
            'owner_name'    => 'Mr. Karim', 'phone' => '029999999', 'mobile' => '01711000000', 'email' => 'abc@example.com',
            'address'       => 'House 5, <b>Road</b> 3', 'city' => 'Dhaka', 'country' => 'Bangladesh',
            'identity_type' => 'BIN', 'tin_bin_nid' => '1234567890', 'vat_id' => 'VAT-77', 'taxscope' => 'Taxable',
            'pay_type'      => 'Credit', 'credit_limit' => 250000, 'limit_days' => 30, 'portal_password' => self::SECRET,
        ]);
    }

    public function test_preview_returns_the_allow_listed_profile_and_both_ledgers(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();

        $response = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer)))
            ->assertOk()
            ->assertJsonPath('missing', false)
            ->assertJsonPath('customer.name', 'ABC Traders')
            ->assertJsonPath('customer.reference', 'CUS-000001')
            ->assertJsonPath('customer.status', 'Active');

        $sections = collect($response->json('customer.sections'))->mapWithKeys(
            fn ($section) => [$section['title'] => collect($section['rows'])->pluck('value', 'label')->all()]
        );

        $this->assertSame(['Contact', 'Address', 'Tax and identity', 'Credit and payment'], $sections->keys()->all());
        $this->assertSame('Mr. Karim', $sections['Contact']['Owner']);
        $this->assertSame('01711000000', $sections['Contact']['Mobile']);
        $this->assertNull($sections['Contact']['Fax']);
        $this->assertSame('House 5, <b>Road</b> 3', $sections['Address']['Address']);
        $this->assertSame('1234567890', $sections['Tax and identity']['BIN']);
        $this->assertSame('Taxable', $sections['Tax and identity']['Tax scope']);
        $this->assertSame('Dhaka Head Office', $sections['Credit and payment']['Branch']);
        $this->assertSame('250,000.00', $sections['Credit and payment']['Credit limit']);
        $this->assertSame('30', $sections['Credit and payment']['Limit days']);

        $this->assertSame(
            [['Accounts Receivable', '0102040001', 'ABC Traders', true], ['Advance Receipts Against Sales', '0201060001', 'ABC Traders', true]],
            collect($response->json('ledgers'))->map(fn ($l) => [$l['role'], $l['code'], $l['name'], $l['active']])->all(),
        );
    }

    public function test_preview_never_sends_the_portal_password_or_other_unlisted_columns(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();

        $body = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer)))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(self::SECRET, $body);
        $this->assertStringNotContainsString('portal_password', $body);
        $this->assertStringNotContainsString('id_prefix', $body);
    }

    public function test_the_advance_ledger_row_shows_the_same_customer(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();

        $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer, 'advance')))
            ->assertOk()
            ->assertJsonPath('customer.reference', 'CUS-000001')
            ->assertJsonCount(2, 'ledgers');
    }

    public function test_a_customer_that_no_longer_exists_is_reported_and_its_ledgers_are_still_listed(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('Gone Ltd');
        $ledger = AccAccount::where('code', '0102040001')->firstOrFail();
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
        $customer->delete();

        $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.customer', AccPartyLedger::where('account_id', $ledger->id)->firstOrFail()))
            ->assertOk()
            ->assertJsonPath('missing', true)
            ->assertJsonPath('customer', null)
            ->assertJsonCount(1, 'ledgers')
            ->assertJsonPath('ledgers.0.active', false);
    }

    public function test_an_unknown_ledger_and_a_non_customer_ledger_are_not_found(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('ABC Traders');
        $supplierLink = AccPartyLedger::create([
            'company_id' => $this->chevron()->id, 'party_type' => 'supplier', 'party_id' => 1, 'role' => 'payable',
            'account_id' => AccAccount::where('code', '0102020001')->firstOrFail()->id,
        ]);
        $this->actingAs($this->superUser());

        $this->getJson(route('admin.accounting.party-ledgers.customer', 9999))->assertNotFound();
        $this->getJson(route('admin.accounting.party-ledgers.customer', $supplierLink))->assertNotFound();
    }

    public function test_an_admin_without_the_customers_permission_gets_no_data_and_no_button(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();
        $user = $this->userWith(['admin.accounting.mapping.list']);

        $this->actingAs($user)
            ->getJson(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer)))
            ->assertForbidden();

        $page = $this->actingAs($user)->get(route('admin.accounting.party-ledgers.index'))->assertOk();
        $page->assertDontSee('id="customerPanel"', false)->assertDontSee('>Customer</th>', false);

        $rows = $this->actingAs($user)->getJson(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines', 'role' => 'receivable', 'draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()->json('data');
        $this->assertSame('', $rows[0]['action']);
    }

    public function test_the_customers_permission_alone_is_not_enough(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();

        $this->actingAs($this->userWith(['cnf.customer.list']))
            ->getJson(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer)))
            ->assertForbidden();
    }

    public function test_the_page_and_the_table_offer_the_view_button_to_a_user_who_may_open_customers(): void
    {
        $this->partyHeads();
        $customer = $this->fullCustomer();
        $user = $this->userWith(['admin.accounting.mapping.list', 'cnf.customer.list']);

        $this->actingAs($user)->get(route('admin.accounting.party-ledgers.index'))
            ->assertOk()
            ->assertSee('id="customerPanel"', false)
            ->assertSee('>Customer</th>', false)
            ->assertSee('Close customer preview');

        $rows = $this->actingAs($user)->getJson(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines', 'role' => 'receivable', 'draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()->json('data');

        $this->assertStringContainsString('btn-customer-view', $rows[0]['action']);
        $this->assertStringContainsString('aria-label="View customer ABC Traders"', $rows[0]['action']);
        $this->assertStringContainsString(route('admin.accounting.party-ledgers.customer', $this->ledgerOf($customer)), $rows[0]['action']);
    }

    public function test_a_customer_name_with_markup_is_escaped_in_the_view_button(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('Evil "><script>alert(1)</script>');

        $rows = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines', 'role' => 'receivable', 'draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()->json('data');

        $this->assertStringNotContainsString('<script>', $rows[0]['action']);
        $this->assertStringContainsString('&lt;script&gt;', $rows[0]['action']);
    }
}

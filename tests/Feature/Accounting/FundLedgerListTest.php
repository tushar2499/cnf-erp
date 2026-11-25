<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\User;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Testing\TestResponse;

class FundLedgerListTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->chevronAccountsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
    }

    /**
     * Ask the ledger list endpoint the way DataTables does.
     *
     * @param  array<string, mixed>  $query
     */
    private function ledgerList(array $query = []): TestResponse
    {
        return $this->actingAs($this->superUser())->getJson(route('admin.accounting.fund-ledgers.index', $query + [
            'company' => 'chevron-lines', 'role' => 'bank', 'draw' => 1, 'start' => 0, 'length' => 25,
            'search'  => ['value' => ''],
            'order'   => [['column' => 1, 'dir' => 'asc']],
            'columns' => [
                ['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'searchable' => 'false', 'orderable' => 'false'],
                ['data' => 'code', 'name' => 'code', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'account', 'name' => 'account', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'status_badge', 'name' => 'status_badge', 'searchable' => 'false', 'orderable' => 'true'],
            ],
        ]));
    }

    private function noPermissionUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();

        return $user;
    }

    public function test_the_list_shows_code_name_account_and_status_for_the_role(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Operating', ['account_no' => 'A-100', 'bank_name' => 'Mercantile Bank']);
        $this->chevronFund('Bank', 'Payroll', ['account_no' => 'A-200', 'bank_name' => 'Sonali Bank']);
        $this->chevronFund('Cash', 'Petty Cash');

        $response = $this->ledgerList()->assertOk()->assertJsonPath('recordsTotal', 2)->assertJsonPath('recordsFiltered', 2);
        $rows = $response->json('data');

        $this->assertSame(['0102020002', '0102020003'], array_column($rows, 'code'));
        $this->assertSame(['A-100_Operating_Mercantile Bank', 'A-200_Payroll_Sonali Bank'], array_column($rows, 'name'));
        $this->assertStringContainsString('Operating', $rows[0]['account']);
        $this->assertStringContainsString('A-100', $rows[0]['account']);
        $this->assertStringContainsString('Mercantile Bank', $rows[0]['account']);
        $this->assertStringContainsString('Active', $rows[0]['status_badge']);
        $this->assertSame(1, $rows[0]['DT_RowIndex']);

        $cash = $this->ledgerList(['role' => 'cash'])->assertOk()->json('data');
        $this->assertSame(['0102010002'], array_column($cash, 'code'));
        $this->assertSame(['Petty Cash'], array_column($cash, 'name'));
    }

    public function test_the_list_search_matches_code_ledger_name_and_account(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'Operating', ['account_no' => 'A-100', 'bank_name' => 'Mercantile Bank']);
        $this->chevronFund('Bank', 'Payroll', ['account_no' => 'A-200', 'bank_name' => 'Sonali Bank']);
        $this->chevronFund('Bank', 'Reserve', ['account_no' => 'A-300', 'bank_name' => 'Brac Bank']);

        $byCode = $this->ledgerList(['search' => ['value' => '0102020004']])->json();
        $byName = $this->ledgerList(['search' => ['value' => 'payroll']])->json();
        $byAccountNo = $this->ledgerList(['search' => ['value' => 'A-300']])->json();
        $byBank = $this->ledgerList(['search' => ['value' => 'Mercantile']])->json();
        $none = $this->ledgerList(['search' => ['value' => 'nothing here']])->json();

        $this->assertSame(['Reserve'], array_map(fn ($name) => explode('_', $name)[1], array_column($byCode['data'], 'name')));
        $this->assertSame(1, $byName['recordsFiltered']);
        $this->assertSame(1, $byAccountNo['recordsFiltered']);
        $this->assertSame(1, $byBank['recordsFiltered']);
        $this->assertSame([3, 0], [$byName['recordsTotal'], $none['recordsFiltered']]);
    }

    public function test_the_list_orders_long_codes_by_number_and_pages(): void
    {
        $this->fundHeads(bankSerial: 9999);
        foreach (['Nine', 'Ten', 'Eleven'] as $name) {
            $this->chevronFund('Bank', $name);
        }

        $asc = $this->ledgerList()->json('data');
        $desc = $this->ledgerList(['order' => [['column' => 1, 'dir' => 'desc']]])->json('data');
        $page = $this->ledgerList(['start' => 2, 'length' => 2])->json();

        $this->assertSame(['0102029999', '01020210000', '01020210001'], array_column($asc, 'code'));
        $this->assertSame(['01020210001', '01020210000', '0102029999'], array_column($desc, 'code'));
        $this->assertSame(['01020210001'], array_column($page['data'], 'code'));
        $this->assertSame(3, $page['recordsTotal']);
    }

    public function test_a_deactivated_ledger_is_marked_inactive_and_a_deleted_account_is_noted(): void
    {
        $this->fundHeads();
        $fund = $this->chevronFund('Bank', 'Main');
        $ledger = AccAccount::where('code', '0102020002')->firstOrFail();
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
        $fund->delete();

        $rows = $this->ledgerList()->assertOk()->json('data');

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Inactive', $rows[0]['status_badge']);
        $this->assertStringContainsString('no longer exists', $rows[0]['account']);
    }

    public function test_the_list_rejects_an_unknown_company_or_role_and_needs_permission(): void
    {
        $this->fundHeads();

        $this->ledgerList(['company' => 'nas-freights'])->assertStatus(422)->assertJsonValidationErrors(['company']);
        $this->ledgerList(['role' => 'receivable'])->assertStatus(422)->assertJsonValidationErrors(['role']);

        $this->actingAs($this->noPermissionUser())
            ->getJson(route('admin.accounting.fund-ledgers.index', ['company' => 'chevron-lines', 'role' => 'bank']))
            ->assertForbidden();
    }

    public function test_the_page_shows_group_counts_next_code_and_the_table(): void
    {
        $this->fundHeads();
        $this->chevronFund('Bank', 'One');
        $this->chevronFund('Bank', 'Two');
        $this->chevronFundWithoutLedger('Bank', 'Three');
        $this->chevronFund('Cash', 'Petty');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.fund-ledgers.index', ['company' => 'chevron-lines', 'role' => 'bank']))
            ->assertOk()
            ->assertSee('Fund ledgers')
            ->assertSee('Chevron Lines')
            ->assertSee('010202 – Cash At Bank', false)
            ->assertSee('Bank funds')
            ->assertSee('(1 without a ledger)', false)
            ->assertSee('0102020004')
            ->assertSee('Back to Transaction Mapping')
            ->assertSee('aria-current="page"', false)
            ->assertSee('role=cash', false)
            ->assertSee('id="fundLedgerTable"', false)
            ->assertDontSee('is not set yet');
    }

    public function test_the_page_defaults_to_chevron_and_cash(): void
    {
        $this->fundHeads();
        $this->chevronFund('Cash', 'Petty');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.fund-ledgers.index'))
            ->assertOk()
            ->assertSee('010201 – Cash at Office', false)
            ->assertSee('0102010003');
    }

    public function test_the_page_without_a_saved_group_points_to_transaction_mapping(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.fund-ledgers.index'))
            ->assertOk()
            ->assertSee('is not set yet')
            ->assertSee(route('admin.accounting.mappings.index'), false)
            ->assertDontSee('id="fundLedgerTable"', false);
    }

    public function test_the_page_rejects_an_unknown_role_and_needs_permission(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.fund-ledgers.index', ['role' => 'receivable']))
            ->assertSessionHasErrors('role');

        $this->actingAs($this->noPermissionUser())->get(route('admin.accounting.fund-ledgers.index'))->assertForbidden();
    }

    public function test_the_fund_card_links_to_the_ledger_page_only_when_ledgers_exist(): void
    {
        $this->fundHeads();

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertDontSee('admin/accounting/fund-ledgers', false);

        $this->chevronFund('Bank', 'Main');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('/admin/accounting/fund-ledgers?company=chevron-lines&amp;role=bank', false)
            ->assertDontSee('/admin/accounting/fund-ledgers?company=chevron-lines&amp;role=cash', false)
            ->assertSee('View ledgers');
    }
}

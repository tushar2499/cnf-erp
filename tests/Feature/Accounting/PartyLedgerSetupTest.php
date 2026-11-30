<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronCustomer;
use App\Models\User;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

class PartyLedgerSetupTest extends AccountingTestCase
{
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
            'company' => 'chevron-lines',
            'heads'   => [
                'receivable' => ['group_account_id' => $this->groupId('010204')],
                'advance'    => ['group_account_id' => $this->groupId('020106')],
            ],
        ], $overrides);
    }

    public function test_heads_are_saved_with_the_chosen_groups_and_serial_starts_at_one(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())
            ->assertOk()
            ->assertJsonPath('message', 'Customer ledger heads saved.');

        $heads = AccPartyControlHead::orderBy('id')->get();

        $this->assertSame(['receivable', 'advance'], $heads->pluck('role')->all());
        $this->assertSame([1, 1], $heads->pluck('next_serial')->all());

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('ABC Traders', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('ABC Traders', AccAccount::where('code', '0201060001')->value('name'));
    }

    public function test_serial_cannot_be_set_from_the_request(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['receivable' => ['next_serial' => 500], 'advance' => ['next_serial' => 25]],
            ]))
            ->assertOk();

        $this->assertSame([1, 1], AccPartyControlHead::orderBy('id')->pluck('next_serial')->all());

        $this->chevronCustomer('ABC Traders');

        $this->assertNotNull(AccAccount::where('code', '0102040001')->first());
        $this->assertNull(AccAccount::where('code', '0102040500')->first());
    }

    public function test_changing_the_group_before_any_ledger_exists_restarts_the_serial_at_one(): void
    {
        $this->actingAs($this->superUser());
        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())->assertOk();

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
            'heads' => ['advance' => ['group_account_id' => $this->groupId('020107')]],
        ]))->assertOk();

        $this->assertSame(2, AccPartyControlHead::count());
        $this->assertSame($this->groupId('020107'), AccPartyControlHead::where('role', 'advance')->value('group_account_id'));

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('0201070002', AccAccount::where('name', 'ABC Traders')->where('party_type', 'customer')->where('code', 'like', '020107%')->value('code'));
    }

    public function test_group_must_be_a_level_three_group_of_the_right_type(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => [
                    'receivable' => ['group_account_id' => $this->groupId('0102')],
                    'advance'    => ['group_account_id' => $this->groupId('020107')],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.receivable.group_account_id']);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_receivable_group_must_be_an_asset_group(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['receivable' => ['group_account_id' => $this->groupId('020106')]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.receivable.group_account_id']);
    }

    public function test_both_roles_cannot_share_one_group(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['advance' => ['group_account_id' => $this->groupId('010204')]],
            ]))
            ->assertStatus(422);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_a_group_that_is_not_a_group_account_is_rejected(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
                'heads' => ['receivable' => ['group_account_id' => $this->acc['ar']->id]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heads.receivable.group_account_id']);
    }

    public function test_group_and_serial_are_locked_once_a_ledger_has_entries(): void
    {
        $this->actingAs($this->superUser());
        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())->assertOk();
        $this->chevronCustomer('First');

        $this->voucherEntryOn($this->ledgerIdOf('customer', 'receivable'));

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
            'heads' => ['receivable' => ['group_account_id' => $this->groupId('010201')]],
        ]))->assertStatus(422)->assertJsonValidationErrors(['heads.receivable.group_account_id']);

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())->assertOk();

        $this->assertSame(2, AccPartyControlHead::where('role', 'receivable')->value('next_serial'));
    }

    public function test_a_changed_group_moves_unused_ledgers_and_repoints_per_customer_rules(): void
    {
        $this->actingAs($this->superUser());
        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())->assertOk();
        $this->chevronCustomer('First');
        $this->chevronCustomer('Second');
        $ledger = $this->ledgerIdOf('customer', 'receivable');
        $advance = $this->ledgerIdOf('customer', 'advance');
        $rule = AccTransactionMapping::create([
            'source_type'      => 'chevron.bill', 'component' => 'line', 'match_key' => '',
            'debit_account_id' => $this->groupId('010204'), 'debit_head_type' => 'customer', 'credit_account_id' => $this->acc['sales']->id,
        ]);

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload([
            'heads' => ['receivable' => ['group_account_id' => $this->groupId('010201')]],
        ]))->assertOk()->assertJsonPath('message', 'Customer ledger heads saved. 2 ledgers moved to the new group.');

        $moved = AccAccount::findOrFail($ledger);
        $this->assertSame($this->groupId('010201'), (int) $moved->parent_id);
        $this->assertStringStartsWith('010201', $moved->code);
        $this->assertSame('First', $moved->name);
        $this->assertSame($this->groupId('020106'), (int) AccAccount::findOrFail($advance)->parent_id);
        $this->assertSame($this->groupId('010201'), (int) $rule->fresh()->debit_account_id);
    }

    public function test_company_without_party_ledgers_is_rejected(): void
    {
        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload(['company' => 'nas-freights']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company']);
    }

    public function test_user_without_edit_permission_cannot_save_heads(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();

        $this->actingAs($user)->postJson(route('admin.accounting.mappings.party-heads.save'), $this->payload())->assertForbidden();
    }

    public function test_group_picker_filters_by_level_and_type(): void
    {
        $response = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.accounts.parents', ['level' => 3, 'type' => 'liability']))
            ->assertOk();

        $codes = collect($response->json('results'))->pluck('code')->all();

        $this->assertContains('020106', $codes);
        $this->assertNotContains('010204', $codes);
        $this->assertNotContains('0201', $codes);
    }

    public function test_mapping_page_shows_the_card_with_status(): void
    {
        $this->chevronAccountsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
        $this->chevronCustomerWithoutLedger('One');
        $this->chevronCustomerWithoutLedger('Two');
        $this->partyHeads();
        $this->chevronCustomer('Three');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Customer ledger heads')
            ->assertSee('3 customers')
            ->assertSee('010204 – Accounts Receivable', false)
            ->assertSee('View ledgers')
            ->assertSee('/admin/accounting/party-ledgers?company=chevron-lines&amp;role=receivable', false)
            ->assertDontSee('partyLedgerModal', false)
            ->assertDontSee('btn-party-view', false)
            ->assertSee('Apply to customers')
            ->assertSee('data-missing="4"', false)
            ->assertDontSee('Start serial')
            ->assertDontSee('party-serial"', false);
    }

    public function test_apply_button_is_hidden_when_no_customer_ledger_is_missing(): void
    {
        $this->chevronAccountsTable();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\MoneyReceiptSource::class]));
        $this->partyHeads();
        $this->chevronCustomer('One');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertDontSee('Apply to customers');
    }

    public function test_apply_creates_the_missing_ledgers_of_existing_customers_only_once(): void
    {
        $this->chevronCustomerWithoutLedger('One');
        $this->chevronCustomerWithoutLedger('Two');
        $this->partyHeads();
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines'])
            ->assertOk()
            ->assertJsonPath('processed', 2)
            ->assertJsonPath('created', 4)
            ->assertJsonPath('errors', [])
            ->assertJsonPath('done', true);

        $this->assertSame('One', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('Two', AccAccount::where('code', '0201060002')->value('name'));

        $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines'])
            ->assertOk()
            ->assertJsonPath('created', 0);
    }

    public function test_apply_needs_saved_heads_an_enabled_company_and_edit_permission(): void
    {
        $this->chevronCustomerWithoutLedger('One');
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Save the customer ledger heads first.');
        $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'nas-freights'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company']);

        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();

        $this->actingAs($user)->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines'])->assertForbidden();
        $this->assertNull(AccAccount::where('code', '0102040001')->first());
    }

    /**
     * Ask the ledger list endpoint the way DataTables does.
     *
     * @param  array<string, mixed>  $query
     */
    private function ledgerList(array $query = []): TestResponse
    {
        return $this->actingAs($this->superUser())->getJson(route('admin.accounting.party-ledgers.index', $query + [
            'company' => 'chevron-lines', 'role' => 'receivable', 'draw' => 1, 'start' => 0, 'length' => 25,
            'search'  => ['value' => ''],
            'order'   => [['column' => 1, 'dir' => 'asc']],
            'columns' => [
                ['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'searchable' => 'false', 'orderable' => 'false'],
                ['data' => 'code', 'name' => 'code', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'customer_ref', 'name' => 'customer_ref', 'searchable' => 'true', 'orderable' => 'true'],
                ['data' => 'status_badge', 'name' => 'status_badge', 'searchable' => 'false', 'orderable' => 'true'],
            ],
        ]));
    }

    public function test_ledger_list_shows_code_name_customer_id_and_status_for_the_role(): void
    {
        $this->partyHeads();
        ChevronCustomer::create(['name' => 'ABC Traders', 'customer_id' => 'CUS-000001']);
        ChevronCustomer::create(['name' => 'Delta Foods', 'customer_id' => 'CUS-000002']);

        $response = $this->ledgerList()->assertOk()->assertJsonPath('recordsTotal', 2)->assertJsonPath('recordsFiltered', 2);
        $rows = $response->json('data');

        $this->assertSame(['0102040001', '0102040002'], array_column($rows, 'code'));
        $this->assertSame(['ABC Traders', 'Delta Foods'], array_column($rows, 'name'));
        $this->assertSame(['CUS-000001', 'CUS-000002'], array_column($rows, 'customer_ref'));
        $this->assertStringContainsString('Active', $rows[0]['status_badge']);
        $this->assertSame(1, $rows[0]['DT_RowIndex']);

        $advance = $this->ledgerList(['role' => 'advance'])->assertOk()->json('data');
        $this->assertSame(['0201060001', '0201060002'], array_column($advance, 'code'));
    }

    public function test_ledger_list_search_matches_code_name_and_customer_id(): void
    {
        $this->partyHeads();
        ChevronCustomer::create(['name' => 'ABC Traders', 'customer_id' => 'CUS-000001']);
        ChevronCustomer::create(['name' => 'Delta Foods', 'customer_id' => 'CUS-000002']);
        ChevronCustomer::create(['name' => 'Echo Textiles', 'customer_id' => 'CUS-000003']);

        $byName = $this->ledgerList(['search' => ['value' => 'delta']])->json();
        $byCode = $this->ledgerList(['search' => ['value' => '0102040003']])->json();
        $byCustomerId = $this->ledgerList(['search' => ['value' => 'CUS-000001']])->json();
        $none = $this->ledgerList(['search' => ['value' => 'nothing here']])->json();

        $this->assertSame(['Delta Foods'], array_column($byName['data'], 'name'));
        $this->assertSame(['Echo Textiles'], array_column($byCode['data'], 'name'));
        $this->assertSame(['ABC Traders'], array_column($byCustomerId['data'], 'name'));
        $this->assertSame([3, 1, 0], [$byName['recordsTotal'], $byName['recordsFiltered'], $none['recordsFiltered']]);
    }

    public function test_ledger_list_orders_long_codes_by_number_and_pages(): void
    {
        $this->partyHeads(receivableSerial: 9999);
        foreach (['Nine', 'Ten', 'Eleven'] as $name) {
            $this->chevronCustomer($name);
        }

        $asc = $this->ledgerList()->json('data');
        $desc = $this->ledgerList(['order' => [['column' => 1, 'dir' => 'desc']]])->json('data');
        $page = $this->ledgerList(['start' => 2, 'length' => 2])->json();

        $this->assertSame(['0102049999', '01020410000', '01020410001'], array_column($asc, 'code'));
        $this->assertSame(['01020410001', '01020410000', '0102049999'], array_column($desc, 'code'));
        $this->assertSame(['01020410001'], array_column($page['data'], 'code'));
        $this->assertSame(3, $page['recordsTotal']);
    }

    public function test_ledger_list_marks_a_deactivated_ledger_inactive(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $ledger = AccAccount::where('code', '0102040001')->firstOrFail();
        $voucher = AccVoucher::create(['company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date'                          => '2026-11-01', 'status' => 'posted', 'total_amount' => 10]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);
        $customer->delete();

        $rows = $this->ledgerList()->assertOk()->json('data');

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Inactive', $rows[0]['status_badge']);
    }

    public function test_ledger_list_rejects_an_unknown_company_or_role_and_needs_permission(): void
    {
        $this->partyHeads();

        $this->ledgerList(['company' => 'nas-freights'])->assertStatus(422)->assertJsonValidationErrors(['company']);
        $this->ledgerList(['role' => 'payable'])->assertStatus(422)->assertJsonValidationErrors(['role']);

        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();
        $this->actingAs($user)->getJson(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines', 'role' => 'receivable']))->assertForbidden();
    }

    public function test_the_old_list_route_no_longer_exists(): void
    {
        $this->assertFalse(Route::has('admin.accounting.mappings.party-ledgers'));
    }

    public function test_ledger_page_shows_group_counts_next_code_and_the_table(): void
    {
        $this->partyHeads();
        foreach (['One', 'Two', 'Three'] as $name) {
            $this->chevronCustomer($name);
        }

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['company' => 'chevron-lines', 'role' => 'receivable']))
            ->assertOk()
            ->assertSee('Customer ledgers')
            ->assertSee('Chevron Lines')
            ->assertSee('010204 – Accounts Receivable', false)
            ->assertSee('0102040004')
            ->assertSee('Back to Transaction Mapping')
            ->assertSee('aria-current="page"', false)
            ->assertSee('role=advance', false)
            ->assertSee('id="partyLedgerTable"', false)
            ->assertDontSee('is not set yet');
    }

    public function test_ledger_page_defaults_to_chevron_and_receivable(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('One');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index'))
            ->assertOk()
            ->assertSee('010204 – Accounts Receivable', false)
            ->assertSee('0102040002');
    }

    public function test_ledger_page_shows_the_advance_group(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('One');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['role' => 'advance']))
            ->assertOk()
            ->assertSee('020106 – Advance Receipts Against Sales', false)
            ->assertSee('0201060002');
    }

    public function test_ledger_page_without_a_saved_group_points_to_transaction_mapping(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index'))
            ->assertOk()
            ->assertSee('is not set yet')
            ->assertSee(route('admin.accounting.mappings.index'), false)
            ->assertDontSee('id="partyLedgerTable"', false);
    }

    public function test_ledger_page_rejects_an_unknown_role_and_needs_permission(): void
    {
        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.party-ledgers.index', ['role' => 'payable']))
            ->assertSessionHasErrors('role');

        $user = User::factory()->create();
        $user->forceFill(['is_super' => false])->save();
        $this->actingAs($user)->get(route('admin.accounting.party-ledgers.index'))->assertForbidden();
    }
}

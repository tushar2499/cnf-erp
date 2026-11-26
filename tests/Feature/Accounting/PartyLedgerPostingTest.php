<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccTransactionMapping;
use App\Services\Accounting\MappingResolver;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\NasFreights\CustomerBillSource;
use App\Services\Accounting\Sources\SourceEntry;
use App\Services\Accounting\Sources\SourceRegistry;

class PartyLedgerPostingTest extends AccountingTestCase
{
    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function entry(?int $partyId, string $partyName = 'ABC Traders'): SourceEntry
    {
        return new SourceEntry('chevron.bill', 1, 'chevron.bill:1', '2026-11-01', 'BILL-1', null, 'customer', $partyId, $partyName, 'Test', null, 'chevron-lines');
    }

    private function perCustomerRule(string $debitGroup, string $credit = 'sales', string $component = 'line'): AccTransactionMapping
    {
        return AccTransactionMapping::create([
            'source_type'      => 'chevron.bill', 'component' => $component, 'match_key' => '',
            'debit_account_id' => $this->groupId($debitGroup), 'credit_account_id' => $this->acc[$credit]->id,
        ]);
    }

    public function test_per_customer_head_becomes_the_customers_own_ledger_with_party_stamped(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->perCustomerRule('010204');

        $resolved = app(MappingResolver::class)->resolve($this->entry($customer->id)->addPart('line', 7000));

        $this->assertSame([], $resolved['unmapped']);
        $debit = collect($resolved['lines'])->firstWhere('debit', 7000.0);
        $credit = collect($resolved['lines'])->firstWhere('credit', 7000.0);
        $this->assertSame('0102040001', $debit['account_code']);
        $this->assertSame(['customer', $customer->id, 'ABC Traders'], [$debit['party_type'], $debit['party_id'], $debit['party_name']]);
        $this->assertSame('0401010001', $credit['account_code']);
    }

    public function test_each_customer_posts_to_their_own_ledger(): void
    {
        $this->partyHeads();
        $first = $this->chevronCustomer('First');
        $second = $this->chevronCustomer('Second');
        $this->perCustomerRule('010204');
        $resolver = app(MappingResolver::class);

        $one = $resolver->resolve($this->entry($first->id, 'First')->addPart('line', 100));
        $two = $resolver->resolve($this->entry($second->id, 'Second')->addPart('line', 200));

        $this->assertSame('0102040001', collect($one['lines'])->firstWhere('debit', 100.0)['account_code']);
        $this->assertSame('0102040002', collect($two['lines'])->firstWhere('debit', 200.0)['account_code']);
    }

    public function test_advance_head_is_used_on_the_credit_side(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        AccTransactionMapping::create([
            'source_type'      => 'chevron.bill', 'component' => 'advance_adjust', 'match_key' => '',
            'debit_account_id' => $this->groupId('020106'), 'credit_account_id' => $this->groupId('010204'),
        ]);

        $resolved = app(MappingResolver::class)->resolve($this->entry($customer->id)->addPart('advance_adjust', 3000));

        $this->assertSame('0201060001', collect($resolved['lines'])->firstWhere('debit', 3000.0)['account_code']);
        $this->assertSame('0102040001', collect($resolved['lines'])->firstWhere('credit', 3000.0)['account_code']);
    }

    public function test_negative_amount_swaps_the_customer_ledger_to_the_credit_side(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->perCustomerRule('010204');

        $resolved = app(MappingResolver::class)->resolve($this->entry($customer->id)->addPart('line', -500));

        $this->assertSame('0102040001', collect($resolved['lines'])->firstWhere('credit', 500.0)['account_code']);
        $this->assertSame('0401010001', collect($resolved['lines'])->firstWhere('debit', 500.0)['account_code']);
    }

    public function test_customer_without_a_ledger_is_reported_unmapped_with_the_reason(): void
    {
        $customer = $this->chevronCustomerWithoutLedger('ABC Traders');
        $this->partyHeads();
        $this->perCustomerRule('010204');

        $resolved = app(MappingResolver::class)->resolve($this->entry($customer->id)->addPart('line', 7000));

        $this->assertSame([], $resolved['lines']);
        $this->assertSame('ABC Traders has no ledger yet', $resolved['unmapped'][0]['reason']);
    }

    public function test_document_without_a_customer_is_reported_unmapped(): void
    {
        $this->partyHeads();
        $this->perCustomerRule('010204');

        $resolved = app(MappingResolver::class)->resolve($this->entry(null, '')->addPart('line', 7000));

        $this->assertSame('The document has no customer', $resolved['unmapped'][0]['reason']);
    }

    public function test_a_normal_ledger_rule_is_unchanged(): void
    {
        $this->partyHeads();
        $this->map('chevron.bill', 'line', 'ar', 'sales');

        $resolved = app(MappingResolver::class)->resolve($this->entry(5)->addPart('line', 1000));

        $this->assertSame('0102040000', collect($resolved['lines'])->firstWhere('debit', 1000.0)['account_code']);
    }

    public function test_head_of_another_company_does_not_resolve(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->perCustomerRule('010204');
        $entry = new SourceEntry('chevron.bill', 1, 'chevron.bill:1', '2026-11-01', 'BILL-1', null, 'customer', $customer->id, 'ABC Traders', 'Test', null, 'nas-freights');

        $resolved = app(MappingResolver::class)->resolve($entry->addPart('line', 100));

        $this->assertSame([], $resolved['lines']);
        $this->assertCount(1, $resolved['unmapped']);
    }

    public function test_rule_can_be_saved_with_a_registered_group_head(): void
    {
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class]));
        $this->partyHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.bill', 'component' => 'line',
                'debit_account_id' => $this->groupId('010204'), 'credit_account_id' => $this->acc['sales']->id,
            ])
            ->assertOk();

        $this->assertSame($this->groupId('010204'), AccTransactionMapping::first()->debit_account_id);
    }

    public function test_rule_cannot_use_a_group_that_is_not_a_registered_head(): void
    {
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class]));

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.bill', 'component' => 'line',
                'debit_account_id' => $this->groupId('010204'), 'credit_account_id' => $this->acc['sales']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);

        $this->assertSame(0, AccTransactionMapping::count());
    }

    public function test_rule_cannot_use_a_head_that_belongs_to_another_company(): void
    {
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class, CustomerBillSource::class]));
        $this->partyHeads();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'freights.customer_bill', 'component' => 'revenue',
                'debit_account_id' => $this->groupId('010204'), 'credit_account_id' => $this->acc['sales']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);
    }

    public function test_ledger_picker_pins_the_per_customer_heads_first(): void
    {
        $this->partyHeads();

        $results = $this->actingAs($this->superUser())
            ->getJson(route('admin.accounting.accounts.ledgers', ['company' => 'chevron-lines', 'with_party_heads' => 1]))
            ->assertOk()
            ->json('results');

        $this->assertSame('Per customer (auto) – Accounts Receivable (010204)', $results[0]['text']);
        $this->assertSame($this->groupId('010204').':customer', $results[0]['id']);
        $this->assertTrue($results[0]['per_party']);
        $this->assertSame('Per customer (auto) – Advance Receipts Against Sales (020106)', $results[1]['text']);
        $this->assertArrayNotHasKey('per_party', $results[2]);
    }

    public function test_ledger_picker_search_and_other_pickers_do_not_include_the_heads(): void
    {
        $this->partyHeads();
        $this->actingAs($this->superUser());

        $searched = $this->getJson(route('admin.accounting.accounts.ledgers', ['company' => 'chevron-lines', 'with_party_heads' => 1, 'q' => 'advance']))->json('results');
        $plain = $this->getJson(route('admin.accounting.accounts.ledgers'))->json('results');

        $this->assertSame('Per customer (auto) – Advance Receipts Against Sales (020106)', $searched[0]['text']);
        $this->assertCount(1, collect($searched)->where('per_party', true));
        $this->assertCount(0, collect($plain)->where('per_party', true));
    }
}

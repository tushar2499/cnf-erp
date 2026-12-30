<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccTransactionMapping;
use App\Models\Company;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\NasFreights\CustomerBillSource;
use App\Services\Accounting\Sources\NasFreights\MoneyReceiptSource;
use App\Services\Accounting\Sources\NasTrading\LcDutyAdvanceSource;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The posting rule sections of Chevron and NAS Freights are parked: left off the Transaction Mapping page until one of
 * them has a saved rule.
 */
class MappingParkedRulesTest extends AccountingTestCase
{
    private const PARKED = ['chevron.bill', 'chevron.job_expense', 'chevron.job_cost_transfer', 'chevron.money_receipt'];

    /** Wording that only makes sense while the tab has posting rule sections. */
    private const RULE_WORDING = [
        'Step 1', 'Step 2', 'Set these first.', 'Posting rules', 'posting rule', 'In a rule', 'in a rule',
        'in a Job Expense rule', 'Set the <b>Debit</b> and <b>Credit</b> head',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        $this->app->instance(SourceRegistry::class, new SourceRegistry([
            Chevron\BillSource::class,
            Chevron\JobExpenseSource::class,
            Chevron\JobCostTransferSource::class,
            Chevron\MoneyReceiptSource::class,
            CustomerBillSource::class,
            MoneyReceiptSource::class,
            LcDutyAdvanceSource::class,
        ]));
        Company::create(['name' => 'NAS Trading', 'slug' => 'nas-trading', 'type' => 'trading']);
    }

    /** The HTML of one company's tab. */
    private function tab(string $slug): string
    {
        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();
        $tab = explode('id="tab-'.$slug.'"', $html)[1];

        return explode('id="tab-', explode('id="mappingModal"', $tab)[0])[0];
    }

    public function test_the_cnf_tab_keeps_its_ledger_head_cards_and_has_no_posting_rule_section(): void
    {
        $tab = $this->tab('chevron-lines');

        foreach (['Ledger heads', 'Customer ledger heads', 'Branch parking ledger head', 'Company ledger heads'] as $card) {
            $this->assertStringContainsString($card, $tab);
        }
        foreach (self::PARKED as $source) {
            $this->assertStringNotContainsString('data-source="'.$source.'"', $tab);
        }
        foreach (self::RULE_WORDING as $wording) {
            $this->assertStringNotContainsString($wording, $tab);
        }
    }

    public function test_a_parked_section_with_a_saved_rule_still_shows_so_the_rule_can_be_changed(): void
    {
        // Even a switched-off rule locks the ledger it names, so it has to stay reachable.
        $rule = AccTransactionMapping::create([
            'source_type'      => 'chevron.money_receipt', 'component' => 'received_bill', 'match_key' => '', 'is_active' => false,
            'debit_account_id' => $this->acc['bank']->id, 'credit_account_id' => $this->acc['ar']->id,
        ]);

        $tab = $this->tab('chevron-lines');

        $this->assertStringContainsString('data-source="chevron.money_receipt"', $tab);
        $this->assertStringContainsString('data-id="'.$rule->id.'"', $tab);
        foreach (['chevron.bill', 'chevron.job_expense', 'chevron.job_cost_transfer'] as $source) {
            $this->assertStringNotContainsString('data-source="'.$source.'"', $tab);
        }
        foreach (['Step 1: Ledger heads', 'Step 2: Posting rules', 'Set the <b>Debit</b> and <b>Credit</b> head'] as $wording) {
            $this->assertStringContainsString($wording, $tab);
        }
    }

    public function test_the_nas_freights_tab_has_no_posting_rule_section(): void
    {
        $tab = $this->tab('nas-freights');

        $this->assertStringContainsString('Ledger heads', $tab);
        $this->assertStringNotContainsString('data-source="freights.', $tab);
        foreach (self::RULE_WORDING as $wording) {
            $this->assertStringNotContainsString($wording, $tab);
        }
    }

    public function test_a_saved_nas_freights_rule_brings_back_only_its_own_section(): void
    {
        $rule = $this->map('freights.customer_bill', 'revenue', 'ar', 'sales');

        $tab = $this->tab('nas-freights');

        $this->assertStringContainsString('data-source="freights.customer_bill"', $tab);
        $this->assertStringContainsString('data-id="'.$rule->id.'"', $tab);
        $this->assertStringContainsString('Step 2: Posting rules', $tab);
        $this->assertStringNotContainsString('data-source="freights.money_receipt"', $tab);
    }

    /** NAS Trading has no ledger head cards, so its posting rules are all its tab has. */
    public function test_nas_trading_keeps_its_posting_rule_sections(): void
    {
        $tab = $this->tab('nas-trading');

        $this->assertStringContainsString('data-source="trading.lc_duty_advance"', $tab);
        $this->assertStringContainsString('Posting rules', $tab);
        $this->assertStringContainsString('Set the <b>Debit</b> and <b>Credit</b> head', $tab);
    }
}

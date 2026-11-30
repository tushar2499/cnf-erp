<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Services\Accounting\PostingService;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

class AccountingActivityLogTest extends AccountingTestCase
{
    private function last(): Activity
    {
        return Activity::query()->orderByDesc('id')->firstOrFail();
    }

    private function assertLogged(string $module, string $event, string $description): Activity
    {
        $activity = $this->last();

        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);

        return $activity;
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherPayload(float $amount, string $debit = 'cash'): array
    {
        return [
            'company_id' => $this->freights->id, 'voucher_type' => 'journal', 'voucher_date' => '2026-10-05', 'narration' => 'Capital',
            'lines'      => [
                ['account_id' => $this->acc[$debit]->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $this->acc['capital']->id, 'debit' => 0, 'credit' => $amount],
            ],
        ];
    }

    public function test_chart_account_create_update_and_delete(): void
    {
        $this->actingAs($this->superUser());
        $parent = AccAccount::where('code', '050203')->firstOrFail();

        $this->postJson(route('admin.accounting.accounts.store'), [
            'parent_id' => $parent->id, 'code' => '0502030099', 'name' => 'Tea', 'nature' => 'dr',
        ])->assertOk();

        $account = AccAccount::where('code', '0502030099')->firstOrFail();
        $this->assertSame('Tea', $this->assertLogged('account', 'CREATE', 'Created account: 0502030099 Tea')->properties['attributes']['name']);

        $this->putJson(route('admin.accounting.accounts.update', $account), ['name' => 'Tea and Snacks', 'nature' => 'dr', 'is_active' => 1])->assertOk();
        $this->assertSame('Tea', $this->assertLogged('account', 'UPDATE', 'Updated account: 0502030099 Tea and Snacks')->properties['old']['name']);

        $this->deleteJson(route('admin.accounting.accounts.destroy', $account))->assertOk();
        $this->assertLogged('account', 'DELETE', 'Deleted account: 0502030099 Tea and Snacks');
    }

    public function test_a_refused_account_delete_is_not_logged(): void
    {
        $this->actingAs($this->superUser());

        $this->deleteJson(route('admin.accounting.accounts.destroy', AccAccount::where('code', '01')->firstOrFail()))->assertUnprocessable();

        $this->assertSame(0, Activity::count());
    }

    public function test_mapping_rule_create_update_and_delete_show_ledger_names(): void
    {
        $this->actingAs($this->superUser());
        $payload = [
            'source_type'      => 'freights.money_receipt', 'component' => 'received',
            'debit_account_id' => $this->acc['cash']->id, 'credit_account_id' => $this->acc['ar']->id,
        ];

        $this->postJson(route('admin.accounting.mappings.store'), $payload)->assertOk();

        $mapping = AccTransactionMapping::firstOrFail();
        $activity = $this->last();
        $this->assertSame(['account_mapping', 'CREATE'], [$activity->log_name, $activity->event]);
        $this->assertStringStartsWith('Created mapping: ', $activity->description);
        $this->assertSame('0102010001 Cash In Hand', $activity->properties['attributes']['debit_head']);
        $this->assertSame($this->freights->id, (int) $activity->company_id);

        $this->putJson(route('admin.accounting.mappings.update', $mapping), ['debit_account_id' => $this->acc['bank']->id] + $payload)->assertOk();

        $activity = $this->last();
        $this->assertSame('UPDATE', $activity->event);
        $this->assertSame(['debit_head' => '0102010001 Cash In Hand'], $activity->properties['old']);
        $this->assertSame(['debit_head' => '0102020001 MBL Tejgaon'], $activity->properties['attributes']);

        $this->deleteJson(route('admin.accounting.mappings.destroy', $mapping))->assertOk();

        $activity = $this->last();
        $this->assertSame('DELETE', $activity->event);
        $this->assertSame('0102020001 MBL Tejgaon', $activity->properties['old']['debit_head']);
    }

    public function test_manual_voucher_create_update_and_cancel(): void
    {
        $this->actingAs($user = $this->superUser());

        $this->postJson(route('admin.accounting.vouchers.store'), $this->voucherPayload(500))->assertOk();

        $voucher = AccVoucher::firstOrFail();
        $activity = $this->assertLogged('voucher', 'CREATE', "Created voucher: {$voucher->voucher_no}");
        $this->assertSame('500.00', $activity->properties['attributes']['total_amount']);
        $this->assertSame('0102010001 Cash In Hand Dr 500.00; 0303020001 Share Capital Cr 500.00', $activity->properties['attributes']['lines']);
        $this->assertSame($this->freights->id, (int) $activity->company_id);
        $this->assertTrue($activity->causer->is($user));

        $this->putJson(route('admin.accounting.vouchers.update', $voucher), $this->voucherPayload(800, 'bank'))->assertOk();

        $activity = $this->assertLogged('voucher', 'UPDATE', "Updated voucher: {$voucher->voucher_no}");
        $this->assertSame('500.00', $activity->properties['old']['total_amount']);
        $this->assertSame('800.00', $activity->properties['attributes']['total_amount']);
        $this->assertStringContainsString('MBL Tejgaon Dr 800.00', $activity->properties['attributes']['lines']);
        $this->assertArrayNotHasKey('narration', $activity->properties['attributes'], 'Only what changed.');

        $this->postJson(route('admin.accounting.vouchers.cancel', $voucher), ['reason' => 'Wrong amount'])->assertOk();

        $activity = $this->assertLogged('voucher', 'CANCEL', "Cancelled voucher: {$voucher->voucher_no}");
        $this->assertSame('posted', $activity->properties['old']['status']);
        $this->assertSame('cancelled', $activity->properties['attributes']['status']);
        $this->assertSame('Wrong amount', $activity->properties['attributes']['reason']);
    }

    public function test_a_voucher_posted_from_a_document_is_logged_once_per_voucher(): void
    {
        $this->moneyReceipt();
        $this->moneyReceipt(['receipt_no' => 'MR-0002', 'amount_received' => 1000]);
        $this->map('freights.money_receipt', 'received', 'bank', 'ar');
        $this->actingAs($user = $this->superUser());

        app(PostingService::class)->postMany($this->freights, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'), [
            ['source_type' => 'freights.money_receipt', 'ref' => 'freights.money_receipt:1'],
            ['source_type' => 'freights.money_receipt', 'ref' => 'freights.money_receipt:2'],
        ], $user->id);

        $this->assertSame(['POST', 'POST'], Activity::orderBy('id')->pluck('event')->all());
        $activity = $this->assertLogged('voucher', 'POST', 'Posted voucher: RV-2026-00002');
        $this->assertSame('MR-0002', $activity->properties['attributes']['source_document']);
    }

    public function test_setting_a_fund_ledger_shows_the_old_and_new_ledger(): void
    {
        $this->chevronAccountsTable();
        $fund = $this->chevronFundWithoutLedger('Bank', 'Main');
        $this->fundHeads();
        $this->actingAs($this->superUser());

        $this->postJson(route('admin.accounting.mappings.fund-ledgers.save', $fund), ['account_id' => $this->acc['bank']->id])->assertOk();

        $activity = $this->assertLogged('account_mapping', 'FUND_LEDGER', 'Set fund ledger: Main');
        $this->assertSame('0102020001 MBL Tejgaon', $activity->properties['attributes']['ledger']);
        $this->assertArrayNotHasKey('ledger', $activity->properties['old'] ?? []);
        $this->assertSame($this->chevron()->id, (int) $activity->company_id);
    }

    public function test_applying_ledgers_to_customers_is_logged_only_when_ledgers_are_created(): void
    {
        $this->chevronCustomerWithoutLedger('One');
        $this->partyHeads();
        $this->actingAs($this->superUser());
        $apply = fn () => $this->postJson(route('admin.accounting.mappings.party-heads.sync'), ['company' => 'chevron-lines'])->assertOk();

        $apply();

        $activity = $this->assertLogged('account_mapping', 'CUSTOMER_LEDGERS', 'Created customer ledgers: Chevron Lines');
        $this->assertSame(2, $activity->properties['attributes']['ledgers_created']);
        $this->assertSame($this->chevron()->id, (int) $activity->company_id);

        $apply();

        $this->assertSame($activity->id, $this->last()->id);
    }

    public function test_saving_ledger_heads_shows_old_and_new_groups(): void
    {
        $this->actingAs($this->superUser());
        $group = fn (string $code) => AccAccount::where('code', $code)->firstOrFail()->id;
        $save = fn (string $advance) => $this->postJson(route('admin.accounting.mappings.party-heads.save'), [
            'company' => 'chevron-lines',
            'heads'   => ['receivable' => ['group_account_id' => $group('010204')], 'advance' => ['group_account_id' => $group($advance)]],
        ])->assertOk();

        $save('020106');

        $activity = $this->assertLogged('account_mapping', 'LEDGER_HEADS', 'Saved ledger heads: Chevron Lines (customer)');
        $this->assertSame('020106 Advance Receipts Against Sales', $activity->properties['attributes']['advance']);

        $save('020107');

        $activity = $this->last();
        $this->assertSame(['advance' => '020106 Advance Receipts Against Sales'], $activity->properties['old']);
        $this->assertSame('020107 Vat Payable', $activity->properties['attributes']['advance']);
        $this->assertSame($this->chevron()->id, (int) $activity->company_id);
    }
}

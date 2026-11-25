<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Company;
use App\Services\Accounting\PartyDirectory;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\ReportService;
use Mockery;
use RuntimeException;

class PartyLedgerServiceTest extends AccountingTestCase
{
    private function service(): PartyLedgerService
    {
        return app(PartyLedgerService::class);
    }

    public function test_new_customer_gets_both_ledgers_with_group_prefix_and_first_serial(): void
    {
        $this->partyHeads();

        $customer = $this->chevronCustomer('ABC Traders');

        $receivable = AccAccount::where('code', '0102040001')->first();
        $advance = AccAccount::where('code', '0201060001')->first();

        $this->assertNotNull($receivable);
        $this->assertNotNull($advance);
        $this->assertSame('ABC Traders', $receivable->name);
        $this->assertSame('ABC Traders', $advance->name);
        $this->assertSame(AccAccount::LEVEL_LEDGER, $receivable->level);
        $this->assertFalse($receivable->is_group);
        $this->assertSame('customer', $receivable->party_type);
        $this->assertSame(['asset', 'dr'], [$receivable->type, $receivable->nature]);
        $this->assertSame(['liability', 'cr'], [$advance->type, $advance->nature]);
        $this->assertSame('010204', $receivable->parent->code);
        $this->assertSame('020106', $advance->parent->code);
        $this->assertSame(2, AccPartyLedger::where('party_id', $customer->id)->count());
    }

    public function test_serial_increases_for_each_new_customer(): void
    {
        $this->partyHeads();

        $this->chevronCustomer('First');
        $this->chevronCustomer('Second');
        $this->chevronCustomer('Third');

        $this->assertSame('Third', AccAccount::where('code', '0102040003')->value('name'));
        $this->assertSame('Third', AccAccount::where('code', '0201060003')->value('name'));
        $this->assertSame(4, AccPartyControlHead::where('role', 'receivable')->value('next_serial'));
    }

    public function test_ensure_all_creates_nothing_when_no_head_is_set_and_no_setup_is_asked_for(): void
    {
        $customer = $this->chevronCustomerWithoutLedger();

        $this->assertSame([], app(PartyLedgerService::class)->ensureAll($this->chevron(), 'customer', $customer->id, $customer->name));
        $this->assertSame(0, AccPartyControlHead::count());
        $this->assertSame(0, AccPartyLedger::count());
        $this->assertSame(0, AccAccount::where('level', 4)->where('code', 'like', '010204%')->where('code', '!=', '0102040000')->count());
    }

    public function test_ensure_is_safe_to_repeat(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer();

        $first = $this->service()->ensureAll($this->chevron(), 'customer', $customer->id, $customer->name);
        $again = $this->service()->ensureAll($this->chevron(), 'customer', $customer->id, $customer->name);

        $this->assertSame($first['receivable']->id, $again['receivable']->id);
        $this->assertSame(2, AccPartyLedger::count());
        $this->assertSame(2, AccAccount::whereIn('code', ['0102040001', '0201060001'])->count());
    }

    public function test_head_start_serial_is_used_for_the_first_ledger(): void
    {
        $this->partyHeads(receivableSerial: 50, advanceSerial: 7);

        $this->chevronCustomer();

        $this->assertNotNull(AccAccount::where('code', '0102040050')->first());
        $this->assertNotNull(AccAccount::where('code', '0201060007')->first());
    }

    public function test_an_already_used_code_is_skipped(): void
    {
        $this->partyHeads();
        AccAccount::create(['code' => '0102040001', 'name' => 'Manual', 'level' => 4, 'type' => 'asset', 'nature' => 'dr',
            'is_group'             => false, 'parent_id' => AccAccount::where('code', '010204')->value('id')]);

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('ABC Traders', AccAccount::where('code', '0102040002')->value('name'));
        $this->assertSame('ABC Traders', AccAccount::where('code', '0201060001')->value('name'));
    }

    private function manualLedger(string $code, string $groupCode = '010204'): AccAccount
    {
        $group = AccAccount::where('code', $groupCode)->firstOrFail();

        return AccAccount::create(['code' => $code, 'name' => "Manual {$code}", 'level' => 4, 'type' => $group->type, 'nature' => $group->nature,
            'is_group'                    => false, 'parent_id' => $group->id]);
    }

    public function test_next_serial_is_one_more_than_the_last_serial_in_the_group(): void
    {
        $this->partyHeads();
        $this->manualLedger('0102040050');

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('ABC Traders', AccAccount::where('code', '0102040051')->value('name'));
        $this->assertNull(AccAccount::where('code', '0102040001')->first());
        $this->assertSame('ABC Traders', AccAccount::where('code', '0201060001')->value('name'));
        $this->assertSame(52, AccPartyControlHead::where('role', 'receivable')->value('next_serial'));
    }

    public function test_last_serial_is_checked_every_time_not_only_once(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('First');

        $this->manualLedger('0102040020');
        $this->chevronCustomer('Second');
        $this->manualLedger('0102040030');
        $this->chevronCustomer('Third');

        $this->assertSame('First', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('Second', AccAccount::where('code', '0102040021')->value('name'));
        $this->assertSame('Third', AccAccount::where('code', '0102040031')->value('name'));
    }

    public function test_a_deleted_last_ledger_number_is_not_reused(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('A');
        $removed = $this->chevronCustomer('B');

        $removed->delete();
        $this->chevronCustomer('C');

        $this->assertNull(AccAccount::where('code', '0102040002')->first());
        $this->assertSame('C', AccAccount::where('code', '0102040003')->value('name'));
    }

    public function test_last_serial_check_includes_long_codes_and_deactivated_ledgers(): void
    {
        $this->partyHeads();
        $this->manualLedger('0102049999');
        $this->manualLedger('01020410000')->update(['is_active' => false]);

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('ABC Traders', AccAccount::where('code', '01020410001')->value('name'));
    }

    public function test_a_code_taken_outside_the_group_is_still_skipped(): void
    {
        $this->partyHeads();
        $this->manualLedger('0102040001', groupCode: '010202');

        $this->chevronCustomer('ABC Traders');

        $this->assertSame('ABC Traders', AccAccount::where('code', '0102040002')->value('name'));
    }

    public function test_an_existing_party_ledger_is_reused_and_nothing_new_is_created(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $before = AccAccount::count();

        $this->manualLedger('0102040500');
        $again = $this->service()->ensureAll($this->chevron(), 'customer', $customer->id, 'ABC Traders');

        $this->assertSame('0102040001', $again['receivable']->code);
        $this->assertSame($before + 1, AccAccount::count());
    }

    public function test_sync_and_preview_continue_after_the_last_serial(): void
    {
        $this->chevronCustomerWithoutLedger('Oldest');
        $this->chevronCustomerWithoutLedger('Newer');
        $this->partyHeads();
        $this->manualLedger('0102040010');
        $company = $this->chevron();

        $preview = $this->service()->preview($company, 'customer');
        $this->service()->sync($company, 'customer');

        $this->assertSame('0102040011', $preview['sample'][0]['codes']['receivable']);
        $this->assertSame('0102040012', $preview['sample'][1]['codes']['receivable']);
        $this->assertSame('Oldest', AccAccount::where('code', '0102040011')->value('name'));
        $this->assertSame('Newer', AccAccount::where('code', '0102040012')->value('name'));
    }

    public function test_numbering_continues_past_9999(): void
    {
        $this->partyHeads(receivableSerial: 9999);

        $this->chevronCustomer('Takes 9999');
        $this->chevronCustomer('Takes 10000');
        $this->chevronCustomer('Takes 10001');

        $this->assertSame('Takes 9999', AccAccount::where('code', '0102049999')->value('name'));
        $this->assertSame('Takes 10000', AccAccount::where('code', '01020410000')->value('name'));
        $this->assertSame('Takes 10001', AccAccount::where('code', '01020410001')->value('name'));
        $this->assertSame(10002, AccPartyControlHead::where('role', 'receivable')->value('next_serial'));
        $this->assertSame('Takes 10001', AccAccount::where('code', '0201060003')->value('name'));
    }

    public function test_a_failure_on_one_role_rolls_back_both_ledgers(): void
    {
        $this->partyHeads();
        $real = new PartyLedgerService(app(PartyDirectory::class));
        $service = Mockery::mock(PartyLedgerService::class, [app(PartyDirectory::class)])->makePartial();
        $service->shouldReceive('ensure')->andReturnUsing(function (AccPartyControlHead $head, int $partyId, ?string $name) use ($real) {
            if ($head->role === 'advance') {
                throw new RuntimeException('Advance failed');
            }

            return $real->ensure($head, $partyId, $name);
        });

        try {
            $service->ensureAll($this->chevron(), 'customer', 99, 'Broken');
            $this->fail('Expected the advance ledger failure to stop the pair.');
        } catch (RuntimeException $e) {
            $this->assertSame('Advance failed', $e->getMessage());
        }

        $this->assertNull(AccAccount::where('code', '0102040001')->first());
        $this->assertSame(0, AccPartyLedger::count());
        $this->assertSame(1, AccPartyControlHead::where('role', 'receivable')->value('next_serial'));
    }

    public function test_customer_save_is_not_blocked_when_ledger_creation_fails(): void
    {
        $this->partyHeads();
        $this->mock(PartyLedgerService::class, fn ($mock) => $mock->shouldReceive('ensureAll')->andThrow(new RuntimeException('boom')));

        $customer = $this->chevronCustomer('ABC Traders');

        $this->assertTrue($customer->exists);
        $this->assertSame(1, ChevronCustomer::count());
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_trial_balance_keeps_long_party_ledgers_apart_and_in_number_order(): void
    {
        $group = AccAccount::where('code', '010204')->firstOrFail();
        $company = $this->chevron();
        $number = 0;

        foreach (['0102041000' => 100, '0102041001' => 10, '01020410000' => 250] as $code => $amount) {
            $ledger = AccAccount::create(['code' => $code, 'name' => "Ledger {$code}", 'level' => 4, 'type' => 'asset', 'nature' => 'dr', 'is_group' => false, 'parent_id' => $group->id]);
            $voucher = AccVoucher::create([
                'company_id'   => $company->id, 'voucher_no' => 'JV-2026-'.str_pad((string) ++$number, 5, '0', STR_PAD_LEFT),
                'voucher_type' => 'journal', 'voucher_date' => '2026-11-10', 'status' => 'posted', 'total_amount' => $amount,
            ]);
            AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => $amount, 'credit' => 0]);
            AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $this->acc['bank']->id, 'debit' => 0, 'credit' => $amount]);
        }

        $rows = collect(app(ReportService::class)->trialBalance($company->id, '2026-11-01', '2026-11-30')['rows'])->keyBy('code');

        $this->assertSame([100.0, 10.0, 250.0], [$rows['0102041000']['debit'], $rows['0102041001']['debit'], $rows['01020410000']['debit']]);
        $this->assertSame(
            ['0102041000', '0102041001', '01020410000'],
            $rows->keys()->filter(fn ($code) => str_starts_with((string) $code, '010204'))->map(fn ($code) => (string) $code)->values()->all(),
        );
    }

    public function test_both_roles_stay_in_step(): void
    {
        $this->partyHeads();

        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->chevronCustomer($name);
        }

        $receivable = AccAccount::where('level', 4)->where('code', 'like', '010204%')->where('code', '!=', '0102040000')->orderBy('code')->pluck('name', 'code')->all();
        $advance = AccAccount::where('level', 4)->where('code', 'like', '020106%')->where('code', '!=', '0201060000')->orderBy('code')->pluck('name', 'code')->all();

        $this->assertSame(['0102040001' => 'A', '0102040002' => 'B', '0102040003' => 'C', '0102040004' => 'D'], $receivable);
        $this->assertSame(['0201060001' => 'A', '0201060002' => 'B', '0201060003' => 'C', '0201060004' => 'D'], $advance);
    }

    public function test_saving_a_customer_creates_the_ledgers_it_is_missing(): void
    {
        $early = $this->chevronCustomerWithoutLedger('Added before the heads');
        $this->partyHeads();
        $this->assertSame(0, AccPartyLedger::count());

        $early->update(['name' => 'Added before the heads (saved)']);

        $this->assertSame(2, AccPartyLedger::where('party_id', $early->id)->count());
        $this->assertSame('Added before the heads (saved)', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('Added before the heads (saved)', AccAccount::where('code', '0201060001')->value('name'));
    }

    public function test_saving_a_customer_that_already_has_ledgers_creates_nothing_new(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');

        $customer->update(['id_prefix' => 'CUS-']);

        $this->assertSame(2, AccPartyLedger::count());
        $this->assertSame(2, AccPartyControlHead::where('next_serial', 2)->count());
    }

    public function test_renaming_the_customer_renames_both_ledgers(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('Old Name');

        $customer->update(['name' => 'New Name']);

        $this->assertSame('New Name', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('New Name', AccAccount::where('code', '0201060001')->value('name'));
    }

    public function test_deleting_a_customer_without_entries_removes_the_ledgers(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer();

        $customer->delete();

        $this->assertNull(AccAccount::where('code', '0102040001')->first());
        $this->assertNull(AccAccount::where('code', '0201060001')->first());
        $this->assertSame(0, AccPartyLedger::count());
    }

    public function test_deleting_a_customer_with_entries_only_deactivates_the_ledger(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer();
        $ledger = AccAccount::where('code', '0102040001')->first();
        $voucher = AccVoucher::create([
            'company_id'   => $this->chevron()->id, 'voucher_no' => 'JV-2026-00001', 'voucher_type' => 'journal',
            'voucher_date' => '2026-11-01', 'status' => 'posted', 'total_amount' => 10,
        ]);
        AccVoucherLine::create(['voucher_id' => $voucher->id, 'account_id' => $ledger->id, 'debit' => 10, 'credit' => 0]);

        $customer->delete();

        $this->assertFalse($ledger->fresh()->is_active);
        $this->assertNull(AccAccount::where('code', '0201060001')->first());
        $this->assertSame(1, AccPartyLedger::count());
    }

    public function test_sync_creates_ledgers_for_customers_that_existed_before_the_heads(): void
    {
        $oldest = $this->chevronCustomerWithoutLedger('Oldest');
        $this->chevronCustomerWithoutLedger('Middle');
        $this->chevronCustomerWithoutLedger('Newest');
        $this->partyHeads();
        $company = $this->chevron();

        $preview = $this->service()->preview($company, 'customer');

        $this->assertSame(3, $preview['total']);
        $this->assertSame(6, $preview['to_create']);
        $this->assertSame(3, $preview['roles']['receivable']['missing']);
        $this->assertSame(['receivable' => '0102040001', 'advance' => '0201060001'], $preview['sample'][0]['codes']);
        $this->assertSame($oldest->id, $preview['sample'][0]['party_id']);
        $this->assertSame(0, AccPartyLedger::count());

        $first = $this->service()->sync($company, 'customer', 0, 2);
        $second = $this->service()->sync($company, 'customer', $first['last_id'], 2);

        $this->assertSame([2, 4, false], [$first['processed'], $first['created'], $first['done']]);
        $this->assertSame([1, 2, true], [$second['processed'], $second['created'], $second['done']]);
        $this->assertSame('Oldest', AccAccount::where('code', '0102040001')->value('name'));
        $this->assertSame('Newest', AccAccount::where('code', '0201060003')->value('name'));
    }

    public function test_sync_run_again_creates_nothing(): void
    {
        $this->chevronCustomerWithoutLedger('One');
        $this->chevronCustomerWithoutLedger('Two');
        $this->partyHeads();
        $company = $this->chevron();

        $this->service()->sync($company, 'customer');
        $again = $this->service()->sync($company, 'customer');

        $this->assertSame(0, $again['created']);
        $this->assertSame(4, AccPartyLedger::count());
        $this->assertSame(0, $this->service()->preview($company, 'customer')['to_create']);
    }

    public function test_sync_reports_a_party_that_failed_and_continues(): void
    {
        $this->chevronCustomerWithoutLedger('One');
        $this->chevronCustomerWithoutLedger('Two');
        $this->chevronCustomerWithoutLedger('Three');
        $this->partyHeads();
        $real = new PartyLedgerService(app(PartyDirectory::class));
        $service = Mockery::mock(PartyLedgerService::class, [app(PartyDirectory::class)])->makePartial();
        $service->shouldReceive('ensureAll')->andReturnUsing(function (Company $company, string $type, int $partyId, ?string $name) use ($real) {
            if ($name === 'Two') {
                throw new RuntimeException('Could not create');
            }

            return $real->ensureAll($company, $type, $partyId, $name);
        });

        $result = $service->sync($this->chevron(), 'customer');

        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('Two', $result['errors'][0]);
        $this->assertSame(4, $result['created']);
        $this->assertTrue($result['done']);
    }
}

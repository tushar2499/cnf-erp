<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ledgers of a NAS Freights customer or branch follow the record, once per business (context/plans/128).
 */
class NasFreightsLedgerObserverTest extends AccountingTestCase
{
    /**
     * @return list<string> "business role: code name" of every ledger the party has
     */
    private function ledgers(int $partyId, string $partyType = 'customer'): array
    {
        return AccPartyLedger::with('account')
            ->where(['company_id' => $this->freights->id, 'party_type' => $partyType, 'party_id' => $partyId])
            ->orderBy('id')
            ->get()
            ->map(fn (AccPartyLedger $link) => "{$link->business_type} {$link->role}: {$link->account->code} {$link->account->name}")
            ->all();
    }

    private function parkingHead(string $business): void
    {
        app(PartyLedgerService::class)->forBusiness($business)
            ->saveBranchHead($this->freights, ['group_account_id' => AccAccount::where('code', '010204')->value('id')], null);
    }

    public function test_a_new_customer_gets_the_two_ledgers_of_its_business(): void
    {
        $customer = $this->freightsCustomer('ABC Garments', 'import');

        $this->assertSame(['import receivable: 0102040001 ABC Garments_Import', 'import advance: 0201060001 ABC Garments_Import'], $this->ledgers($customer->id));
        $this->assertSame(['import', 'import'], AccPartyControlHead::pluck('business_type')->all());
    }

    public function test_a_new_customer_takes_the_ledger_the_chart_has_for_it(): void
    {
        $chartLedger = $this->oldChartLedger('0102040387', 'RPLC_RENATA PLC._Rajendrapur, Gazipur_Export');

        $customer = $this->freightsCustomer('Renata PLC', 'export');
        $mirpur = $this->freightsCustomer('Renata PLC (Mirpur)', 'export');

        $this->assertSame(
            ["export receivable: 0102040387 {$chartLedger->name}", 'export advance: 0201060001 Renata PLC_Export'],
            $this->ledgers($customer->id),
        );
        $this->assertSame('export receivable: 0102040388 Renata PLC (Mirpur)_Export', $this->ledgers($mirpur->id)[0]);
    }

    public function test_a_customer_without_a_type_gets_its_ledgers_when_the_type_is_set(): void
    {
        $customer = $this->freightsCustomer('ABC Garments', null);
        $this->assertSame([], $this->ledgers($customer->id));

        $customer->update(['business_type' => 'transport']);

        $this->assertSame(['transport receivable: 0102040001 ABC Garments_Transport', 'transport advance: 0201060001 ABC Garments_Transport'], $this->ledgers($customer->id));
    }

    /** An old customer works where it has records. Only a business whose groups are saved gives it ledgers. */
    public function test_saving_an_old_customer_gives_it_the_ledgers_it_is_missing(): void
    {
        $customer = $this->freightsCustomerWithoutLedger('Renata PLC (Mirpur)', null);
        foreach (['nas_freights_bookings', 'nas_freights_freight_bookings', 'nas_freights_freight_export_bookings'] as $table) {
            DB::table($table)->insert(['customer_id' => $customer->id]);
        }
        $this->freightsHeads('transport');
        $this->freightsHeads('export');

        $customer->update(['phone' => '029999999']);

        $this->assertSame([
            'transport receivable: 0102040001 Renata PLC (Mirpur)_Transport', 'transport advance: 0201060001 Renata PLC (Mirpur)_Transport',
            'export receivable: 0102040002 Renata PLC (Mirpur)_Export', 'export advance: 0201060002 Renata PLC (Mirpur)_Export',
        ], $this->ledgers($customer->id));
    }

    public function test_a_rename_follows_in_every_business_and_keeps_the_ending(): void
    {
        $customer = $this->freightsCustomerWithoutLedger('Old name', null);
        DB::table('nas_freights_bookings')->insert(['customer_id' => $customer->id]);
        DB::table('nas_freights_freight_bookings')->insert(['customer_id' => $customer->id]);
        $this->freightsHeads('transport');
        $this->freightsHeads('import');
        $customer->update(['phone' => '1']);

        $customer->update(['name' => 'New name']);

        $this->assertSame([
            'transport receivable: 0102040001 New name_Transport', 'transport advance: 0201060001 New name_Transport',
            'import receivable: 0102040002 New name_Import', 'import advance: 0201060002 New name_Import',
        ], $this->ledgers($customer->id));
    }

    public function test_a_changed_type_leaves_the_unused_ledgers_and_keeps_the_used_ones(): void
    {
        $customer = $this->freightsCustomer('ABC Garments', 'import');
        $this->voucherEntryOn(AccAccount::where('code', '0102040001')->value('id'));

        $customer->update(['business_type' => 'export']);

        $this->assertSame([
            'import receivable: 0102040001 ABC Garments_Import',
            'export receivable: 0102040002 ABC Garments_Export', 'export advance: 0201060001 ABC Garments_Export',
        ], $this->ledgers($customer->id));
        $this->assertTrue(AccAccount::where('code', '0102040001')->firstOrFail()->is_active);
        $this->assertSame(1, AccAccount::where('name', 'ABC Garments_Import')->count());
    }

    /** The chart had these ledgers before, so they are only given back. */
    public function test_a_ledger_from_the_chart_is_never_deleted(): void
    {
        $chartLedger = $this->oldChartLedger('0102040383', 'ABC_ABC GARMENTS LTD._Dhaka_Import');
        $moved = $this->freightsCustomer('ABC Garments Limited', 'import');
        $this->assertTrue(AccPartyLedger::where('account_id', $chartLedger->id)->exists());

        $moved->update(['name' => 'Another name', 'business_type' => 'export']);

        $this->assertSame('ABC_ABC GARMENTS LTD._Dhaka_Import', $chartLedger->fresh()?->name);
        $this->assertFalse(AccPartyLedger::where('account_id', $chartLedger->id)->exists());

        $this->freightsCustomer('ABC Garments Ltd', 'import')->delete();

        $this->assertNotNull($chartLedger->fresh());
        $this->assertFalse(AccPartyLedger::where('account_id', $chartLedger->id)->exists());
        $this->assertFalse(AccAccount::where('name', 'ABC Garments Ltd_Import')->exists());
    }

    public function test_a_deleted_customer_drops_unused_ledgers_and_keeps_a_used_one_inactive(): void
    {
        $customer = $this->freightsCustomer('ABC Garments', 'import');
        $this->voucherEntryOn(AccAccount::where('code', '0102040001')->value('id'));

        $customer->delete();

        $this->assertSame(['import receivable: 0102040001 ABC Garments_Import'], $this->ledgers($customer->id));
        $this->assertFalse(AccAccount::where('code', '0102040001')->firstOrFail()->is_active);
        $this->assertFalse(AccAccount::where('code', '0201060001')->exists());
    }

    public function test_the_customer_and_the_branch_are_saved_even_when_the_ledgers_fail(): void
    {
        Schema::drop('acc_party_ledgers');
        Schema::drop('acc_party_control_heads');

        $customer = $this->freightsCustomer('ABC Garments', 'import');
        $customer->update(['name' => 'Renamed', 'business_type' => 'export']);
        $branch = NasFreightsBranch::create(['name' => 'Head Office']);
        $branch->update(['name' => 'Corporate']);

        $this->assertSame('Renamed', NasFreightsCustomer::findOrFail($customer->id)->name);
        $this->assertSame('Corporate', NasFreightsBranch::findOrFail($branch->id)->name);

        $customer->delete();
        $branch->delete();

        $this->assertSame([0, 0], [NasFreightsCustomer::count(), NasFreightsBranch::count()]);
    }

    /** One business whose group is broken does not cost the other its ledger. */
    public function test_a_failure_in_one_business_leaves_the_others_working(): void
    {
        $this->parkingHead('transport');
        $this->parkingHead('export');
        Schema::withoutForeignKeyConstraints(fn () => AccPartyControlHead::where('business_type', 'transport')->update(['group_account_id' => 999999]));

        $branch = NasFreightsBranch::create(['name' => 'Head Office']);

        $this->assertSame(['export parking: 0102040001 Job In Work in Process Parking_Head Office_Export'], $this->ledgers($branch->id, 'branch'));
    }

    public function test_a_branch_has_a_parking_ledger_in_every_business_whose_head_is_saved(): void
    {
        $this->parkingHead('import');
        $this->parkingHead('export');

        $branch = NasFreightsBranch::create(['name' => 'Head Office']);
        $this->assertSame([
            'import parking: 0102040001 Job In Work in Process Parking_Head Office_Import',
            'export parking: 0102040002 Job In Work in Process Parking_Head Office_Export',
        ], $this->ledgers($branch->id, 'branch'));

        $branch->update(['name' => 'Corporate']);
        $this->assertSame([
            'import parking: 0102040001 Job In Work in Process Parking_Corporate_Import',
            'export parking: 0102040002 Job In Work in Process Parking_Corporate_Export',
        ], $this->ledgers($branch->id, 'branch'));

        $branch->delete();
        $this->assertSame([], $this->ledgers($branch->id, 'branch'));
        $this->assertFalse(AccAccount::where('name', 'like', '%Corporate%')->exists());
    }

    public function test_the_sync_command_needs_the_business_of_nas_freights(): void
    {
        $this->freightsCustomerWithoutLedger('ABC Garments', 'import');
        $this->freightsCustomerWithoutLedger('Delta Foods', 'export');
        $this->oldChartLedger('0102040300', 'ABC Garments_Import');
        $this->freightsHeads('import');

        $this->artisan('accounting:sync-party-ledgers', ['company' => 'nas-freights'])
            ->expectsOutputToContain('Set --business to one of these: transport, import, export.')->assertFailed();
        $this->artisan('accounting:sync-party-ledgers', ['company' => 'chevron-lines', '--business' => 'import'])
            ->expectsOutputToContain('These ledgers are not split into businesses.')->assertFailed();
        $this->artisan('accounting:sync-party-ledgers', ['company' => 'nas-freights', '--business' => 'import', '--dry-run' => true])
            ->expectsOutputToContain('1 customers, 2 ledgers missing.')
            ->expectsOutputToContain('0102040300, 0201060001')->assertSuccessful();
        $this->assertSame(0, AccPartyLedger::count());

        $this->artisan('accounting:sync-party-ledgers', ['company' => 'nas-freights', '--business' => 'import'])
            ->expectsOutputToContain('Created 1 ledgers. 1 taken from the chart.')->assertSuccessful();
        $this->assertSame(['import', 'import'], AccPartyLedger::pluck('business_type')->all());
    }
}

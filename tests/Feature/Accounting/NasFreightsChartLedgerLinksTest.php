<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Services\Accounting\PartyLedgerService;

/**
 * The migration that links five NAS Freights customers to the ledgers the chart has under another spelling
 * (context/plans/128, Q1).
 */
class NasFreightsChartLedgerLinksTest extends AccountingTestCase
{
    private const PADMA = 'PLTL_PADMA LAMI TUBE LTD._Jamur, Muchipara, Hemayetpur Savar, Dhaka-1340, Bangladesh._Import';

    /** customer ID => [name, business, code of its receivable ledger, name of both ledgers] */
    private const CUSTOMERS = [
        'CUS-000084'  => ['Alpha Logistics Ltd.', 'transport', '0102040416', 'ALL_ALPHA LOGISTICS LTD.'],
        'CUS-000092'  => ['PADMA LAMITUBE LIMITED', 'import', '0102040383', self::PADMA],
        'CUS-0000064' => ['Renata PLC (Mirpur)', 'import', '0102040381', 'RPLC_RENATA PLC._PLOT NO. 1 MILK VITA ROAD, SECTION -7 MIRPUR, DHAKA-1206, BANGLADESH._Import'],
        'CUS-000090'  => ['ADVANCED CHENICAL INDUSTRIES LTD', 'export', '0102040428', 'ADVANCED CHEMICAL INDUSTRIES LTD._P.O. BOX 7218 245 TEJGAON INDUSTRIAL AREA DHAKA-1208, BANGLADESH_Export'],
        'CUS-0000046' => ['Square pharmaceuticals Limited', 'export', '0102040402', 'SQP_SQUARE PHARMACEUTICAL_Export'],
    ];

    private function migration(): object
    {
        return require database_path('migrations/2026_12_30_002425_link_nas_freights_customers_to_chart_ledgers.php');
    }

    /**
     * The five customers and their ten ledgers, as the group's data has them.
     */
    private function createCustomersAndLedgers(): void
    {
        foreach (self::CUSTOMERS as $customerId => [$name, , $code, $ledgerName]) {
            $this->freightsCustomerWithoutLedger($name, null, ['customer_id' => $customerId]);
            $this->oldChartLedger($code, $ledgerName);
            $this->oldChartLedger('020106'.substr($code, 6), $ledgerName);
        }
    }

    /**
     * @return list<string>
     */
    private function links(): array
    {
        return AccPartyLedger::with('account')->orderBy('id')->get()
            ->map(fn (AccPartyLedger $link) => "{$link->company_id} {$link->party_type} {$link->business_type} {$link->party_id} {$link->role} {$link->account->code}")
            ->all();
    }

    public function test_each_customer_gets_both_ledgers_in_its_business(): void
    {
        $this->createCustomersAndLedgers();

        $this->migration()->up();

        $expected = [];
        foreach (array_values(self::CUSTOMERS) as $i => [, $business, $code]) {
            $expected[] = "{$this->freights->id} customer {$business} ".($i + 1)." receivable {$code}";
            $expected[] = "{$this->freights->id} customer {$business} ".($i + 1).' advance 020106'.substr($code, 6);
        }
        $this->assertSame($expected, $this->links());

        $this->migration()->up();

        $this->assertSame($expected, $this->links());
    }

    public function test_a_missing_customer_and_a_missing_ledger_are_skipped(): void
    {
        $this->freightsCustomerWithoutLedger('PADMA LAMITUBE LIMITED', 'import', ['customer_id' => 'CUS-000092']);
        $this->freightsCustomerWithoutLedger('Another customer with this ID', 'transport', ['customer_id' => 'CUS-000084']);
        $this->oldChartLedger('0102040383', self::PADMA);
        $this->oldChartLedger('0102040416', 'ALL_ALPHA LOGISTICS LTD.');

        $this->migration()->up();

        $this->assertSame(["{$this->freights->id} customer import 1 receivable 0102040383"], $this->links());
    }

    public function test_a_linked_ledger_and_a_linked_customer_are_left_alone(): void
    {
        $this->createCustomersAndLedgers();
        $padma = 2;
        $taken = AccAccount::where('code', '0102040383')->firstOrFail();
        AccPartyLedger::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'party_id' => 7, 'role' => 'receivable', 'account_id' => $taken->id]);
        $own = $this->oldChartLedger('0201060900', 'PADMA LAMITUBE LIMITED_Import');
        AccPartyLedger::create([
            'company_id' => $this->freights->id, 'party_type' => 'customer', 'business_type' => 'import', 'party_id' => $padma,
            'role'       => 'advance', 'account_id' => $own->id,
        ]);

        $this->migration()->up();

        $this->assertSame([$own->id], AccPartyLedger::where(['company_id' => $this->freights->id, 'party_id' => $padma])->pluck('account_id')->all());
        $this->assertSame(1, AccPartyLedger::where('account_id', $taken->id)->count());
        $this->assertSame(10, AccPartyLedger::count());
    }

    public function test_rolling_back_removes_these_links_and_no_ledger(): void
    {
        $this->createCustomersAndLedgers();
        $this->freightsCustomer('Another customer', 'import');
        $ledgers = AccAccount::count();
        $this->migration()->up();
        $this->assertSame(12, AccPartyLedger::count());

        $this->migration()->down();

        $this->assertSame(['Another customer_Import', 'Another customer_Import'], AccPartyLedger::with('account')->get()->map(fn (AccPartyLedger $link) => $link->account->name)->all());
        $this->assertSame($ledgers, AccAccount::count());
    }

    /** What the links are for: "Apply to customers" makes no second ledger for these customers. */
    public function test_apply_creates_no_ledger_for_a_linked_customer(): void
    {
        $this->createCustomersAndLedgers();
        AccAccount::where('code', '0102040383')->firstOrFail();
        $this->freightsCustomerWithoutLedger('Delta Foods', 'import');
        $padma = $this->freightsCustomerWithoutLedger('A second import customer', 'import');
        $this->migration()->up();
        $this->freightsHeads('import');

        $result = app(PartyLedgerService::class)->forBusiness('import')->sync($this->freights, 'customer');

        $this->assertSame([4, 0], [$result['created'], $result['attached']]);
        $this->assertTrue(AccPartyLedger::where('party_id', $padma->id)->exists());
        $this->assertFalse(AccAccount::where('name', 'PADMA LAMITUBE LIMITED_Import')->exists());
    }
}

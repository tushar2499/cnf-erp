<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Chevron\ChevronCustomer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The migration that adds the ledgers the group chart workbook had and the chart of accounts lacked.
 */
class ChartWorkbookLedgersMigrationTest extends AccountingTestCase
{
    /** Ledgers the migration lists, without the customers' ones. */
    private const LISTED = 176;

    private const MARIKO = 'MBL_MARIKO BANGLADESH LIMITED_SHIRIRCHALA';

    protected function setUp(): void
    {
        parent::setUp();

        $this->group('020101', 'Accounts Payable', '0201', 'liability', 'cr');
        $this->group('020102', 'Bank Current Liabilities', '0201', 'liability', 'cr');
        $this->group('020104', 'Income Tax Payable', '0201', 'liability', 'cr');
        $this->group('020109', 'Loan From Others', '0201', 'liability', 'cr');
        $this->group('0601', 'Contra', null, 'asset', 'dr', 2);
        $this->group('060101', 'Contra Assets', '0601', 'asset', 'dr');
        $this->ledger('0102040430', self::MARIKO, '010204');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_27_011847_add_missing_ledgers_from_chart_workbook.php');
    }

    private function group(string $code, string $name, ?string $parent, string $type, string $nature, int $level = 3): void
    {
        AccAccount::create([
            'code'      => $code, 'name' => $name, 'level' => $level, 'type' => $type, 'nature' => $nature, 'is_group' => true,
            'parent_id' => $parent ? AccAccount::where('code', $parent)->value('id') : null,
        ]);
    }

    private function ledger(string $code, string $name, string $groupCode): AccAccount
    {
        $group = AccAccount::where('code', $groupCode)->firstOrFail();

        return AccAccount::create([
            'code'     => $code, 'name' => $name, 'level' => 4, 'type' => $group->type, 'nature' => $group->nature,
            'is_group' => false, 'parent_id' => $group->id,
        ]);
    }

    private function account(string $code): AccAccount
    {
        return AccAccount::where('code', $code)->firstOrFail();
    }

    /**
     * @return array<string, string> role => ledger name
     */
    private function ledgerNamesOf(string $customerName): array
    {
        return DB::table('acc_party_ledgers as l')
            ->join('acc_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.party_type', 'customer')
            ->where('l.party_id', ChevronCustomer::where('name', $customerName)->value('id'))
            ->pluck('a.name', 'l.role')
            ->all();
    }

    public function test_it_adds_every_listed_ledger_under_its_group(): void
    {
        $before = AccAccount::count();

        $this->migration()->up();

        // The listed ledgers, and two for each of the two new customers.
        $this->assertSame($before + self::LISTED + 4, AccAccount::count());

        $supplier = $this->account('0201010001');
        $this->assertSame('Linkers Travels (Pvt) Ltd.', $supplier->name);
        $this->assertSame('supplier', $supplier->party_type);
        $this->assertSame($this->account('020101')->id, $supplier->parent_id);
        $this->assertSame('cr', $supplier->nature);

        // The second use of a workbook code gets a code of its own.
        $this->assertSame('PIL BANGLADESH LIMITED_Export', $this->account('0201010098')->name);
        $this->assertSame('M/S. SAMKAN PARIBAHAN TRADE SYNDICATE', $this->account('0201010161')->name);

        $this->assertSame('Acceptance Loan For Ab Bank', $this->account('0201020003')->name);
        $this->assertSame('Provident Fund Loan - Payable', $this->account('0201090001')->name);
        $this->assertNull($this->account('0303020004')->party_type);
        $this->assertSame('dr', $this->account('0601010022')->nature);
    }

    public function test_it_adds_the_two_customers_with_workbook_ledger_names(): void
    {
        $this->migration()->up();

        $full = 'A Z FOOD TECH. LTD._BORO MONOHORIA ATI BAZAR, KERANIGONG, DHAKA-1312_Import';
        $this->assertEquals(['receivable' => $full, 'advance' => $full], $this->ledgerNamesOf('A Z FOOD TECH. LTD.'));
        $this->assertEquals(
            ['receivable' => 'SQUARE PHARMACEUTICALS KENYA EPZ LIMITED', 'advance' => 'SQUARE PHARMACEUTICALS KENYA EPZ LIMITED_Export'],
            $this->ledgerNamesOf('SQUARE PHARMACEUTICALS KENYA EPZ LIMITED'),
        );
    }

    public function test_it_corrects_the_misspelt_name(): void
    {
        $this->migration()->up();

        $this->assertSame('MBL_MARICO BANGLADESH LIMITED_SHIRIRCHALA', $this->account('0102040430')->name);
    }

    public function test_a_taken_code_moves_on_and_an_existing_name_is_not_added_again(): void
    {
        $this->ledger('0201010001', 'Somebody Else', '020101');
        $this->ledger('0201010500', 'Reliance Insurance Plc.', '020101');

        $this->migration()->up();

        $this->assertSame('Somebody Else', $this->account('0201010001')->name);
        $this->assertSame(1, AccAccount::where('name', 'Linkers Travels (Pvt) Ltd.')->count());
        $this->assertNotSame('0201010001', AccAccount::where('name', 'Linkers Travels (Pvt) Ltd.')->value('code'));
        $this->assertSame(1, AccAccount::where('name', 'Reliance Insurance Plc.')->count());
        $this->assertSame(0, AccAccount::where('code', '0201010002')->count());
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $this->migration()->up();
        $accounts = AccAccount::count();
        $customers = ChevronCustomer::count();

        $this->migration()->up();

        $this->assertSame($accounts, AccAccount::count());
        $this->assertSame($customers, ChevronCustomer::count());
    }

    public function test_down_removes_the_added_ledgers_but_keeps_used_ones_and_customers(): void
    {
        $before = AccAccount::count();
        $this->migration()->up();
        $used = $this->account('0201010001');
        $this->voucherEntryOn($used->id);

        $this->migration()->down();

        // Kept: the ledger with an entry and the four customer ledgers.
        $this->assertSame($before + 5, AccAccount::count());
        $this->assertModelExists($used);
        $this->assertSame(self::MARIKO, $this->account('0102040430')->name);
        $this->assertSame(2, ChevronCustomer::count());
    }

    public function test_it_does_nothing_without_the_chart_groups(): void
    {
        DB::table('acc_accounts')->update(['is_group' => false]);
        $before = AccAccount::count();

        $this->migration()->up();

        $this->assertSame($before, AccAccount::count());
        $this->assertSame(0, ChevronCustomer::count());
    }
}

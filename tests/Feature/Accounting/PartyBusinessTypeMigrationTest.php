<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

/**
 * The business of a ledger head and of a party's ledger (context/plans/128). The test base has already run the
 * migration once.
 */
class PartyBusinessTypeMigrationTest extends AccountingTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_12_29_235016_add_business_type_to_acc_party_tables.php');
    }

    private function createHead(string $business): AccPartyControlHead
    {
        return AccPartyControlHead::create([
            'company_id'       => $this->freights->id, 'party_type' => 'customer', 'business_type' => $business, 'role' => 'receivable',
            'group_account_id' => AccAccount::where('code', '010204')->value('id'),
        ]);
    }

    public function test_rows_saved_before_the_migration_belong_to_no_business(): void
    {
        $this->migration()->down();
        $this->partyHeads();
        $this->chevronCustomer('ABC Traders');

        $this->migration()->up();

        $this->assertSame(['', ''], AccPartyControlHead::pluck('business_type')->all());
        $this->assertSame(['', ''], AccPartyLedger::pluck('business_type')->all());
    }

    /** Older migrations add Chevron customers, and they can run first. */
    public function test_chevron_customers_get_their_ledgers_before_the_migration_has_run(): void
    {
        $this->migration()->down();

        $this->chevronCustomer('ABC Traders');

        $this->assertSame(['0102040001', '0201060001'], AccAccount::where('name', 'ABC Traders')->orderBy('code')->pluck('code')->all());
        $this->assertSame(2, AccPartyLedger::count());
    }

    public function test_it_can_run_twice(): void
    {
        $this->partyHeads();

        $this->migration()->up();

        $this->assertSame(2, AccPartyControlHead::count());
        $this->assertTrue(Schema::hasIndex('acc_party_control_heads', 'acc_party_heads_business_unique'));
        $this->assertTrue(Schema::hasIndex('acc_party_ledgers', 'acc_party_ledgers_business_unique'));
        $this->assertFalse(Schema::hasIndex('acc_party_control_heads', 'acc_party_heads_unique'));
        $this->assertFalse(Schema::hasIndex('acc_party_ledgers', 'acc_party_ledgers_party_unique'));
    }

    public function test_a_role_is_saved_once_per_business(): void
    {
        foreach (['transport', 'import', 'export'] as $business) {
            $this->createHead($business);
        }
        $this->assertSame(3, AccPartyControlHead::count());

        $this->expectException(UniqueConstraintViolationException::class);

        $this->createHead('import');
    }

    public function test_rolling_back_removes_the_rows_of_the_businesses_and_keeps_every_ledger(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('ABC Traders');
        $this->freightsCustomer('ABC Garments', 'import');
        $this->assertSame(4, AccPartyLedger::count());
        $ledgers = AccAccount::count();

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('acc_party_control_heads', 'business_type'));
        $this->assertFalse(Schema::hasColumn('acc_party_ledgers', 'business_type'));
        $this->assertTrue(Schema::hasIndex('acc_party_control_heads', 'acc_party_heads_unique'));
        $this->assertTrue(Schema::hasIndex('acc_party_ledgers', 'acc_party_ledgers_party_unique'));
        $this->assertSame([$this->chevron()->id], AccPartyControlHead::distinct()->pluck('company_id')->all());
        $this->assertSame([$this->chevron()->id], AccPartyLedger::distinct()->pluck('company_id')->all());
        $this->assertSame($ledgers, AccAccount::count());
    }
}

<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The migrations that move the three old account tables into acc_funds (context/plans/071).
 */
class FundTableMigrationTest extends AccountingTestCase
{
    private const DOCUMENTS = [
        'chevron_money_receipt_items'               => 'account_id',
        'nas_freights_freight_export_booking_bills' => 'bank_id',
        'nas_trading_lcs'                           => 'opening_bank_id',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Company::create(['name' => 'NAS Trading', 'slug' => 'nas-trading', 'type' => 'trading']);
        $this->oldTables();
    }

    /** The old account tables as they are on a real database, and three kinds of document that use them. */
    private function oldTables(): void
    {
        Schema::drop('chevron_accounts');
        Schema::create('chevron_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_no')->nullable();
            $table->string('account_name');
            $table->string('bank_name')->nullable();
            $table->string('branch_name')->nullable();
            $table->string('account_type')->default('Bank');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('nas_freights_banks', function (Blueprint $table) {
            $table->id();
            $table->string('account_name');
            $table->string('account_number');
            $table->string('account_type', 50);
            $table->string('bank_name');
            $table->string('bank_branch')->nullable();
            $table->string('routing_number', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('nas_trading_banks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('branch')->nullable();
            $table->string('swift_code')->nullable();
            $table->string('account_no')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });
        foreach (self::DOCUMENTS as $name => $column) {
            Schema::create($name, function (Blueprint $table) use ($column) {
                $table->id();
                $table->unsignedBigInteger($column)->nullable();
            });
        }

        DB::table('chevron_accounts')->insert([
            ['id' => 7, 'account_no' => '1361-122406-000', 'account_name' => 'Chevron', 'account_type' => 'Bank'],
            ['id' => 9, 'account_no' => 'CASH-1', 'account_name' => 'Petty Cash', 'account_type' => 'Cash'],
        ]);
        DB::table('nas_freights_banks')->insert([
            'id'        => 7, 'account_name' => 'NAS Freights', 'account_number' => '1361-122406-000', 'account_type' => 'CD',
            'bank_name' => 'MTB', 'bank_branch' => 'Motijheel', 'routing_number' => '125',
        ]);
        DB::table('nas_trading_banks')->insert([
            ['id' => 1, 'name' => 'City Bank', 'swift_code' => 'CIBL', 'status' => 'Active'],
            ['id' => 2, 'name' => 'Old Bank', 'swift_code' => null, 'status' => 'Inactive'],
        ]);
        DB::table('chevron_money_receipt_items')->insert([['id' => 1, 'account_id' => 9], ['id' => 2, 'account_id' => 404]]);
        DB::table('nas_freights_freight_export_booking_bills')->insert(['id' => 1, 'bank_id' => 7]);
        DB::table('nas_trading_lcs')->insert(['id' => 1, 'opening_bank_id' => 2]);
    }

    private function migration(string $name): Migration
    {
        return require database_path("migrations/2026_12_26_{$name}.php");
    }

    private function migrate(): void
    {
        foreach (['131022_copy_fund_accounts_into_acc_funds', '131024_add_fund_id_to_fund_documents', '131026_fill_fund_id_on_fund_documents'] as $name) {
            $this->migration($name)->up();
        }
    }

    private function fundId(string $source, int $legacyId): int
    {
        return (int) DB::table('acc_funds')->where('legacy_source', $source)->where('legacy_id', $legacyId)->value('id');
    }

    public function test_the_accounts_are_copied_once_and_the_documents_point_at_the_copies(): void
    {
        Log::spy();

        $this->migrate();
        $this->migrate();

        $this->assertSame(5, DB::table('acc_funds')->count());
        $this->assertSame([7, 9], DB::table('acc_funds')->where('legacy_source', 'chevron_accounts')->orderBy('id')->pluck('id')->all(), 'Chevron keeps its ids.');

        $freights = DB::table('acc_funds')->find($this->fundId('nas_freights_banks', 7));
        $this->assertSame(['1361-122406-000', 'CD', 'Motijheel', '125'], [$freights->account_no, $freights->account_category, $freights->branch_name, $freights->routing_number]);
        $this->assertSame(0, (int) DB::table('acc_funds')->where('account_name', 'Old Bank')->value('is_active'));

        $this->assertSame(9, (int) DB::table('chevron_money_receipt_items')->where('id', 1)->value('fund_id'));
        $this->assertSame($freights->id, (int) DB::table('nas_freights_freight_export_booking_bills')->value('fund_id'));
        $this->assertSame($this->fundId('nas_trading_banks', 2), (int) DB::table('nas_trading_lcs')->value('opening_fund_id'));

        $this->assertNull(DB::table('chevron_money_receipt_items')->where('id', 2)->value('fund_id'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'deleted account') && str_contains($message, 'ids 2'))->atLeast()->once();
        $this->assertSame(2, DB::table('chevron_accounts')->count(), 'The old rows stay.');
    }

    public function test_a_repeated_account_number_stops_the_copy_and_keeps_nothing(): void
    {
        DB::table('nas_freights_banks')->insert(['id' => 8, 'account_name' => 'Again', 'account_number' => '1361-122406-000', 'account_type' => 'CD', 'bank_name' => 'MTB']);

        try {
            $this->migration('131022_copy_fund_accounts_into_acc_funds')->up();
            $this->fail('The copy must stop.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1361-122406-000', $e->getMessage());
        }

        $this->assertSame(0, DB::table('acc_funds')->count());
    }

    public function test_the_other_companies_get_chevrons_fund_heads_only_where_they_have_none(): void
    {
        $this->fundHeads(5, 5);
        $group = AccPartyControlHead::where('role', 'cash')->value('group_account_id');
        $own = AccPartyControlHead::create([
            'company_id' => $this->freights->id, 'party_type' => 'fund', 'role' => 'bank', 'group_account_id' => $group, 'next_serial' => 3,
        ]);

        $migration = $this->migration('131027_copy_chevron_fund_heads_to_other_companies');
        $migration->up();
        $migration->up();

        $this->assertSame(6, AccPartyControlHead::count());
        $this->assertSame([$group, 3], [$own->fresh()->group_account_id, $own->fresh()->next_serial]);
        $this->assertSame([5, 5], AccPartyControlHead::where('company_id', $this->chevron()->id)->pluck('next_serial')->all());
    }
}

<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\User;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\Sources\NasFreights;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The full migration chain is MySQL-only, so each test builds just the tables it needs:
 * users, companies, the accounting tables, two NAS Freights source tables and its customers and branches.
 */
abstract class AccountingTestCase extends TestCase
{
    protected Company $freights;

    /** @var array<string, AccAccount> */
    protected array $acc = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Accounting writes are logged, so every accounting test needs the activity log table.
        $this->createActivityLogTable();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->nullable();
            $table->string('logo')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_customer_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('bill_no');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->date('bill_date');
            $table->decimal('tds_amount', 15, 2)->default(0);
            $table->decimal('ait_amount', 15, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('Submitted');
            $table->timestamps();
        });

        Schema::create('nas_freights_transport_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('receipt_no');
            $table->date('receipt_date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('party_name')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('nas_freights_transport_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type');
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('nas_freights_transport_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        $this->createNasFreightsPartyTables();

        (require database_path('migrations/2026_11_16_115343_create_acc_accounts_table.php'))->up();
        (require database_path('migrations/2026_11_16_120303_create_acc_vouchers_and_mappings_tables.php'))->up();
        (require database_path('migrations/2026_11_24_142856_create_acc_party_ledgers_tables.php'))->up();
        (require database_path('migrations/2026_11_24_150708_widen_next_serial_on_acc_party_control_heads.php'))->up();
        (require database_path('migrations/2026_12_29_235016_add_business_type_to_acc_party_tables.php'))->up();
        (require database_path('migrations/2026_11_25_125251_add_head_types_to_acc_transaction_mappings_table.php'))->up();

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_main')->default(false);
            $table->timestamps();
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('customer_id')->nullable();
            $table->string('id_prefix')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('branch_id')->nullable();
            foreach (['owner_name', 'address', 'phone', 'fax', 'mobile', 'email', 'sales_person', 'vat_id', 'identity_type', 'tin_bin_nid',
                'contact_person_details', 'country', 'division', 'district', 'city', 'region', 'postal_code', 'pay_type', 'portal_password', 'taxscope'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('status')->default('Active');
            foreach (['discount', 'commission', 'credit_limit', 'security_deposit', 'advance_balance'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->integer('limit_days')->default(0);
            $table->integer('maturity_days')->default(0);
            $table->timestamps();
        });

        $this->app->instance(SourceRegistry::class, new SourceRegistry([
            NasFreights\CustomerBillSource::class,
            NasFreights\MoneyReceiptSource::class,
        ]));

        // The mapping screens read the shared fund table, with or without funds on it.
        $this->fundsTable();

        // The services write while setting a test up, so the columns are needed before then.
        $this->addAuditColumns();

        $this->freights = Company::create(['name' => 'NAS Freights', 'slug' => 'nas-freights', 'type' => 'freight']);
        Company::create(['name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);

        $this->buildChart();
    }

    /**
     * The branches and customers of NAS Freights, and the records that show in which business a customer without a
     * type works. The mapping page counts them for the Transport, Import and Export tabs.
     */
    private function createNasFreightsPartyTables(): void
    {
        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            foreach (['code', 'address', 'phone', 'sea_license_no', 'air_license_no', 'road_license_no'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('business_type', 20)->nullable();
            $table->string('customer_id')->nullable();
            $table->string('name');
            foreach (['id_prefix', 'customer_group', 'mushak_customer_name', 'owner_name', 'address', 'mushak_address', 'phone', 'fax', 'mobile',
                'email', 'sales_person', 'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid', 'contact_person_details', 'country',
                'division', 'district', 'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password', 'taxscope',
                'prefix'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('status')->default('Active');
            foreach (['discount', 'commission', 'credit_limit', 'security_deposit'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->integer('limit_days')->default(0);
            $table->integer('maturity_days')->default(0);
            $table->timestamps();
        });

        foreach (['nas_freights_bookings', 'nas_freights_freight_bookings', 'nas_freights_freight_export_bookings'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('type');
            $table->timestamps();
        });
    }

    private function buildChart(): void
    {
        $tree = [
            ['01', 'Asset', 1, 'asset', 'dr', null], ['0102', 'Current Assets', 2, 'asset', 'dr', '01'],
            ['010201', 'Cash at Office', 3, 'asset', 'dr', '0102'], ['010202', 'Cash At Bank', 3, 'asset', 'dr', '0102'],
            ['010204', 'Accounts Receivable', 3, 'asset', 'dr', '0102'],
            ['02', 'Liability', 1, 'liability', 'cr', null], ['0201', 'Current Liabilities', 2, 'liability', 'cr', '02'],
            ['020106', 'Advance Receipts Against Sales', 3, 'liability', 'cr', '0201'],
            ['020107', 'Vat Payable', 3, 'liability', 'cr', '0201'],
            ['03', 'Equity Capital', 1, 'equity', 'cr', null], ['0303', 'Owners Equity', 2, 'equity', 'cr', '03'],
            ['030302', 'Share Capital', 3, 'equity', 'cr', '0303'],
            ['04', 'Income', 1, 'income', 'cr', null], ['0401', 'Direct Income', 2, 'income', 'cr', '04'],
            ['040101', 'Sales Accounts', 3, 'income', 'cr', '0401'],
            ['05', 'Expense', 1, 'expense', 'dr', null], ['0502', 'Indirect Expenses', 2, 'expense', 'dr', '05'],
            ['050203', 'Administrative Expenses', 3, 'expense', 'dr', '0502'],
        ];
        $ids = [];
        foreach ($tree as [$code, $name, $level, $type, $nature, $parent]) {
            $ids[$code] = AccAccount::create(['code' => $code, 'name' => $name, 'level' => $level, 'type' => $type, 'nature' => $nature,
                'is_group'                           => true, 'parent_id' => $parent ? $ids[$parent] : null])->id;
        }

        $ledgers = [
            'cash'     => ['0102010001', 'Cash In Hand', '010201', 'asset', 'dr', ['is_cash_bank' => true]],
            'bank'     => ['0102020001', 'MBL Tejgaon', '010202', 'asset', 'dr', ['is_cash_bank' => true]],
            'ar'       => ['0102040000', 'Accounts Receivable', '010204', 'asset', 'dr', ['party_type' => 'customer']],
            'advance'  => ['0201060000', 'Advance Receipts Against Sales', '020106', 'liability', 'cr', ['party_type' => 'customer']],
            'vat'      => ['0201070001', 'Vat Payable Acc', '020107', 'liability', 'cr', []],
            'capital'  => ['0303020001', 'Share Capital', '030302', 'equity', 'cr', []],
            'sales'    => ['0401010001', 'Sales A/c', '040101', 'income', 'cr', []],
            'rent'     => ['0502030042', 'Office Rent', '050203', 'expense', 'dr', []],
        ];
        foreach ($ledgers as $key => [$code, $name, $parent, $type, $nature, $extra]) {
            $this->acc[$key] = AccAccount::create(['code' => $code, 'name' => $name, 'level' => 4, 'type' => $type, 'nature' => $nature,
                'is_group'                                => false, 'parent_id' => $ids[$parent]] + $extra);
        }
    }

    protected function map(string $source, string $component, string $debit, string $credit, string $matchKey = ''): AccTransactionMapping
    {
        return AccTransactionMapping::create([
            'source_type'      => $source, 'component' => $component, 'match_key' => $matchKey,
            'debit_account_id' => $this->acc[$debit]->id, 'credit_account_id' => $this->acc[$credit]->id,
        ]);
    }

    protected function customerBill(array $overrides = []): int
    {
        return DB::table('nas_freights_customer_bills')->insertGetId($overrides + [
            'branch_id'  => 1, 'bill_no' => 'CB-0001', 'customer_id' => 7, 'customer_name' => 'ABC Garments',
            'bill_date'  => '2026-10-05', 'vat_amount' => 2500, 'total_amount' => 52500, 'status' => 'Submitted',
            'created_at' => '2026-10-05 10:00:00', 'updated_at' => '2026-10-05 10:00:00',
        ]);
    }

    protected function moneyReceipt(array $overrides = []): int
    {
        $overrides += ['amount_received' => 52500, 'payment_mode' => 'Bank Transfer'];
        $payment = ['payment_type' => $overrides['payment_mode'], 'amount' => $overrides['amount_received']];
        unset($overrides['payment_mode'], $overrides['amount_received']);

        $id = DB::table('nas_freights_transport_money_receipts')->insertGetId($overrides + [
            'branch_id'  => 1, 'receipt_no' => 'MR-0001', 'receipt_date' => '2026-10-09', 'customer_id' => 7,
            'party_name' => 'ABC Garments', 'total_amount' => $payment['amount'],
            'created_at' => '2026-10-09 10:00:00', 'updated_at' => '2026-10-09 10:00:00',
        ]);
        DB::table('nas_freights_transport_money_receipt_items')->insert(['receipt_id' => $id] + $payment);

        return $id;
    }

    protected function chevron(): Company
    {
        return Company::where('slug', 'chevron-lines')->firstOrFail();
    }

    /**
     * Set the per-customer ledger heads for Chevron: Receivable under 010204, Advance under 020106.
     *
     * @return array<string, AccPartyControlHead> role => head
     */
    protected function partyHeads(int $receivableSerial = 1, int $advanceSerial = 1): array
    {
        $group = fn (string $code) => AccAccount::where('code', $code)->firstOrFail()->id;

        return [
            AccPartyControlHead::ROLE_RECEIVABLE => AccPartyControlHead::create([
                'company_id'       => $this->chevron()->id, 'party_type' => 'customer', 'role' => AccPartyControlHead::ROLE_RECEIVABLE,
                'group_account_id' => $group('010204'), 'next_serial' => $receivableSerial,
            ]),
            AccPartyControlHead::ROLE_ADVANCE => AccPartyControlHead::create([
                'company_id'       => $this->chevron()->id, 'party_type' => 'customer', 'role' => AccPartyControlHead::ROLE_ADVANCE,
                'group_account_id' => $group('020106'), 'next_serial' => $advanceSerial,
            ]),
        ];
    }

    protected function chevronCustomer(string $name = 'ABC Traders'): ChevronCustomer
    {
        return ChevronCustomer::create(['name' => $name]);
    }

    /**
     * A customer saved without the observer, so it has no ledgers and no groups were set up for it.
     */
    protected function chevronCustomerWithoutLedger(string $name = 'ABC Traders'): ChevronCustomer
    {
        return ChevronCustomer::withoutEvents(fn () => $this->chevronCustomer($name));
    }

    /**
     * @param  ?string  $business  "transport", "import" or "export"; null for an old customer without a type
     * @param  array<string, mixed>  $overrides
     */
    protected function freightsCustomer(string $name = 'ABC Garments', ?string $business = 'import', array $overrides = []): NasFreightsCustomer
    {
        return NasFreightsCustomer::create($overrides + ['name' => $name, 'business_type' => $business]);
    }

    /**
     * A NAS Freights customer saved without the observer, so it has no ledgers and no groups were set up for it.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function freightsCustomerWithoutLedger(string $name = 'ABC Garments', ?string $business = 'import', array $overrides = []): NasFreightsCustomer
    {
        return NasFreightsCustomer::withoutEvents(fn () => $this->freightsCustomer($name, $business, $overrides));
    }

    /**
     * Set the customer ledger heads of one NAS Freights business: Receivable under 010204, Advance under 020106.
     */
    protected function freightsHeads(string $business): void
    {
        $group = fn (string $code) => ['group_account_id' => AccAccount::where('code', $code)->firstOrFail()->id];

        app(PartyLedgerService::class)->forBusiness($business)
            ->saveHeads($this->freights, 'customer', ['receivable' => $group('010204'), 'advance' => $group('020106')], null);
    }

    /**
     * A ledger that was in the chart of accounts long before anything was set up.
     */
    protected function oldChartLedger(string $code, string $name, bool $active = true): AccAccount
    {
        $group = AccAccount::where('code', substr($code, 0, 6))->firstOrFail();
        $ledger = AccAccount::create([
            'parent_id' => $group->id, 'code' => $code, 'name' => $name, 'level' => AccAccount::LEVEL_LEDGER,
            'type'      => $group->type, 'nature' => $group->nature, 'is_group' => false, 'is_active' => $active,
        ]);
        $ledger->forceFill(['created_at' => now()->subMonth()])->saveQuietly();

        return $ledger;
    }

    /**
     * The shared fund table of all companies, plus the fund_id column on the document tables that exist by now.
     */
    protected function fundsTable(): void
    {
        // The old table stays until plan 071 phase 7, and older migrations still point their foreign keys at it.
        if (! Schema::hasTable('chevron_accounts')) {
            Schema::create('chevron_accounts', fn (Blueprint $table) => $table->id());
        }

        (require database_path('migrations/2026_12_26_131020_create_acc_funds_table.php'))->up();
        (require database_path('migrations/2026_12_28_231010_add_bank_address_to_acc_funds_table.php'))->up();
        $this->addFundColumns();
    }

    protected function addFundColumns(): void
    {
        (require database_path('migrations/2026_12_26_131024_add_fund_id_to_fund_documents.php'))->up();
    }

    /**
     * Set the fund ledger heads for Chevron: Cash funds under 010201, Bank funds under 010202.
     *
     * @return array<string, AccPartyControlHead> role => head
     */
    protected function fundHeads(int $cashSerial = 1, int $bankSerial = 1): array
    {
        $group = fn (string $code) => AccAccount::where('code', $code)->firstOrFail()->id;

        return [
            AccPartyControlHead::ROLE_CASH => AccPartyControlHead::create([
                'company_id'       => $this->chevron()->id, 'party_type' => AccPartyControlHead::TYPE_FUND, 'role' => AccPartyControlHead::ROLE_CASH,
                'group_account_id' => $group('010201'), 'next_serial' => $cashSerial,
            ]),
            AccPartyControlHead::ROLE_BANK => AccPartyControlHead::create([
                'company_id'       => $this->chevron()->id, 'party_type' => AccPartyControlHead::TYPE_FUND, 'role' => AccPartyControlHead::ROLE_BANK,
                'group_account_id' => $group('010202'), 'next_serial' => $bankSerial,
            ]),
        ];
    }

    /**
     * A fund account saved without the observer, so it has no ledger and no heads were set up for it.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function chevronFundWithoutLedger(string $type = 'Bank', string $name = 'Main Account', array $overrides = []): AccFund
    {
        return AccFund::withoutEvents(fn () => $this->chevronFund($type, $name, $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function chevronFund(string $type = 'Bank', string $name = 'Main Account', array $overrides = []): AccFund
    {
        static $number = 1000;
        $number++;

        return AccFund::create($overrides + [
            'company_id'   => $this->chevron()->id,
            'account_no'   => (string) $number, 'account_name' => $name, 'bank_name' => $type === 'Bank' ? 'Dutch Bangla Bank' : null,
            'fund_type'    => $type,
        ]);
    }

    /**
     * An admin-area user who holds exactly the given permissions (no role tables are needed).
     *
     * @param  list<string>  $permissions
     */
    protected function userWith(array $permissions): User
    {
        $row = User::factory()->create();

        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }

            public function isAdmin(): bool
            {
                return true;
            }
        };
        $user->setRawAttributes($row->getAttributes(), true);
        $user->exists = true;
        $user->granted = $permissions;

        return $user;
    }

    /**
     * A voucher entry on a ledger, which keeps its group from being changed.
     */
    protected function voucherEntryOn(int $accountId): void
    {
        $voucherId = DB::table('acc_vouchers')->insertGetId([
            'company_id' => $this->chevron()->id, 'voucher_no' => 'T-'.$accountId, 'voucher_type' => 'journal', 'voucher_date' => '2026-11-01',
        ]);
        DB::table('acc_voucher_lines')->insert(['voucher_id' => $voucherId, 'account_id' => $accountId, 'debit' => 1]);
    }

    protected function ledgerIdOf(string $partyType, string $role): int
    {
        return (int) DB::table('acc_party_ledgers')->where('party_type', $partyType)->where('role', $role)->orderBy('id')->value('account_id');
    }

    /**
     * The group cards (customer, fund, branch) suggest a group until it is saved. The company ledger cards have their
     * own suggestions, so they are left out.
     */
    protected function assertGroupCardsSuggestNothing(string $html): void
    {
        $cards = array_filter(explode('class="card ', $html), fn (string $card) => str_starts_with($card, 'party-card'));

        $this->assertNotEmpty($cards);
        foreach ($cards as $card) {
            $this->assertStringNotContainsString('Suggested, not saved yet', $card);
        }
    }

    protected function superUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super' => true])->save();

        return $user;
    }
}

<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Models\User;
use App\Services\Chevron\CustomerCode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\ActivityLog\ActivityLogTestCase;

/**
 * The customer prefix (context/plans/048): required, unique, made from the name when none is given, and the second
 * part of a bill number.
 */
class CustomerPrefixTest extends ActivityLogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        $this->actingAs($this->user('boss', super: true))->withSession([
            'active_company_id'   => 1,
            'active_company_slug' => 'chevron-lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => 5,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function names(): array
    {
        return [
            'the example'         => ['Example Co. Ltd', 'ECL'],
            'dots and spaces'     => ['A .C. I. LTD.', 'ACIL'],
            'hyphen and brackets' => ['COCA-COLA (BD) BEVERAGE LTD', 'CCBBL'],
            'an ampersand'        => ['PADMA CANS & CLOSURES LTD.', 'PCCL'],
            'a slash'             => ['M/S.RAFIQUE MEDICINE', 'MSRM'],
            'an apostrophe'       => ["Moore's Pharma", 'MP'],
            'small letters'       => ['delta food mills', 'DFM'],
            'one word'            => ['UNICEF', 'U'],
            'only digits'         => ['845', '8'],
            'no letter or digit'  => [' .. & ', 'CUS'],
            'a very long name'    => [trim(str_repeat('Alpha ', 25)), str_repeat('A', 17)],
        ];
    }

    #[DataProvider('names')]
    public function test_the_initials_are_the_first_letter_of_each_word(string $name, string $initials): void
    {
        $this->assertSame($initials, CustomerCode::initials($name));
    }

    public function test_a_customer_made_without_a_prefix_gets_one_and_a_repeat_gets_a_number(): void
    {
        $prefixes = collect(['Example Co. Ltd', 'Eastern Cargo Lines', 'Echo Cement Limited'])
            ->map(fn (string $name, int $index) => ChevronCustomer::create(['customer_id' => 'C'.$index, 'name' => $name])->prefix);

        $this->assertSame(['ECL', 'ECL2', 'ECL3'], $prefixes->all());
    }

    public function test_a_prefix_given_by_the_caller_is_kept_when_it_is_free_and_usable(): void
    {
        $make = fn (string $id, string $prefix) => ChevronCustomer::create(['customer_id' => $id, 'name' => 'Example Co. Ltd', 'prefix' => $prefix])->prefix;

        $this->assertSame('MINE', $make('C1', ' mine '));
        // Taken, then one with a slash: both are made from the name instead.
        $this->assertSame('ECL', $make('C2', 'MINE'));
        $this->assertSame('ECL2', $make('C3', 'A/B'));
    }

    public function test_imported_customers_get_a_prefix_of_their_own(): void
    {
        $this->postJson('/api/chevron/customers/import', ['rows' => [
            ['name' => 'Beta Trade International', 'short_form' => 'bt'],
            ['name' => 'Blue Tex Industries', 'short_form' => 'BT'],
            ['name' => 'Bay Terminal Ltd'],
        ]])->assertOk()->assertJsonPath('inserted', 3);

        $this->assertSame(['BT', 'BTI', 'BTL'], ChevronCustomer::orderBy('id')->pluck('prefix')->all());
    }

    public function test_a_new_customer_needs_a_prefix(): void
    {
        $this->postJson(route('chevron.stakeholders.customers.store'), ['id_prefix' => 'CUS-', 'name' => 'Example Co. Ltd'])
            ->assertJsonValidationErrors(['prefix' => 'Prefix is required.']);

        $this->assertSame(0, ChevronCustomer::count());
    }

    public function test_the_prefix_is_saved_trimmed_and_in_capitals(): void
    {
        $this->store('Example Co. Ltd', '  ecl ')->assertOk();

        $this->assertSame('ECL', ChevronCustomer::sole()->prefix);
    }

    /**
     * A slash separates the parts of a bill number, so it must never be part of a prefix.
     */
    public function test_a_prefix_with_other_than_letters_and_numbers_is_refused(): void
    {
        foreach (['E/C', 'E C', 'E-C', 'ই'] as $prefix) {
            $this->store('Example Co. Ltd', $prefix)->assertJsonValidationErrors(['prefix' => 'Use letters and numbers only.']);
        }

        $this->store('Example Co. Ltd', str_repeat('A', 21))->assertJsonValidationErrors(['prefix']);
        $this->assertSame(0, ChevronCustomer::count());
    }

    public function test_a_prefix_of_another_customer_is_refused(): void
    {
        $this->store('Example Co. Ltd', 'ECL')->assertOk();
        $other = ChevronCustomer::create(['customer_id' => 'C9', 'name' => 'Beta Trade']);

        $this->store('Eastern Cargo Lines', 'ecl')->assertJsonValidationErrors(['prefix' => 'Another customer already uses this prefix.']);
        $this->putJson(route('chevron.stakeholders.customers.update', $other), ['name' => 'Beta Trade', 'prefix' => 'ECL'])
            ->assertJsonValidationErrors(['prefix' => 'Another customer already uses this prefix.']);
        $this->assertSame('BT', $other->fresh()->prefix);
    }

    public function test_an_update_keeps_its_own_prefix_and_can_change_it(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);
        $update = fn (array $fields) => $this->putJson(route('chevron.stakeholders.customers.update', $customer), $fields + ['name' => 'Example Co. Ltd']);

        $update(['prefix' => 'ECL'])->assertOk();
        $update(['prefix' => 'EXAMPLE'])->assertOk();
        $this->assertSame('EXAMPLE', $customer->fresh()->prefix);

        $update([])->assertJsonValidationErrors(['prefix']);
        $update(['prefix' => ''])->assertJsonValidationErrors(['prefix']);
        $this->assertSame('EXAMPLE', $customer->fresh()->prefix);
    }

    public function test_the_suggested_prefix_is_free_and_ignores_the_customer_being_edited(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);
        $suggest = fn (array $query) => $this->getJson(route('chevron.stakeholders.customers.suggest-prefix', $query));

        $suggest(['name' => 'Eastern Cargo Lines'])->assertOk()->assertExactJson(['prefix' => 'ECL2']);
        $suggest(['name' => 'Example Co. Ltd', 'except' => $customer->id])->assertOk()->assertExactJson(['prefix' => 'ECL']);
        $suggest([])->assertJsonValidationErrors(['name']);
    }

    public function test_the_suggested_prefix_is_for_users_who_can_create_or_edit_customers(): void
    {
        $url = route('chevron.stakeholders.customers.suggest-prefix', ['name' => 'Example Co. Ltd']);

        foreach (['cnf.customer.create', 'cnf.customer.edit'] as $permission) {
            $this->actingAs($this->userWith([$permission]))->getJson($url)->assertOk();
        }

        $this->actingAs($this->userWith(['cnf.customer.list']))->getJson($url)->assertForbidden();
    }

    public function test_the_customer_page_has_one_prefix_field_and_the_prefix_column(): void
    {
        $this->get(route('chevron.stakeholders.customers.index'))
            ->assertOk()
            ->assertSee('<th>Prefix</th>', false)
            ->assertSee("name: 'prefix'", false)
            ->assertSee('id="cusBillPrefix"', false)
            ->assertSee('placeholder="e.g. EPL"', false)
            ->assertSee('aria-label="Make prefix from name"', false)
            ->assertDontSee('cusOtherPrefix', false)
            ->assertDontSee('Customer Code');
    }

    public function test_the_migration_fills_the_old_code_column_oldest_first_without_touching_the_date(): void
    {
        foreach (['Example Co. Ltd', 'Eastern Cargo Lines', '845'] as $index => $name) {
            DB::table('chevron_customers')->insert(['customer_id' => 'C'.$index, 'name' => $name, 'updated_at' => '2026-01-01 00:00:00']);
        }

        $migration = require database_path('migrations/2026_12_08_181020_backfill_chevron_customer_codes.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['ECL', 'ECL2', '8'], DB::table('chevron_customers')->orderBy('id')->pluck('code')->all());
        $this->assertSame(['2026-01-01 00:00:00'], DB::table('chevron_customers')->distinct()->pluck('updated_at')->all());
    }

    private function store(string $name, string $prefix): TestResponse
    {
        return $this->postJson(route('chevron.stakeholders.customers.store'), ['id_prefix' => 'CUS-', 'name' => $name, 'prefix' => $prefix]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;

        return $user->forceFill(['id' => 99, 'name' => 'Clerk', 'is_active' => true]);
    }

    private function createSchema(): void
    {
        $table = function (string $name, array $strings): void {
            Schema::create($name, function (Blueprint $table) use ($strings) {
                $table->id();
                foreach ($strings as $column) {
                    $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        };

        // Empty on purpose: the ledger observer finds no company and does nothing.
        $table('companies', ['name', 'slug']);
        $table('chevron_branches', ['name', 'code', 'is_active', 'is_main']);
        $table('chevron_expense_categories', ['name']);
        $table('chevron_expense_heads', ['name', 'expense_category_id', 'is_bill', 'is_active']);
        $table('chevron_customers', ['id_prefix', 'customer_id', 'name', 'branch_id', 'owner_name', 'address', 'phone', 'fax', 'mobile', 'email',
            'sales_person', 'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid', 'contact_person_details', 'country', 'division', 'district',
            'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password', 'status', 'taxscope', 'discount', 'commission',
            'credit_limit', 'limit_days', 'security_deposit', 'maturity_days', 'prefix', 'advance_balance']);
        $this->addAuditColumns();

        (require database_path('migrations/2026_12_08_181019_add_code_to_chevron_customers_table.php'))->up();
        (require database_path('migrations/2026_12_09_120437_add_bill_format_to_chevron_customers_table.php'))->up();
    }
}

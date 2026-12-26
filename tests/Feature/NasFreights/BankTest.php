<?php

namespace Tests\Feature\NasFreights;

use App\Models\Accounting\AccFund;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class BankTest extends TestCase
{
    use CreatesFundsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();

        $this->createSchema();
        $this->actingAsSuperUser();
        $this->withSession($this->sessionWithBranch());
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('cnf');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createFundsTable();
    }

    private function actingAsSuperUser(): void
    {
        $user = User::create([
            'name'      => 'Super User',
            'username'  => 'super',
            'email'     => 'super@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user);
    }

    /**
     * @return array<string, int|string>
     */
    private function sessionWithBranch(): array
    {
        return [
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'account_name'       => 'NAS Freights Ltd.',
            'account_no'         => '1234567890123',
            'account_category'   => 'Current',
            'bank_name'          => 'Islami Bank Bangladesh Ltd.',
            'branch_name'        => 'Motijheel',
            'routing_number'     => '125261234',
        ], $overrides);
    }

    public function test_index_page_renders_all_columns(): void
    {
        $this->get(route('nas-freights.settings.banks.index'))
            ->assertOk()
            ->assertSee('Account Name')
            ->assertSee('Account No')
            ->assertSee('Account Category')
            ->assertSee('Bank Name')
            ->assertSee('Branch Name')
            ->assertSee('Routing No')
            ->assertSee(route('nas-freights.settings.banks.store'), false);
    }

    public function test_index_lists_banks_for_datatable_without_branch_scoping(): void
    {
        AccFund::factory()->create(['bank_name' => 'Alpha Bank', 'account_no' => '111']);
        AccFund::factory()->create(['bank_name' => 'Beta Bank', 'account_no' => '222']);

        $this->get(route('nas-freights.settings.banks.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonFragment(['bank_name' => 'Alpha Bank'])
            ->assertJsonFragment(['bank_name' => 'Beta Bank']);
    }

    public function test_store_creates_bank_and_trims_values(): void
    {
        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload([
            'account_name'   => '  NAS Freights Ltd.  ',
            'account_no'     => ' 1234567890123 ',
        ]))->assertOk()->assertJsonPath('message', 'Bank created.');

        $this->assertDatabaseHas('acc_funds', [
            'account_name'       => 'NAS Freights Ltd.',
            'account_no'         => '1234567890123',
            'account_category'   => 'Current',
            'bank_name'          => 'Islami Bank Bangladesh Ltd.',
            'branch_name'        => 'Motijheel',
            'routing_number'     => '125261234',
            'is_active'          => 1,
        ]);
    }

    public function test_store_allows_blank_branch_and_routing_number(): void
    {
        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload([
            'branch_name'    => '',
            'routing_number' => '',
        ]))->assertOk();

        $this->assertDatabaseHas('acc_funds', [
            'account_no'     => '1234567890123',
            'branch_name'    => null,
            'routing_number' => null,
        ]);
    }

    public function test_store_requires_mandatory_fields(): void
    {
        $this->postJson(route('nas-freights.settings.banks.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account_name', 'account_no', 'account_category', 'bank_name']);

        $this->assertSame(0, AccFund::count());
    }

    public function test_store_rejects_duplicate_account_number(): void
    {
        AccFund::factory()->create(['account_no' => '1234567890123']);

        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('errors.account_no.0', 'This account number already exists.');
    }

    public function test_account_type_is_free_text_and_rejects_overlong_value(): void
    {
        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload(['account_category' => '  Student Savings  ']))
            ->assertOk();

        $this->assertDatabaseHas('acc_funds', ['account_category' => 'Student Savings']);

        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload([
            'account_no'         => '999',
            'account_category'   => str_repeat('A', 51),
        ]))->assertStatus(422)->assertJsonValidationErrors('account_category');
    }

    public function test_index_page_renders_account_type_as_text_input_not_dropdown(): void
    {
        $this->get(route('nas-freights.settings.banks.index'))
            ->assertOk()
            ->assertSee('<input type="text" id="account_category"', false)
            ->assertDontSee('<select id="account_category"', false);
    }

    public function test_store_can_create_inactive_bank(): void
    {
        $this->postJson(route('nas-freights.settings.banks.store'), $this->payload(['is_active' => 0]))->assertOk();

        $this->assertDatabaseHas('acc_funds', ['account_no' => '1234567890123', 'is_active' => 0]);
    }

    public function test_update_changes_bank_and_allows_keeping_own_account_number(): void
    {
        $bank = AccFund::factory()->create(['account_no' => '1234567890123']);

        $this->putJson(route('nas-freights.settings.banks.update', $bank->id), $this->payload([
            'bank_name' => 'Sonali Bank',
            'is_active' => 0,
        ]))->assertOk()->assertJsonPath('message', 'Bank updated.');

        $this->assertDatabaseHas('acc_funds', [
            'id'        => $bank->id,
            'bank_name' => 'Sonali Bank',
            'is_active' => 0,
        ]);
    }

    public function test_update_rejects_account_number_used_by_another_bank(): void
    {
        AccFund::factory()->create(['account_no' => '1234567890123']);
        $other = AccFund::factory()->create(['account_no' => '555']);

        $this->putJson(route('nas-freights.settings.banks.update', $other->id), $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('account_no');
    }

    public function test_destroy_deletes_bank(): void
    {
        $bank = AccFund::factory()->create();

        $this->deleteJson(route('nas-freights.settings.banks.destroy', $bank->id))
            ->assertOk()
            ->assertJsonPath('message', 'Bank deleted.');

        $this->assertDatabaseMissing('acc_funds', ['id' => $bank->id]);
    }

    public function test_banks_require_permission(): void
    {
        $bank = AccFund::factory()->create();
        $this->actingAs(User::create([
            'name'      => 'No Perms',
            'username'  => 'noperms',
            'email'     => 'noperms@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]));

        $this->get(route('nas-freights.settings.banks.index'))->assertForbidden();
        $this->post(route('nas-freights.settings.banks.store'), $this->payload())->assertForbidden();
        $this->put(route('nas-freights.settings.banks.update', $bank->id), $this->payload())->assertForbidden();
        $this->delete(route('nas-freights.settings.banks.destroy', $bank->id))->assertForbidden();

        $this->assertDatabaseHas('acc_funds', ['id' => $bank->id]);
    }

    public function test_active_scope_returns_only_active_banks_ordered_by_bank_name(): void
    {
        AccFund::factory()->create(['bank_name' => 'Zeta Bank', 'account_no' => '1']);
        AccFund::factory()->create(['bank_name' => 'Alpha Bank', 'account_no' => '2']);
        AccFund::factory()->inactive()->create(['bank_name' => 'Hidden Bank', 'account_no' => '3']);

        $this->assertSame(['Alpha Bank', 'Zeta Bank'], AccFund::active()->pluck('bank_name')->all());
    }
}

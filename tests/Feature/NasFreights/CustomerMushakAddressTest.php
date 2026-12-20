<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerMushakAddressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createCompaniesTable();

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

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('id_prefix')->nullable();
            $table->string('customer_group')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('name');
            $table->string('mushak_customer_name')->nullable();
            $table->string('owner_name')->nullable();
            $table->text('address')->nullable();
            $table->text('mushak_address')->nullable();
            foreach (['phone', 'fax', 'mobile', 'email', 'sales_person', 'customer_account', 'vat_id',
                'identity_type', 'tin_bin_nid', 'contact_person_details', 'country', 'division', 'district',
                'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password',
                'status', 'taxscope', 'prefix'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['discount', 'commission', 'credit_limit', 'limit_days', 'security_deposit', 'maturity_days'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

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

    private function withFreightSession(): static
    {
        return $this->withSession([
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    private function makeCustomer(?string $mushakAddress = null): NasFreightsCustomer
    {
        return NasFreightsCustomer::create([
            'branch_id'      => 1,
            'name'           => 'Acme Ltd',
            'address'        => 'Gulshan Office',
            'mushak_address' => $mushakAddress,
        ]);
    }

    public function test_update_saves_the_mushak_address(): void
    {
        $customer = $this->makeCustomer();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'           => 'Acme Ltd',
                'mushak_address' => 'Mushak Registered Address, Dhaka',
            ])
            ->assertOk();

        $this->assertSame('Mushak Registered Address, Dhaka', $customer->fresh()->mushak_address);
    }

    public function test_update_without_a_mushak_address_stores_null(): void
    {
        $customer = $this->makeCustomer('Old Mushak Address');

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'           => 'Acme Ltd',
                'mushak_address' => '',
            ])
            ->assertOk();

        $this->assertNull($customer->fresh()->mushak_address);
    }

    public function test_update_keeps_the_regular_address_separate(): void
    {
        $customer = $this->makeCustomer();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'           => 'Acme Ltd',
                'address'        => 'New Office',
                'mushak_address' => 'New Mushak Address',
            ])
            ->assertOk();

        $fresh = $customer->fresh();
        $this->assertSame('New Office', $fresh->address);
        $this->assertSame('New Mushak Address', $fresh->mushak_address);
    }

    public function test_mushak_address_is_optional_but_length_limited(): void
    {
        $customer = $this->makeCustomer();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name' => 'Acme Ltd',
            ])
            ->assertOk();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'           => 'Acme Ltd',
                'mushak_address' => str_repeat('a', 1001),
            ])
            ->assertJsonValidationErrors('mushak_address');
    }

    public function test_update_saves_the_mushak_customer_name_and_keeps_the_name(): void
    {
        $customer = $this->makeCustomer();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'                 => 'Acme Ltd',
                'mushak_customer_name' => 'Acme Industries Limited',
            ])
            ->assertOk();

        $fresh = $customer->fresh();
        $this->assertSame('Acme Ltd', $fresh->name);
        $this->assertSame('Acme Industries Limited', $fresh->mushak_customer_name);
    }

    public function test_update_with_a_blank_mushak_customer_name_stores_null(): void
    {
        $customer = $this->makeCustomer();
        $customer->update(['mushak_customer_name' => 'Old Mushak Name']);

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'                 => 'Acme Ltd',
                'mushak_customer_name' => '   ',
            ])
            ->assertOk();

        $this->assertNull($customer->fresh()->mushak_customer_name);
    }

    public function test_mushak_customer_name_is_optional_but_length_limited(): void
    {
        $customer = $this->makeCustomer();

        $this->withFreightSession()
            ->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), [
                'name'                 => 'Acme Ltd',
                'mushak_customer_name' => str_repeat('a', 256),
            ])
            ->assertJsonValidationErrors('mushak_customer_name');
    }

    public function test_show_returns_the_mushak_customer_name(): void
    {
        $customer = $this->makeCustomer();
        $customer->update(['mushak_customer_name' => 'Acme Industries Limited']);

        $this->withFreightSession()
            ->getJson(route('nas-freights.stakeholders.customers.show', $customer->id))
            ->assertOk()
            ->assertJsonPath('mushak_customer_name', 'Acme Industries Limited');
    }

    public function test_show_returns_the_mushak_address(): void
    {
        $customer = $this->makeCustomer('Mushak Registered Address');

        $this->withFreightSession()
            ->getJson(route('nas-freights.stakeholders.customers.show', $customer->id))
            ->assertOk()
            ->assertJsonPath('mushak_address', 'Mushak Registered Address');
    }
}

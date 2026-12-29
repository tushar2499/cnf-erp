<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronSupplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/** Supplier of the Chevron job form, its quick add and the Suppliers setting (plan 112). */
class JobSupplierTest extends AuditTestCase
{
    private const BRANCH = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');

        // Columns the app sets itself, so no model lists them as fillable.
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedInteger('partial_seq')->nullable();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'is_active' => 1]);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Office', 'code' => 'CTG']);
        DB::table('chevron_job_types')->insert(['id' => 1, 'name' => 'Import', 'code' => 'IM']);
        DB::table('chevron_ports')->insert(['id' => 1, 'name' => 'Chittagong', 'code' => 'CGP']);
        DB::table('chevron_suppliers')->insert([
            ['id' => 1, 'name' => 'Delta Mills', 'address' => '12 Harbour Road', 'is_active' => 1],
            ['id' => 2, 'name' => 'Omega Traders', 'address' => '7 Canal Street', 'is_active' => 1],
            ['id' => 3, 'name' => 'Old Exports', 'address' => '1 Closed Lane', 'is_active' => 0],
        ]);
    }

    private function onChevron(): User
    {
        return $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    private function onChevronWithoutPermissions(): User
    {
        $user = $this->user('guest', super: false);

        $this->actingAs($user)->withSession([
            'active_company_id'   => 1,
            'active_company_slug' => 'chevron-lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => self::BRANCH,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'job_type_id' => 1, 'port_id' => 1, 'party_name' => 'Acme', 'goods_name' => 'Cotton',
            'job_date'    => '2026-12-29', 'hbi_hawb_no' => 'HBL-1', 'status' => 'Active',
        ], $overrides);
    }

    private function saveJobWithSupplier(int $supplierId): ChevronJob
    {
        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['supplier_id' => $supplierId]))
            ->assertSessionHasNoErrors()->assertRedirect();

        return ChevronJob::latest('id')->firstOrFail();
    }

    #[Test]
    public function the_suppliers_page_adds_edits_lists_and_deletes(): void
    {
        $user = $this->onChevron();

        $this->get(route('chevron.settings.suppliers.index'))->assertOk()->assertSee('Add Supplier');

        $id = $this->postJson(route('chevron.settings.suppliers.store'), ['name' => '  Nile   Fabrics ', 'address' => '3 Dock Road'])
            ->assertOk()
            ->assertJson(['name' => 'Nile Fabrics', 'address' => '3 Dock Road'])
            ->json('id');

        $supplier = ChevronSupplier::findOrFail($id);
        $this->assertTrue($supplier->is_active);
        $this->assertSame($user->id, $supplier->created_by);
        $this->assertSame('chevron_supplier', $this->lastActivity()->log_name);

        $this->putJson(route('chevron.settings.suppliers.update', $id), ['name' => 'Nile Fabrics', 'address' => '4 Dock Road', 'is_active' => 0])
            ->assertOk();
        $this->assertSame('4 Dock Road', $supplier->fresh()->address);
        $this->assertFalse($supplier->fresh()->is_active);

        $this->get(route('chevron.settings.suppliers.index').'?draw=1&start=0&length=25', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 4)
            ->assertSee('Nile Fabrics');

        $this->deleteJson(route('chevron.settings.suppliers.destroy', $id))->assertOk();
        $this->assertNull(ChevronSupplier::find($id));
    }

    #[Test]
    public function a_name_is_required_and_is_used_once(): void
    {
        $this->onChevron();

        $this->postJson(route('chevron.settings.suppliers.store'), ['name' => '', 'address' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['name'])->assertJsonMissingValidationErrors(['address']);

        $this->postJson(route('chevron.settings.suppliers.store'), ['name' => 'Delta    Mills', 'address' => 'Elsewhere'])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);

        $this->putJson(route('chevron.settings.suppliers.update', 1), ['name' => 'Delta Mills', 'address' => 'New address'])
            ->assertOk();
    }

    #[Test]
    public function the_address_is_optional(): void
    {
        $this->onChevron();

        $id = $this->postJson(route('chevron.settings.suppliers.store'), ['name' => 'KL - KEPONG', 'address' => ''])
            ->assertOk()->assertJson(['address' => null])->json('id');

        $this->putJson(route('chevron.settings.suppliers.update', 1), ['name' => 'Delta Mills'])->assertOk();
        $this->assertNull(ChevronSupplier::findOrFail(1)->address);

        $job = $this->saveJobWithSupplier($id);
        $this->get(route('chevron.cnf.jobs.show', $job))->assertOk()->assertSee('KL - KEPONG');
    }

    #[Test]
    public function every_supplier_action_needs_its_permission(): void
    {
        $this->onChevronWithoutPermissions();

        $this->get(route('chevron.settings.suppliers.index'))->assertForbidden();
        $this->postJson(route('chevron.settings.suppliers.store'), ['name' => 'Sack', 'address' => 'x'])->assertForbidden();
        $this->putJson(route('chevron.settings.suppliers.update', 1), ['name' => 'Sack', 'address' => 'x'])->assertForbidden();
        $this->deleteJson(route('chevron.settings.suppliers.destroy', 1))->assertForbidden();
        $this->getJson(route('chevron.cnf.jobs.search-suppliers'))->assertForbidden();

        $this->assertSame(3, ChevronSupplier::count());
    }

    #[Test]
    public function a_job_saves_changes_and_clears_its_supplier(): void
    {
        $this->onChevron();

        $job = $this->saveJobWithSupplier(1);
        $this->assertSame(1, (int) $job->supplier_id);

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['supplier_id' => 2]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, (int) $job->fresh()->supplier_id);

        // What a cleared box posts
        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['supplier_id' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($job->fresh()->supplier_id);
    }

    #[Test]
    public function a_job_without_a_supplier_still_saves_and_an_unknown_supplier_is_rejected(): void
    {
        $this->onChevron();

        $this->post(route('chevron.cnf.jobs.store'), $this->payload())->assertSessionHasNoErrors();

        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['hbi_hawb_no' => 'HBL-2', 'supplier_id' => 999]))
            ->assertSessionHasErrors('supplier_id');

        $this->assertSame(1, ChevronJob::count());
    }

    #[Test]
    public function a_partial_job_copies_the_supplier(): void
    {
        $this->onChevron();
        $job = $this->saveJobWithSupplier(1);

        $this->post(route('chevron.cnf.jobs.partial.store', $job))->assertRedirect();

        $partial = ChevronJob::where('parent_job_id', $job->id)->firstOrFail();
        $this->assertSame(1, (int) $partial->supplier_id);
    }

    #[Test]
    public function a_supplier_used_on_a_job_is_not_deleted(): void
    {
        $this->onChevron();
        $this->saveJobWithSupplier(1);

        $this->deleteJson(route('chevron.settings.suppliers.destroy', 1))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Delta Mills is used on a job, so it cannot be deleted. Make it inactive instead.');

        $this->assertNotNull(ChevronSupplier::find(1));
    }

    #[Test]
    public function the_dropdown_lists_active_suppliers_and_a_job_keeps_an_inactive_one(): void
    {
        $this->onChevron();

        $this->getJson(route('chevron.cnf.jobs.search-suppliers'))
            ->assertOk()
            ->assertExactJson([
                ['id' => 1, 'text' => 'Delta Mills', 'address' => '12 Harbour Road'],
                ['id' => 2, 'text' => 'Omega Traders', 'address' => '7 Canal Street'],
            ]);
        $this->getJson(route('chevron.cnf.jobs.search-suppliers', ['q' => 'omega']))->assertOk()->assertJsonCount(1);

        $job = $this->saveJobWithSupplier(3);

        $this->get(route('chevron.cnf.jobs.edit', $job))
            ->assertOk()
            ->assertSee('<option value="3" selected>Old Exports</option>', false)
            ->assertSee('1 Closed Lane');
    }

    #[Test]
    public function the_job_form_keeps_the_chosen_supplier_after_a_failed_save(): void
    {
        $this->onChevron();

        $this->from(route('chevron.cnf.jobs.create'))
            ->followingRedirects()
            ->post(route('chevron.cnf.jobs.store'), $this->payload(['port_id' => '', 'supplier_id' => 2]))
            ->assertOk()
            ->assertSee('<option value="2" selected>Omega Traders</option>', false)
            ->assertSee('7 Canal Street');
    }

    #[Test]
    public function the_job_form_offers_quick_add(): void
    {
        $this->onChevron();

        $this->get(route('chevron.cnf.jobs.create'))
            ->assertOk()
            ->assertSee('id="supplierSelect"', false)
            ->assertSee('id="btnQuickSupplier"', false)
            ->assertSee('id="quickSupplierForm"', false)
            // Saving the popup must not run the job form's required-field check
            ->assertSee("not('#changeNumberForm, #quickSupplierForm')", false);
    }

    #[Test]
    public function the_view_and_print_pages_show_the_supplier_and_its_current_address(): void
    {
        $this->onChevron();
        $job = $this->saveJobWithSupplier(1);
        ChevronSupplier::findOrFail(1)->update(['address' => 'Gate 2, 12 Harbour Road']);

        foreach (['show', 'print'] as $page) {
            $this->get(route('chevron.cnf.jobs.'.$page, $job))
                ->assertOk()
                ->assertSee('Delta Mills')
                ->assertSee('Gate 2, 12 Harbour Road');
        }
    }

    #[Test]
    public function the_migrations_build_the_table_the_job_columns_and_the_permissions_once(): void
    {
        Schema::drop('chevron_suppliers');
        Schema::drop('chevron_jobs');
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
        });
        Schema::dropIfExists('permissions');
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('name');
            $table->string('guard_name');
            $table->string('module');
            $table->integer('sorting_order');
            $table->timestamps();
        });

        $migration = fn (string $name) => require database_path('migrations/'.$name.'.php');

        $migration('2026_12_29_141143_create_chevron_suppliers_table')->up();
        $migration('2026_12_29_141144_add_supplier_to_chevron_jobs_table')->up();
        $migration('2026_12_29_141145_add_chevron_supplier_permissions')->up();
        $migration('2026_12_29_141145_add_chevron_supplier_permissions')->up();
        $migration('2026_12_29_150211_make_chevron_supplier_address_nullable')->up();

        $this->assertTrue(Schema::hasColumn('chevron_jobs', 'supplier_id'));
        $this->assertFalse(Schema::hasColumn('chevron_jobs', 'supplier_address'));
        $this->assertSame(
            ['cnf.supplier.create', 'cnf.supplier.delete', 'cnf.supplier.edit', 'cnf.supplier.list'],
            DB::table('permissions')->orderBy('name')->pluck('name')->all(),
        );

        DB::table('chevron_suppliers')->insert(['name' => 'No Address Ltd', 'address' => null]);
        DB::table('chevron_suppliers')->insert(['name' => 'Delta Mills', 'address' => 'x']);

        $this->expectException(QueryException::class);
        DB::table('chevron_suppliers')->insert(['name' => 'Delta Mills', 'address' => 'y']);
    }
}

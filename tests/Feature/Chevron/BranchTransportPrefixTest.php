<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBranch;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The transport job and bill prefix of the branch form (context/plans/080).
 */
class BranchTransportPrefixTest extends AuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', 1);
    }

    public function test_the_transport_prefixes_are_saved_with_the_branch_and_blank_means_20(): void
    {
        $payload = ['name' => 'Chittagong', 'code' => 'CTG', 'transport_job_prefix' => '30', 'transport_bill_prefix' => ''];
        $this->postJson(route('chevron.settings.branches.store'), $payload)->assertOk();

        $branch = ChevronBranch::sole();
        $this->assertSame('30', ChevronBranch::transportPrefix($branch->id, 'job_prefix'));
        $this->assertSame('20', ChevronBranch::transportPrefix($branch->id, 'bill_prefix'));

        $this->putJson(route('chevron.settings.branches.update', $branch), ['transport_bill_prefix' => '31'] + $payload)->assertOk();
        $this->assertSame('31', $branch->fresh()->transport_bill_prefix);

        $this->putJson(route('chevron.settings.branches.update', $branch), ['transport_job_prefix' => '1', 'transport_bill_prefix' => 'ab'] + $payload)
            ->assertJsonValidationErrors(['transport_job_prefix', 'transport_bill_prefix']);
    }

    public function test_the_page_has_both_inputs(): void
    {
        $this->get(route('chevron.settings.branches.index'))
            ->assertOk()
            ->assertSee('name="transport_job_prefix"', false)
            ->assertSee('name="transport_bill_prefix"', false);
    }

    public function test_the_migration_adds_both_columns_and_removes_them(): void
    {
        $migration = require database_path('migrations/2026_12_27_135727_add_transport_prefixes_to_chevron_branches.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('chevron_branches', 'transport_job_prefix'));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('chevron_branches', ['transport_job_prefix', 'transport_bill_prefix']));
    }
}

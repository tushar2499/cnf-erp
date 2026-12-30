<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The C&F job list and job pages by branch (plans 055 and 100): the main branch sees every branch's jobs and may
 * narrow to one, may edit a job and its number (not delete it), and no other branch can touch the job of another.
 */
class JobListBranchFilterTest extends AuditTestCase
{
    private const MAIN = 1;

    private const CTG = 2;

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
        DB::table('chevron_branches')->insert([
            ['id' => self::MAIN, 'name' => 'Head Office', 'code' => 'DK', 'is_main' => 1],
            ['id' => self::CTG, 'name' => 'Chittagong', 'code' => 'CTG', 'is_main' => 0],
        ]);
        DB::table('chevron_job_types')->insert(['id' => 1, 'name' => 'Import', 'code' => 'IM']);
        DB::table('chevron_ports')->insert(['id' => 1, 'name' => 'Chittagong', 'code' => 'CGP']);
    }

    #[Test]
    public function a_normal_branch_lists_only_its_own_jobs_even_when_it_asks_for_another(): void
    {
        $this->job('DK-1', self::MAIN);
        $this->job('CTG-1', self::CTG);

        $this->onBranch(self::CTG);

        $this->assertSame(['CTG-1'], $this->jobNos($this->jobList()));
        $this->assertSame(['CTG-1'], $this->jobNos($this->jobList(['branch_id' => self::MAIN])));
        $this->assertSame(['CTG-1'], $this->jobNos($this->jobList(['branch_id' => ''])));
    }

    #[Test]
    public function the_main_branch_lists_every_branchs_jobs_first_and_one_branch_when_picked(): void
    {
        $this->job('DK-1', self::MAIN, ['job_date' => '2026-12-01']);
        $this->job('CTG-1', self::CTG, ['job_date' => '2026-12-01']);
        $this->job('CTG-2', self::CTG, ['job_date' => '2026-12-15']);

        $this->onBranch(self::MAIN);

        // First load, with no branch picked: every branch.
        $this->assertSame(['CTG-1', 'CTG-2', 'DK-1'], $this->jobNos($this->jobList()));
        $this->assertSame(['DK-1'], $this->jobNos($this->jobList(['branch_id' => self::MAIN])));

        $all = $this->jobList(['branch_id' => '']);
        $this->assertSame(['CTG-1', 'CTG-2', 'DK-1'], $this->jobNos($all));
        $this->assertEqualsCanonicalizing(
            ['Head Office', 'Chittagong', 'Chittagong'],
            array_column($all->json('data'), 'branch_name'),
        );
        $this->assertSame(['CTG-1', 'CTG-2'], $this->jobNos($this->jobList(['branch_id' => self::CTG])));
        $this->assertSame(['CTG-2'], $this->jobNos($this->jobList(['branch_id' => self::CTG, 'from_date' => '2026-12-10'])));
        $this->assertSame(['CTG-1', 'DK-1'], $this->jobNos($this->jobList(['branch_id' => '', 'to_date' => '2026-12-10'])));
    }

    #[Test]
    public function the_branch_dropdown_and_column_show_only_on_the_main_branch(): void
    {
        $this->onBranch(self::MAIN);
        $this->get(route('chevron.cnf.jobs.index'))
            ->assertOk()
            ->assertSee('id="branchFilter"', false)
            ->assertSee('All Branches')
            ->assertSee('<option value="" selected>All Branches</option>', false)
            ->assertSee('<option value="1">Head Office</option>', false)
            ->assertSee('Chittagong')
            ->assertSee('<th>Branch</th>', false)
            ->assertSee("data: 'branch_name'", false);

        $this->onBranch(self::CTG);
        $this->get(route('chevron.cnf.jobs.index'))
            ->assertOk()
            ->assertDontSee('id="branchFilter"', false)
            ->assertDontSee('All Branches')
            ->assertDontSee('<th>Branch</th>', false)
            ->assertDontSee("data: 'branch_name'", false);
    }

    #[Test]
    public function the_list_offers_the_main_branch_edit_but_no_delete_on_another_branchs_job(): void
    {
        $this->job('DK-1', self::MAIN);
        $this->job('CTG-1', self::CTG);

        $this->onBranch(self::MAIN);
        $actions = array_column($this->jobList(['branch_id' => ''])->json('data'), 'action', 'job_no');

        foreach (['View', 'Print', 'Expense Summary', 'Edit', 'Delete'] as $button) {
            $this->assertStringContainsString('title="'.$button.'"', $actions['DK-1']);
        }

        foreach (['View', 'Print', 'Expense Summary', 'Edit'] as $button) {
            $this->assertStringContainsString('title="'.$button.'"', $actions['CTG-1']);
        }

        $this->assertStringNotContainsString('title="Delete"', $actions['CTG-1']);
    }

    #[Test]
    public function a_normal_branch_cannot_open_or_change_another_branchs_job(): void
    {
        $job = $this->job('DK-1', self::MAIN);

        $this->onBranch(self::CTG);

        foreach (['show', 'print', 'expense-summary', 'edit'] as $page) {
            $this->get(route('chevron.cnf.jobs.'.$page, $job))->assertNotFound();
        }

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload())->assertNotFound();
        $this->patchJson(route('chevron.cnf.jobs.number.update', $job), ['number' => 'CF_IMDK-2026-000005'])->assertNotFound();
        $this->delete(route('chevron.cnf.jobs.destroy', $job))->assertNotFound();
        $this->post(route('chevron.cnf.jobs.partial.store', $job))->assertNotFound();
        $this->assertDatabaseMissing('chevron_jobs', ['parent_job_id' => $job->id]);
        $this->assertDatabaseHas('chevron_jobs', ['id' => $job->id, 'branch_id' => self::MAIN, 'goods_name' => 'Cotton']);
    }

    #[Test]
    public function the_main_branch_creates_a_partial_that_stays_in_the_jobs_own_branch(): void
    {
        $job = $this->job('CTG-1', self::CTG);

        $this->onBranch(self::MAIN);

        $response = $this->post(route('chevron.cnf.jobs.partial.store', $job))->assertSessionHasNoErrors();

        $partial = ChevronJob::where('parent_job_id', $job->id)->sole();
        $response->assertRedirect(route('chevron.cnf.jobs.edit', $partial));
        $this->assertSame('CTG-1_PJ', $partial->job_no);
        $this->assertSame(self::CTG, (int) $partial->branch_id);
        $this->get(route('chevron.cnf.jobs.edit', $partial))->assertOk()->assertSee('Chittagong branch job');
    }

    #[Test]
    public function the_main_branch_can_edit_another_branchs_job_but_not_delete_it(): void
    {
        $job = $this->job('CTG-1', self::CTG);
        $partial = $this->job('CTG-1_PJ', self::CTG);
        $partial->forceFill(['parent_job_id' => $job->id, 'partial_seq' => 1])->save();

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.cnf.jobs.show', $job))
            ->assertOk()
            ->assertSee(route('chevron.cnf.jobs.print', $job), false)
            ->assertSee(route('chevron.cnf.jobs.show', $partial), false)
            ->assertSee(route('chevron.cnf.jobs.edit', $job), false)
            ->assertSee(route('chevron.cnf.jobs.edit', $partial), false)
            ->assertSee('Create Partial Job');
        $this->get(route('chevron.cnf.jobs.print', $job))->assertOk();
        $this->get(route('chevron.cnf.jobs.expense-summary', $job))->assertOk();

        DB::table('chevron_ports')->insert([
            ['id' => 2, 'name' => 'Ctg Own Port', 'code' => 'CTP', 'branch_id' => self::CTG, 'is_active' => 1],
            ['id' => 3, 'name' => 'Dhaka Own Port', 'code' => 'DAC', 'branch_id' => self::MAIN, 'is_active' => 1],
        ]);

        $this->get(route('chevron.cnf.jobs.edit', $job))
            ->assertOk()
            ->assertSee('Chittagong branch job')
            ->assertSee('Ctg Own Port')
            ->assertDontSee('Dhaka Own Port')
            ->assertSee('Create Partial Job')
            ->assertSee('data-bs-target="#changeNumberModal"', false)
            ->assertSee('name="number" value="CTG-1"', false);
        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload() + ['branch_id' => self::MAIN])
            ->assertRedirect(route('chevron.cnf.jobs.index'));
        $this->patchJson(route('chevron.cnf.jobs.number.update', $job), ['number' => 'CF_IMCTG-2026-000005'])->assertOk();
        $this->delete(route('chevron.cnf.jobs.destroy', $partial))->assertNotFound();
        $this->assertDatabaseHas('chevron_jobs', ['id' => $job->id, 'branch_id' => self::CTG, 'goods_name' => 'Yarn', 'job_no' => 'CF_IMCTG-2026-000005']);
        $this->assertDatabaseHas('chevron_jobs', ['id' => $partial->id]);
    }

    #[Test]
    public function a_branch_keeps_its_edit_buttons_on_its_own_job(): void
    {
        $job = $this->job('CTG-1', self::CTG);
        $partial = $this->job('CTG-1_PJ', self::CTG);
        $partial->forceFill(['parent_job_id' => $job->id, 'partial_seq' => 1])->save();

        $this->onBranch(self::CTG);

        $this->get(route('chevron.cnf.jobs.show', $job))
            ->assertOk()
            ->assertSee(route('chevron.cnf.jobs.edit', $job), false)
            ->assertSee(route('chevron.cnf.jobs.edit', $partial), false)
            ->assertSee('Create Partial Job');
        $this->get(route('chevron.cnf.jobs.edit', $job))->assertOk();
    }

    #[Test]
    public function the_dashboard_lists_only_the_active_branchs_recent_jobs(): void
    {
        $this->job('DK-1', self::MAIN);
        $this->job('CTG-1', self::CTG);

        foreach ([self::MAIN => ['DK-1'], self::CTG => ['CTG-1']] as $branch => $jobNos) {
            $this->onBranch($branch);

            $this->get(route('chevron.dashboard'))
                ->assertOk()
                ->assertViewHas('recentJobs', fn ($jobs) => $jobs->pluck('job_no')->all() === $jobNos);
        }
    }

    #[Test]
    public function the_dashboard_shows_a_recent_bills_due_after_its_receipts(): void
    {
        // Two bills, so the total tile (650.00) is not the same figure as the first bill's due.
        foreach ([['B-1', 1000, 400], ['B-2', 50, 0]] as [$billNo, $due, $received]) {
            ChevronBill::create([
                'bill_no'     => $billNo, 'branch_id' => self::MAIN, 'bill_type' => 'C&F', 'bill_date' => '2026-12-10',
                'net_payable' => $due, 'due_amount' => $due, 'received_amount' => $received, 'status' => 'Active',
            ]);
        }

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.dashboard'))->assertOk()->assertSee('৳600.00');
    }

    private function onBranch(int $branchId): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', $branchId);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(string $jobNo, int $branchId, array $attributes = []): ChevronJob
    {
        return ChevronJob::create(array_merge([
            'job_no'      => $jobNo,
            'branch_id'   => $branchId,
            'job_type_id' => 1,
            'port_id'     => 1,
            'party_name'  => 'Acme',
            'goods_name'  => 'Cotton',
            'job_date'    => '2026-12-10',
            'status'      => 'Active',
        ], $attributes));
    }

    /**
     * A job form that passes validation, so a refusal is the branch rule and nothing else.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'job_type_id' => 1, 'port_id' => 1, 'party_name' => 'Acme', 'goods_name' => 'Yarn',
            'job_date'    => '2026-12-10', 'hbi_hawb_no' => 'HBL-1', 'status' => 'Active',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function jobList(array $filters = []): TestResponse
    {
        return $this->get(
            route('chevron.cnf.jobs.index', $filters + ['draw' => 1, 'start' => 0, 'length' => 100]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk();
    }

    /**
     * @return list<string>
     */
    private function jobNos(TestResponse $response): array
    {
        return collect($response->json('data'))->pluck('job_no')->sort()->values()->all();
    }
}

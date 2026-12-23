<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Audit\AuditTestCase;

/**
 * A job has one bill of each bill type. The bill's form request refuses a second one (context/plans/063).
 */
class BillOnePerJobTypeTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const OTHER_BRANCH = 7;

    private const TAKEN = 'This job already has a C&F bill. Choose another bill type or edit that bill.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert([
            ['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG'],
            ['id' => self::OTHER_BRANCH, 'name' => 'Dhaka', 'code' => 'DHK'],
        ]);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    public function test_a_second_bill_of_the_same_job_and_type_is_refused(): void
    {
        $job = $this->job();
        $this->save($job, 'C&F')->assertSessionHasNoErrors();

        $this->save($job, 'C&F')->assertSessionHasErrors(['bill_type' => self::TAKEN]);

        $this->assertSame(1, ChevronBill::count());
    }

    public function test_another_type_or_another_job_is_allowed(): void
    {
        $job = $this->job();
        $this->save($job, 'C&F')->assertSessionHasNoErrors();

        $this->save($job, 'Transport')->assertSessionHasNoErrors();
        $this->save($this->job('JOB-2'), 'C&F')->assertSessionHasNoErrors();

        $this->assertSame(3, ChevronBill::count());
    }

    public function test_a_bill_made_by_another_branch_also_blocks(): void
    {
        $job = $this->job();
        $this->existingBill($job, 'C&F', ['branch_id' => self::OTHER_BRANCH]);

        $this->save($job, 'C&F')->assertSessionHasErrors(['bill_type' => self::TAKEN]);
    }

    public function test_the_type_is_free_again_after_the_bill_is_deleted(): void
    {
        $job = $this->job();
        $this->existingBill($job, 'C&F')->delete();

        $this->save($job, 'C&F')->assertSessionHasNoErrors();
    }

    public function test_an_unknown_bill_type_is_refused(): void
    {
        $this->save($this->job(), 'c&f ')->assertSessionHasErrors('bill_type');

        $this->assertSame(0, ChevronBill::count());
    }

    public function test_an_edit_cannot_move_a_bill_onto_a_taken_job_or_type(): void
    {
        $job = $this->job();
        $this->existingBill($job, 'C&F');
        $sameJob = $this->existingBill($job, 'Transport');
        $otherJob = $this->existingBill($this->job('JOB-2'), 'C&F');

        $this->change($sameJob, $job, 'C&F')->assertSessionHasErrors(['bill_type' => self::TAKEN]);
        $this->change($otherJob, $job, 'C&F')->assertSessionHasErrors(['bill_type' => self::TAKEN]);

        $this->assertSame('Transport', $sameJob->fresh()->bill_type);
        $this->assertNotSame($job->id, (int) $otherJob->fresh()->job_id);
    }

    public function test_two_saved_bills_of_one_job_and_type_can_still_be_edited(): void
    {
        $job = $this->job();
        $this->existingBill($job, 'C&F');
        $double = $this->existingBill($job, 'C&F');

        $this->change($double, $job, 'C&F')->assertSessionHasNoErrors();
    }

    public function test_the_form_is_told_which_types_the_job_has(): void
    {
        $job = $this->job();
        $own = $this->existingBill($job, 'C&F');
        $other = $this->existingBill($job, 'Transport', ['branch_id' => self::OTHER_BRANCH]);

        $this->getJson(route('chevron.cnf.bills.job-header', ['job_id' => $job->id]))
            ->assertOk()
            ->assertJsonPath('billed.C&F.url', route('chevron.cnf.bills.show', $own->id))
            ->assertJsonPath('billed.Transport.bill_no', $other->bill_no)
            ->assertJsonMissingPath('billed.Advance');
    }

    private function job(string $jobNo = 'JOB-1'): ChevronJob
    {
        return ChevronJob::create(['job_no' => $jobNo, 'branch_id' => self::BRANCH, 'party_name' => 'Example Co. Ltd']);
    }

    /**
     * A bill already in the database, written past the form so two can share a job and type.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function existingBill(ChevronJob $job, string $type, array $attributes = []): ChevronBill
    {
        $serial = ChevronBill::count() + 100;

        return ChevronBill::create($attributes + [
            'bill_no'   => "0{$serial}/EXA/CTG/2026", 'bill_serial' => $serial, 'bill_year' => 2026, 'branch_id' => self::BRANCH,
            'bill_type' => $type, 'bill_date' => '2026-12-20', 'job_id' => $job->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    private function save(ChevronJob $job, string $type): TestResponse
    {
        return $this->post(route('chevron.cnf.bills.store'), $this->payload($job, $type));
    }

    private function change(ChevronBill $bill, ChevronJob $job, string $type): TestResponse
    {
        return $this->put(route('chevron.cnf.bills.update', $bill->id), $this->payload($job, $type));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ChevronJob $job, string $type): array
    {
        return ['bill_type' => $type, 'bill_date' => '2026-12-20', 'job_id' => $job->id, 'sub_total' => 500];
    }
}

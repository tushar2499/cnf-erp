<?php

namespace Tests\Feature\Audit;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesFundsTable;

/**
 * Jobs, bills, job expenses and money receipts name who created and who last updated them.
 */
class ChevronTransactionAuditTest extends AuditTestCase
{
    use CreatesFundsTable;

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
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->decimal('advance_balance', 15, 2)->default(0);
        });

        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
        });

        // Job numbers use a MySQL function.
        DB::connection()->getPdo()->sqliteCreateFunction('SUBSTRING_INDEX', function (?string $value, string $delimiter, int $count) {
            $parts = explode($delimiter, (string) $value);

            return $count < 0 ? implode($delimiter, array_slice($parts, $count)) : implode($delimiter, array_slice($parts, 0, $count));
        }, 3);

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'is_active' => 1]);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Office', 'code' => 'CTG']);
        DB::table('chevron_job_types')->insert(['id' => 1, 'name' => 'Import', 'code' => 'IM']);
        DB::table('chevron_ports')->insert(['id' => 1, 'name' => 'Chittagong', 'code' => 'CGP']);
        DB::table('chevron_customers')->insert(['id' => 1, 'name' => 'Acme', 'customer_id' => 'C1']);
        DB::table('employees')->insert(['id' => 5, 'name' => 'Rahim', 'code' => 'E5', 'is_active' => 1]);
        DB::table('employee_branch_access')->insert(['employee_id' => 5, 'company_id' => 1, 'branch_id' => self::BRANCH]);
        DB::table('chevron_expense_heads')->insert(['id' => 3, 'name' => 'Wharf', 'is_job' => 1, 'is_active' => 1]);
        $this->createFundsTable(null);
        DB::table('acc_funds')->insert(['id' => 1, 'company_id' => 1, 'account_no' => '100', 'account_name' => 'Cash', 'fund_type' => 'Cash', 'is_active' => 1]);
    }

    private function onChevron(string $username): User
    {
        return $this->signIn($username, 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /**
     * @return array<string, mixed>
     */
    private function jobPayload(string $goods): array
    {
        return [
            'job_type_id' => 1, 'port_id' => 1, 'party_name' => 'Acme', 'goods_name' => $goods,
            'job_date'    => '2026-11-30', 'hbi_hawb_no' => 'HBL-1', 'customer_id' => 1, 'status' => 'Active',
        ];
    }

    private function assertStamped(object $record, User $creator, User $updater): void
    {
        $record = $record->fresh();

        $this->assertSame([$creator->id, $updater->id], [(int) $record->created_by, (int) $record->updated_by], $record->getTable());
    }

    public function test_job_create_partial_and_update(): void
    {
        $creator = $this->onChevron('karim');
        $this->post(route('chevron.cnf.jobs.store'), $this->jobPayload('Cotton'))->assertSessionHasNoErrors()->assertRedirect();
        $job = ChevronJob::sole();
        $this->assertStamped($job, $creator, $creator);

        $editor = $this->onChevron('salam');
        $this->put(route('chevron.cnf.jobs.update', $job), $this->jobPayload('Yarn') + ['created_by' => 999, 'updated_by' => 999])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Yarn', $job->fresh()->goods_name);
        $this->assertStamped($job, $creator, $editor);

        $this->post(route('chevron.cnf.jobs.partial.store', $job))->assertSessionHasNoErrors()->assertRedirect();
        $partial = ChevronJob::whereNotNull('parent_job_id')->sole();
        $this->assertStamped($partial, $editor, $editor);
        $this->assertStamped($job, $creator, $editor);
    }

    public function test_job_expense_create_update_and_approve(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'branch_id' => self::BRANCH, 'status' => 'Active']);
        $payload = fn (int $amount) => [
            'job_id' => 10, 'job_no' => 'JOB-10', 'employee_id' => 5, 'date' => '2026-11-30',
            'rows'   => [['expense_head_id' => 3, 'expense_date' => '2026-11-30', 'expense_amount' => $amount]],
        ];

        $creator = $this->onChevron('karim');
        $this->post(route('chevron.cnf.job-expenses.store'), $payload(0))->assertSessionHasNoErrors()->assertRedirect();
        $expense = ChevronJobExpense::sole();
        $this->assertStamped($expense, $creator, $creator);

        $editor = $this->onChevron('salam');
        $this->put(route('chevron.cnf.job-expenses.update', $expense), $payload(0))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStamped($expense, $creator, $editor);

        $approver = $this->onChevron('nadia');
        $this->postJson(route('chevron.cnf.job-expenses.approval.store', $expense), [
            'items' => [['id' => $expense->items()->value('id'), 'approved_amount' => 75]],
        ])->assertOk();
        $this->assertSame('Approved', $expense->fresh()->status);
        $this->assertStamped($expense, $creator, $approver);
    }

    public function test_bill_and_money_receipt_create_and_update(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'branch_id' => self::BRANCH, 'status' => 'Active', 'customer_id' => 1]);
        $billPayload = fn (int $amount) => [
            'bill_type'        => 'C&F', 'bill_date' => '2026-11-30', 'job_id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'Acme',
            'commission_on'    => 'ASSESSABLE', 'commission_rate' => 0, 'assessable_value' => 0, 'advance_amount' => 0,
            'rows'             => [['expense_category_id' => null, 'expense_head_id' => 3, 'amount' => $amount]],
        ];
        $receiptPayload = fn (int $amount) => [
            'receipt_date' => '2026-11-30', 'receipt_type' => 'Advance', 'party_id' => 1, 'party_name' => 'Acme', 'pay_type' => 'Cash',
            'advance_mode' => 'general', 'items' => [['payment_type' => 'Cash', 'fund_id' => 1, 'amount' => $amount]],
        ];

        $creator = $this->onChevron('karim');
        $this->post(route('chevron.cnf.bills.store'), $billPayload(500))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('chevron.cnf.money-receipts.store'), $receiptPayload(100))->assertSessionHasNoErrors()->assertRedirect();
        $bill = ChevronBill::sole();
        $receipt = ChevronMoneyReceipt::sole();
        $this->assertStamped($bill, $creator, $creator);
        $this->assertStamped($receipt, $creator, $creator);

        $editor = $this->onChevron('salam');
        $this->put(route('chevron.cnf.bills.update', $bill), $billPayload(650))->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('chevron.cnf.money-receipts.update', $receipt), $receiptPayload(150))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStamped($bill, $creator, $editor);
        $this->assertStamped($receipt, $creator, $editor);
    }
}

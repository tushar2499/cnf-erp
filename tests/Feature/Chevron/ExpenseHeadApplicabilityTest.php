<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Controllers\Chevron\ExpenseHeadController;
use App\Http\Controllers\Chevron\JobExpenseController;
use App\Http\Requests\Chevron\Bill\CreateBillRequest;
use App\Http\Requests\Chevron\Bill\StoreBillRequest;
use App\Http\Requests\Chevron\ExpenseHead\StoreExpenseHeadRequest;
use App\Http\Requests\Chevron\JobExpense\CreateJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\StoreJobExpenseRequest;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\CreatesFundTables;
use Tests\TestCase;

class ExpenseHeadApplicabilityTest extends TestCase
{
    use CreatesFundTables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createFundTables();

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id');
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->string('type');
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_customs_duty')->default(false);
            $table->boolean('is_less_e_payment')->default(false);
            $table->timestamps();
        });

        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
            $table->primary(['expense_head_id', 'employee_id']);
        });

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_main')->default(false);
        });

        Schema::create('employee_branch_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('employee_branch_access');
        Schema::dropIfExists('chevron_branches');
        Schema::dropIfExists('chevron_expense_head_employees');
        Schema::dropIfExists('chevron_expense_heads');
        Schema::dropIfExists('chevron_expense_categories');
        Schema::dropIfExists('employees');

        parent::tearDown();
    }

    #[Test]
    public function job_only_category_forces_the_head_to_be_for_jobs(): void
    {
        $category = $this->category(['name' => 'JOB CATEGORY', 'is_bill' => false, 'is_job' => true]);

        app(ExpenseHeadController::class)->store($this->storeRequest([
            'name'                => 'Job Head',
            'expense_category_id' => $category->id,
            'type'                => 'External',
            'is_bill'             => 1,
            'is_job'              => 0,
        ]));

        $this->assertDatabaseHas('chevron_expense_heads', [
            'name'    => 'Job Head',
            'is_bill' => 0,
            'is_job'  => 1,
        ]);
    }

    #[Test]
    public function bill_only_category_forces_the_head_to_be_for_bills(): void
    {
        $category = $this->category(['name' => 'BILL CATEGORY', 'is_bill' => true, 'is_job' => false]);

        app(ExpenseHeadController::class)->store($this->storeRequest([
            'name'                => 'Bill Head',
            'expense_category_id' => $category->id,
            'type'                => 'External',
            'is_bill'             => 0,
            'is_job'              => 1,
        ]));

        $this->assertDatabaseHas('chevron_expense_heads', [
            'name'    => 'Bill Head',
            'is_bill' => 1,
            'is_job'  => 0,
        ]);
    }

    #[Test]
    public function both_category_allows_the_head_to_be_narrowed_to_jobs_only(): void
    {
        $category = $this->category(['name' => 'BOTH CATEGORY', 'is_bill' => true, 'is_job' => true]);

        app(ExpenseHeadController::class)->store($this->storeRequest([
            'name'                => 'Shared Head',
            'expense_category_id' => $category->id,
            'type'                => 'Internal',
            'is_bill'             => 0,
            'is_job'              => 1,
        ]));

        $this->assertDatabaseHas('chevron_expense_heads', [
            'name'    => 'Shared Head',
            'is_bill' => 0,
            'is_job'  => 1,
        ]);
    }

    #[Test]
    public function both_category_requires_at_least_one_applicability(): void
    {
        $category = $this->category(['name' => 'BOTH CATEGORY', 'is_bill' => true, 'is_job' => true]);

        $this->expectException(ValidationException::class);

        app(ExpenseHeadController::class)->store($this->storeRequest([
            'name'                => 'Invalid Head',
            'expense_category_id' => $category->id,
            'type'                => 'External',
            'is_bill'             => 0,
            'is_job'              => 0,
        ]));
    }

    #[Test]
    public function bill_forms_only_list_heads_applicable_to_bills(): void
    {
        $billCategory = $this->category(['name' => 'BILL CATEGORY', 'is_bill' => true, 'is_job' => false]);
        $jobCategory = $this->category(['name' => 'JOB CATEGORY', 'is_bill' => false, 'is_job' => true]);

        ChevronExpenseHead::create([
            'name'                => 'Bill Head',
            'expense_category_id' => $billCategory->id,
            'is_bill'             => true,
            'is_job'              => false,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        ChevronExpenseHead::create([
            'name'                => 'Job Head',
            'expense_category_id' => $jobCategory->id,
            'is_bill'             => false,
            'is_job'              => true,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        $view = app(BillController::class)->create(CreateBillRequest::create('/chevron/cnf/bills/create', 'GET'));
        $headNames = collect($view->getData()['expenseHeads'])->pluck('name')->all();

        $this->assertContains('Bill Head', $headNames);
        $this->assertNotContains('Job Head', $headNames);
    }

    #[Test]
    public function job_forms_only_list_heads_applicable_to_jobs(): void
    {
        $billCategory = $this->category(['name' => 'BILL CATEGORY', 'is_bill' => true, 'is_job' => false]);
        $jobCategory = $this->category(['name' => 'JOB CATEGORY', 'is_bill' => false, 'is_job' => true]);

        ChevronExpenseHead::create([
            'name'                => 'Bill Head',
            'expense_category_id' => $billCategory->id,
            'is_bill'             => true,
            'is_job'              => false,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        ChevronExpenseHead::create([
            'name'                => 'Job Head',
            'expense_category_id' => $jobCategory->id,
            'is_bill'             => false,
            'is_job'              => true,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        session(['active_branch_id' => 1]);
        $view = app(JobExpenseController::class)->create(CreateJobExpenseRequest::create('/chevron/cnf/job-expenses/create', 'GET'));
        $headNames = collect($view->getData()['expenseHeads'])->pluck('name')->all();

        $this->assertContains('Job Head', $headNames);
        $this->assertNotContains('Bill Head', $headNames);
    }

    #[Test]
    public function job_expense_rows_reject_heads_not_applicable_to_jobs(): void
    {
        $billCategory = $this->category(['name' => 'BILL CATEGORY', 'is_bill' => true, 'is_job' => false]);
        $jobCategory = $this->category(['name' => 'JOB CATEGORY', 'is_bill' => false, 'is_job' => true]);

        $billHead = ChevronExpenseHead::create([
            'name'                => 'Bill Head',
            'expense_category_id' => $billCategory->id,
            'is_bill'             => true,
            'is_job'              => false,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        $jobHead = ChevronExpenseHead::create([
            'name'                => 'Job Head',
            'expense_category_id' => $jobCategory->id,
            'is_bill'             => false,
            'is_job'              => true,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        $rules = (new StoreJobExpenseRequest)->rules();
        $payload = fn (int $headId) => [
            'job_id'      => 1,
            'employee_id' => 1,
            'date'        => '2026-01-01',
            'rows'        => [[
                'expense_head_id' => $headId,
                'expense_date'    => '2026-01-01',
            ]],
        ];

        $this->assertTrue(Validator::make($payload($jobHead->id), $rules)->passes());
        $this->assertTrue(Validator::make($payload($billHead->id), $rules)->errors()->has('rows.0.expense_head_id'));
    }

    #[Test]
    public function bill_rows_accept_heads_from_job_expenses(): void
    {
        $billCategory = $this->category(['name' => 'BILL CATEGORY', 'is_bill' => true, 'is_job' => false]);
        $jobCategory = $this->category(['name' => 'JOB CATEGORY', 'is_bill' => false, 'is_job' => true]);

        $billHead = ChevronExpenseHead::create([
            'name'                => 'Bill Head',
            'expense_category_id' => $billCategory->id,
            'is_bill'             => true,
            'is_job'              => false,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        $jobHead = ChevronExpenseHead::create([
            'name'                => 'Job Head',
            'expense_category_id' => $jobCategory->id,
            'is_bill'             => false,
            'is_job'              => true,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        // The job is not what is tested here.
        $rules = Arr::except((new StoreBillRequest)->rules(), 'job_id');
        $payload = fn (ChevronExpenseHead $head) => [
            'bill_date' => '2026-01-01',
            'rows'      => [[
                'expense_category_id' => $head->expense_category_id,
                'expense_head_id'     => $head->id,
            ]],
        ];

        $this->assertTrue(Validator::make($payload($billHead), $rules)->passes());
        $this->assertTrue(Validator::make($payload($jobHead), $rules)->passes());
    }

    #[Test]
    public function head_created_without_flags_inherits_its_category_applicability(): void
    {
        $category = $this->category(['name' => 'API CATEGORY', 'is_bill' => true, 'is_job' => true]);

        $head = ChevronExpenseHead::create([
            'name'                => 'API Head',
            'expense_category_id' => $category->id,
            'type'                => 'External',
            'is_active'           => true,
        ]);

        $this->assertTrue($head->is_bill);
        $this->assertTrue($head->is_job);
        $this->assertStringContainsString('Bill & Job', $head->applicabilityBadge());
    }

    private function category(array $attributes): ChevronExpenseCategory
    {
        return ChevronExpenseCategory::create(array_merge([
            'is_active' => true,
        ], $attributes));
    }

    private function storeRequest(array $data): StoreExpenseHeadRequest
    {
        $request = StoreExpenseHeadRequest::create('/chevron/settings/expense-heads', 'POST', $data);
        $request->setUserResolver(fn () => $this->superUser());

        return $request;
    }

    private function superUser(): User
    {
        $user = new User;
        $user->is_super = true;

        return $user;
    }
}

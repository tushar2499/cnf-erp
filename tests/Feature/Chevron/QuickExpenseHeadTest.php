<?php

namespace Tests\Feature\Chevron;

use App\Http\Requests\Chevron\Bill\StoreBillRequest;
use App\Http\Requests\Chevron\JobExpense\StoreJobExpenseRequest;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ActivityLog\ActivityLogTestCase;

class QuickExpenseHeadTest extends ActivityLogTestCase
{
    private const BILL = 'chevron.cnf.bills.expense-head.quick-store';

    private const JOB = 'chevron.cnf.job-expenses.expense-head.quick-store';

    private int $general;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(true);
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
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $this->general = $this->category('General');

        $this->withSession([
            'active_company_id'   => 1,
            'active_company_slug' => 'chevron-lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => 5,
        ]);
    }

    public function test_a_head_added_from_a_bill_is_a_bill_head(): void
    {
        $this->signIn(['cnf.bill.create']);

        $response = $this->add(self::BILL, '  Port Charge ')->assertOk()
            ->assertJsonPath('name', 'Port Charge')
            ->assertJsonPath('category_id', $this->general)
            ->assertJsonPath('message', 'Expense head added.');

        $head = ChevronExpenseHead::findOrFail($response->json('id'));
        $this->assertTrue($head->is_bill);
        $this->assertFalse($head->is_job);
        $this->assertTrue($head->is_active);
        $this->assertSame('External', $head->type);
        $this->assertNull($head->amount);
        $this->assertSame('Created expense head: Port Charge', $this->lastActivity()->description);
        $this->assertHeadPasses(StoreBillRequest::class, $head);
    }

    public function test_a_head_added_from_a_job_expense_is_a_job_head(): void
    {
        $this->signIn(['cnf.job-expense.create']);

        $response = $this->add(self::JOB, 'Labour Tips')->assertOk();

        $head = ChevronExpenseHead::findOrFail($response->json('id'));
        $this->assertFalse($head->is_bill);
        $this->assertTrue($head->is_job);
        $this->assertHeadPasses(StoreJobExpenseRequest::class, $head);
    }

    public function test_the_edit_permission_is_enough(): void
    {
        $this->signIn(['cnf.bill.edit', 'cnf.job-expense.edit']);

        $this->add(self::BILL, 'One')->assertOk();
        $this->add(self::JOB, 'Two')->assertOk();
    }

    public function test_each_form_needs_its_own_permission(): void
    {
        $this->signIn(['cnf.bill.create']);
        $this->add(self::JOB, 'Port Charge')->assertForbidden();

        $this->signIn(['cnf.job-expense.create']);
        $this->add(self::BILL, 'Port Charge')->assertForbidden();

        // The expense head permission alone does not open either form.
        $this->signIn(['cnf.expense-head.create']);
        $this->add(self::BILL, 'Port Charge')->assertForbidden();
        $this->add(self::JOB, 'Port Charge')->assertForbidden();

        $this->assertSame(0, ChevronExpenseHead::count());
    }

    public function test_the_category_must_be_an_active_one_of_that_side(): void
    {
        $this->signIn(['cnf.bill.create', 'cnf.job-expense.create']);
        $jobOnly = $this->category('Delivery', isBill: false);
        $billOnly = $this->category('Agency', isJob: false);
        $inactive = $this->category('Old', isActive: false);

        foreach ([[self::BILL, $jobOnly], [self::JOB, $billOnly], [self::BILL, $inactive], [self::JOB, $inactive], [self::BILL, null]] as [$route, $category]) {
            $this->postJson(route($route), ['name' => 'Port Charge', 'expense_category_id' => $category])
                ->assertJsonValidationErrors('expense_category_id');
        }

        $this->add(self::BILL, '')->assertJsonValidationErrors('name');
        $this->assertSame(0, ChevronExpenseHead::count());
    }

    public function test_the_same_name_is_used_again_and_opened_to_the_other_form(): void
    {
        $this->signIn(['cnf.bill.create', 'cnf.job-expense.create']);
        $id = $this->add(self::BILL, 'Port Charge')->json('id');

        $this->add(self::JOB, 'PORT CHARGE')->assertOk()
            ->assertJsonPath('id', $id)
            ->assertJsonPath('name', 'Port Charge')
            ->assertJsonPath('message', 'This expense head already exists. It is selected.');

        $head = ChevronExpenseHead::findOrFail($id);
        $this->assertTrue($head->is_bill);
        $this->assertTrue($head->is_job);
        $this->assertSame('Updated expense head: Port Charge', $this->lastActivity()->description);
        $this->assertSame(1, ChevronExpenseHead::count());
    }

    public function test_the_same_name_in_another_category_is_a_new_head(): void
    {
        $this->signIn(['cnf.bill.create']);
        $id = $this->add(self::BILL, 'Port Charge')->json('id');

        $response = $this->postJson(route(self::BILL), ['name' => 'Port Charge', 'expense_category_id' => $this->category('Jetty')])->assertOk();

        $this->assertNotSame($id, $response->json('id'));
    }

    public function test_an_inactive_head_of_that_name_is_refused(): void
    {
        $this->signIn(['cnf.bill.create']);
        ChevronExpenseHead::create(['name' => 'Port Charge', 'expense_category_id' => $this->general, 'is_bill' => true, 'is_job' => false, 'type' => 'External', 'is_active' => false]);

        $this->add(self::BILL, 'Port Charge')->assertJsonValidationErrors(['name' => 'This expense head is inactive.']);

        $this->assertSame(1, ChevronExpenseHead::count());
    }

    public function test_the_default_amount_is_saved_for_a_new_head_only(): void
    {
        $this->signIn(['cnf.bill.create', 'cnf.job-expense.create']);
        $data = ['name' => 'Port Charge', 'expense_category_id' => $this->general];

        $this->postJson(route(self::BILL), $data + ['amount' => -1])->assertJsonValidationErrors('amount');

        $id = $this->postJson(route(self::BILL), $data + ['amount' => '500.50'])->assertOk()->assertJsonPath('amount', 500.5)->json('id');
        $this->postJson(route(self::JOB), $data + ['amount' => 900])->assertOk()->assertJsonPath('amount', 500.5);

        $this->assertSame('500.50', ChevronExpenseHead::findOrFail($id)->amount);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function signIn(array $permissions): void
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }

            public function getMorphClass(): string
            {
                return User::class;
            }
        };
        $user->granted = $permissions;
        $user->forceFill(['id' => 1, 'name' => 'Tester', 'is_active' => true]);

        $this->actingAs($user);
    }

    private function add(string $route, string $name): TestResponse
    {
        return $this->postJson(route($route), ['name' => $name, 'expense_category_id' => $this->general]);
    }

    private function category(string $name, bool $isBill = true, bool $isJob = true, bool $isActive = true): int
    {
        return DB::table('chevron_expense_categories')->insertGetId(['name' => $name, 'is_bill' => $isBill, 'is_job' => $isJob, 'is_active' => $isActive]);
    }

    /**
     * The save of that form takes the head in a row.
     *
     * @param  class-string  $request
     */
    private function assertHeadPasses(string $request, ChevronExpenseHead $head): void
    {
        $rules = ['rows.*.expense_head_id' => (new $request)->rules()['rows.*.expense_head_id']];

        $this->assertTrue(Validator::make(['rows' => [['expense_head_id' => $head->id]]], $rules)->passes());
    }
}

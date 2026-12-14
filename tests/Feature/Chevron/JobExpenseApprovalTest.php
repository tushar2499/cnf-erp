<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJobExpense;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Accounting\AccountingTestCase;

class JobExpenseApprovalTest extends AccountingTestCase
{
    private const PERMISSIONS = ['cnf.job-expense.list', 'cnf.job-expense.edit', 'cnf.job-expense.approve'];

    private ChevronBranch $office;

    private ChevronBranch $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->expenseTables();
        $this->office = ChevronBranch::create(['name' => 'Head Office']);
        $this->port = ChevronBranch::create(['name' => 'Chittagong']);
    }

    public function test_the_preview_lists_the_rows_with_their_claimed_amounts_and_changes_nothing(): void
    {
        $expense = $this->expense();

        $this->preview($expense)->assertOk()
            ->assertJson(['expense_no' => 'EXP000001', 'job_no' => 'JOB-10', 'employee' => 'Lutfur Rahman', 'problem' => null])
            ->assertJsonPath('items.0.head', 'Customs duty')
            ->assertJsonPath('items.0.receiptable', 'Yes')
            ->assertJsonPath('items.0.claimed', 3000)
            ->assertJsonPath('items.1.claimed', 2000);

        $this->assertSame('Draft', $expense->fresh()->status);
    }

    public function test_approving_at_the_claimed_amounts_approves_the_expense_and_logs_it(): void
    {
        $expense = $this->expense();
        $this->travelTo(Carbon::parse('2026-11-30 12:00:00'));

        $this->approve($expense, [3000, 2000])->assertOk()->assertJsonPath('message', 'EXP000001 approved.');

        $expense = $expense->fresh();
        $this->assertSame('Approved', $expense->status);
        $this->assertEquals(5000, $expense->total_approved_amount);
        $this->assertEquals(5000, $expense->total_expense_amount);
        $this->assertSame('2026-11-30 12:00:00', $expense->updated_at->toDateTimeString());
        $this->assertTrue($expense->canBePosted());

        $activity = Activity::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(
            ['chevron_job_expense', 'APPROVE', 'Approved job expense: EXP000001'],
            [$activity->log_name, $activity->event, $activity->description],
        );
        $this->assertSame('Draft', $activity->properties['old']['status']);
        $this->assertSame('Approved', $activity->properties['attributes']['status']);
        $this->assertStringContainsString('3,000.00 / 3,000.00', $activity->properties['attributes']['rows']);
    }

    public function test_the_approved_amounts_can_differ_from_the_claim(): void
    {
        $expense = $this->expense();

        $this->approve($expense, [0, 2500.5])->assertOk();

        $this->assertEquals([0, 2500.5], $expense->items()->orderBy('id')->pluck('approved_amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals([3000, 2000], $expense->items()->orderBy('id')->pluck('expense_amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(2500.5, $expense->fresh()->total_approved_amount);
        $this->assertSame('Approved', $expense->fresh()->status);
    }

    public function test_at_least_one_row_needs_an_approved_amount(): void
    {
        $expense = $this->expense();

        $this->approve($expense, [0, 0])->assertUnprocessable()
            ->assertJsonPath('message', 'Enter an approved amount on at least one row.');

        $this->assertSame('Draft', $expense->fresh()->status);
    }

    public function test_missing_and_negative_amounts_are_refused(): void
    {
        $expense = $this->expense();

        foreach ([[-1, 2000], ['', 2000], ['abc', 2000]] as $amounts) {
            $this->approve($expense, $amounts)->assertUnprocessable()
                ->assertJsonPath('message', 'Enter an approved amount of 0 or more on every row.');
        }

        $this->assertSame('Draft', $expense->fresh()->status);
        $this->assertEquals(0, $expense->items()->sum('approved_amount'));
    }

    public function test_only_a_draft_expense_can_be_approved(): void
    {
        $expense = $this->expense();
        $this->approve($expense, [3000, 2000])->assertOk();
        $problem = 'EXP000001 is Approved. Only a Draft expense can be approved.';

        $this->preview($expense)->assertOk()->assertJsonPath('problem', $problem);
        $this->approve($expense, [1, 1])->assertUnprocessable()->assertJsonPath('message', $problem);

        $this->assertEquals(5000, $expense->fresh()->total_approved_amount);
    }

    public function test_rows_that_changed_after_the_dialog_was_opened_are_refused(): void
    {
        $expense = $this->expense();
        $other = $this->expense('EXP000002');
        [$first, $second] = $expense->items()->orderBy('id')->pluck('id')->all();
        $message = 'This expense was changed after you opened it. Close this and approve again.';

        foreach ([[$first], [$first, $second, $other->items()->value('id')], [$first, 999999]] as $ids) {
            $this->asChevron()->postJson(route('chevron.cnf.job-expenses.approval.store', $expense->id), [
                'items' => array_map(fn (int $id) => ['id' => $id, 'approved_amount' => 10], $ids),
            ])->assertUnprocessable()->assertJsonPath('message', $message);
        }

        $this->assertSame('Draft', $expense->fresh()->status);
        $this->assertEquals(0, DB::table('chevron_job_expense_items')->sum('approved_amount'));
    }

    public function test_approving_needs_its_own_permission(): void
    {
        $expense = $this->expense();
        $others = ['cnf.job-expense.list', 'cnf.job-expense.create', 'cnf.job-expense.edit', 'cnf.job-expense.post-voucher'];

        $this->preview($expense, $others)->assertForbidden();
        $this->approve($expense, [3000, 2000], $others)->assertForbidden();

        $this->assertSame('Draft', $expense->fresh()->status);
    }

    public function test_another_branchs_expense_cannot_be_approved(): void
    {
        $expense = $this->expense(overrides: ['branch_id' => $this->port->id]);

        $this->preview($expense)->assertNotFound();
        $this->approve($expense, [3000, 2000])->assertNotFound();

        $this->assertSame('Draft', $expense->fresh()->status);
    }

    public function test_the_approve_button_shows_only_on_drafts_for_users_with_the_permission(): void
    {
        $draft = $this->expense();
        $approved = $this->expense('EXP000002', ['status' => 'Approved']);
        $without = ['cnf.job-expense.list', 'cnf.job-expense.edit'];

        $rows = collect($this->listRows())->keyBy('expense_no');
        $this->assertStringContainsString('btn-approve-expense', $rows['EXP000001']['action']);
        $this->assertStringContainsString('aria-label="Approve expense EXP000001"', $rows['EXP000001']['action']);
        $this->assertStringNotContainsString('btn-approve-expense', $rows['EXP000002']['action']);
        $this->assertStringNotContainsString('btn-approve-expense', collect($this->listRows(permissions: $without))->implode('action'));

        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $draft->id))->assertOk()
            ->assertSee('btn-approve-expense', false);
        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $approved->id))->assertOk()
            ->assertDontSee('btn-approve-expense', false);
        $this->asChevron($without)->get(route('chevron.cnf.job-expenses.show', $draft->id))->assertOk()
            ->assertDontSee('btn-approve-expense', false);
        $this->asChevron()->get(route('chevron.cnf.job-expenses.index'))->assertOk()
            ->assertSee('Filter by status')
            ->assertSee('.btn-approve-expense', false);
    }

    public function test_the_list_can_be_filtered_by_status_and_still_searched(): void
    {
        $this->expense();
        $this->expense('EXP000002', ['status' => 'Approved']);

        $numbers = fn (string $status, string $global = '') => collect($this->listRows([
            'search'  => ['value' => $global],
            'columns' => [
                ['data' => 'expense_no', 'name' => 'expense_no', 'searchable' => 'true', 'search' => ['value' => '']],
                ['data' => 'status_badge', 'name' => 'status', 'searchable' => 'true', 'search' => ['value' => $status]],
            ],
        ]))->pluck('expense_no')->sort()->values()->all();

        $this->assertSame(['EXP000001'], $numbers('Draft'));
        $this->assertSame(['EXP000002'], $numbers('Approved'));
        $this->assertSame(['EXP000001', 'EXP000002'], $numbers(''));
        $this->assertSame(['EXP000002'], $numbers('', 'EXP000002'));
    }

    public function test_the_list_and_the_view_show_the_customer_of_the_job(): void
    {
        $expense = $this->expense();

        $this->assertSame('Square Textiles Ltd', $this->listRows()[0]['customer_name']);
        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $expense->id))->assertOk()
            ->assertSeeInOrder(['>Job No</dt>', 'JOB-10', '>Customer</dt>', 'Square Textiles Ltd', '>Employee</dt>'], false);
    }

    public function test_the_list_can_be_searched_by_customer_name(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 11, 'job_no' => 'JOB-11', 'party_name' => 'Beximco Pharma']);
        $this->expense();
        $this->expense('EXP000002', ['job_id' => 11]);

        $numbers = fn (string $customer, string $global = '') => collect($this->listRows([
            'search'  => ['value' => $global],
            'columns' => [
                ['data' => 'expense_no', 'name' => 'expense_no', 'searchable' => 'true', 'search' => ['value' => '']],
                ['data' => 'customer_name', 'name' => 'customer_name', 'searchable' => 'true', 'search' => ['value' => $customer]],
            ],
        ]))->pluck('expense_no')->sort()->values()->all();

        $this->assertSame(['EXP000002'], $numbers('ximco'));
        $this->assertSame(['EXP000001'], $numbers('', 'Textiles'));
        $this->assertSame([], $numbers('Nobody'));
        $this->assertSame(['EXP000001', 'EXP000002'], $numbers(''));
    }

    public function test_the_customer_name_is_escaped_in_the_list_and_on_the_view(): void
    {
        DB::table('chevron_jobs')->where('id', 10)->update(['party_name' => 'A & B <b>Traders</b>']);
        $expense = $this->expense();

        $this->assertSame('A &amp; B &lt;b&gt;Traders&lt;/b&gt;', $this->listRows()[0]['customer_name']);
        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $expense->id))->assertOk()
            ->assertSee('A & B <b>Traders</b>')
            ->assertDontSee('<b>Traders</b>', false);
    }

    public function test_a_dash_shows_when_there_is_no_customer_name(): void
    {
        DB::table('chevron_jobs')->where('id', 10)->update(['party_name' => null]);
        $unnamed = $this->expense();
        $jobless = $this->expense('EXP000002', ['job_id' => 99]);

        $this->assertSame(['—', '—'], collect($this->listRows())->pluck('customer_name')->all());

        foreach ([$unnamed, $jobless] as $expense) {
            $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $expense->id))->assertOk()
                ->assertSeeInOrder(['>Customer</dt>', '>—</dd>', '>Employee</dt>'], false);
        }
    }

    /**
     * A draft expense of Head Office with two claimed rows and nothing approved.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function test_the_list_is_searched_and_sorted_by_the_job_number(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 11, 'job_no' => 'JOB-11', 'party_name' => 'Beximco Pharma']);
        $this->expense('EXP000001', ['job_id' => 11]);
        $this->expense('EXP000002');

        $columns = [['data' => 'job_no', 'name' => 'job_no', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']]];
        $listed = fn (array $query): array => array_column($this->listRows($query), 'job_no');

        foreach (['asc' => ['JOB-10', 'JOB-11'], 'desc' => ['JOB-11', 'JOB-10']] as $direction => $expected) {
            $this->assertSame($expected, $listed(['columns' => $columns, 'order' => [['column' => 0, 'dir' => $direction]]]));
        }

        $columns[0]['search']['value'] = 'B-11';
        $this->assertSame(['JOB-11'], $listed(['columns' => $columns]));
    }

    private function expense(string $number = 'EXP000001', array $overrides = []): ChevronJobExpense
    {
        $id = DB::table('chevron_job_expenses')->insertGetId($overrides + [
            'expense_no'           => $number, 'branch_id' => $this->office->id, 'job_id' => 10, 'employee_id' => 5,
            'date'                 => '2026-11-19', 'status' => 'Draft', 'total_expense_amount' => 5000, 'total_approved_amount' => 0,
            'created_at'           => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);

        foreach ([[3000, 'Yes'], [2000, 'No']] as [$claimed, $receiptable]) {
            DB::table('chevron_job_expense_items')->insert([
                'job_expense_id'  => $id, 'expense_head_id' => 1, 'receiptable' => $receiptable,
                'expense_amount'  => $claimed, 'approved_amount' => 0, 'expense_date' => '2026-11-19',
            ]);
        }

        return ChevronJobExpense::findOrFail($id);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asChevron(array $permissions = self::PERMISSIONS): static
    {
        return $this->actingAs($this->userWith($permissions))->withSession([
            'active_company_id'   => $this->chevron()->id,
            'active_company_slug' => 'chevron-lines',
            'active_company_name' => 'Chevron Lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => $this->office->id,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function preview(ChevronJobExpense $expense, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->getJson(route('chevron.cnf.job-expenses.approval.show', $expense->id));
    }

    /**
     * Approve with one amount per row, in row order.
     *
     * @param  list<float|int|string>  $amounts
     * @param  list<string>  $permissions
     */
    private function approve(ChevronJobExpense $expense, array $amounts, array $permissions = self::PERMISSIONS): TestResponse
    {
        $ids = $expense->items()->orderBy('id')->pluck('id');

        return $this->asChevron($permissions)->postJson(route('chevron.cnf.job-expenses.approval.store', $expense->id), [
            'items' => $ids->map(fn (int $id, int $index) => ['id' => $id, 'approved_amount' => $amounts[$index]])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $permissions
     * @return list<array<string, mixed>>
     */
    private function listRows(array $query = [], array $permissions = self::PERMISSIONS): array
    {
        return $this->asChevron($permissions)
            ->get(route('chevron.cnf.job-expenses.index', $query + ['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }

    private function expenseTables(): void
    {
        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('be_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('invoice_value_usd', 15, 2)->nullable();
            $table->string('bl_no')->nullable();
            $table->date('date');
            $table->decimal('total_expense_amount', 15, 2)->default(0);
            $table->decimal('total_approved_amount', 15, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->timestamps();
        });
        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable', 5)->default('No');
            $table->decimal('expense_amount', 15, 2)->default(0);
            $table->decimal('approved_amount', 15, 2)->default(0);
            $table->date('expense_date');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        DB::table('chevron_expense_heads')->insert(['id' => 1, 'name' => 'Customs duty']);
        DB::table('employees')->insert(['id' => 5, 'name' => 'Lutfur Rahman']);
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'Square Textiles Ltd']);
    }
}

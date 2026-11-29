<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\CreateBillRequest;
use App\Http\Requests\Chevron\Bill\EditBillRequest;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Http\Requests\Chevron\Bill\StoreBillRequest;
use App\Http\Requests\Chevron\Bill\UpdateBillRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class BillEntryFormTest extends TestCase
{
    private const BRANCH = 5;

    private const TABLES = [
        'chevron_job_expense_items', 'chevron_job_expenses', 'employees', 'chevron_bill_items', 'chevron_bills',
        'chevron_jobs', 'chevron_expense_heads', 'chevron_expense_categories', 'chevron_customers', 'acc_vouchers',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        session(['active_branch_id' => self::BRANCH]);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_job_expenses_are_listed_entry_by_entry_oldest_first(): void
    {
        $this->expense('EXP000002', '2026-11-15', 'Approved', [[2, 4000, 4000]]);
        $this->expense('EXP000001', '2026-11-12', 'Approved', [
            [1, 5500, 5000, 'Yes', 'Gate 2'],
            [2, 3000, 3000],
        ]);
        $this->expense('EXP000003', '2026-11-18', 'Approved', [[1, 700, 700]], ['job_id' => 11]);
        $this->expense('EXP000004', '2026-11-18', 'Approved', [[1, 900, 900]], ['branch_id' => self::BRANCH + 1]);

        $data = $this->jobExpenses(['job_id' => 10]);

        $this->assertSame(['EXP000001', 'EXP000002'], array_column($data['expenses'], 'expense_no'));
        $first = $data['expenses'][0];
        $this->assertSame('12 Nov 2026', $first['date']);
        $this->assertSame('Karim', $first['employee']);
        $this->assertEquals(8000, $first['total']);
        $this->assertSame(['Wharf rent', 'Labour'], array_column($first['items'], 'head'));
        $this->assertEquals([5000, 3000], array_column($first['items'], 'amount'));
        $this->assertSame([true, false], array_column($first['items'], 'receiptable'));
        $this->assertSame('Gate 2', $first['items'][0]['note']);
        $this->assertEquals(12000, $data['total_approved']);
        $this->assertEquals(0, $data['total_unapproved']);
    }

    public function test_an_unapproved_expense_shows_the_claimed_amount_and_stays_out_of_the_total(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 5000, 5000]]);
        $this->expense('EXP000002', '2026-11-13', 'Draft', [[2, 1500, 0]]);
        $this->expense('EXP000003', '2026-11-14', 'Submitted', [[2, 250, 0]]);

        $data = $this->jobExpenses(['job_id' => 10]);

        $this->assertSame([true, false, false], array_column($data['expenses'], 'is_approved'));
        $this->assertSame(['Approved', 'Draft', 'Submitted'], array_column($data['expenses'], 'status'));
        $this->assertEquals([5000, 1500, 250], array_column($data['expenses'], 'total'));
        $this->assertEquals(5000, $data['total_approved']);
        $this->assertEquals(1750, $data['total_unapproved']);
    }

    public function test_job_expense_links_need_the_job_expense_permission(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 100, 100]]);

        $allowed = $this->jobExpenses(['job_id' => 10]);
        $denied = $this->jobExpenses(['job_id' => 10], ['cnf.bill.list']);

        $this->assertSame(
            route('chevron.cnf.job-expenses.show', ChevronJobExpense::value('id')),
            $allowed['expenses'][0]['url']
        );
        $this->assertNull($denied['expenses'][0]['url']);
        $this->assertEquals(100, $denied['total_approved']);
    }

    public function test_job_expenses_are_empty_without_a_job_or_any_expense(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 100, 100]]);

        foreach ([[], ['job_id' => ''], ['job_id' => 99]] as $query) {
            $data = $this->jobExpenses($query);

            $this->assertSame([], $data['expenses']);
            $this->assertEquals(0, $data['total_approved']);
            $this->assertEquals(0, $data['total_unapproved']);
        }
    }

    public function test_the_job_expense_route_is_not_read_as_a_bill_and_needs_the_bill_list_permission(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/chevron/cnf/bills/job-expenses'));
        $this->assertSame('chevron.cnf.bills.job-expenses', $route->getName());

        $request = IndexBillRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith([]));
        $this->assertFalse($request->authorize());
    }

    public function test_the_bill_form_has_a_job_side_and_items_without_rate_and_quantity(): void
    {
        $html = $this->renderCreate();

        $this->assertStringContainsString('Job Information', $html);
        $this->assertStringContainsString('Job Expenses', $html);
        $this->assertStringContainsString('id="expenseList"', $html);
        $this->assertStringContainsString('name="bl_date" id="blDate"', $html);
        $this->assertStringContainsString('name="rows[0][amount]"', $html);
        $this->assertStringNotContainsString('rows[0][rate]', $html);
        $this->assertStringNotContainsString('rows[0][qty]', $html);
        // Job and expenses come before the summary, and the summary before the items.
        $this->assertLessThan(strpos($html, 'id="subTotal"'), strpos($html, 'id="expenseList"'));
        $this->assertLessThan(strpos($html, 'id="rowsTable"'), strpos($html, 'id="subTotal"'));
    }

    public function test_typed_rows_come_back_after_a_failed_save(): void
    {
        request()->setLaravelSession(app('session.store'));
        app('session.store')->flashInput([
            'job_id' => 10,
            'job_no' => 'JOB-10',
            'rows'   => [3 => ['expense_category_id' => '1', 'expense_head_id' => '2', 'amount' => '750.50', 'note' => 'kept row note']],
        ]);

        $html = $this->renderCreate();

        $this->assertStringContainsString(
            'var existingRows = [{"expense_category_id":"1","expense_head_id":"2","amount":"750.50","note":"kept row note"}];',
            $html
        );
    }

    public function test_the_edit_form_loads_the_saved_rows_and_job_information(): void
    {
        $bill = ChevronBill::create([
            'bill_no'  => 'BIL000001', 'branch_id' => self::BRANCH, 'job_id' => 10, 'job_no' => 'JOB-10',
            'bl_no'    => 'BL-77', 'bl_date' => '2026-11-04', 'party_address' => "Line one\nLine two",
        ]);
        $bill->items()->create(['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => 100, 'rate' => 10, 'qty' => 10]);

        $view = (new BillController)->edit(EditBillRequest::create('/', 'GET'), $bill);

        $this->assertSame(
            ['expense_category_id', 'expense_head_id', 'amount', 'note'],
            array_keys($view->getData()['existingRows'][0])
        );

        $html = $this->render($view);

        $this->assertStringContainsString('name="bl_date" id="blDate" value="2026-11-04"', $html);
        $this->assertStringContainsString("Line one\nLine two</textarea>", $html);
    }

    public function test_saving_adds_up_the_amounts_and_ignores_rate_and_quantity(): void
    {
        (new BillController)->store(StoreBillRequest::create('/', 'POST', $this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 250, 'rate' => 999, 'qty' => 999],
            ['expense_category_id' => 1, 'amount' => 50.25, 'note' => 'no head chosen'],
        ])));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(300.25, $bill->sub_total);
        $this->assertEquals([250, 50.25], $bill->items()->orderBy('id')->pluck('amount')->all());
        $this->assertSame(0, $bill->items()->whereNotNull('rate')->count());
        $this->assertSame(0, $bill->items()->whereNotNull('qty')->count());
        $this->assertNull($bill->items()->orderByDesc('id')->firstOrFail()->expense_head_id);
    }

    public function test_the_bill_rules_reject_unknown_jobs_and_categories_and_long_notes(): void
    {
        $row = ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 10];

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            $rules = (new $class)->rules();
            $errors = fn (array $payload) => validator($payload, $rules)->errors()->keys();

            $this->assertSame([], $errors($this->payload([$row])));
            $this->assertSame([], $errors(['job_id' => null] + $this->payload([$row])));
            $this->assertSame(['job_id'], $errors(['job_id' => 999] + $this->payload([$row])));
            $this->assertSame(['rows.0.expense_category_id'], $errors($this->payload([['expense_category_id' => 999] + $row])));
            $this->assertSame(['rows.0.note'], $errors($this->payload([$row + ['note' => str_repeat('a', 256)]])));
            $this->assertArrayNotHasKey('rows.*.rate', $rules);
            $this->assertArrayNotHasKey('rows.*.qty', $rules);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    private function jobExpenses(array $query, array $permissions = ['cnf.bill.list', 'cnf.job-expense.list']): array
    {
        $request = IndexBillRequest::create('/', 'GET', $query);
        $request->setUserResolver(fn () => $this->userWith($permissions));

        return (new BillController)->jobExpenses($request)->getData(true);
    }

    private function renderCreate(): string
    {
        return $this->render((new BillController)->create(CreateBillRequest::create('/', 'GET')));
    }

    private function render(View $view): string
    {
        auth()->setUser($this->userWith([]));
        view()->share('errors', new ViewErrorBag);

        return $view->render();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function payload(array $rows): array
    {
        return [
            'bill_date' => '2026-11-26', 'job_id' => 10, 'job_no' => 'JOB-10', 'commission_on' => 'ASSESSABLE',
            'rows'      => $rows,
        ];
    }

    /**
     * @param  list<array{0: int, 1: float|int, 2: float|int, 3?: string, 4?: string}>  $items  head, claimed, approved, receiptable, note
     * @param  array<string, mixed>  $overrides
     */
    private function expense(string $number, string $date, string $status, array $items, array $overrides = []): void
    {
        $expense = ChevronJobExpense::create($overrides + [
            'expense_no' => $number, 'branch_id' => self::BRANCH, 'job_id' => 10, 'employee_id' => 1,
            'date'       => $date, 'status' => $status,
        ]);

        foreach ($items as $item) {
            $expense->items()->create([
                'expense_head_id' => $item[0],
                'expense_amount'  => $item[1],
                'approved_amount' => $item[2],
                'receiptable'     => $item[3] ?? 'No',
                'note'            => $item[4] ?? null,
                'expense_date'    => $date,
            ]);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;
        $user->name = 'Tester';

        return $user;
    }

    private function createSchema(): void
    {
        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status')->default('posted');
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_bill')->default(true);
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('assessable_value', 15, 2)->nullable();
            $table->string('currency_type')->nullable();
            $table->decimal('currency_rate', 15, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();

            foreach ([
                'bill_no', 'bill_type', 'bill_date', 'delivery_date', 'job_no', 'party_name', 'party_address',
                'goods_description', 'mate_code', 'po_no', 'quantity', 'quantity_unit', 'quantity_remark',
                'gross_weight', 'gross_weight_unit', 'lc_no', 'lc_ref', 'be_no', 'be_date', 'invoice_no',
                'invoice_ref', 'invoice_date', 'bl_no', 'bl_ref', 'bl_date', 'currency_type', 'remarks',
                'commission_on', 'status', 'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_rate',
                'sub_total', 'commission_rate', 'commission_amount', 'total_payable', 'less_customs_duty_tax',
                'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount', 'received_amount',
            ] as $column) {
                $table->text($column)->nullable();
            }

            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('qty', 15, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->date('date')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id');
            $table->string('receiptable', 5)->default('No');
            $table->decimal('expense_amount', 15, 2)->default(0);
            $table->decimal('approved_amount', 15, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        DB::table('employees')->insert(['id' => 1, 'name' => 'Karim']);
        DB::table('chevron_expense_categories')->insert(['id' => 1, 'name' => 'Charges']);
        DB::table('chevron_expense_heads')->insert([
            ['id' => 1, 'name' => 'Wharf rent', 'expense_category_id' => 1],
            ['id' => 2, 'name' => 'Labour', 'expense_category_id' => 1],
        ]);
        ChevronJob::forceCreate(['id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'ABC Traders']);
    }
}

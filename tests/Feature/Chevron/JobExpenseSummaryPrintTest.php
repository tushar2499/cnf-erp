<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\CnfJobController;
use App\Http\Requests\Chevron\Job\ExpenseSummaryJobRequest;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobExpenseItem;
use App\Models\Employee;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class JobExpenseSummaryPrintTest extends TestCase
{
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        DB::table('chevron_job_types')->insert(['id' => 1, 'name' => 'Import']);

        $this->employee = Employee::create(['name' => 'Alif Transport', 'code' => 'EMP-ALIF', 'is_active' => true]);

        session(['active_branch_id' => 5]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('chevron_job_expense_items');
        Schema::dropIfExists('chevron_job_expenses');
        Schema::dropIfExists('chevron_expense_heads');
        Schema::dropIfExists('chevron_job_types');
        Schema::dropIfExists('chevron_jobs');
        Schema::dropIfExists('chevron_branches');
        Schema::dropIfExists('employees');

        parent::tearDown();
    }

    #[Test]
    public function print_preview_shows_job_information_and_expense_totals(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-001979');

        $this->createExpense($job, 'EXP000001', [
            ['receiptable' => 'Yes', 'expense_amount' => 3000, 'note' => '01 TRAILOR-1 DAY'],
            ['receiptable' => 'No', 'expense_amount' => 500],
        ]);

        $html = $this->expenseSummary($job)->render();

        $this->assertStringContainsString('Chevron Lines (C &amp; F) Ltd', $html);
        $this->assertStringContainsString('Aziz Court (5th Floor)', $html);
        $this->assertStringContainsString('CF_IMCTG-2026-001979', $html);
        $this->assertStringContainsString('20/Sep/2026', $html);
        $this->assertStringContainsString('Import', $html);
        $this->assertStringContainsString('35 PKGS', $html);
        $this->assertStringContainsString('SANDWICH PANEL', $html);
        $this->assertStringContainsString('RADIANT PHARMA LTD', $html);
        $this->assertStringContainsString('SITGHBGQ602140', $html);
        $this->assertStringContainsString('32,689,941.14', $html);
        $this->assertStringContainsString('80,000.00', $html);
        $this->assertStringContainsString('<td class="emph">CF_IMCTG-2026-001979</td>', $html);
        $this->assertStringContainsString('<td class="emph">RADIANT PHARMA LTD</td>', $html);
        $this->assertStringContainsString('Expense No', $html);
        $this->assertStringContainsString('EXP000001', $html);
        $this->assertStringNotContainsString('<th style="width:17%">Job No</th>', $html);
        $this->assertStringContainsString('Alif Transport', $html);
        $this->assertStringContainsString('Port Handling', $html);
        $this->assertStringContainsString('01 TRAILOR-1 DAY', $html);
        $this->assertStringContainsString('3,500.00', $html);
        $this->assertStringContainsString('3,000.00', $html);
        $this->assertStringContainsString('500.00', $html);
    }

    #[Test]
    public function assessable_value_is_shown_as_stored_and_not_converted_again(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-002497');
        $job->update([
            'currency_type'        => 'USD',
            'currency_rate'        => 123.5533,
            'invoice_value_1'      => 3500,
            'assessable_value'     => 441128.52,
            'assessable_value_bdt' => 54502884.37,
        ]);

        $html = $this->expenseSummary($job)->render();

        $this->assertInfoRow('Assessable Value', '441,128.52', $html);
        $this->assertInfoRow('Invoice Value', '3,500.00', $html);
        $this->assertStringNotContainsString('54,502,884.37', $html);
    }

    #[Test]
    public function information_box_shows_only_bill_of_lading_assessable_value_and_invoice_value(): void
    {
        $html = $this->expenseSummary($this->createJob('CF_IMCTG-2026-000050'))->render();

        preg_match('#<div class="right">(.*?)</table>#s', $html, $box);
        preg_match_all('#<td class="lbl">(.*?)</td>#', $box[1], $labels);

        $this->assertSame(['B/L', 'Assessable Value', 'Invoice Value'], $labels[1]);
    }

    #[Test]
    public function summary_table_lists_type_quantity_and_amount_with_a_single_total(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-000005');

        $this->createExpense($job, 'EXP000001', [
            ['receiptable' => 'Yes', 'expense_amount' => 3000],
            ['receiptable' => 'Yes', 'expense_amount' => 250.50],
            ['receiptable' => 'No', 'expense_amount' => 500],
        ]);

        $view = $this->expenseSummary($job);
        $html = $view->render();

        $this->assertSame(2, $view->getData()['receiptableCount']);
        $this->assertSame(1, $view->getData()['nonReceiptableCount']);

        $this->assertMatchesRegularExpression(
            '#<th>Type</th>\s*<th>Quantity</th>\s*<th>Amount</th>#',
            $html
        );
        $this->assertMatchesRegularExpression(
            '#<td>Receiptable</td>\s*<td class="c">2</td>\s*<td class="r">3,250.50</td>#',
            $html
        );
        $this->assertMatchesRegularExpression(
            '#<td>Non-Receiptable</td>\s*<td class="c">1</td>\s*<td class="r">500.00</td>#',
            $html
        );
        $this->assertMatchesRegularExpression(
            '#<td>Total</td>\s*<td class="c">3</td>\s*<td class="r">3,750.50</td>#',
            $html
        );

        $this->assertSame(1, substr_count($html, '<td>Total</td>'));
        $this->assertSame(1, substr_count($html, '3,750.50'));
        $this->assertStringNotContainsString('Total Cost Amount', $html);
        $this->assertStringNotContainsString('<tfoot>', $html);
    }

    #[Test]
    public function print_preview_has_print_button_and_does_not_auto_print(): void
    {
        $html = $this->expenseSummary($this->createJob('CF_IMCTG-2026-000001'))->render();

        $this->assertStringContainsString('Checked By', $html);
        $this->assertStringContainsString('Authorized By', $html);
        $this->assertStringContainsString('window.print()', $html);
        $this->assertStringNotContainsString('window.onload', $html);
    }

    #[Test]
    public function only_the_expenses_of_the_job_are_listed(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-000010');
        $other = $this->createJob('CF_IMCTG-2026-000011');

        $this->createExpense($job, 'EXP000001', [['receiptable' => 'Yes', 'expense_amount' => 100]]);
        $this->createExpense($other, 'EXP000002', [['receiptable' => 'Yes', 'expense_amount' => 900]]);

        $this->createExpense($job, 'EXP000003', [['receiptable' => 'No', 'expense_amount' => 20]]);

        $view = $this->expenseSummary($job);

        $this->assertCount(2, $view->getData()['rows']);
        $this->assertSame(120.0, (float) $view->getData()['totalAmount']);
        $this->assertSame(100.0, (float) $view->getData()['receiptableAmount']);
        $this->assertSame(20.0, (float) $view->getData()['nonReceiptableAmount']);
    }

    #[Test]
    public function other_branch_expenses_are_left_out(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-000020');

        $this->createExpense($job, 'EXP000001', [['receiptable' => 'Yes', 'expense_amount' => 100]]);
        $this->createExpense($job, 'EXP000002', [['receiptable' => 'Yes', 'expense_amount' => 700]], branchId: 6);

        $view = $this->expenseSummary($job);

        $this->assertCount(1, $view->getData()['rows']);
    }

    #[Test]
    public function job_without_expenses_shows_an_empty_message(): void
    {
        $html = $this->expenseSummary($this->createJob('CF_IMCTG-2026-000030'))->render();

        $this->assertStringContainsString('No expenses recorded against this job.', $html);
        $this->assertStringNotContainsString('<th>Quantity</th>', $html);
    }

    #[Test]
    public function job_of_another_branch_is_not_found(): void
    {
        $job = $this->createJob('CF_IMCTG-2026-000040', branchId: 6);

        $this->expectException(NotFoundHttpException::class);

        $this->expenseSummary($job);
    }

    #[Test]
    public function only_users_with_the_expense_summary_permission_are_authorized(): void
    {
        $user = fn (bool $allowed) => new class($allowed)
        {
            public function __construct(private bool $allowed) {}

            public function hasPermission(string $name): bool
            {
                return $this->allowed && $name === 'cnf.report.job-expense-summary';
            }
        };

        $authorize = function (?object $user): bool {
            $request = ExpenseSummaryJobRequest::create('/', 'GET');
            $request->setUserResolver(fn () => $user);

            return $request->authorize();
        };

        $this->assertTrue($authorize($user(true)));
        $this->assertFalse($authorize($user(false)));
        $this->assertFalse($authorize(null));
    }

    private function assertInfoRow(string $label, string $value, string $html): void
    {
        $this->assertMatchesRegularExpression(
            '#<td class="lbl">'.preg_quote($label, '#').'</td><td class="num">'.preg_quote($value, '#').'</td>#u',
            $html
        );
    }

    private function expenseSummary(ChevronJob $job)
    {
        $request = ExpenseSummaryJobRequest::create('/', 'GET');

        return app(CnfJobController::class)->expenseSummary($request, $job);
    }

    private function createJob(string $jobNo, int $branchId = 5): ChevronJob
    {
        return ChevronJob::create([
            'job_no'               => $jobNo,
            'branch_id'            => $branchId,
            'job_type_id'          => 1,
            'job_date'             => '2026-09-20',
            'party_name'           => 'RADIANT PHARMA LTD',
            'goods_name'           => 'SANDWICH PANEL',
            'pack_quantity'        => 35,
            'pack_unit'            => 'PKGS',
            'hbi_hawb_no'          => 'SITGHBGQ602140',
            'assessable_value'     => 32689941.14,
            'invoice_value_1'      => 80000,
        ]);
    }

    /**
     * @param  list<array{receiptable: string, expense_amount: int|float, note?: string}>  $items
     */
    private function createExpense(ChevronJob $job, string $expenseNo, array $items, int $branchId = 5): ChevronJobExpense
    {
        $expense = ChevronJobExpense::create([
            'expense_no'  => $expenseNo,
            'branch_id'   => $branchId,
            'job_id'      => $job->id,
            'employee_id' => $this->employee->id,
            'date'        => '2026-11-03',
            'status'      => 'Draft',
        ]);

        $head = ChevronExpenseHead::firstOrCreate(['name' => 'Port Handling'], ['type' => 'External', 'is_active' => true]);

        foreach ($items as $item) {
            ChevronJobExpenseItem::create([
                'job_expense_id'  => $expense->id,
                'expense_head_id' => $head->id,
                'receiptable'     => $item['receiptable'],
                'expense_amount'  => $item['expense_amount'],
                'expense_date'    => '2026-11-03',
                'note'            => $item['note'] ?? null,
            ]);
        }

        return $expense;
    }

    private function createSchema(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_job_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        // The main branch may open any job, so the branch check reads the branch.
        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_main')->default(false);
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_type_id')->nullable();
            $table->date('job_date')->nullable();
            $table->string('party_name')->nullable();
            $table->text('party_address')->nullable();
            $table->string('goods_name')->nullable();
            $table->decimal('pack_quantity', 15, 3)->nullable();
            $table->string('pack_unit')->nullable();
            $table->string('no_of_container')->nullable();
            $table->string('hbi_hawb_no')->nullable();
            $table->string('bl_no')->nullable();
            $table->decimal('assessable_value', 15, 2)->nullable();
            $table->string('currency_type')->nullable();
            $table->decimal('currency_rate', 15, 4)->nullable();
            $table->decimal('assessable_value_bdt', 15, 2)->nullable();
            $table->decimal('invoice_value_1', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(true);
            $table->string('type')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('expense_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('be_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('invoice_value_usd', 15, 2)->nullable();
            $table->string('bl_no')->nullable();
            $table->date('date')->nullable();
            $table->decimal('total_expense_amount', 15, 2)->nullable();
            $table->decimal('total_approved_amount', 15, 2)->nullable();
            $table->text('remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->timestamps();
        });

        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable')->default('No');
            $table->decimal('expense_amount', 15, 2)->default(0);
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->date('expense_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }
}

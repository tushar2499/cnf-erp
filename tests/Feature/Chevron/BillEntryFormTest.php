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
use Illuminate\Validation\ValidationException;
use Tests\CreatesFundTables;
use Tests\TestCase;

class BillEntryFormTest extends TestCase
{
    use CreatesFundTables;

    private const BRANCH = 5;

    private const TABLES = [
        'chevron_job_expense_items', 'chevron_job_expenses', 'employees', 'chevron_bill_items', 'chevron_bills',
        'chevron_jobs', 'chevron_expense_heads', 'chevron_expense_categories', 'chevron_customers', 'acc_vouchers',
        'chevron_branches',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();

        $this->createSchema();
        $this->createFundTables();
        session(['active_branch_id' => self::BRANCH]);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_job_expenses_are_grouped_by_head_oldest_expense_first(): void
    {
        $this->expense('EXP000002', '2026-11-15', 'Approved', [[2, 4000, 4000]]);
        $this->expense('EXP000001', '2026-11-12', 'Approved', [
            [1, 5500, 5000, 'Yes', 'Gate 2'],
            [2, 3000, 3000],
        ]);
        $this->expense('EXP000003', '2026-11-18', 'Approved', [[1, 700, 700]], ['job_id' => 11]);
        $this->expense('EXP000004', '2026-11-18', 'Approved', [[1, 900, 900]], ['branch_id' => self::BRANCH + 1]);

        $data = $this->jobExpenses(['job_id' => 10]);

        $this->assertCount(1, $data['expenses']);
        $category = $data['expenses'][0];
        $this->assertSame('Charges', $category['category']);
        $this->assertEquals(1, $category['category_id']);
        $this->assertCount(2, $category['rows']);

        $first = $category['rows'][0];
        $this->assertSame('Wharf rent', $first['head']);
        $this->assertEquals(1, $first['expense_head_id']);
        $this->assertEquals(1, $first['expense_category_id']);
        $this->assertEquals(5900, $first['amount']);
        $this->assertSame(['EXP000001', 'EXP000004'], array_column($first['expenses'], 'expense_no'));
        $this->assertTrue($first['receiptable']);
        $this->assertEquals(5000, $first['receiptable_amount']);
        $this->assertSame(['Gate 2'], $first['notes']);

        $second = $category['rows'][1];
        $this->assertSame('Labour', $second['head']);
        $this->assertEquals(7000, $second['amount']);
        $this->assertSame(['EXP000001', 'EXP000002'], array_column($second['expenses'], 'expense_no'));
        $this->assertFalse($second['receiptable']);
        $this->assertEquals(0, $second['receiptable_amount']);
        $this->assertEquals(12900, $data['total_approved']);
        $this->assertEquals(0, $data['total_unapproved']);
        $this->assertEquals(900, $data['total_other_branch']);
    }

    public function test_job_expenses_of_other_branches_are_named_and_linked_for_viewing(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 100, 100]]);
        $this->expense('EXP000002', '2026-11-13', 'Approved', [[2, 250, 250]], ['branch_id' => self::BRANCH + 1]);
        $this->expense('EXP000003', '2026-11-14', 'Draft', [[3, 40, 0]], ['branch_id' => self::BRANCH + 2]);

        $data = $this->jobExpenses(['job_id' => 10]);
        $references = collect($this->expenseRows($data))->flatMap(fn (array $row) => $row['expenses'])->keyBy('expense_no');

        $this->assertNull($references['EXP000001']['branch']);
        $this->assertNotNull($references['EXP000001']['url']);
        $this->assertSame('Dhaka', $references['EXP000002']['branch']);
        $this->assertNotNull($references['EXP000002']['url']);
        // A branch that is no longer on file is still told apart from the active one.
        $this->assertSame('Branch '.(self::BRANCH + 2), $references['EXP000003']['branch']);
        $this->assertNotNull($references['EXP000003']['url']);
        $this->assertEquals(350, $data['total_approved']);
        $this->assertEquals(250, $data['total_other_branch']);
        $this->assertEquals(40, $data['total_unapproved']);
    }

    public function test_a_posted_job_expense_offers_its_voucher_in_every_branch(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 100, 100]]);
        $this->expense('EXP000002', '2026-11-13', 'Approved', [[2, 200, 200]], ['branch_id' => self::BRANCH + 1]);
        $this->expense('EXP000003', '2026-11-14', 'Approved', [[3, 300, 300]]);
        $ids = ChevronJobExpense::pluck('id', 'expense_no');
        $voucher = fn (string $number, string $expenseNo, string $source, string $status = 'posted') => DB::table('acc_vouchers')
            ->insert(['voucher_no' => $number, 'source_type' => $source, 'source_id' => $ids[$expenseNo], 'status' => $status]);
        $voucher('JV-1', 'EXP000001', ChevronJobExpense::WIP_SOURCE);
        $voucher('JV-2', 'EXP000002', ChevronJobExpense::WIP_SOURCE);
        // A cancelled voucher, and one from the Posting screen, have no popup of their own.
        $voucher('JV-3', 'EXP000003', ChevronJobExpense::WIP_SOURCE, 'cancelled');
        $voucher('JV-4', 'EXP000003', ChevronJobExpense::POSTING_SOURCE);

        $references = fn (array $data) => collect($this->expenseRows($data))->flatMap(fn (array $row) => $row['expenses'])->keyBy('expense_no');
        $allowed = $references($this->jobExpenses(['job_id' => 10]));
        $denied = $references($this->jobExpenses(['job_id' => 10], ['cnf.bill.list']));

        $this->assertSame('JV-1', $allowed['EXP000001']['voucher_no']);
        $this->assertSame(route('chevron.cnf.job-expenses.voucher.view', $ids['EXP000001']), $allowed['EXP000001']['voucher_url']);
        $this->assertSame(route('chevron.cnf.job-expenses.voucher.view', $ids['EXP000002']), $allowed['EXP000002']['voucher_url']);
        $this->assertNull($allowed['EXP000003']['voucher_url']);
        $this->assertNull($denied['EXP000001']['voucher_url']);
    }

    public function test_the_bill_form_can_open_a_job_expense_voucher(): void
    {
        $html = $this->renderCreate();

        $this->assertStringContainsString('expense-voucher-btn btn-view-voucher', $html);
        $this->assertStringContainsString('Loading voucher…', $html);
    }

    public function test_a_partly_receiptable_row_gives_its_receiptable_part_on_its_own(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[2, 500, 500, 'Yes', 'Crane'], [2, 300, 300, 'No', 'Tips']]);
        $this->expense('EXP000002', '2026-11-13', 'Draft', [[1, 70, 0, 'Yes']]);

        [$mixed, $unapproved] = $this->expenseRows($this->jobExpenses(['job_id' => 10]));

        $this->assertEquals(800, $mixed['amount']);
        $this->assertEquals(500, $mixed['receiptable_amount']);
        $this->assertSame(['Crane', 'Tips'], $mixed['notes']);
        $this->assertSame(['Crane'], $mixed['receiptable_notes']);
        $this->assertTrue($mixed['is_approved']);
        // The form's bulk add leaves this one out, because it is not approved.
        $this->assertFalse($unapproved['is_approved']);
        $this->assertEquals(70, $unapproved['receiptable_amount']);
    }

    public function test_job_expenses_are_grouped_by_category_with_category_name_first(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[3, 900, 900], [1, 5000, 5000]]);
        $this->expense('EXP000002', '2026-11-13', 'Approved', [[2, 4000, 4000]]);

        $data = $this->jobExpenses(['job_id' => 10]);

        $this->assertSame(['Job Charges', 'Charges'], array_column($data['expenses'], 'category'));
        $this->assertSame(['Job Only'], array_column($data['expenses'][0]['rows'], 'head'));
        $this->assertSame(['Wharf rent', 'Labour'], array_column($data['expenses'][1]['rows'], 'head'));
        $this->assertEquals(2, $data['expenses'][0]['category_id']);
        $this->assertEquals(1, $data['expenses'][1]['category_id']);
        $this->assertEquals(9900, $data['total_approved']);
    }

    public function test_an_unapproved_expense_shows_the_claimed_amount_and_stays_out_of_the_total(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 5000, 5000]]);
        $this->expense('EXP000002', '2026-11-13', 'Draft', [[2, 1500, 0]]);
        $this->expense('EXP000003', '2026-11-14', 'Submitted', [[2, 250, 0]]);

        $data = $this->jobExpenses(['job_id' => 10]);
        $rows = $this->expenseRows($data);

        $this->assertSame([true, false], array_column($rows, 'is_approved'));
        $this->assertSame(['Approved', 'Draft / Submitted'], array_column($rows, 'status'));
        $this->assertEquals([5000, 1750], array_column($rows, 'amount'));
        $this->assertSame(['EXP000002', 'EXP000003'], array_column($rows[1]['expenses'], 'expense_no'));
        $this->assertEquals(5000, $data['total_approved']);
        $this->assertEquals(1750, $data['total_unapproved']);
    }

    public function test_job_expense_links_need_the_job_expense_permission(): void
    {
        $this->expense('EXP000001', '2026-11-12', 'Approved', [[1, 100, 100]]);

        $allowed = $this->jobExpenses(['job_id' => 10]);
        $denied = $this->jobExpenses(['job_id' => 10], ['cnf.bill.list']);
        $allowedUrl = $allowed['expenses'][0]['rows'][0]['expenses'][0]['url'];
        $deniedUrl = $denied['expenses'][0]['rows'][0]['expenses'][0]['url'];

        $this->assertSame(
            route('chevron.cnf.job-expenses.show', ChevronJobExpense::value('id')),
            $allowedUrl
        );
        $this->assertNull($deniedUrl);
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
            $this->assertEquals(0, $data['total_other_branch']);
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
        $this->assertStringContainsString('Job expenses by category', $html);
        $this->assertStringContainsString('function expenseCategoryHeading', $html);
        $this->assertStringContainsString('expense-add-btn', $html);
        $this->assertStringContainsString('id="expenseAddMessage"', $html);
        $this->assertStringContainsString('function findBillRowByHead', $html);
        $this->assertStringContainsString('data-add-label', $html);
        $this->assertStringNotContainsString('canAddExpense', $html);
        $this->assertStringContainsString('name="rows[0][amount]"', $html);
        $this->assertStringNotContainsString('rows[0][rate]', $html);
        $this->assertStringNotContainsString('rows[0][qty]', $html);
        // Job and expenses come before the summary, and the summary before the items.
        $this->assertLessThan(strpos($html, 'id="subTotal"'), strpos($html, 'id="expenseList"'));
        $this->assertLessThan(strpos($html, 'id="rowsTable"'), strpos($html, 'id="subTotal"'));
    }

    public function test_the_bill_form_has_the_add_all_receiptable_button_above_the_job_expenses(): void
    {
        $html = $this->renderCreate();

        $this->assertStringContainsString('id="addReceiptable"', $html);
        $this->assertStringContainsString('Add all receiptable', $html);
        $this->assertStringContainsString('function addAllReceiptable', $html);
        $this->assertStringContainsString('function addExpenseToBill', $html);
        $this->assertStringContainsString('id="expenseOtherBranchLine"', $html);
        $this->assertLessThan(strpos($html, 'id="expenseList"'), strpos($html, 'id="addReceiptable"'));
    }

    public function test_choosing_a_head_applies_its_default_amount_to_the_whole_row(): void
    {
        // The default is looked up from the row; handing over the select itself finds no amount field.
        $this->assertStringContainsString("applyHeadAmount(\$(this).closest('tr'));", $this->renderCreate());
    }

    public function test_the_job_card_does_not_repeat_the_job_information_the_print_header_block_shows(): void
    {
        $html = $this->renderCreate();

        // The short list of six items is gone: the print header block shows those values, labelled as the print labels them.
        foreach (['id="jobInfo"', 'id="jobInfoNote"', 'data-info=', 'renderJobInfo', '<dt>Job No</dt>', '<dt>Party Name</dt>', '<dt>Goods Description</dt>'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        $this->assertStringContainsString('id="headerCheck"', $html);
    }

    public function test_the_print_header_block_is_titled_with_the_job_number(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000003', 'branch_id' => self::BRANCH, 'job_id' => 10]);

        $create = $this->renderCreate();
        $edit = $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill));

        $this->assertStringContainsString('<span id="headerTitle"></span>', $create);
        $this->assertStringContainsString('<span id="headerTitle">JOB-10</span>', $edit);
        $this->assertStringNotContainsString('Print Header Details', $edit);
        // The block is named for a screen reader, with the job number after the name
        $this->assertStringContainsString('<span class="visually-hidden">Print header details of job </span>', $edit);
        // The script keeps the title in step with the chosen job
        $this->assertStringContainsString("\$('#headerTitle').text(fieldValue('jobNo'))", $edit);
        $this->assertStringContainsString("\$('#headerTitle').text(data.job.job_no)", $edit);
    }

    public function test_the_bill_form_sends_no_value_of_the_job(): void
    {
        $html = $this->renderCreate();

        foreach (array_keys(ChevronBill::FROM_JOB) as $name) {
            $this->assertStringNotContainsString('name="'.$name.'"', $html);
        }

        // For the script only: the two values the commission is worked out from
        $this->assertStringContainsString('<input type="hidden" id="assessableValue"', $html);
        $this->assertStringContainsString('<input type="hidden" id="invoiceValueBdt"', $html);
        // The job's own assessable value is already BDT; the double-converted column is never read.
        $this->assertStringNotContainsString('assessable_value_bdt', $html);
    }

    public function test_the_bill_form_shows_no_shipment_details(): void
    {
        $html = $this->renderCreate();
        $hiddenLabels = [
            'Mate Code', 'P.O. No', 'Quantity', 'Gross Weight', 'L.C. No / LCA', 'B/E No / Date', 'Invoice No / HBL',
            'Invoice Date', 'Currency Rate', 'Invoice Value (BDT)', 'B/L No / MBL', 'B/L Date', 'Delivery Date',
        ];

        foreach ($hiddenLabels as $label) {
            $this->assertStringNotContainsString('<dt>'.$label.'</dt>', $html);
        }
    }

    public function test_the_bill_form_has_all_heads_and_categories_for_job_expense_additions(): void
    {
        $data = app(BillController::class)->create(CreateBillRequest::create('/', 'GET'))->getData();

        $this->assertContains('Job Charges', array_column($data['allExpenseCategoriesJson'], 'name'));
        $this->assertContains('Job Only', array_column($data['allExpenseHeadsJson'], 'name'));
        $this->assertNotContains('Job Only', array_column($data['expenseHeadsJson'], 'name'));
    }

    public function test_typed_rows_come_back_after_a_failed_save(): void
    {
        request()->setLaravelSession(app('session.store'));
        app('session.store')->flashInput([
            'job_id' => 10,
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
        ChevronJob::findOrFail(10)->update(['assessable_value' => 1279398.12, 'invoice_value_2' => 1254189.55]);
        $bill = ChevronBill::create(['bill_no' => 'BIL000001', 'branch_id' => self::BRANCH, 'job_id' => 10]);
        $bill->items()->create(['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => 100, 'rate' => 10, 'qty' => 10]);

        $view = app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill);

        $this->assertSame(
            ['expense_category_id', 'expense_head_id', 'amount', 'apply_vat', 'receiptable', 'note'],
            array_keys($view->getData()['existingRows'][0])
        );

        $html = $this->render($view);

        $this->assertStringContainsString('id="assessableValue" value="1279398.12"', $html);
        $this->assertStringContainsString('id="invoiceValueBdt" value="1254189.55"', $html);
        // The job is shown with its number and party; the bill form sends neither.
        $this->assertStringContainsString('JOB-10 — ABC Traders', $html);
        $this->assertStringContainsString('type="hidden" id="jobNo" value="JOB-10"', $html);

        foreach (['job_no', 'party_name', 'party_address'] as $removed) {
            $this->assertStringNotContainsString('name="'.$removed.'"', $html);
        }
    }

    public function test_the_create_and_edit_forms_show_the_bill_rules_card_between_the_job_and_its_expenses(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000002', 'branch_id' => self::BRANCH, 'job_id' => 10]);

        $pages = [
            'create' => $this->renderCreate(),
            'edit'   => $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill)),
        ];

        foreach ($pages as $name => $html) {
            $job = strpos($html, 'id="jobPanelTitle"');
            $rules = strpos($html, 'id="rulesPanelTitle"');
            $expenses = strpos($html, 'id="expensePanelTitle"');

            $this->assertNotFalse($rules, "The {$name} page has no bill rules card.");
            $this->assertTrue($job < $rules && $rules < $expenses, "The {$name} page shows the rules card out of place.");
            $this->assertStringContainsString('class="section-card rules-card d-none" id="rulesCard"', $html, "The {$name} page must hide the card until the customer has rules.");
            $this->assertStringContainsString('id="rulesList"', $html);
            $this->assertMatchesRegularExpression('/<button type="button" class="rules-header rules-toggle" id="rulesToggle" aria-expanded="false" aria-controls="rulesBody">/', $html, "The {$name} page must start with the rules card closed.");
            $this->assertMatchesRegularExpression('/<div class="rules-body" id="rulesBody" hidden>/', $html, "The {$name} page must hide the rules body until it is opened.");
            $this->assertStringContainsString('var billRulesUrl = "'.str_replace('/', '\/', route('chevron.cnf.bills.customer-rules')).'";', $html);
            $this->assertStringNotContainsString('A guide only.', $html, 'The card shows the rules and nothing else.');
        }
    }

    public function test_saving_adds_up_the_amounts_and_ignores_rate_and_quantity(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $this->payload([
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

    // ── VAT (context/plans/079) ──

    public function test_vat_is_worked_out_from_the_ticked_rows_only(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', ['commission_on' => 'FIXED', 'commission_amount' => 200,
            'vat_rate'                                                                           => '15', 'vat_amount' => 999999] + $this->payload([
                ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 1000, 'apply_vat' => '1'],
                ['expense_category_id' => 1, 'amount' => 500, 'note' => 'no VAT'],
                ['expense_category_id' => 1, 'amount' => -100, 'apply_vat' => '1', 'note' => 'a deduction never has VAT'],
            ])));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(1400, $bill->sub_total);
        $this->assertEquals(15, $bill->vat_rate);
        $this->assertEquals(150, $bill->vat_amount); // 15% of 1000, nothing on the commission 200
        $this->assertEquals(1750, $bill->total_payable);
        $this->assertEquals(1750, $bill->due_amount);
        $this->assertSame([true, false, false], $bill->items()->orderBy('id')->get()->pluck('apply_vat')->all());
    }

    public function test_the_commission_has_no_vat_and_vat_rounds_half_up(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', ['commission_on' => 'FIXED', 'commission_amount' => 200,
            'vat_rate'                                                                           => '15'] + $this->payload([['expense_category_id' => 1, 'amount' => 33.37, 'apply_vat' => '1']])));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(5.01, $bill->vat_amount);
        $this->assertEquals(238.38, $bill->total_payable);
    }

    public function test_a_bill_without_vat_keeps_its_totals(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $this->payload([['expense_category_id' => 1, 'amount' => 250]])));

        $bill = ChevronBill::firstOrFail();
        $this->assertNull($bill->vat_rate);
        $this->assertEquals(0, $bill->vat_amount);
        $this->assertEquals(250, $bill->total_payable);
    }

    public function test_a_vat_tick_needs_a_percentage_from_0_to_100(): void
    {
        $row = ['expense_category_id' => 1, 'amount' => 100];

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            $errors = fn (array $extra, array $rows) => $this->validationErrors($class, $extra + ['bill_type' => 'C&F'] + $this->payload($rows));

            $this->assertSame(['vat_rate' => ['Enter the VAT %, or untick VAT.']], $errors([], [$row + ['apply_vat' => '1']]));
            $this->assertSame(['vat_rate'], array_keys($errors(['vat_rate' => '101'], [$row + ['apply_vat' => '1']])));
            $this->assertSame(['vat_rate'], array_keys($errors(['vat_rate' => '-1'], [$row])));
            $this->assertSame([], $errors(['vat_rate' => '15'], [$row + ['apply_vat' => '1']]));
            $this->assertSame([], $errors([], [$row]));
        }
    }

    public function test_the_edit_form_keeps_the_vat_ticks(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000003', 'branch_id' => self::BRANCH, 'job_id' => 10,
            'vat_rate'                         => 7.5, 'vat_amount' => 7.5]);
        $bill->items()->create(['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => 100, 'apply_vat' => true]);

        $view = app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill);
        $this->assertTrue($view->getData()['existingRows'][0]['apply_vat']);

        $html = $this->render($view);
        $this->assertStringContainsString('name="rows[0][apply_vat]"', $html);
        $this->assertStringContainsString('"apply_vat":true', $html);
        $this->assertMatchesRegularExpression('/name="vat_rate" id="vatRate"[^>]*value="7.5/s', $html);
        $this->assertStringNotContainsString('commissionVat', $html);
    }

    public function test_the_bill_form_offers_every_commission_mode_and_tells_the_script_which_ones_are_typed(): void
    {
        $html = $this->renderCreate();

        foreach (['ASSESSABLE', 'INVOICE VALUE', 'MINIMUM', 'MAXIMUM', 'FIXED', 'SLAB'] as $mode) {
            $this->assertMatchesRegularExpression('/<option value="'.$mode.'"/', $html, "{$mode} is not in the Commission On list.");
        }

        $this->assertStringContainsString('var typedCommissionModes = ["MINIMUM","MAXIMUM","FIXED","SLAB"];', $html);
        $this->assertStringNotContainsString("['MINIMUM', 'MAXIMUM']", $html);
    }

    public function test_a_typed_amount_commission_is_saved_as_typed_and_not_worked_out_from_the_rate(): void
    {
        foreach (['MINIMUM', 'MAXIMUM', 'FIXED', 'SLAB'] as $mode) {
            ChevronBill::query()->delete();

            app(BillController::class)->store(StoreBillRequest::create('/', 'POST', array_merge($this->payload([
                ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 1000],
            ]), ['commission_on' => $mode, 'commission_rate' => 0, 'commission_amount' => 5000, 'assessable_value' => 4000000])));

            $bill = ChevronBill::firstOrFail();
            $this->assertSame($mode, $bill->commission_on);
            $this->assertEquals(5000, $bill->commission_amount, "{$mode} lost its typed amount.");
            $this->assertEquals(6000, $bill->total_payable, "{$mode} is not added to the total.");
        }
    }

    public function test_a_commission_on_value_that_is_not_in_the_list_is_rejected(): void
    {
        $request = StoreBillRequest::create('/', 'POST', array_merge($this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 100],
        ]), ['commission_on' => 'WHATEVER']));
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.create']));

        try {
            $request->validateResolved();
            $this->fail('An unknown commission mode was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('commission_on', $exception->errors());
        }
    }

    public function test_the_create_and_edit_forms_have_the_billing_case_the_commission_rule_line_and_the_customer_charges_button(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000003', 'branch_id' => self::BRANCH, 'job_id' => 10, 'billing_case' => 'Machine']);

        $pages = [
            'create' => $this->renderCreate(),
            'edit'   => $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill)),
        ];

        foreach ($pages as $name => $html) {
            $this->assertStringContainsString('name="billing_case" id="billingCase"', $html, "The {$name} page has no billing case field.");
            $this->assertStringContainsString('id="ruleLine" role="status" aria-live="polite"', $html, "The {$name} rule line is not a live region.");
            $this->assertMatchesRegularExpression('/<button type="button" class="btn btn-sm btn-light py-0 px-2 d-none" id="addCustomerCharges">/', $html, "The {$name} page must hide the charges button until the customer has charges.");
            $this->assertStringContainsString('var billingSuggestionUrl = "'.str_replace('/', '\/', route('chevron.cnf.bills.billing-suggestion')).'";', $html);
        }

        // A new bill has no cases until a job is chosen. A saved case stays chosen, and a saved bill is never filled in by itself.
        $this->assertMatchesRegularExpression('/<select name="billing_case" id="billingCase"[^>]*disabled>/', $pages['create']);
        $this->assertStringContainsString('var autoFillRule = true;', $pages['create']);
        $this->assertDoesNotMatchRegularExpression('/<select name="billing_case" id="billingCase"[^>]*disabled>/', $pages['edit']);
        $this->assertMatchesRegularExpression('/<option value="Machine" selected>Machine<\/option>/', $pages['edit']);
        $this->assertStringContainsString('var autoFillRule = false;', $pages['edit']);
    }

    public function test_a_form_sent_back_after_a_failed_save_is_not_filled_in_by_the_rule_again(): void
    {
        request()->setLaravelSession(app('session.store'));
        app('session.store')->flashInput(['job_id' => 10, 'commission_on' => 'INVOICE VALUE', 'billing_case' => 'LCL']);

        $html = $this->renderCreate();

        $this->assertStringContainsString('var autoFillRule = false;', $html);
        $this->assertMatchesRegularExpression('/<option value="LCL" selected>LCL<\/option>/', $html);
    }

    public function test_the_container_charges_box_sits_above_the_bill_items_and_adds_by_its_own_button(): void
    {
        $html = $this->renderCreate();

        foreach (['containerCharges', 'containerJobText', 'containerJobWrap', 'containerJobLink', 'containerRefresh', 'containerNote', 'containerRows', 'containerTotal', 'addContainerCharges'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, "The bill form has no #{$id}.");
        }

        $this->assertLessThan(strpos($html, 'id="rowsTable"'), strpos($html, 'id="containerCharges"'));
        // It is on every bill, with Open job and Refresh off until the script has a job for them
        $this->assertStringContainsString('<section class="section-card" id="containerCharges"', $html);
        $this->assertMatchesRegularExpression('/<a class="[^"]*\bdisabled\b[^"]*" id="containerJobLink"/', $html);
        $this->assertStringContainsString('id="containerRefresh" disabled>', $html);

        // One line says why the box has nothing to list
        foreach (['An advance bill has no charges.', 'Select a job to see its container charges.',
            'Could not load the charges. Press Refresh.', 'This customer has no charge per container.'] as $text) {
            $this->assertStringContainsString("'".$text."'", $html);
        }

        $bill = ChevronBill::create(['bill_no' => 'BIL000004', 'branch_id' => self::BRANCH, 'job_id' => 10]);
        $edit = $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill));

        $this->assertStringContainsString('<section class="section-card" id="containerCharges"', $edit);
        $this->assertStringContainsString('id="containerRefresh"', $edit);
        $this->assertStringContainsString("\$('#addContainerCharges').on('click', addCustomerCharges);", $html);
        // The bill type goes with the question, so FCL or LCL is picked for a C&F bill only
        $this->assertStringContainsString("bill_type: \$('#billType').val() || '',", $html);
    }

    public function test_only_the_commission_is_filled_in_by_the_rule_and_a_head_choice_never_takes_the_customers_amount(): void
    {
        $html = $this->renderCreate();

        $head = substr($html, strpos($html, 'function applyHeadAmount'));
        $head = substr($head, 0, strpos($head, '$(function() {'));
        $this->assertStringContainsString('allHeads.find', $head);
        $this->assertStringNotContainsString('suggestion', $head);
        $this->assertStringNotContainsString('customerCharges', $head);

        // The charges are added by the button only, and the rule fills the commission fields only.
        $this->assertStringContainsString("\$('#addCustomerCharges').on('click', addCustomerCharges);", $html);
        $this->assertSame(0, substr_count($html, 'addCustomerCharges();'), 'Something other than the button calls the customer charges.');
        $apply = substr($html, strpos($html, 'function applyRule'));
        $apply = substr($apply, 0, strpos($apply, 'function undoRuleFill'));
        $this->assertStringNotContainsString('.row-amount', $apply);

        // A fixed charge in the rules card has the same "+" as a job expense, so the same click handler adds it to the bill items.
        $charge = substr($html, strpos($html, 'function chargeAddButton'));
        $charge = substr($charge, 0, strpos($charge, 'function renderBillRules'));
        $this->assertStringContainsString("'class': 'btn btn-sm btn-outline-success expense-add-btn'", $charge);
        foreach (['data-category-id', 'data-head-id', 'data-amount', 'data-note', 'data-add-label'] as $attribute) {
            $this->assertStringContainsString("'{$attribute}'", $charge, "The charge button has no {$attribute}.");
        }
        $this->assertStringContainsString("\$(document).on('click', '.expense-add-btn'", $html);
        $this->assertStringNotContainsString('addRow', $apply);
    }

    public function test_the_page_picks_the_only_commission_case_for_a_new_bill_until_the_user_chooses_one(): void
    {
        $create = $this->renderCreate();

        // The page asks the server to pick the case only on a new bill, and only until the user has chosen a case for the job.
        $this->assertStringContainsString('auto_case: autoFillRule && !caseTouched ? 1 : 0', $create);
        $this->assertStringContainsString("if (e.originalEvent) {\n                    caseTouched = true;", str_replace("\r\n", "\n", $create));

        $reset = substr($create, strpos($create, 'function resetCases'));
        $reset = substr($reset, 0, strpos($reset, 'function showChargesMessage'));
        $this->assertStringContainsString('caseTouched = false;', $reset);

        // A customer with a commission rule only for other cases gets a line that names them, and a value outside every band is named.
        $this->assertStringContainsString("' + (\$('#billingCase').val() || 'General') + '. Choose a billing case: ' + otherCases.join(', ')", $create);
        $this->assertStringContainsString("No band of the rule covers ' + money(rule.base_value)", $create);
    }

    public function test_the_billing_case_is_saved_trimmed_and_never_changes_the_typed_commission(): void
    {
        ChevronJob::findOrFail(10)->update(['invoice_value_2' => 100000]);
        $payload = array_merge($this->payload([['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 1000]]), [
            'commission_on' => 'INVOICE VALUE', 'commission_rate' => 2,
        ]);

        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $payload + ['billing_case' => '  Machine ']));
        $bill = ChevronBill::firstOrFail();
        $this->assertSame('Machine', $bill->billing_case);
        $this->assertEquals(2000, $bill->commission_amount, 'The case is a label. The rate on the form is what is saved.');

        ChevronBill::query()->delete();
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $payload + ['billing_case' => '  ']));
        $this->assertNull(ChevronBill::firstOrFail()->billing_case);

        ChevronBill::query()->delete();
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $payload));
        $this->assertNull(ChevronBill::firstOrFail()->billing_case);
    }

    public function test_the_billing_case_is_changed_on_update_and_may_be_cleared(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000004', 'branch_id' => self::BRANCH, 'job_id' => 10, 'billing_case' => 'Machine']);
        $payload = $this->payload([['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 500]]);

        app(BillController::class)->update(UpdateBillRequest::create('/', 'PUT', $payload + ['billing_case' => 'Raw']), $bill);
        $this->assertSame('Raw', $bill->fresh()->billing_case);

        app(BillController::class)->update(UpdateBillRequest::create('/', 'PUT', $payload + ['billing_case' => '']), $bill);
        $this->assertNull($bill->fresh()->billing_case);
    }

    public function test_a_billing_case_longer_than_a_rule_case_is_rejected(): void
    {
        $payload = $this->payload([['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 100]]);

        $this->assertSame([], array_keys($this->validationErrors(StoreBillRequest::class, $payload + ['billing_case' => str_repeat('a', 100)])));
        $this->assertArrayHasKey('billing_case', $this->validationErrors(StoreBillRequest::class, $payload + ['billing_case' => str_repeat('a', 101)]));
    }

    public function test_bill_rows_reject_a_duplicate_expense_head(): void
    {
        $payload = $this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 100],
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 200],
        ]);

        $request = StoreBillRequest::create('/', 'POST', $payload);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.create']));

        try {
            $request->validateResolved();
            $this->fail('Duplicate expense head was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.1.expense_head_id', $exception->errors());
        }
    }

    public function test_bill_update_rejects_a_duplicate_expense_head(): void
    {
        $payload = $this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 100],
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 200],
        ]);

        $request = UpdateBillRequest::create('/', 'PUT', $payload);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.edit']));

        try {
            $request->validateResolved();
            $this->fail('Duplicate expense head was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.1.expense_head_id', $exception->errors());
        }
    }

    public function test_a_bill_needs_a_bill_item_or_a_sub_total(): void
    {
        $blank = ['expense_category_id' => null, 'expense_head_id' => null, 'amount' => '0', 'note' => null];
        $withoutRows = $this->payload([]);
        unset($withoutRows['rows']);
        $payloads = [
            'no rows sent'            => $withoutRows,
            'an empty list'           => $this->payload([]),
            'only blank rows'         => $this->payload([$blank, ['amount' => '0.00', 'note' => ''] + $blank]),
            'a sub total of zero'     => ['sub_total' => '0'] + $this->payload([]),
            'an empty sub total'      => ['sub_total' => ''] + $this->payload([]),
            'blank rows and a zero'   => ['sub_total' => '0.00'] + $this->payload([$blank]),
        ];

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            foreach ($payloads as $case => $payload) {
                $errors = $this->validationErrors($class, $payload);

                $this->assertSame(['sub_total' => ['Add a bill item or enter the sub total.']], $errors, $case);
            }
        }
    }

    public function test_only_a_bill_already_saved_at_zero_can_be_saved_without_an_amount(): void
    {
        $zero = ChevronBill::create(['bill_no' => 'ZERO', 'branch_id' => self::BRANCH, 'sub_total' => 0]);
        $paid = ChevronBill::create(['bill_no' => 'PAID', 'branch_id' => self::BRANCH, 'sub_total' => 500]);

        $errors = function (ChevronBill $bill): array {
            $request = UpdateBillRequest::create('/', 'PUT', ['sub_total' => '0.00'] + $this->payload([]));
            $request->setContainer(app());
            $request->setRedirector(app('redirect'));
            $request->setUserResolver(fn () => $this->userWith(['cnf.bill.edit']));
            $request->setRouteResolver(fn () => new class($bill)
            {
                public function __construct(private ChevronBill $bill) {}

                public function parameter(string $name, mixed $default = null): mixed
                {
                    return $name === 'bill' ? $this->bill : $default;
                }
            });

            try {
                $request->validateResolved();
            } catch (ValidationException $exception) {
                return array_keys($exception->errors());
            }

            return [];
        };

        $this->assertSame([], $errors($zero));
        $this->assertSame(['sub_total'], $errors($paid));

        $edit = fn (ChevronBill $bill) => $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill));
        $this->assertStringContainsString('var savedAtZero = true;', $edit($zero));
        $this->assertStringContainsString('var savedAtZero = false;', $edit($paid));
        $this->assertStringContainsString('var savedAtZero = false;', $this->renderCreate());
    }

    public function test_a_sub_total_alone_is_a_bill_and_blank_rows_beside_it_are_dropped(): void
    {
        $blank = ['expense_category_id' => null, 'expense_head_id' => null, 'amount' => '0', 'note' => null];

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            foreach ([[], [$blank]] as $rows) {
                $this->assertSame([], $this->validationErrors($class, ['sub_total' => '143456.51'] + $this->payload($rows)));
            }

            $this->assertArrayHasKey('sub_total', $this->validationErrors($class, ['sub_total' => '-5'] + $this->payload([])));
        }
    }

    public function test_a_bill_without_rows_is_saved_by_its_typed_sub_total(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', array_merge($this->payload([]), [
            'sub_total'          => '143456.51', 'commission_on' => 'FIXED', 'commission_amount' => 1000,
            'income_tax_cnf_com' => 100,
        ])));

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(143456.51, $bill->sub_total);
        $this->assertEquals(144456.51, $bill->total_payable);
        $this->assertEquals(144356.51, $bill->net_payable);
        $this->assertEquals(144356.51, $bill->due_amount);
        $this->assertSame(0, $bill->items()->count());
    }

    public function test_a_row_with_a_head_and_no_amount_is_saved_and_stays_after_an_edit(): void
    {
        $rows = [
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 250],
            ['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => null],
        ];

        $payload = ['bill_type' => ChevronBill::TYPE_CNF] + $this->payload($rows);

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            $this->assertSame([], $this->validationErrors($class, $payload));
        }

        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $payload));
        $bill = ChevronBill::firstOrFail();

        app(BillController::class)->update(UpdateBillRequest::create('/', 'PUT', $payload), $bill);

        $bill->refresh();
        $this->assertEquals(250, $bill->sub_total);
        $this->assertEquals([1 => 250, 2 => 0], $bill->items()->pluck('amount', 'expense_head_id')->all());
    }

    public function test_an_edit_can_remove_every_row_and_add_rows_again(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 250],
        ])));
        $bill = ChevronBill::firstOrFail();

        app(BillController::class)->update(
            UpdateBillRequest::create('/', 'PUT', ['sub_total' => '900'] + $this->payload([])),
            $bill
        );

        $bill->refresh();
        $this->assertEquals(900, $bill->sub_total);
        $this->assertEquals(900, $bill->due_amount);
        $this->assertSame(0, $bill->items()->count());

        // With rows the typed sub total is not trusted.
        app(BillController::class)->update(
            UpdateBillRequest::create('/', 'PUT', ['sub_total' => '900'] + $this->payload([
                ['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => 40],
            ])),
            $bill
        );

        $bill->refresh();
        $this->assertEquals(40, $bill->sub_total);
        $this->assertSame(1, $bill->items()->count());
    }

    public function test_the_sub_total_can_be_typed_only_while_the_bill_has_no_row(): void
    {
        $this->assertDoesNotMatchRegularExpression('/id="subTotal"[^>]*readonly/s', $this->renderCreate());

        $bill = ChevronBill::create([
            'bill_no' => 'BIL000001', 'branch_id' => self::BRANCH, 'job_id' => 10, 'sub_total' => 143456.51,
        ]);
        $edit = fn () => $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill->fresh()));

        $html = $edit();
        $this->assertMatchesRegularExpression('/id="subTotal"[^>]*value="143456.51"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/id="subTotal"[^>]*readonly/s', $html);

        $bill->items()->create(['expense_category_id' => 1, 'expense_head_id' => 2, 'amount' => 100]);
        $this->assertMatchesRegularExpression('/id="subTotal"[^>]*readonly/s', $edit());
    }

    public function test_one_row_with_anything_filled_in_is_a_bill_item(): void
    {
        $blank = ['expense_category_id' => null, 'expense_head_id' => null, 'amount' => '0', 'note' => null];

        foreach ([['expense_category_id' => 1], ['expense_head_id' => 1], ['amount' => '5.50'], ['note' => 'Port']] as $value) {
            foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
                $this->assertSame([], $this->validationErrors($class, $this->payload([$value + $blank])), json_encode($value));
            }
        }
    }

    public function test_the_bill_form_starts_empty_and_every_row_can_be_removed(): void
    {
        $html = $this->renderCreate();

        // No blank row is ever made: a line starts from a head, a job expense or a customer charge.
        $this->assertSame(0, substr_count($html, 'addRow();'));
        $this->assertStringNotContainsString('id="addRow"', $html);
        $this->assertStringContainsString('id="rowsEmpty"', $html);
        $this->assertStringContainsString('class="rows-error d-none" id="rowsError" role="alert"', $html);
        $this->assertStringContainsString('if (!hasBillItem() && !hasSubTotalOnly()) {', $html);
    }

    public function test_the_bill_rules_reject_unknown_jobs_and_categories_and_long_notes(): void
    {
        $row = ['expense_category_id' => 1, 'expense_head_id' => 1, 'amount' => 10];

        foreach ([StoreBillRequest::class, UpdateBillRequest::class] as $class) {
            $rules = (new $class)->rules();
            $errors = fn (array $payload) => validator($payload, $rules)->errors()->keys();

            $this->assertSame([], $errors($this->payload([$row])));
            $this->assertSame(['job_id'], $errors(['job_id' => null] + $this->payload([$row])));
            $this->assertSame([], $errors($this->payload([['expense_category_id' => null, 'expense_head_id' => null] + $row])));
            $this->assertSame([], $errors($this->payload([['expense_category_id' => 2, 'expense_head_id' => 3] + $row])));
            $this->assertSame(['job_id'], $errors(['job_id' => 999] + $this->payload([$row])));
            $this->assertSame(['rows.0.expense_category_id'], $errors($this->payload([['expense_category_id' => 999] + $row])));
            $this->assertSame(['rows.0.note'], $errors($this->payload([$row + ['note' => str_repeat('a', 256)]])));
            $this->assertArrayNotHasKey('rows.*.rate', $rules);
            $this->assertArrayNotHasKey('rows.*.qty', $rules);
        }
    }

    public function test_non_bill_heads_and_categories_can_be_saved_to_a_bill(): void
    {
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $this->payload([
            ['expense_category_id' => 2, 'expense_head_id' => 3, 'amount' => 725.50, 'note' => 'job only'],
        ])));

        $item = ChevronBill::firstOrFail()->items()->firstOrFail();

        $this->assertEquals(2, $item->expense_category_id);
        $this->assertEquals(3, $item->expense_head_id);
        $this->assertEquals(725.50, $item->amount);
        $this->assertSame('job only', $item->note);
    }

    // ── Items in blocks by category (context/plans/140) ──

    public function test_the_bill_form_adds_items_in_category_blocks(): void
    {
        $html = $this->renderCreate();

        $this->assertStringContainsString('id="addCategory"', $html);
        $this->assertStringContainsString('id="blockTemplate"', $html);
        $this->assertStringContainsString('name="rows[0][expense_category_id]" class="row-category"', $html);
        // A row's head list is built on search: the template carries no head.
        $this->assertMatchesRegularExpression('/class="form-select form-select-sm head-select"[^>]*>\s*<option value=""><\/option>\s*<\/select>/', $html);
        $this->assertStringContainsString('function headResults', $html);
        // The Move button of a row is a Select2, not a Bootstrap menu.
        $this->assertStringContainsString('<select class="move-row" aria-label="Move to another category">', $html);
        $this->assertStringContainsString("dropdownCssClass: 'move-dropdown'", $html);
        $this->assertStringNotContainsString('move-menu', $html);
    }

    public function test_enter_in_an_item_row_does_not_save_the_bill(): void
    {
        $html = $this->renderCreate();

        $guard = substr($html, strpos($html, "\$('#rowsTable').on('keydown', 'input, select'"));
        $this->assertStringContainsString('e.preventDefault();', substr($guard, 0, 300));
    }

    public function test_a_head_of_another_category_is_saved_under_the_block_it_was_added_to(): void
    {
        // Head 3 belongs to category 2 and is added into the block of category 1.
        app(BillController::class)->store(StoreBillRequest::create('/', 'POST', $this->payload([
            ['expense_category_id' => 1, 'expense_head_id' => 3, 'amount' => 90],
        ])));

        $item = ChevronBill::firstOrFail()->items()->firstOrFail();

        $this->assertEquals(1, $item->expense_category_id);
        $this->assertEquals(3, $item->expense_head_id);
    }

    /**
     * @param  class-string<StoreBillRequest>  $class
     * @param  array<string, mixed>  $payload
     * @return array<string, list<string>>
     */
    public function test_the_job_picker_names_and_finds_the_party_the_bill_will_print(): void
    {
        DB::table('chevron_customers')->insert(['id' => 70, 'name' => 'SMC  ENTERPRISE   LTD.']);
        DB::table('chevron_jobs')->insert([
            ['id' => 70, 'job_no' => 'JOB-70', 'party_name' => 'Old Importer Name', 'customer_id' => 70, 'branch_id' => self::BRANCH],
            ['id' => 71, 'job_no' => 'JOB-71', 'party_name' => 'Walk In Traders', 'customer_id' => null, 'branch_id' => self::BRANCH],
        ]);
        $found = fn (string $q): array => array_column(
            app(BillController::class)->searchJobs(IndexBillRequest::create('/', 'GET', ['q' => $q]))->getData(true),
            'text',
        );

        $this->assertSame(['JOB-70 — SMC  ENTERPRISE   LTD.'], $found('SMC ENTERPRISE'));
        $this->assertSame(['JOB-70 — SMC  ENTERPRISE   LTD.'], $found('Old Importer'));
        $this->assertSame(['JOB-71 — Walk In Traders'], $found('Walk In'));
    }

    private function validationErrors(string $class, array $payload): array
    {
        $request = $class::create('/', 'POST', $payload);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.create', 'cnf.bill.edit']));

        try {
            $request->validateResolved();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function expenseRows(array $data): array
    {
        $rows = [];

        foreach ($data['expenses'] as $category) {
            foreach ($category['rows'] as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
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

        return app(BillController::class)->jobExpenses($request)->getData(true);
    }

    private function renderCreate(): string
    {
        return $this->render(app(BillController::class)->create(CreateBillRequest::create('/', 'GET')));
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
            'bill_date' => '2026-11-26', 'job_id' => 10, 'commission_on' => 'ASSESSABLE',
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
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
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
            $table->unsignedBigInteger('branch_id')->nullable();
            // Read by the job picker.
            foreach ([
                'goods_name', 'mate_code', 'po_no', 'pack_quantity', 'pack_unit', 'gross_weight', 'gross_weight_unit',
                'lc_no', 'lca_no', 'be_no', 'be_date', 'hbi_hawb_no', 'invoice_no', 'invoice_date', 'mbl_mawb_no',
                'bl_no', 'bl_date', 'invoice_value_1', 'invoice_value_2', 'delivery_date',
            ] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->id();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->unsignedBigInteger('serial_branch_id')->nullable();
            $table->unsignedInteger('bill_year')->nullable();
            $table->string('bill_suffix', 8)->default('');
            $table->string('statement_bill_no')->nullable();

            foreach ([
                'bill_no', 'bill_type', 'bill_date', 'quantity_remark', 'opc_iv_bc_ic', 'hs_code', 'remarks',
                'commission_on', 'billing_case', 'status', 'sub_total', 'commission_rate', 'commission_amount',
                'total_payable', 'less_customs_duty_tax', 'income_tax_cnf_com', 'net_payable', 'advance_amount',
                'due_amount', 'received_amount',
            ] as $column) {
                $table->text($column)->nullable();
            }

            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->boolean('apply_vat')->default(false);
            $table->string('receiptable', 3)->nullable();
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

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('name');
            $table->boolean('is_main')->default(false);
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
        DB::table('chevron_branches')->insert([
            ['id' => self::BRANCH, 'name' => 'Chattogram'],
            ['id' => self::BRANCH + 1, 'name' => 'Dhaka'],
        ]);
        DB::table('chevron_expense_categories')->insert(['id' => 1, 'name' => 'Charges']);
        DB::table('chevron_expense_categories')->insert(['id' => 2, 'name' => 'Job Charges', 'is_active' => false, 'is_bill' => false]);
        DB::table('chevron_expense_heads')->insert([
            ['id' => 1, 'name' => 'Wharf rent', 'expense_category_id' => 1],
            ['id' => 2, 'name' => 'Labour', 'expense_category_id' => 1],
        ]);
        DB::table('chevron_expense_heads')->insert(['id' => 3, 'name' => 'Job Only', 'expense_category_id' => 2, 'is_active' => false, 'is_bill' => false]);
        ChevronJob::forceCreate(['id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'ABC Traders', 'branch_id' => self::BRANCH]);
    }
}

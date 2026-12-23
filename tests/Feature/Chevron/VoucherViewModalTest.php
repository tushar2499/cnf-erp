<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Controllers\Chevron\BillVoucherController;
use App\Http\Controllers\Chevron\JobExpenseController;
use App\Http\Controllers\Chevron\JobExpenseVoucherController;
use App\Http\Controllers\Chevron\MoneyReceiptController;
use App\Http\Controllers\Chevron\MoneyReceiptVoucherController;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Http\Requests\Chevron\Bill\ViewBillVoucherRequest;
use App\Http\Requests\Chevron\JobExpense\IndexJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\ViewJobExpenseVoucherRequest;
use App\Http\Requests\Chevron\MoneyReceipt\IndexMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\ViewMoneyReceiptVoucherRequest;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyReceiptAllocation;
use App\Models\User;
use App\Services\Accounting\BillVoucherService;
use App\Services\Accounting\JobExpenseVoucherService;
use App\Services\Accounting\MoneyReceiptVoucherService;
use App\Services\Accounting\VoucherViewService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class VoucherViewModalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createAccountingSchema();
        $this->createDocumentSchema();
        session(['active_branch_id' => 5]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('chevron_money_receipt_allocations');
        Schema::dropIfExists('chevron_money_receipts');
        Schema::dropIfExists('chevron_job_expenses');
        Schema::dropIfExists('chevron_bills');
        Schema::dropIfExists('chevron_jobs');
        Schema::dropIfExists('chevron_branches');
        Schema::dropIfExists('acc_voucher_lines');
        Schema::dropIfExists('acc_vouchers');
        Schema::dropIfExists('acc_accounts');

        parent::tearDown();
    }

    public function test_bill_voucher_view_returns_modal_data_without_admin_voucher_permission(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-1']);
        $bill = ChevronBill::create(['branch_id' => 5, 'bill_no' => 'BIL-1', 'job_id' => $job->id]);
        $voucher = $this->postedVoucher(ChevronBill::ACCOUNTING_SOURCE, (int) $bill->id);
        $request = ViewBillVoucherRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.list']));

        $response = (new BillVoucherController(app(BillVoucherService::class)))
            ->view($request, $bill->fresh(), app(VoucherViewService::class));

        $data = $this->payload($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Voucher JV-TEST-1', $data['title']);
        $this->assertSame('Bill', $data['source_label']);
        $this->assertSame('BIL-1', $data['document_no']);
        $this->assertSame('JOB-1', $data['job_no']);
        $this->assertSame('0102 – Current Assets', $data['lines'][0]['parent']);
        $this->assertSame('Cash', $data['lines'][0]['account']);
        $this->assertEquals(500, $data['lines'][0]['debit']);
        $this->assertEquals(500, $data['total_debit']);
    }

    public function test_money_receipt_voucher_view_returns_modal_data_without_admin_voucher_permission(): void
    {
        $receipt = ChevronMoneyReceipt::create(['branch_id' => 5, 'receipt_no' => 'MR-1']);
        $job = ChevronJob::create(['job_no' => 'JOB-MR']);
        ChevronMoneyReceiptAllocation::create([
            'receipt_id' => $receipt->id,
            'job_id'     => $job->id,
            'amount'     => 100,
        ]);
        $voucher = $this->postedVoucher(ChevronMoneyReceipt::ACCOUNTING_SOURCE, (int) $receipt->id);
        $request = ViewMoneyReceiptVoucherRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith(['cnf.money-receipt.list']));

        $response = (new MoneyReceiptVoucherController(app(MoneyReceiptVoucherService::class)))
            ->view($request, $receipt->fresh(), app(VoucherViewService::class));

        $data = $this->payload($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Money Receipt', $data['source_label']);
        $this->assertSame('MR-1', $data['document_no']);
        $this->assertSame('JOB-MR', $data['job_no']);
        $this->assertSame('JV-TEST-1', $data['voucher_no']);
    }

    public function test_job_expense_voucher_view_returns_modal_data_without_admin_voucher_permission(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-EXP']);
        $expense = ChevronJobExpense::create([
            'branch_id'  => 5,
            'expense_no' => 'EXP-1',
            'job_id'     => $job->id,
            'status'     => ChevronJobExpense::STATUS_APPROVED,
        ]);
        $voucher = $this->postedVoucher(ChevronJobExpense::WIP_SOURCE, (int) $expense->id);
        $request = ViewJobExpenseVoucherRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith(['cnf.job-expense.list']));

        $response = (new JobExpenseVoucherController(app(JobExpenseVoucherService::class)))
            ->view($request, $expense->fresh(), app(VoucherViewService::class));

        $data = $this->payload($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Job Expense', $data['source_label']);
        $this->assertSame('EXP-1', $data['document_no']);
        $this->assertSame('JOB-EXP', $data['job_no']);
        $this->assertSame('JV-TEST-1', $data['voucher_no']);
    }

    public function test_voucher_view_requests_require_only_their_list_permission(): void
    {
        $user = $this->userWith([
            'cnf.bill.list',
            'cnf.money-receipt.list',
            'cnf.job-expense.list',
        ]);

        foreach ([ViewBillVoucherRequest::class, ViewMoneyReceiptVoucherRequest::class, ViewJobExpenseVoucherRequest::class] as $requestClass) {
            $request = $requestClass::create('/', 'GET');
            $request->setUserResolver(fn () => $user);
            $this->assertTrue($request->authorize());
        }

        $this->assertFalse($user->hasPermission('admin.accounting.voucher.view'));

        foreach ([ViewBillVoucherRequest::class, ViewMoneyReceiptVoucherRequest::class, ViewJobExpenseVoucherRequest::class] as $requestClass) {
            $request = $requestClass::create('/', 'GET');
            $request->setUserResolver(fn () => $this->userWith([]));
            $this->assertFalse($request->authorize());
        }
    }

    public function test_voucher_view_is_scoped_to_the_active_branch(): void
    {
        $bill = ChevronBill::create(['branch_id' => 6, 'bill_no' => 'BIL-2']);
        $request = ViewBillVoucherRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.list']));

        $this->expectException(NotFoundHttpException::class);

        (new BillVoucherController(app(BillVoucherService::class)))
            ->view($request, $bill, app(VoucherViewService::class));
    }

    public function test_list_voucher_cells_open_the_modal_and_avoid_admin_links(): void
    {
        $voucher = $this->postedVoucher(ChevronJobExpense::WIP_SOURCE, 10);

        $bill = (new ChevronBill)->forceFill(['id' => 10, 'bill_no' => 'BIL-1']);
        $bill->setRelation('postedVoucher', $voucher);
        $billCell = $this->voucherCell(app(BillController::class), $bill);

        $receipt = (new ChevronMoneyReceipt)->forceFill(['id' => 20, 'receipt_no' => 'MR-1']);
        $receipt->setRelation('postedVoucher', $voucher);
        $receiptCell = $this->voucherCell(app(MoneyReceiptController::class), $receipt);

        $expense = (new ChevronJobExpense)->forceFill(['id' => 30, 'expense_no' => 'EXP-1']);
        $expense->setRelation('postedVouchers', new EloquentCollection([$voucher]));
        $expenseCell = $this->voucherCell(app(JobExpenseController::class), $expense);

        foreach ([$billCell, $receiptCell, $expenseCell] as $cell) {
            $this->assertStringContainsString('btn-view-voucher', $cell);
            $this->assertStringContainsString('aria-label="View voucher JV-TEST-1"', $cell);
            $this->assertStringNotContainsString('admin.accounting.vouchers.show', $cell);
        }

        $this->assertStringContainsString(route('chevron.cnf.bills.voucher.view', 10), $billCell);
        $this->assertStringContainsString(route('chevron.cnf.money-receipts.voucher.view', 20), $receiptCell);
        $this->assertStringContainsString(route('chevron.cnf.job-expenses.voucher.view', 30), $expenseCell);
    }

    public function test_all_three_lists_load_the_shared_voucher_view_script(): void
    {
        auth()->setUser(new User);

        $views = [
            app(BillController::class)->index(IndexBillRequest::create('/', 'GET'))->render(),
            app(MoneyReceiptController::class)->index(IndexMoneyReceiptRequest::create('/', 'GET'))->render(),
            app(JobExpenseController::class)->index(IndexJobExpenseRequest::create('/', 'GET'))->render(),
        ];

        foreach ($views as $html) {
            $this->assertStringContainsString('.btn-view-voucher', $html);
            $this->assertStringContainsString('Loading voucher…', $html);
        }
    }

    private function postedVoucher(string $sourceType, int $sourceId): AccVoucher
    {
        $parent = AccAccount::create([
            'code'     => '0102',
            'name'     => 'Current Assets',
            'level'    => 2,
            'type'     => 'asset',
            'nature'   => 'dr',
            'is_group' => true,
        ]);
        $account = AccAccount::create([
            'parent_id' => $parent->id,
            'code'      => '010201',
            'name'      => 'Cash',
            'level'     => 3,
            'type'      => 'asset',
            'nature'    => 'dr',
            'is_group'  => false,
        ]);

        $voucher = AccVoucher::create([
            'voucher_no'     => 'JV-TEST-1',
            'voucher_type'   => 'journal',
            'voucher_date'   => '2026-11-26',
            'narration'      => 'Voucher for modal test',
            'source_type'    => $sourceType,
            'source_id'      => $sourceId,
            'source_doc_no'  => 'DOC-1',
            'is_auto'        => true,
            'status'         => 'posted',
            'total_amount'   => 500,
        ]);
        AccVoucherLine::create([
            'voucher_id' => $voucher->id,
            'account_id' => $account->id,
            'debit'      => 500,
            'credit'     => 0,
            'sort_order' => 1,
        ]);

        return $voucher;
    }

    private function payload(JsonResponse $response): array
    {
        return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function userWith(array $permissions): User
    {
        return new class($permissions) extends User
        {
            private array $allowed;

            public function __construct(array $allowed = [])
            {
                parent::__construct(['is_super' => false]);

                $this->allowed = $allowed;
            }

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->allowed, true);
            }
        };
    }

    private function voucherCell(object $controller, object $document): string
    {
        $method = new ReflectionMethod($controller, 'voucherCell');
        $method->setAccessible(true);

        return (string) $method->invoke($controller, $document);
    }

    private function createAccountingSchema(): void
    {
        Schema::create('acc_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable();
            $table->string('code');
            $table->string('name');
            $table->unsignedTinyInteger('level')->default(4);
            $table->string('type')->default('asset');
            $table->string('nature')->default('dr');
            $table->boolean('is_group')->default(false);
            $table->boolean('is_cash_bank')->default(false);
            $table->string('party_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('voucher_no')->nullable();
            $table->string('voucher_type')->nullable();
            $table->date('voucher_date')->nullable();
            $table->text('narration')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_ref')->nullable();
            $table->string('source_doc_no')->nullable();
            $table->timestamp('source_updated_at')->nullable();
            $table->boolean('is_auto')->default(false);
            $table->string('status')->default('posted');
            $table->decimal('total_amount', 14, 2)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('acc_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('voucher_id');
            $table->unsignedBigInteger('account_id');
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('party_type')->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name')->nullable();
            $table->text('narration')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    private function createDocumentSchema(): void
    {
        // Read by the lists and the voucher views: only the main branch sees other branches' records.
        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_main')->default(false);
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('bill_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('receipt_no');
            $table->string('receipt_type')->nullable();
            $table->date('receipt_date')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_24_000001_add_collection_columns_to_chevron_money_receipts_and_bills.php'))->up();

        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('expense_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
    }
}

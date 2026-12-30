<?php

use App\Http\Controllers\Chevron\AccountController;
use App\Http\Controllers\Chevron\AdvanceBalanceController;
use App\Http\Controllers\Chevron\BillController;
use App\Http\Controllers\Chevron\BillFormatGuideController;
use App\Http\Controllers\Chevron\BillVoucherController;
use App\Http\Controllers\Chevron\BranchController;
use App\Http\Controllers\Chevron\BranchSelectController;
use App\Http\Controllers\Chevron\CargoTypeController;
use App\Http\Controllers\Chevron\CnfJobController;
use App\Http\Controllers\Chevron\CustomerController;
use App\Http\Controllers\Chevron\DashboardController;
use App\Http\Controllers\Chevron\ExpenseCategoryController;
use App\Http\Controllers\Chevron\ExpenseHeadController;
use App\Http\Controllers\Chevron\ItemController;
use App\Http\Controllers\Chevron\JobExpenseController;
use App\Http\Controllers\Chevron\JobExpenseVoucherController;
use App\Http\Controllers\Chevron\JobTypeController;
use App\Http\Controllers\Chevron\MoneyReceiptController;
use App\Http\Controllers\Chevron\MoneyReceiptVoucherController;
use App\Http\Controllers\Chevron\MoneyRefundController;
use App\Http\Controllers\Chevron\MoneyRefundVoucherController;
use App\Http\Controllers\Chevron\PortController;
use App\Http\Controllers\Chevron\ReportController;
use App\Http\Controllers\Chevron\ServiceController;
use App\Http\Controllers\Chevron\SupplierController;
use Illuminate\Support\Facades\Route;

// Branch selection (middleware skips these routes)
Route::get('/select-branch', [BranchSelectController::class, 'show'])->name('select-branch');
Route::post('/select-branch', [BranchSelectController::class, 'store'])->name('select-branch.store');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// C&F Jobs
Route::prefix('cnf')->name('cnf.')->group(function () {
    Route::prefix('jobs')->name('jobs.')->group(function () {
        Route::get('/search-customers', [CnfJobController::class, 'searchCustomers'])->name('search-customers');
        Route::get('/search-items', [CnfJobController::class, 'searchItems'])->name('search-items');
        Route::get('/search-suppliers', [CnfJobController::class, 'searchSuppliers'])->name('search-suppliers');
        Route::get('/create', [CnfJobController::class, 'create'])->name('create');
        Route::get('/', [CnfJobController::class, 'index'])->name('index');
        Route::post('/', [CnfJobController::class, 'store'])->name('store');
        Route::post('/{job}/partial', [CnfJobController::class, 'storePartial'])->name('partial.store');
        Route::get('/{job}/edit', [CnfJobController::class, 'edit'])->name('edit');
        Route::get('/{job}/print', [CnfJobController::class, 'print'])->name('print');
        Route::get('/{job}/expense-summary', [CnfJobController::class, 'expenseSummary'])->name('expense-summary');
        Route::get('/{job}', [CnfJobController::class, 'show'])->name('show');
        Route::put('/{job}', [CnfJobController::class, 'update'])->name('update');
        Route::patch('/{job}/number', [CnfJobController::class, 'updateNumber'])->name('number.update');
        Route::delete('/{job}', [CnfJobController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('job-expenses')->name('job-expenses.')->group(function () {
        Route::get('/search-jobs', [JobExpenseController::class, 'searchJobs'])->name('search-jobs');
        Route::get('/search-employees', [JobExpenseController::class, 'searchEmployees'])->name('search-employees');
        Route::post('/quick-expense-head', [JobExpenseController::class, 'quickStoreExpenseHead'])->name('expense-head.quick-store');
        Route::get('/create', [JobExpenseController::class, 'create'])->name('create');
        Route::get('/', [JobExpenseController::class, 'index'])->name('index');
        Route::post('/', [JobExpenseController::class, 'store'])->name('store');
        Route::get('/{jobExpense}/edit', [JobExpenseController::class, 'edit'])->name('edit');
        Route::get('/{jobExpense}/approval', [JobExpenseController::class, 'approvalPreview'])->name('approval.show');
        Route::post('/{jobExpense}/approval', [JobExpenseController::class, 'approve'])->name('approval.store');
        Route::get('/{jobExpense}/voucher/view', [JobExpenseVoucherController::class, 'view'])->name('voucher.view');
        Route::get('/{jobExpense}/voucher', [JobExpenseVoucherController::class, 'preview'])->name('voucher.preview');
        Route::post('/{jobExpense}/voucher', [JobExpenseVoucherController::class, 'store'])->name('voucher.store');
        Route::get('/{jobExpense}', [JobExpenseController::class, 'show'])->name('show');
        Route::put('/{jobExpense}', [JobExpenseController::class, 'update'])->name('update');
        Route::patch('/{jobExpense}/number', [JobExpenseController::class, 'updateNumber'])->name('number.update');
        Route::delete('/{jobExpense}', [JobExpenseController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('money-receipts')->name('money-receipts.')->group(function () {
        Route::get('/search-parties', [MoneyReceiptController::class, 'searchParties'])->name('search-parties');
        Route::get('/party-bills', [MoneyReceiptController::class, 'partyBills'])->name('party-bills');
        Route::get('/party-jobs', [MoneyReceiptController::class, 'partyJobs'])->name('party-jobs');
        Route::get('/party-advance', [MoneyReceiptController::class, 'partyAdvance'])->name('party-advance');
        Route::get('/create', [MoneyReceiptController::class, 'create'])->name('create');
        Route::get('/', [MoneyReceiptController::class, 'index'])->name('index');
        Route::post('/', [MoneyReceiptController::class, 'store'])->name('store');
        Route::get('/{moneyReceipt}/edit', [MoneyReceiptController::class, 'edit'])->name('edit');
        Route::get('/{moneyReceipt}/print', [MoneyReceiptController::class, 'printView'])->name('print');
        Route::get('/{moneyReceipt}/voucher/view', [MoneyReceiptVoucherController::class, 'view'])->name('voucher.view');
        Route::get('/{moneyReceipt}/voucher', [MoneyReceiptVoucherController::class, 'preview'])->name('voucher.preview');
        Route::post('/{moneyReceipt}/voucher', [MoneyReceiptVoucherController::class, 'store'])->name('voucher.store');
        Route::get('/{moneyReceipt}', [MoneyReceiptController::class, 'show'])->name('show');
        Route::put('/{moneyReceipt}', [MoneyReceiptController::class, 'update'])->name('update');
        Route::delete('/{moneyReceipt}', [MoneyReceiptController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('money-refunds')->name('money-refunds.')->group(function () {
        Route::get('/search-parties', [MoneyRefundController::class, 'searchParties'])->name('search-parties');
        Route::get('/party-advance', [MoneyRefundController::class, 'partyAdvance'])->name('party-advance');
        Route::get('/create', [MoneyRefundController::class, 'create'])->name('create');
        Route::get('/', [MoneyRefundController::class, 'index'])->name('index');
        Route::post('/', [MoneyRefundController::class, 'store'])->name('store');
        Route::get('/{moneyRefund}/edit', [MoneyRefundController::class, 'edit'])->name('edit');
        Route::get('/{moneyRefund}/print', [MoneyRefundController::class, 'printView'])->name('print');
        Route::get('/{moneyRefund}/voucher/view', [MoneyRefundVoucherController::class, 'view'])->name('voucher.view');
        Route::get('/{moneyRefund}/voucher', [MoneyRefundVoucherController::class, 'preview'])->name('voucher.preview');
        Route::post('/{moneyRefund}/voucher', [MoneyRefundVoucherController::class, 'store'])->name('voucher.store');
        Route::put('/{moneyRefund}', [MoneyRefundController::class, 'update'])->name('update');
        Route::delete('/{moneyRefund}', [MoneyRefundController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('advance-balances')->name('advance-balances.')->group(function () {
        Route::get('/', [AdvanceBalanceController::class, 'index'])->name('index');
        Route::get('/{customer}', [AdvanceBalanceController::class, 'show'])->name('show');
    });

    Route::prefix('bills')->name('bills.')->group(function () {
        Route::get('/search-jobs', [BillController::class, 'searchJobs'])->name('search-jobs');
        Route::get('/advance-info', [BillController::class, 'advanceInfo'])->name('advance-info');
        Route::get('/job-expenses', [BillController::class, 'jobExpenses'])->name('job-expenses');
        Route::get('/customer-rules', [BillController::class, 'customerRules'])->name('customer-rules');
        Route::get('/job-header', [BillController::class, 'jobHeader'])->name('job-header');
        Route::get('/billing-suggestion', [BillController::class, 'billingSuggestion'])->name('billing-suggestion');
        Route::post('/quick-expense-head', [BillController::class, 'quickStoreExpenseHead'])->name('expense-head.quick-store');
        Route::get('/format-guide', [BillFormatGuideController::class, 'index'])->name('format-guide');
        Route::get('/format-guide/{format}/sample', [BillFormatGuideController::class, 'sample'])->name('format-guide.sample');
        Route::get('/create', [BillController::class, 'create'])->name('create');
        Route::get('/', [BillController::class, 'index'])->name('index');
        Route::post('/', [BillController::class, 'store'])->name('store');
        Route::get('/{bill}/print', [BillController::class, 'print'])->name('print');
        Route::get('/{bill}/edit', [BillController::class, 'edit'])->name('edit');
        Route::get('/{bill}/voucher/view', [BillVoucherController::class, 'view'])->name('voucher.view');
        Route::get('/{bill}/voucher', [BillVoucherController::class, 'preview'])->name('voucher.preview');
        Route::post('/{bill}/voucher', [BillVoucherController::class, 'store'])->name('voucher.store');
        Route::get('/{bill}', [BillController::class, 'show'])->name('show');
        Route::put('/{bill}', [BillController::class, 'update'])->name('update');
        Route::patch('/{bill}/number', [BillController::class, 'updateNumber'])->name('number.update');
        Route::delete('/{bill}', [BillController::class, 'destroy'])->name('destroy');
    });
});

// Stakeholders
Route::prefix('stakeholders')->name('stakeholders.')->group(function () {
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/next-id', [CustomerController::class, 'nextId'])->name('next-id');
        Route::get('/suggest-prefix', [CustomerController::class, 'suggestPrefix'])->name('suggest-prefix');
        Route::get('/bill-rules/search', [CustomerController::class, 'billRuleSources'])->name('bill-rules.search');
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('/{customer}/bill-rules', [CustomerController::class, 'billRulesOf'])->name('bill-rules');
        Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
        Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
        Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
    });

});

// Settings
Route::prefix('settings')->name('settings.')->group(function () {
    Route::prefix('services')->name('services.')->group(function () {
        Route::get('/', [ServiceController::class, 'index'])->name('index');
        Route::post('/', [ServiceController::class, 'store'])->name('store');
        Route::put('/{service}', [ServiceController::class, 'update'])->name('update');
        Route::delete('/{service}', [ServiceController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('job-types')->name('job-types.')->group(function () {
        Route::get('/', [JobTypeController::class, 'index'])->name('index');
        Route::post('/', [JobTypeController::class, 'store'])->name('store');
        Route::put('/{jobType}', [JobTypeController::class, 'update'])->name('update');
        Route::delete('/{jobType}', [JobTypeController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('ports')->name('ports.')->group(function () {
        Route::get('/', [PortController::class, 'index'])->name('index');
        Route::post('/', [PortController::class, 'store'])->name('store');
        Route::put('/{port}', [PortController::class, 'update'])->name('update');
        Route::delete('/{port}', [PortController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('cargo-types')->name('cargo-types.')->group(function () {
        Route::get('/', [CargoTypeController::class, 'index'])->name('index');
        Route::post('/', [CargoTypeController::class, 'store'])->name('store');
        Route::put('/{type}', [CargoTypeController::class, 'update'])->name('update');
        Route::delete('/{type}', [CargoTypeController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::post('/', [SupplierController::class, 'store'])->name('store');
        Route::put('/{supplier}', [SupplierController::class, 'update'])->name('update');
        Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('items')->name('items.')->group(function () {
        Route::get('/next-code', [ItemController::class, 'nextCode'])->name('next-code');
        Route::post('/quick', [ItemController::class, 'quickStore'])->name('quick-store');
        Route::get('/', [ItemController::class, 'index'])->name('index');
        Route::post('/', [ItemController::class, 'store'])->name('store');
        Route::get('/{item}', [ItemController::class, 'show'])->name('show');
        Route::put('/{item}', [ItemController::class, 'update'])->name('update');
        Route::delete('/{item}', [ItemController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('branches')->name('branches.')->group(function () {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::post('/', [BranchController::class, 'store'])->name('store');
        Route::put('/{branch}', [BranchController::class, 'update'])->name('update');
        Route::delete('/{branch}', [BranchController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('expense-heads')->name('expense-heads.')->group(function () {
        Route::get('/sample', [ExpenseHeadController::class, 'sampleDownload'])->name('sample');
        Route::post('/import/preview', [ExpenseHeadController::class, 'importPreview'])->name('import.preview');
        Route::post('/import', [ExpenseHeadController::class, 'import'])->name('import');
        Route::get('/employees/search', [ExpenseHeadController::class, 'searchEmployees'])->name('employees.search');
        Route::get('/', [ExpenseHeadController::class, 'index'])->name('index');
        Route::post('/', [ExpenseHeadController::class, 'store'])->name('store');
        Route::get('/{expenseHead}/employees', [ExpenseHeadController::class, 'getEmployees'])->name('employees.get');
        Route::post('/{expenseHead}/employees', [ExpenseHeadController::class, 'syncEmployees'])->name('employees.sync');
        Route::put('/{expenseHead}', [ExpenseHeadController::class, 'update'])->name('update');
        Route::delete('/{expenseHead}', [ExpenseHeadController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('accounts')->name('accounts.')->group(function () {
        Route::get('/', [AccountController::class, 'index'])->name('index');
        Route::post('/', [AccountController::class, 'store'])->name('store');
        Route::put('/{fund}', [AccountController::class, 'update'])->name('update');
    });

    Route::prefix('expense-categories')->name('expense-categories.')->group(function () {
        Route::get('/sample', [ExpenseCategoryController::class, 'sampleDownload'])->name('sample');
        Route::post('/import/preview', [ExpenseCategoryController::class, 'importPreview'])->name('import.preview');
        Route::post('/import', [ExpenseCategoryController::class, 'import'])->name('import');
        Route::get('/', [ExpenseCategoryController::class, 'index'])->name('index');
        Route::post('/', [ExpenseCategoryController::class, 'store'])->name('store');
        Route::put('/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->name('update');
        Route::delete('/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])->name('destroy');
    });
});

// Reports
Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/job-expense-summary', [ReportController::class, 'jobExpenseSummary'])->name('job-expense-summary');
    Route::get('/job-expense-summary/print', [ReportController::class, 'jobExpenseSummaryPrint'])->name('job-expense-summary.print');
    Route::get('/job-expense', [ReportController::class, 'jobExpense'])->name('job-expense');
    Route::get('/job-expense/search-jobs', [ReportController::class, 'searchJobs'])->name('job-expense.search-jobs');
    Route::get('/job-expense/print', [ReportController::class, 'jobExpensePrint'])->name('job-expense.print');
    Route::get('/job-bill', [ReportController::class, 'jobBill'])->name('job-bill');
    Route::get('/job-bill/search-jobs', [ReportController::class, 'searchBillJobs'])->name('job-bill.search-jobs');
    Route::get('/job-bill/print', [ReportController::class, 'jobBillPrint'])->name('job-bill.print');
});

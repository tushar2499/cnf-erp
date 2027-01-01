<?php

use App\Http\Controllers\NasFreights\BankController;
use App\Http\Controllers\NasFreights\BillItemDescriptionController;
use App\Http\Controllers\NasFreights\BookingController;
use App\Http\Controllers\NasFreights\BranchController;
use App\Http\Controllers\NasFreights\BranchSelectController;
use App\Http\Controllers\NasFreights\CargoServiceTypeController;
use App\Http\Controllers\NasFreights\ContainerTypeController;
use App\Http\Controllers\NasFreights\CustomerBillController;
use App\Http\Controllers\NasFreights\CustomerController;
use App\Http\Controllers\NasFreights\DashboardController;
use App\Http\Controllers\NasFreights\DueListController;
use App\Http\Controllers\NasFreights\ExpenseCategoryController;
use App\Http\Controllers\NasFreights\ExpenseHeadController;
use App\Http\Controllers\NasFreights\ExportJobExpenseReportController;
use App\Http\Controllers\NasFreights\ExportMoneyReceiptController;
use App\Http\Controllers\NasFreights\FreightBookingController;
use App\Http\Controllers\NasFreights\FreightExportBookingBillController;
use App\Http\Controllers\NasFreights\FreightExportBookingController;
use App\Http\Controllers\NasFreights\FreightExportBookingExpenseController;
use App\Http\Controllers\NasFreights\FreightExportBookingTransportController;
use App\Http\Controllers\NasFreights\FreightImportBookingBillController;
use App\Http\Controllers\NasFreights\FreightImportBookingExpenseController;
use App\Http\Controllers\NasFreights\ImportController;
use App\Http\Controllers\NasFreights\ImportMoneyReceiptController;
use App\Http\Controllers\NasFreights\OverseasAgentController;
use App\Http\Controllers\NasFreights\PackageTypeController;
use App\Http\Controllers\NasFreights\ReportController;
use App\Http\Controllers\NasFreights\RfqController;
use App\Http\Controllers\NasFreights\ShippingCarrierController;
use App\Http\Controllers\NasFreights\SupplierBillController;
use App\Http\Controllers\NasFreights\SupplierController;
use App\Http\Controllers\NasFreights\SupplierPaymentController;
use App\Http\Controllers\NasFreights\TransportMoneyReceiptController;
use App\Http\Controllers\NasFreights\VehicleController;
use Illuminate\Support\Facades\Route;

// Branch select (exempt from branch middleware — handled in EnsureBranchSelected)
Route::get('/select-branch', [BranchSelectController::class, 'show'])->name('select-branch');
Route::post('/select-branch', [BranchSelectController::class, 'store'])->name('select-branch.store');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// RFQs
Route::prefix('rfqs')->name('rfqs.')->group(function () {
    Route::get('/search-customers', [RfqController::class, 'searchCustomers'])->name('search-customers');
    Route::get('/search-employees', [RfqController::class, 'searchEmployees'])->name('search-employees');
    Route::get('/search-overseas-agents', [RfqController::class, 'searchOverseasAgents'])->name('search-overseas-agents');
    Route::get('/search-shipping-carriers', [RfqController::class, 'searchShippingCarriers'])->name('search-shipping-carriers');
    Route::get('/', [RfqController::class, 'index'])->name('index');
    Route::get('/create', [RfqController::class, 'create'])->name('create');
    Route::post('/', [RfqController::class, 'store'])->name('store');
    Route::get('/{rfq}', [RfqController::class, 'show'])->name('show');
    Route::get('/{rfq}/edit', [RfqController::class, 'edit'])->name('edit');
    Route::put('/{rfq}', [RfqController::class, 'update'])->name('update');
    // What the list's status popup shows.
    Route::get('/{rfq}/status', [RfqController::class, 'statusInfo'])->name('status-info');
    Route::patch('/{rfq}/status', [RfqController::class, 'updateStatus'])->name('update-status');
    // A booking job of this RFQ: the first only shows the filled form, the second saves it.
    Route::get('/{rfq}/booking-jobs/create', [FreightBookingController::class, 'create'])->name('booking-jobs.create');
    Route::post('/{rfq}/booking-jobs', [FreightBookingController::class, 'store'])->name('booking-jobs.store');
    Route::delete('/{rfq}', [RfqController::class, 'destroy'])->name('destroy');
});

// Freight Import Bookings (import only; export bookings get their own module)
Route::prefix('freight-import-bookings')->name('freight-import-bookings.')->group(function () {
    Route::get('/search-customers', [FreightBookingController::class, 'searchCustomers'])->name('search-customers');
    Route::get('/search-employees', [FreightBookingController::class, 'searchEmployees'])->name('search-employees');
    Route::get('/search-overseas-agents', [FreightBookingController::class, 'searchOverseasAgents'])->name('search-overseas-agents');
    Route::get('/search-shipping-carriers', [FreightBookingController::class, 'searchShippingCarriers'])->name('search-shipping-carriers');
    Route::get('/search-rfqs', [FreightBookingController::class, 'searchRfqs'])->name('search-rfqs');
    Route::get('/', [FreightBookingController::class, 'index'])->name('index');
    Route::get('/create', [FreightBookingController::class, 'create'])->name('create');
    Route::post('/', [FreightBookingController::class, 'store'])->name('store');
    Route::get('/{freightBooking}', [FreightBookingController::class, 'show'])->name('show');
    Route::get('/{freightBooking}/edit', [FreightBookingController::class, 'edit'])->name('edit');
    Route::put('/{freightBooking}', [FreightBookingController::class, 'update'])->name('update');
    Route::delete('/{freightBooking}', [FreightBookingController::class, 'destroy'])->name('destroy');
    Route::post('/{freightBooking}/partial', [FreightBookingController::class, 'storePartial'])->name('partial.store');
    Route::get('/{freightBooking}/expense', [FreightImportBookingExpenseController::class, 'edit'])->name('expense.edit');
    Route::put('/{freightBooking}/expense', [FreightImportBookingExpenseController::class, 'update'])->name('expense.update');
});

// Freight Export Bookings (separate tables; new export field additions never touch import)
Route::prefix('freight-export-bookings')->name('freight-export-bookings.')->group(function () {
    Route::get('/search-customers', [FreightExportBookingController::class, 'searchCustomers'])->name('search-customers');
    Route::post('/quick-store-customer', [FreightExportBookingController::class, 'quickStoreCustomer'])->name('quick-store-customer');
    Route::get('/search-employees', [FreightExportBookingController::class, 'searchEmployees'])->name('search-employees');
    Route::get('/search-overseas-agents', [FreightExportBookingController::class, 'searchOverseasAgents'])->name('search-overseas-agents');
    Route::post('/quick-store-overseas-agent', [FreightExportBookingController::class, 'quickStoreOverseasAgent'])->name('quick-store-overseas-agent');
    Route::post('/quick-store-incoterm', [FreightExportBookingController::class, 'quickStoreIncoterm'])->name('quick-store-incoterm');
    Route::post('/quick-store-port/{port}', [FreightExportBookingController::class, 'quickStorePort'])->whereIn('port', ['pol', 'pod'])->name('quick-store-port');
    Route::get('/search-shipping-carriers', [FreightExportBookingController::class, 'searchShippingCarriers'])->name('search-shipping-carriers');
    Route::get('/transport/search-vehicles', [FreightExportBookingTransportController::class, 'searchVehicles'])->name('transport.search-vehicles');
    Route::get('/transport/search-suppliers', [FreightExportBookingTransportController::class, 'searchSuppliers'])->name('transport.search-suppliers');
    Route::get('/', [FreightExportBookingController::class, 'index'])->name('index');
    Route::get('/create', [FreightExportBookingController::class, 'create'])->name('create');
    Route::post('/', [FreightExportBookingController::class, 'store'])->name('store');
    Route::get('/{exportBooking}', [FreightExportBookingController::class, 'show'])->name('show');
    Route::get('/{exportBooking}/edit', [FreightExportBookingController::class, 'edit'])->name('edit');
    Route::put('/{exportBooking}', [FreightExportBookingController::class, 'update'])->name('update');
    Route::delete('/{exportBooking}', [FreightExportBookingController::class, 'destroy'])->name('destroy');
    Route::post('/{exportBooking}/partial', [FreightExportBookingController::class, 'storePartial'])->name('partial.store');
    Route::get('/{exportBooking}/transport', [FreightExportBookingTransportController::class, 'edit'])->name('transport.edit');
    Route::put('/{exportBooking}/transport', [FreightExportBookingTransportController::class, 'update'])->name('transport.update');
    Route::get('/{exportBooking}/expense', [FreightExportBookingExpenseController::class, 'edit'])->name('expense.edit');
    Route::put('/{exportBooking}/expense', [FreightExportBookingExpenseController::class, 'update'])->name('expense.update');
});

// Freight Import Booking Bills
Route::prefix('freight-import-booking-bills')->name('freight-import-booking-bills.')->group(function () {
    Route::get('/search-bookings', [FreightImportBookingBillController::class, 'searchBookings'])->name('search-bookings');
    Route::get('/', [FreightImportBookingBillController::class, 'index'])->name('index');
    Route::get('/create', [FreightImportBookingBillController::class, 'create'])->name('create');
    Route::post('/', [FreightImportBookingBillController::class, 'store'])->name('store');
    Route::get('/{freightImportBookingBill}', [FreightImportBookingBillController::class, 'show'])->name('show');
    Route::get('/{freightImportBookingBill}/edit', [FreightImportBookingBillController::class, 'edit'])->name('edit');
    Route::get('/{freightImportBookingBill}/print', [FreightImportBookingBillController::class, 'printView'])->name('print');
    Route::put('/{freightImportBookingBill}', [FreightImportBookingBillController::class, 'update'])->name('update');
    Route::delete('/{freightImportBookingBill}', [FreightImportBookingBillController::class, 'destroy'])->name('destroy');
});

// Freight Export Booking Bills
Route::prefix('freight-export-booking-bills')->name('freight-export-booking-bills.')->group(function () {
    Route::get('/search-bookings', [FreightExportBookingBillController::class, 'searchBookings'])->name('search-bookings');
    Route::get('/', [FreightExportBookingBillController::class, 'index'])->name('index');
    Route::get('/create', [FreightExportBookingBillController::class, 'create'])->name('create');
    Route::post('/', [FreightExportBookingBillController::class, 'store'])->name('store');
    Route::get('/{freightExportBookingBill}', [FreightExportBookingBillController::class, 'show'])->name('show');
    Route::get('/{freightExportBookingBill}/edit', [FreightExportBookingBillController::class, 'edit'])->name('edit');
    Route::get('/{freightExportBookingBill}/print', [FreightExportBookingBillController::class, 'printView'])->name('print');
    Route::get('/{freightExportBookingBill}/pdf', [FreightExportBookingBillController::class, 'downloadPdf'])->name('pdf');
    Route::put('/{freightExportBookingBill}', [FreightExportBookingBillController::class, 'update'])->name('update');
    Route::delete('/{freightExportBookingBill}', [FreightExportBookingBillController::class, 'destroy'])->name('destroy');
});

// Transport Bookings
Route::prefix('bookings')->name('bookings.')->group(function () {
    Route::get('/search-employees', [BookingController::class, 'searchEmployees'])->name('search-employees');
    Route::get('/search-customers', [BookingController::class, 'searchCustomers'])->name('search-customers');
    Route::get('/search-vehicles', [BookingController::class, 'searchVehicles'])->name('search-vehicles');
    Route::get('/', [BookingController::class, 'index'])->name('index');
    Route::get('/create', [BookingController::class, 'create'])->name('create');
    Route::post('/', [BookingController::class, 'store'])->name('store');
    Route::get('/{booking}', [BookingController::class, 'show'])->name('show');
    Route::get('/{booking}/edit', [BookingController::class, 'edit'])->name('edit');
    Route::get('/{booking}/print', [BookingController::class, 'printView'])->name('print');
    Route::put('/{booking}', [BookingController::class, 'update'])->name('update');
    Route::delete('/{booking}', [BookingController::class, 'destroy'])->name('destroy');
    Route::patch('/{booking}/confirm', [BookingController::class, 'confirm'])->name('confirm');
    Route::patch('/{booking}/reject', [BookingController::class, 'reject'])->name('reject');
    Route::patch('/{booking}/items/{item}/status', [BookingController::class, 'updateItemStatus'])->name('items.status');
    Route::patch('/{booking}/items/{item}/correct', [BookingController::class, 'correctItem'])->name('items.correct');
});

// Customer Bills
Route::prefix('customer-bills')->name('customer-bills.')->group(function () {
    Route::get('/search-customers', [CustomerBillController::class, 'searchCustomers'])->name('search-customers');
    Route::post('/load-items', [CustomerBillController::class, 'loadItems'])->name('load-items');
    Route::get('/', [CustomerBillController::class, 'index'])->name('index');
    Route::get('/create', [CustomerBillController::class, 'create'])->name('create');
    Route::post('/', [CustomerBillController::class, 'store'])->name('store');
    Route::get('/{customerBill}', [CustomerBillController::class, 'show'])->name('show');
    Route::get('/{customerBill}/edit', [CustomerBillController::class, 'edit'])->name('edit');
    Route::put('/{customerBill}', [CustomerBillController::class, 'update'])->name('update');
    Route::get('/{customerBill}/print', [CustomerBillController::class, 'printView'])->name('print');
    Route::get('/{customerBill}/mushak', [CustomerBillController::class, 'mushakView'])->name('mushak');
    Route::get('/{customerBill}/excel', [CustomerBillController::class, 'billExcel'])->name('excel');
    Route::patch('/{customerBill}/confirm', [CustomerBillController::class, 'confirm'])->name('confirm');
    Route::delete('/{customerBill}', [CustomerBillController::class, 'destroy'])->name('destroy');
});

// Due Lists
Route::prefix('due-lists')->name('due-lists.')->group(function () {
    Route::get('/customer-search', [DueListController::class, 'searchCustomers'])->name('customer-search');
    Route::get('/supplier-search', [DueListController::class, 'searchSuppliers'])->name('supplier-search');
    Route::get('/customer', [DueListController::class, 'customerDue'])->name('customer');
    Route::get('/supplier', [DueListController::class, 'supplierDue'])->name('supplier');
});

// Supplier Bills (Payment Orders)
Route::prefix('supplier-bills')->name('supplier-bills.')->group(function () {
    Route::get('/search-suppliers', [SupplierBillController::class, 'searchSuppliers'])->name('search-suppliers');
    Route::post('/load-items', [SupplierBillController::class, 'loadItems'])->name('load-items');
    Route::get('/', [SupplierBillController::class, 'index'])->name('index');
    Route::get('/create', [SupplierBillController::class, 'create'])->name('create');
    Route::post('/', [SupplierBillController::class, 'store'])->name('store');
    Route::get('/{supplierBill}', [SupplierBillController::class, 'show'])->name('show');
    Route::get('/{supplierBill}/edit', [SupplierBillController::class, 'edit'])->name('edit');
    Route::put('/{supplierBill}', [SupplierBillController::class, 'update'])->name('update');
    Route::get('/{supplierBill}/print', [SupplierBillController::class, 'printView'])->name('print');
    Route::patch('/{supplierBill}/confirm', [SupplierBillController::class, 'confirm'])->name('confirm');
    Route::delete('/{supplierBill}', [SupplierBillController::class, 'destroy'])->name('destroy');
});

// Export Money Receipts
Route::prefix('export-money-receipts')->name('export-money-receipts.')->group(function () {
    Route::get('/search-parties', [ExportMoneyReceiptController::class, 'searchParties'])->name('search-parties');
    Route::get('/party-bills', [ExportMoneyReceiptController::class, 'partyBills'])->name('party-bills');
    Route::get('/party-bookings', [ExportMoneyReceiptController::class, 'partyBookings'])->name('party-bookings');
    Route::get('/party-advance', [ExportMoneyReceiptController::class, 'partyAdvance'])->name('party-advance');
    Route::get('/create', [ExportMoneyReceiptController::class, 'create'])->name('create');
    Route::get('/', [ExportMoneyReceiptController::class, 'index'])->name('index');
    Route::post('/', [ExportMoneyReceiptController::class, 'store'])->name('store');
    Route::get('/{exportReceipt}/edit', [ExportMoneyReceiptController::class, 'edit'])->name('edit');
    Route::get('/{exportReceipt}/print', [ExportMoneyReceiptController::class, 'printView'])->name('print');
    Route::get('/{exportReceipt}', [ExportMoneyReceiptController::class, 'show'])->name('show');
    Route::put('/{exportReceipt}', [ExportMoneyReceiptController::class, 'update'])->name('update');
    Route::delete('/{exportReceipt}', [ExportMoneyReceiptController::class, 'destroy'])->name('destroy');
});

// Import Money Receipts
Route::prefix('import-money-receipts')->name('import-money-receipts.')->group(function () {
    Route::get('/search-parties', [ImportMoneyReceiptController::class, 'searchParties'])->name('search-parties');
    Route::get('/party-bills', [ImportMoneyReceiptController::class, 'partyBills'])->name('party-bills');
    Route::get('/party-bookings', [ImportMoneyReceiptController::class, 'partyBookings'])->name('party-bookings');
    Route::get('/party-advance', [ImportMoneyReceiptController::class, 'partyAdvance'])->name('party-advance');
    Route::get('/create', [ImportMoneyReceiptController::class, 'create'])->name('create');
    Route::get('/', [ImportMoneyReceiptController::class, 'index'])->name('index');
    Route::post('/', [ImportMoneyReceiptController::class, 'store'])->name('store');
    Route::get('/{importReceipt}/edit', [ImportMoneyReceiptController::class, 'edit'])->name('edit');
    Route::get('/{importReceipt}/print', [ImportMoneyReceiptController::class, 'printView'])->name('print');
    Route::get('/{importReceipt}', [ImportMoneyReceiptController::class, 'show'])->name('show');
    Route::put('/{importReceipt}', [ImportMoneyReceiptController::class, 'update'])->name('update');
    Route::delete('/{importReceipt}', [ImportMoneyReceiptController::class, 'destroy'])->name('destroy');
});

// Transport Money Receipts
Route::prefix('transport-money-receipts')->name('transport-money-receipts.')->group(function () {
    Route::get('/search-parties', [TransportMoneyReceiptController::class, 'searchParties'])->name('search-parties');
    Route::get('/party-bills', [TransportMoneyReceiptController::class, 'partyBills'])->name('party-bills');
    Route::get('/party-bookings', [TransportMoneyReceiptController::class, 'partyBookings'])->name('party-bookings');
    Route::get('/party-advance', [TransportMoneyReceiptController::class, 'partyAdvance'])->name('party-advance');
    Route::get('/create', [TransportMoneyReceiptController::class, 'create'])->name('create');
    Route::get('/', [TransportMoneyReceiptController::class, 'index'])->name('index');
    Route::post('/', [TransportMoneyReceiptController::class, 'store'])->name('store');
    Route::get('/{transportReceipt}/edit', [TransportMoneyReceiptController::class, 'edit'])->name('edit');
    Route::get('/{transportReceipt}/print', [TransportMoneyReceiptController::class, 'printView'])->name('print');
    Route::get('/{transportReceipt}', [TransportMoneyReceiptController::class, 'show'])->name('show');
    Route::put('/{transportReceipt}', [TransportMoneyReceiptController::class, 'update'])->name('update');
    Route::delete('/{transportReceipt}', [TransportMoneyReceiptController::class, 'destroy'])->name('destroy');
});

// Supplier Payments
Route::prefix('supplier-payments')->name('supplier-payments.')->group(function () {
    Route::get('/search-parties', [SupplierPaymentController::class, 'searchParties'])->name('search-parties');
    Route::get('/party-bills', [SupplierPaymentController::class, 'partyBills'])->name('party-bills');
    Route::get('/party-bookings', [SupplierPaymentController::class, 'partyBookings'])->name('party-bookings');
    Route::get('/party-advance', [SupplierPaymentController::class, 'partyAdvance'])->name('party-advance');
    Route::get('/create', [SupplierPaymentController::class, 'create'])->name('create');
    Route::get('/', [SupplierPaymentController::class, 'index'])->name('index');
    Route::post('/', [SupplierPaymentController::class, 'store'])->name('store');
    Route::get('/{supplierPayment}/edit', [SupplierPaymentController::class, 'edit'])->name('edit');
    Route::get('/{supplierPayment}/print', [SupplierPaymentController::class, 'printView'])->name('print');
    Route::get('/{supplierPayment}', [SupplierPaymentController::class, 'show'])->name('show');
    Route::put('/{supplierPayment}', [SupplierPaymentController::class, 'update'])->name('update');
    Route::delete('/{supplierPayment}', [SupplierPaymentController::class, 'destroy'])->name('destroy');
});

// Vehicles
Route::prefix('vehicles')->name('vehicles.')->group(function () {
    Route::get('/suppliers-search', [VehicleController::class, 'searchSuppliers'])->name('suppliers-search');
    Route::get('/', [VehicleController::class, 'index'])->name('index');
    Route::post('/', [VehicleController::class, 'store'])->name('store');
    Route::get('/{vehicle}', [VehicleController::class, 'show'])->name('show');
    Route::put('/{vehicle}', [VehicleController::class, 'update'])->name('update');
    Route::delete('/{vehicle}', [VehicleController::class, 'destroy'])->name('destroy');
});

// Stakeholders
Route::prefix('stakeholders')->name('stakeholders.')->group(function () {
    Route::prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::post('/', [SupplierController::class, 'store'])->name('store');
        Route::put('/{supplier}', [SupplierController::class, 'update'])->name('update');
        Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/next-id', [CustomerController::class, 'nextId'])->name('next-id');
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
        Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
        Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
    });
});

// Reports
Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/booking', [ReportController::class, 'bookingReport'])->name('booking');
    Route::get('/booking/print', [ReportController::class, 'bookingReportPrint'])->name('booking.print');
    Route::get('/booking/pdf', [ReportController::class, 'bookingReportPdf'])->name('booking.pdf');
    Route::get('/booking/excel', [ReportController::class, 'bookingReportExcel'])->name('booking.excel');
    Route::get('/party-bill-summary', [ReportController::class, 'partyBillSummary'])->name('party-bill-summary');
    Route::get('/party-bill-summary/print', [ReportController::class, 'partyBillSummaryPrint'])->name('party-bill-summary.print');
    Route::get('/party-bill-summary/pdf', [ReportController::class, 'partyBillSummaryPdf'])->name('party-bill-summary.pdf');
    Route::get('/party-bill-summary/excel', [ReportController::class, 'partyBillSummaryExcel'])->name('party-bill-summary.excel');
    Route::get('/bill-details', [ReportController::class, 'billDetails'])->name('bill-details');
    Route::get('/bill-details/print', [ReportController::class, 'billDetailsPrint'])->name('bill-details.print');
    Route::get('/bill-details/pdf', [ReportController::class, 'billDetailsPdf'])->name('bill-details.pdf');
    Route::get('/bill-details/excel', [ReportController::class, 'billDetailsExcel'])->name('bill-details.excel');
    Route::get('/export-job-expense', [ExportJobExpenseReportController::class, 'index'])->name('export-job-expense');
    Route::get('/export-job-expense/print', [ExportJobExpenseReportController::class, 'print'])->name('export-job-expense.print');
    Route::get('/export-job-expense/search-jobs', [ExportJobExpenseReportController::class, 'searchJobs'])->name('export-job-expense.search-jobs');
});

// Import
Route::prefix('import')->name('import.')->group(function () {
    Route::get('/supplier-payments', [ImportController::class, 'supplierPaymentsIndex'])->name('supplier-payments');
    Route::post('/supplier-payments/preview', [ImportController::class, 'supplierPaymentsPreview'])->name('supplier-payments.preview');
    Route::post('/supplier-payments/import', [ImportController::class, 'supplierPaymentsImport'])->name('supplier-payments.import');

    Route::get('/customer-bills', [ImportController::class, 'customerBillsIndex'])->name('customer-bills');
    Route::post('/customer-bills/preview', [ImportController::class, 'customerBillsPreview'])->name('customer-bills.preview');
    Route::post('/customer-bills/import', [ImportController::class, 'customerBillsImport'])->name('customer-bills.import');

    Route::get('/bookings', [ImportController::class, 'bookingsIndex'])->name('bookings');
    Route::post('/bookings/preview', [ImportController::class, 'bookingsPreview'])->name('bookings.preview');
    Route::post('/bookings/import', [ImportController::class, 'bookingsImport'])->name('bookings.import');

    Route::get('/vehicles', [ImportController::class, 'vehiclesIndex'])->name('vehicles');
    Route::post('/vehicles/preview', [ImportController::class, 'vehiclesPreview'])->name('vehicles.preview');
    Route::post('/vehicles/import', [ImportController::class, 'vehiclesImport'])->name('vehicles.import');

    Route::get('/booking-updates', [ImportController::class, 'bookingUpdatesIndex'])->name('booking-updates');
    Route::post('/booking-updates/preview', [ImportController::class, 'bookingUpdatesPreview'])->name('booking-updates.preview');
    Route::post('/booking-updates/import', [ImportController::class, 'bookingUpdatesImport'])->name('booking-updates.import');

    Route::get('/customer-bill-summary', [ImportController::class, 'customerBillSummaryIndex'])->name('customer-bill-summary');
    Route::post('/customer-bill-summary/preview', [ImportController::class, 'customerBillSummaryPreview'])->name('customer-bill-summary.preview');
    Route::post('/customer-bill-summary/import', [ImportController::class, 'customerBillSummaryImport'])->name('customer-bill-summary.import');
});

// Settings — Branches
Route::prefix('settings')->name('settings.')->group(function () {
    Route::prefix('branches')->name('branches.')->group(function () {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::post('/', [BranchController::class, 'store'])->name('store');
        Route::put('/{branch}', [BranchController::class, 'update'])->name('update');
        Route::delete('/{branch}', [BranchController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('container-types')->name('container-types.')->group(function () {
        Route::get('/', [ContainerTypeController::class, 'index'])->name('index');
        Route::post('/', [ContainerTypeController::class, 'store'])->name('store');
        Route::put('/{containerType}', [ContainerTypeController::class, 'update'])->name('update');
        Route::delete('/{containerType}', [ContainerTypeController::class, 'destroy'])->name('destroy');
    });

    Route::post('cargo-service-types', [CargoServiceTypeController::class, 'store'])->name('cargo-service-types.store');

    Route::prefix('package-types')->name('package-types.')->group(function () {
        Route::get('/', [PackageTypeController::class, 'index'])->name('index');
        Route::post('/', [PackageTypeController::class, 'store'])->name('store');
        Route::put('/{packageType}', [PackageTypeController::class, 'update'])->name('update');
        Route::delete('/{packageType}', [PackageTypeController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('bill-item-descriptions')->name('bill-item-descriptions.')->group(function () {
        Route::get('/', [BillItemDescriptionController::class, 'index'])->name('index');
        Route::post('/', [BillItemDescriptionController::class, 'store'])->name('store');
        Route::put('/{billItemDescription}', [BillItemDescriptionController::class, 'update'])->name('update');
        Route::delete('/{billItemDescription}', [BillItemDescriptionController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('overseas-agents')->name('overseas-agents.')->group(function () {
        Route::get('/', [OverseasAgentController::class, 'index'])->name('index');
        Route::post('/', [OverseasAgentController::class, 'store'])->name('store');
        Route::put('/{overseasAgent}', [OverseasAgentController::class, 'update'])->name('update');
        Route::delete('/{overseasAgent}', [OverseasAgentController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('shipping-carriers')->name('shipping-carriers.')->group(function () {
        Route::get('/', [ShippingCarrierController::class, 'index'])->name('index');
        Route::post('/', [ShippingCarrierController::class, 'store'])->name('store');
        Route::put('/{shippingCarrier}', [ShippingCarrierController::class, 'update'])->name('update');
        Route::delete('/{shippingCarrier}', [ShippingCarrierController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('expense-categories')->name('expense-categories.')->group(function () {
        Route::get('/', [ExpenseCategoryController::class, 'index'])->name('index');
        Route::post('/', [ExpenseCategoryController::class, 'store'])->name('store');
        Route::put('/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->name('update');
        Route::delete('/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('expense-heads')->name('expense-heads.')->group(function () {
        Route::get('/', [ExpenseHeadController::class, 'index'])->name('index');
        Route::get('/{expenseHead}', [ExpenseHeadController::class, 'show'])->name('show');
        Route::post('/', [ExpenseHeadController::class, 'store'])->name('store');
        Route::put('/{expenseHead}', [ExpenseHeadController::class, 'update'])->name('update');
        Route::delete('/{expenseHead}', [ExpenseHeadController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('banks')->name('banks.')->group(function () {
        Route::get('/', [BankController::class, 'index'])->name('index');
        Route::post('/', [BankController::class, 'store'])->name('store');
        Route::put('/{fund}', [BankController::class, 'update'])->name('update');
    });
});

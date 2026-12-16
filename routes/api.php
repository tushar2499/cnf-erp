<?php

use App\Http\Controllers\Api\Admin\EmployeeImportController;
use App\Http\Controllers\Api\Chevron\BillDetailImportController;
use App\Http\Controllers\Api\Chevron\BillStatementImportController;
use App\Http\Controllers\Api\Chevron\CtgJobExpenseImportController;
use App\Http\Controllers\Api\Chevron\CtgJobExpenseSheetImportController;
use App\Http\Controllers\Api\Chevron\CtgJobExpenseStatementImportController;
use App\Http\Controllers\Api\Chevron\CtgJobImportController;
use App\Http\Controllers\Api\Chevron\CustomerImportController;
use App\Http\Controllers\Api\Chevron\DhkJobExpenseImportController;
use App\Http\Controllers\Api\Chevron\DhkJobImportController;
use App\Http\Controllers\Api\Chevron\JobExpenseImportController;
use App\Http\Controllers\Api\Chevron\JobImportController;
use App\Http\Controllers\Api\Chevron\TransportJobExpenseImportController;
use App\Http\Controllers\Api\Chevron\TransportJobImportController;
use App\Http\Controllers\Api\NasFreights\FreightExportBookingExpenseImportController;
use App\Http\Controllers\Api\NasFreights\FreightExportBookingImportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['status' => 'ok']);
});

// Imports change data in bulk: HTTP Basic login of an active super user, rate limited.
Route::middleware(['throttle:60,1'])->group(function () {
    Route::prefix('chevron')->group(function () {
        Route::post('/customers/import/preview', [CustomerImportController::class, 'preview']);
        Route::post('/customers/import', [CustomerImportController::class, 'import']);

        Route::post('/bills/import/preview', [BillStatementImportController::class, 'preview']);
        Route::post('/bills/import', [BillStatementImportController::class, 'import']);

        Route::post('/bill-details/import/preview', [BillDetailImportController::class, 'preview']);
        Route::post('/bill-details/import', [BillDetailImportController::class, 'import']);

        Route::post('/jobs/import/preview', [JobImportController::class, 'preview']);
        Route::post('/jobs/import', [JobImportController::class, 'import']);

        Route::post('/jobs/ctg/import/preview', [CtgJobImportController::class, 'preview']);
        Route::post('/jobs/ctg/import', [CtgJobImportController::class, 'import']);

        Route::post('/jobs/dhk/import/preview', [DhkJobImportController::class, 'preview']);
        Route::post('/jobs/dhk/import', [DhkJobImportController::class, 'import']);

        Route::post('/jobs/ctg/transport/import/preview', [TransportJobImportController::class, 'preview']);
        Route::post('/jobs/ctg/transport/import', [TransportJobImportController::class, 'import']);

        Route::post('/job-expenses/import/preview', [JobExpenseImportController::class, 'preview']);
        Route::post('/job-expenses/import', [JobExpenseImportController::class, 'import']);

        Route::post('/job-expenses/dhk/import/preview', [DhkJobExpenseImportController::class, 'preview']);
        Route::post('/job-expenses/dhk/import', [DhkJobExpenseImportController::class, 'import']);

        Route::post('/job-expenses/ctg/import/preview', [CtgJobExpenseImportController::class, 'preview']);
        Route::post('/job-expenses/ctg/import', [CtgJobExpenseImportController::class, 'import']);

        Route::post('/job-expenses/ctg/statement/import/preview', [CtgJobExpenseStatementImportController::class, 'preview']);
        Route::post('/job-expenses/ctg/statement/import', [CtgJobExpenseStatementImportController::class, 'import']);

        Route::post('/job-expenses/ctg/sheet/import/preview', [CtgJobExpenseSheetImportController::class, 'preview']);
        Route::post('/job-expenses/ctg/sheet/import', [CtgJobExpenseSheetImportController::class, 'import']);

        Route::post('/job-expenses/ctg/transport/import/preview', [TransportJobExpenseImportController::class, 'preview']);
        Route::post('/job-expenses/ctg/transport/import', [TransportJobExpenseImportController::class, 'import']);
    });

    Route::prefix('nas-freights')->group(function () {
        Route::post('/freight-export-bookings/import/preview', [FreightExportBookingImportController::class, 'preview']);
        Route::post('/freight-export-bookings/import', [FreightExportBookingImportController::class, 'import']);

        Route::post('/freight-export-booking-expenses/import/preview', [FreightExportBookingExpenseImportController::class, 'preview']);
        Route::post('/freight-export-booking-expenses/import', [FreightExportBookingExpenseImportController::class, 'import']);
    });

    Route::prefix('admin')->group(function () {
        Route::post('/employees/import/preview', [EmployeeImportController::class, 'preview']);
        Route::post('/employees/import', [EmployeeImportController::class, 'import']);
    });
});

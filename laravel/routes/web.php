<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BabyCoilProductController;
use App\Http\Controllers\CustomLabelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispatchReportController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\ProductionLineController;
use App\Http\Controllers\RawMaterialController;
use App\Http\Controllers\WeighbridgeReportController;
use Illuminate\Support\Facades\Route;

Route::get('/downloads/master-india-latest.apk', function () {
    $apk = public_path('downloads/master-india-latest.apk');
    abort_unless(is_file($apk), 404);

    return response()->download($apk, 'Master-India-Latest.apk', [
        'Content-Type' => 'application/vnd.android.package-archive',
        'Cache-Control' => 'no-store, max-age=0',
    ]);
})->name('downloads.latest-apk');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.submit');

Route::middleware(['auth', 'user.active'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/inventory/export', [InventoryController::class, 'export'])->name('inventory.export');
    Route::get('/inventory/import-template/{category}', [InventoryController::class, 'importTemplate'])->name('inventory.import-template');
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/import-opening-stock', [InventoryController::class, 'importOpeningStock'])->middleware('admin.only')->name('inventory.import-opening-stock');
    Route::delete('/inventory/clear', [InventoryController::class, 'clear'])->middleware('admin.only')->name('inventory.clear');
    Route::post('/inventory', [InventoryController::class, 'store'])->name('inventory.store');

    Route::get('/inventory-reports/{report}/export', [InventoryReportController::class, 'export'])->name('inventory-reports.export');
    Route::get('/inventory-reports/{report}/export/pdf', [InventoryReportController::class, 'pdf'])->name('inventory-reports.pdf');
    Route::get('/inventory-reports/{report}/transaction/{transactionGroup:transaction_id}/pdf', [InventoryReportController::class, 'transactionPdf'])->name('inventory-reports.transaction-pdf');
    Route::get('/inventory-reports/{report}/{transaction}/receipt', [InventoryReportController::class, 'receipt'])->name('inventory-reports.receipt')->whereNumber('transaction');
    Route::get('/inventory-reports/{report}', [InventoryReportController::class, 'index'])->name('inventory-reports.index');

    Route::get('/dispatch-reports/export/excel', [DispatchReportController::class, 'excel'])->name('dispatch-reports.excel');
    Route::get('/dispatch-reports/export/pdf', [DispatchReportController::class, 'pdf'])->name('dispatch-reports.pdf');
    Route::get('/dispatch-reports/{transaction}/receipt', [DispatchReportController::class, 'receipt'])->name('dispatch-reports.receipt')->whereNumber('transaction');
    Route::get('/dispatch-reports', [DispatchReportController::class, 'index'])->name('dispatch-reports.index');

    Route::get('/weighbridge-reports/export', [WeighbridgeReportController::class, 'export'])->name('weighbridge-reports.export');
    Route::get('/weighbridge-reports/{entry}/receipt', [WeighbridgeReportController::class, 'receipt'])->name('weighbridge-reports.receipt')->whereNumber('entry');
    Route::get('/weighbridge-reports', [WeighbridgeReportController::class, 'index'])->name('weighbridge-reports.index');

    Route::resource('baby-products', BabyCoilProductController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('production-lines', ProductionLineController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('raw-materials', RawMaterialController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::middleware('admin.only')->group(function () {
        Route::get('/custom-labels/{customLabel}/print', [CustomLabelController::class, 'printLabel'])->name('custom-labels.print');
        Route::resource('custom-labels', CustomLabelController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::get('/masters/{type}', [MasterDataController::class, 'index'])->name('masters.index');
    Route::post('/masters/{type}', [MasterDataController::class, 'store'])->name('masters.store');
    Route::put('/masters/{type}/{id}', [MasterDataController::class, 'update'])->name('masters.update');
    Route::delete('/masters/{type}/{id}', [MasterDataController::class, 'destroy'])->name('masters.destroy');
});

<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomLabelController;
use App\Http\Controllers\Api\V1\CoilIdentityController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InventoryTransactionGroupController;
use App\Http\Controllers\Api\V1\MasterController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\WeighbridgeEntryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

    Route::middleware(['api.token', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/custom-labels', [CustomLabelController::class, 'index']);
        Route::post('/coil-identities/reserve', [CoilIdentityController::class, 'reserve']);

        Route::get('/inventory/options', [InventoryController::class, 'options']);
        Route::get('/inventory/available-mother-coils', [InventoryController::class, 'availableMotherCoils']);
        Route::get('/inventory', [InventoryController::class, 'index']);
        Route::get('/inventory/{transaction}', [InventoryController::class, 'show'])->whereNumber('transaction');
        Route::post('/inventory', [InventoryController::class, 'store']);

        Route::get('/transaction-groups', [InventoryTransactionGroupController::class, 'index']);
        Route::post('/transaction-groups/start', [InventoryTransactionGroupController::class, 'start']);
        Route::get('/transaction-groups/{transactionGroup:transaction_id}', [InventoryTransactionGroupController::class, 'show']);
        Route::get('/transaction-groups/{transactionGroup:transaction_id}/entries', [InventoryTransactionGroupController::class, 'entries']);
        Route::post('/transaction-groups/{transactionGroup:transaction_id}/entries', [InventoryTransactionGroupController::class, 'storeEntry']);
        Route::post('/transaction-groups/{transactionGroup:transaction_id}/stop', [InventoryTransactionGroupController::class, 'stop']);

        Route::get('/weighbridge-entries/stats', [WeighbridgeEntryController::class, 'stats']);
        Route::get('/weighbridge-entries', [WeighbridgeEntryController::class, 'index']);
        Route::get('/weighbridge-entries/{entry}', [WeighbridgeEntryController::class, 'show'])->whereNumber('entry');
        Route::post('/weighbridge-entries', [WeighbridgeEntryController::class, 'store']);
        Route::put('/weighbridge-entries/{entry}', [WeighbridgeEntryController::class, 'update'])->whereNumber('entry');

        Route::get('/baby-products', [ProductController::class, 'babyIndex']);
        Route::get('/baby-products/{product}', [ProductController::class, 'babyShow'])->whereNumber('product');
        Route::post('/baby-products', [ProductController::class, 'babyStore']);
        Route::put('/baby-products/{product}', [ProductController::class, 'babyUpdate'])->whereNumber('product');
        Route::delete('/baby-products/{product}', [ProductController::class, 'babyDestroy'])->whereNumber('product');

        Route::get('/production-lines', [ProductController::class, 'lineIndex']);
        Route::get('/production-lines/{line}', [ProductController::class, 'lineShow'])->whereNumber('line');
        Route::post('/production-lines', [ProductController::class, 'lineStore']);
        Route::put('/production-lines/{line}', [ProductController::class, 'lineUpdate'])->whereNumber('line');
        Route::delete('/production-lines/{line}', [ProductController::class, 'lineDestroy'])->whereNumber('line');

        Route::get('/raw-materials', [ProductController::class, 'materialIndex']);
        Route::get('/raw-materials/{material}', [ProductController::class, 'materialShow'])->whereNumber('material');
        Route::post('/raw-materials', [ProductController::class, 'materialStore']);
        Route::put('/raw-materials/{material}', [ProductController::class, 'materialUpdate'])->whereNumber('material');
        Route::delete('/raw-materials/{material}', [ProductController::class, 'materialDestroy'])->whereNumber('material');

        Route::get('/masters/{type}', [MasterController::class, 'index']);
        Route::get('/masters/{type}/{id}', [MasterController::class, 'show'])->whereNumber('id');
        Route::post('/masters/{type}', [MasterController::class, 'store']);
        Route::put('/masters/{type}/{id}', [MasterController::class, 'update'])->whereNumber('id');
        Route::delete('/masters/{type}/{id}', [MasterController::class, 'destroy'])->whereNumber('id');
    });
});

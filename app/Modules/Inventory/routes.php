<?php

use App\Modules\Inventory\Http\Controllers\AssetController;
use App\Modules\Inventory\Http\Controllers\LocationController;
use App\Modules\Inventory\Http\Controllers\MaintenanceController;
use App\Modules\Inventory\Http\Controllers\PurchaseController;
use App\Modules\Inventory\Http\Controllers\ReportController;
use App\Modules\Inventory\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('inventory')->group(function () {
    // ---- اموال من + درخواست‌ها (هر کارمند) ----
    Route::middleware('permission:inventory.request|inventory.view|inventory.manage')->group(function () {
        Route::get('my-assets', [AssetController::class, 'mine']);
        Route::get('maintenance', [MaintenanceController::class, 'index']);
        Route::post('maintenance', [MaintenanceController::class, 'store']);
        Route::post('maintenance/{id}/cancel', [MaintenanceController::class, 'cancel'])->whereNumber('id');
        Route::get('purchases', [PurchaseController::class, 'index']);
        Route::post('purchases', [PurchaseController::class, 'store']);
        Route::delete('purchases/{id}', [PurchaseController::class, 'cancel'])->whereNumber('id');
    });

    // ---- مشاهده ----
    Route::middleware('permission:inventory.view|inventory.manage')->group(function () {
        Route::get('reports/summary', [ReportController::class, 'summary']);
        Route::get('locations', [LocationController::class, 'index']);
        Route::get('assets', [AssetController::class, 'index']);
        Route::get('assets/{id}', [AssetController::class, 'show'])->whereNumber('id');
        Route::get('assets/{id}/history', [AssetController::class, 'history'])->whereNumber('id');
        Route::get('stock/items', [StockController::class, 'index']);
        Route::get('stock/movements', [StockController::class, 'movements']);
        Route::get('staff-options', [AssetController::class, 'staffOptions']);
    });

    // ---- مدیریت ----
    Route::middleware('permission:inventory.manage')->group(function () {
        Route::post('locations', [LocationController::class, 'store']);
        Route::put('locations/{id}', [LocationController::class, 'update'])->whereNumber('id');
        Route::delete('locations/{id}', [LocationController::class, 'destroy'])->whereNumber('id');

        Route::post('assets', [AssetController::class, 'store']);
        Route::put('assets/{id}', [AssetController::class, 'update'])->whereNumber('id');
        Route::delete('assets/{id}', [AssetController::class, 'destroy'])->whereNumber('id');
        Route::post('assets/{id}/handover', [AssetController::class, 'handover'])->whereNumber('id');
        Route::post('assets/{id}/return', [AssetController::class, 'returnAsset'])->whereNumber('id');
        Route::put('assets/{id}/status', [AssetController::class, 'setStatus'])->whereNumber('id');

        Route::put('maintenance/{id}', [MaintenanceController::class, 'update'])->whereNumber('id');

        Route::post('stock/items', [StockController::class, 'store']);
        Route::put('stock/items/{id}', [StockController::class, 'update'])->whereNumber('id');
        Route::delete('stock/items/{id}', [StockController::class, 'destroy'])->whereNumber('id');
        Route::post('stock/movements', [StockController::class, 'storeMovement']);

        Route::post('purchases/{id}/decision', [PurchaseController::class, 'decide'])->whereNumber('id');
        Route::post('purchases/{id}/order', [PurchaseController::class, 'order'])->whereNumber('id');
        Route::post('purchases/{id}/receive', [PurchaseController::class, 'receive'])->whereNumber('id');
    });
});

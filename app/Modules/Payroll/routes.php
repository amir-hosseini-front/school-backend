<?php

use App\Modules\Payroll\Http\Controllers\ContractController;
use App\Modules\Payroll\Http\Controllers\PayslipController;
use Illuminate\Support\Facades\Route;

$view = 'permission:payroll.view|payroll.manage';
$manage = 'permission:payroll.manage';

Route::middleware('auth:sanctum')->prefix('payroll')->group(function () use ($view, $manage) {
    // قراردادها
    Route::get('contracts', [ContractController::class, 'index'])->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('contracts', [ContractController::class, 'store']);
        Route::put('contracts/{id}', [ContractController::class, 'update'])->whereNumber('id');
        Route::delete('contracts/{id}', [ContractController::class, 'destroy'])->whereNumber('id');
        Route::post('contracts/{id}/items', [ContractController::class, 'addItem'])->whereNumber('id');
        Route::delete('contracts/{id}/items/{itemId}', [ContractController::class, 'deleteItem'])->whereNumber('id')->whereNumber('itemId');
    });

    // فیش‌های حقوقی
    Route::get('payslips', [PayslipController::class, 'index'])->middleware($view);
    Route::get('payslips/{id}', [PayslipController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('payslips/generate', [PayslipController::class, 'generate']);
        Route::put('payslips/{id}', [PayslipController::class, 'update'])->whereNumber('id');
        Route::post('payslips/{id}/finalize', [PayslipController::class, 'finalize'])->whereNumber('id');
        Route::post('payslips/{id}/pay', [PayslipController::class, 'markPaid'])->whereNumber('id');
        Route::delete('payslips/{id}', [PayslipController::class, 'destroy'])->whereNumber('id');
    });
});

<?php

use App\Modules\Finance\Http\Controllers\ExpenseController;
use App\Modules\Finance\Http\Controllers\ExportController;
use App\Modules\Finance\Http\Controllers\FeeController;
use App\Modules\Finance\Http\Controllers\MyFinanceController;
use App\Modules\Finance\Http\Controllers\PaymentCallbackController;
use App\Modules\Finance\Http\Controllers\PaymentController;
use App\Modules\Finance\Http\Controllers\PlanController;
use App\Modules\Finance\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

$view = 'permission:finance.view|finance.manage';
$manage = 'permission:finance.manage';
$pay = 'permission:finance.pay';

// بازگشت از درگاه پرداخت (عمومی: درگاه کاربر را با مرورگر به این مسیر برمی‌گرداند)
Route::get('finance/pay/callback', PaymentCallbackController::class);

Route::middleware('auth:sanctum')->prefix('finance')->group(function () use ($view, $manage, $pay) {
    // ---------- پنل والدین/دانش‌آموز ----------
    Route::middleware($pay)->prefix('my')->group(function () {
        Route::get('summary', [MyFinanceController::class, 'summary']);
        Route::post('pay', [MyFinanceController::class, 'pay']);
        Route::post('pay/init', [MyFinanceController::class, 'init']);
        Route::get('receipts/{id}', [MyFinanceController::class, 'receipt'])->whereNumber('id');
    });

    // ---------- مشاهده (مدیر، معاون، حسابدار) ----------
    Route::middleware($view)->group(function () {
        Route::get('plans', [PlanController::class, 'index']);
        Route::get('fees', [FeeController::class, 'index']);
        Route::get('fees/{id}', [FeeController::class, 'show'])->whereNumber('id');
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/{id}/receipt', [PaymentController::class, 'receipt'])->whereNumber('id');
        Route::get('expenses', [ExpenseController::class, 'index']);
        Route::get('reports/overview', [ReportController::class, 'overview']);
        Route::get('reports/outstanding', [ReportController::class, 'outstanding']);

        // خروجی CSV (Excel)
        Route::get('export/fees', [ExportController::class, 'fees']);
        Route::get('export/payments', [ExportController::class, 'payments']);
        Route::get('export/expenses', [ExportController::class, 'expenses']);
        Route::get('export/outstanding', [ExportController::class, 'outstanding']);
        Route::get('export/report', [ExportController::class, 'report']);
    });

    // ---------- تغییر (مدیر وحسابدار) ----------
    Route::middleware($manage)->group(function () {
        Route::post('plans', [PlanController::class, 'store']);
        Route::put('plans/{id}', [PlanController::class, 'update'])->whereNumber('id');
        Route::delete('plans/{id}', [PlanController::class, 'destroy'])->whereNumber('id');
        Route::post('plans/{id}/assign', [PlanController::class, 'assign'])->whereNumber('id');

        Route::post('fees/{id}/discount', [FeeController::class, 'discount'])->whereNumber('id');
        Route::post('fees/{id}/cancel', [FeeController::class, 'cancel'])->whereNumber('id');

        Route::post('payments', [PaymentController::class, 'store']);
        Route::post('payments/{id}/refund', [PaymentController::class, 'refund'])->whereNumber('id');

        Route::post('expenses', [ExpenseController::class, 'store']);
        Route::put('expenses/{id}', [ExpenseController::class, 'update'])->whereNumber('id');
        Route::delete('expenses/{id}', [ExpenseController::class, 'destroy'])->whereNumber('id');
    });
});

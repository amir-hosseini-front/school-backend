<?php

use App\Modules\Behavior\Http\Controllers\CaseController;
use App\Modules\Behavior\Http\Controllers\ContactController;
use App\Modules\Behavior\Http\Controllers\PlanController;
use App\Modules\Behavior\Http\Controllers\RecordController;
use App\Modules\Behavior\Http\Controllers\RiskController;
use App\Modules\Behavior\Http\Controllers\SupportActionController;
use App\Modules\Behavior\Http\Controllers\TypeController;
use Illuminate\Support\Facades\Route;

$view = 'permission:behavior.view|behavior.manage|counseling.view|counseling.manage';
$record = 'permission:behavior.record|behavior.manage';
$manage = 'permission:behavior.manage';
$counsel = 'permission:counseling.view|counseling.manage';
$counselManage = 'permission:counseling.manage';
$own = 'permission:behavior.own|behavior.view|behavior.manage';

Route::middleware('auth:sanctum')->prefix('behavior')->group(function () use ($view, $record, $manage, $counsel, $counselManage, $own) {
    // ---------- دانش‌آموز و والدین ----------
    Route::middleware($own)->get('my', [RecordController::class, 'my']);

    // ---------- مشاهده (معلم/معاون/مشاور) ----------
    Route::middleware($view)->group(function () {
        Route::get('types', [TypeController::class, 'index']);
        Route::get('records', [RecordController::class, 'index']);
        Route::get('students/{studentId}/summary', [RecordController::class, 'summary'])->whereNumber('studentId');
        Route::get('risk', [RiskController::class, 'index']);

        Route::get('plans', [PlanController::class, 'index']);
        Route::get('support-actions', [SupportActionController::class, 'index']);
    });

    // ---------- ثبت رویداد ----------
    Route::middleware($record)->group(function () {
        Route::post('records', [RecordController::class, 'store']);
        Route::put('records/{id}', [RecordController::class, 'update'])->whereNumber('id');
        Route::delete('records/{id}', [RecordController::class, 'destroy'])->whereNumber('id');
    });

    // ---------- مدیریت انواع رویداد و ارتباط با والدین ----------
    Route::middleware($manage)->group(function () {
        Route::post('types', [TypeController::class, 'store']);
        Route::put('types/{id}', [TypeController::class, 'update'])->whereNumber('id');
        Route::delete('types/{id}', [TypeController::class, 'destroy'])->whereNumber('id');

        Route::get('contacts', [ContactController::class, 'index']);
        Route::post('contacts', [ContactController::class, 'store']);
        Route::delete('contacts/{id}', [ContactController::class, 'destroy'])->whereNumber('id');
    });

    // ---------- پرونده‌های مشاوره (محرمانه) ----------
    Route::middleware($counsel)->group(function () {
        Route::get('cases', [CaseController::class, 'index']);
        Route::get('cases/{id}', [CaseController::class, 'show'])->whereNumber('id');
    });

    Route::middleware($counselManage)->group(function () {
        Route::post('cases', [CaseController::class, 'store']);
        Route::put('cases/{id}', [CaseController::class, 'update'])->whereNumber('id');
        Route::delete('cases/{id}', [CaseController::class, 'destroy'])->whereNumber('id');
        Route::post('cases/{id}/sessions', [CaseController::class, 'storeSession'])->whereNumber('id');
        Route::post('referrals', [CaseController::class, 'storeReferral']);
        Route::put('referrals/{id}', [CaseController::class, 'updateReferral'])->whereNumber('id');

        Route::post('plans', [PlanController::class, 'store']);
        Route::put('plans/{id}', [PlanController::class, 'update'])->whereNumber('id');
        Route::delete('plans/{id}', [PlanController::class, 'destroy'])->whereNumber('id');
        Route::post('plans/{id}/goals', [PlanController::class, 'storeGoal'])->whereNumber('id');
        Route::put('goals/{id}', [PlanController::class, 'updateGoal'])->whereNumber('id');
        Route::delete('goals/{id}', [PlanController::class, 'destroyGoal'])->whereNumber('id');

        Route::post('support-actions', [SupportActionController::class, 'store']);
        Route::delete('support-actions/{id}', [SupportActionController::class, 'destroy'])->whereNumber('id');
    });
});

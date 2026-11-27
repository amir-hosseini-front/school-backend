<?php

use App\Modules\Portal\Http\Controllers\CampController;
use App\Modules\Portal\Http\Controllers\HistoryController;
use App\Modules\Portal\Http\Controllers\OverviewController;
use App\Modules\Portal\Http\Controllers\PrefsController;
use App\Modules\Portal\Http\Controllers\RequestController;
use App\Modules\Portal\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

$any = 'permission:portal.student|portal.guardian|portal.manage';
$guardian = 'permission:portal.guardian|portal.request|portal.manage';
$manage = 'permission:portal.manage';

Route::middleware('auth:sanctum')->prefix('portal')->group(function () use ($any, $guardian, $manage) {
    // ---------- مشترک (دانش‌آموز، ولی، مدیر) ----------
    Route::middleware($any)->group(function () {
        Route::get('overview', OverviewController::class);
        Route::get('me', [StudentController::class, 'me']);
        Route::get('students', [StudentController::class, 'index']);
        Route::get('students/{id}', [StudentController::class, 'show'])->whereNumber('id');
        Route::get('students/{id}/grades', [StudentController::class, 'grades'])->whereNumber('id');
        Route::get('students/{id}/attendance', [StudentController::class, 'attendance'])->whereNumber('id');
        Route::get('students/{id}/tasks', [StudentController::class, 'tasks'])->whereNumber('id');
        Route::get('students/{id}/extracurricular', [StudentController::class, 'extracurricular'])->whereNumber('id');

        Route::get('camps', [CampController::class, 'index']);

        Route::get('history', HistoryController::class);
        Route::get('notification-settings', [PrefsController::class, 'show']);
        Route::put('notification-settings', [PrefsController::class, 'update']);
    });

    // ---------- والدین ----------
    Route::middleware($guardian)->group(function () {
        Route::post('students/{id}/absence-requests', [StudentController::class, 'storeAbsenceRequest'])->whereNumber('id');

        Route::get('requests', [RequestController::class, 'index']);
        Route::post('requests', [RequestController::class, 'store']);
        Route::post('requests/{id}/cancel', [RequestController::class, 'cancel'])->whereNumber('id');

        Route::post('camps/{id}/consent', [CampController::class, 'consent'])->whereNumber('id');
    });

    // ---------- مدیر / معاون ----------
    Route::middleware($manage)->group(function () {
        Route::get('requests/all', [RequestController::class, 'all']);
        Route::get('requests-summary', [RequestController::class, 'summary']);
        Route::post('requests/{id}/decide', [RequestController::class, 'decide'])->whereNumber('id');

        Route::post('camps', [CampController::class, 'store']);
        Route::put('camps/{id}', [CampController::class, 'update'])->whereNumber('id');
        Route::delete('camps/{id}', [CampController::class, 'destroy'])->whereNumber('id');
        Route::post('camps/{id}/publish', [CampController::class, 'publish'])->whereNumber('id');
        Route::post('camps/{id}/close', [CampController::class, 'close'])->whereNumber('id');
        Route::get('camps/{id}/consents', [CampController::class, 'consents'])->whereNumber('id');
    });
});

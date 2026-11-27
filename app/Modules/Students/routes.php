<?php

use App\Modules\Students\Http\Controllers\GuardianController;
use App\Modules\Students\Http\Controllers\StudentAccountController;
use App\Modules\Students\Http\Controllers\StudentController;
use App\Modules\Students\Http\Controllers\StudentImportExportController;
use App\Modules\Students\Http\Controllers\StudentRelationsController;
use Illuminate\Support\Facades\Route;

$view = 'permission:students.view|students.manage';
$manage = 'permission:students.manage';
$medical = 'permission:students.medical';

Route::middleware('auth:sanctum')->group(function () use ($view, $manage, $medical) {
    // --- دانش‌آموزان ---
    Route::prefix('students')->group(function () use ($view, $manage, $medical) {
        Route::get('/', [StudentController::class, 'index'])->middleware($view);
        Route::get('export', [StudentImportExportController::class, 'export'])->middleware($view);
        Route::get('import-template', [StudentImportExportController::class, 'template'])->middleware($view);

        Route::middleware($manage)->group(function () {
            Route::post('/', [StudentController::class, 'store']);
            Route::post('import', [StudentImportExportController::class, 'import']);
            Route::post('bulk', [StudentController::class, 'bulk']);
        });

        Route::prefix('{id}')->where(['id' => '[0-9]+'])->group(function () use ($view, $manage, $medical) {
            Route::get('/', [StudentController::class, 'show'])->middleware($view);
            Route::get('history', [StudentController::class, 'history'])->middleware($view);
            Route::get('account', [StudentAccountController::class, 'show'])->middleware($manage);

            Route::middleware($manage)->group(function () {
                Route::put('/', [StudentController::class, 'update']);
                Route::delete('/', [StudentController::class, 'destroy']);
                Route::post('photo', [StudentController::class, 'photo']);
                Route::post('account', [StudentAccountController::class, 'create']);
                Route::put('account', [StudentAccountController::class, 'update']);
                Route::put('subjects', [StudentController::class, 'syncSubjects']);

                Route::post('guardians', [StudentRelationsController::class, 'attachGuardian']);
                Route::put('guardians/{guardianId}', [StudentRelationsController::class, 'updateGuardian'])->whereNumber('guardianId');
                Route::delete('guardians/{guardianId}', [StudentRelationsController::class, 'detachGuardian'])->whereNumber('guardianId');

                Route::post('enrollments', [StudentRelationsController::class, 'addEnrollment']);
                Route::delete('enrollments/{enrollmentId}', [StudentRelationsController::class, 'deleteEnrollment'])->whereNumber('enrollmentId');
            });

            Route::middleware($medical)->group(function () {
                Route::get('medical', [StudentRelationsController::class, 'medical']);
                Route::put('medical', [StudentRelationsController::class, 'updateMedical']);
            });
        });
    });

    // --- اولیا ---
    Route::prefix('guardians')->group(function () use ($view, $manage) {
        Route::get('/', [GuardianController::class, 'index'])->middleware($view);
        Route::get('{id}', [GuardianController::class, 'show'])->whereNumber('id')->middleware($view);
        Route::middleware($manage)->group(function () {
            Route::post('/', [GuardianController::class, 'store']);
            Route::put('{id}', [GuardianController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [GuardianController::class, 'destroy'])->whereNumber('id');
        });
    });
});
